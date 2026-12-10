<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Enums\IndicadorDeIe;
use App\Domain\Enums\StatusNfe;
use App\Filament\Pages\StatusDaSefaz;
use App\Filament\Resources\Clientes\Pages\EditCliente;
use App\Filament\Resources\Empresas\Pages\EditEmpresa;
use App\Filament\Resources\Nfes\NfeResource;
use App\Filament\Resources\Nfes\Pages\CreateNfe;
use App\Filament\Resources\Nfes\Pages\EditNfe;
use App\Filament\Resources\Nfes\Pages\ListNfes;
use App\Filament\Resources\Nfes\Pages\ViewNfe;
use App\Filament\Resources\Produtos\Pages\CreateProduto;
use App\Fiscal\Contracts\GatewayFiscal;
use App\Fiscal\Respostas\DesfechoDaNfe;
use App\Fiscal\Respostas\SituacaoNaSefaz;
use App\Models\Cliente;
use App\Models\Empresa;
use App\Models\NaturezaDeOperacao;
use App\Models\Nfe;
use App\Models\Produto;
use App\Models\RegraTributaria;
use App\Models\User;
use Database\Factories\NfeFactory;
use Filament\Forms\Components\Repeater;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Apoio\GatewayFiscalFalso;
use Tests\TestCase;

/**
 * A NF-e pela tela, da mesma forma que a NFS-e: rascunho, gerar ou emitir,
 * corrigir a recusa na própria nota, DANFE e XML à mão.
 */
class NfeNaTelaTest extends TestCase
{
    use RefreshDatabase;

    private GatewayFiscalFalso $gateway;

    protected function setUp(): void
    {
        parent::setUp();

        $this->gateway = new GatewayFiscalFalso;
        $this->app->instance(GatewayFiscal::class, $this->gateway);
        $this->actingAs(User::factory()->create());
        NaturezaDeOperacao::factory()->create(['descricao' => 'VENDA DE MERCADORIA']);
    }

    public function test_o_rascunho_nasce_pelo_formulario_com_os_itens(): void
    {
        $desfazer = Repeater::fake();
        $empresa = Empresa::factory()->create(['proximo_numero_nfe' => 5]);
        $produto = Produto::factory()->create();

        Livewire::test(CreateNfe::class)
            ->fillForm([
                'empresa_id' => $empresa->getKey(),
                'cliente_id' => Cliente::factory()->create()->getKey(),
                'itens' => [['produto_id' => $produto->getKey(), 'quantidade' => 3, 'valor_unitario' => '2,50']],
                'valor_frete' => '1,00',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $desfazer();
        $nfe = Nfe::query()->sole();

        $this->assertSame([5, StatusNfe::Rascunho], [$nfe->numero, $nfe->status]);
        $this->assertSame(8.5, $nfe->valorTotal()->emReais());
    }

    public function test_no_rascunho_as_saidas_sao_emitir_ou_so_gerar(): void
    {
        $nfe = $this->nfe(Nfe::factory()->comItem());

        Livewire::test(ViewNfe::class, ['record' => $nfe->getKey()])
            ->assertActionVisible('emitir')
            ->assertActionVisible('gerarXml')
            ->assertActionHidden('transmitir')
            ->assertActionHidden('corrigir')
            ->callAction('gerarXml')
            ->assertNotified('XML gerado');

        $this->assertSame(StatusNfe::XmlGerado, $nfe->refresh()->status);
    }

    public function test_emitir_pela_tela_avisa_a_autorizacao(): void
    {
        $nfe = $this->nfe(Nfe::factory()->comItem());

        Livewire::test(ViewNfe::class, ['record' => $nfe->getKey()])
            ->callAction('emitir')
            ->assertNotified('Autorizada');

        $this->assertSame(StatusNfe::Autorizada, $nfe->refresh()->status);
    }

    public function test_sem_certificado_emitir_fica_desabilitado_com_o_motivo(): void
    {
        $nfe = Nfe::factory()->comItem()->create();

        Livewire::test(ViewNfe::class, ['record' => $nfe->getKey()])
            ->assertActionDisabled('emitir')
            ->assertActionEnabled('gerarXml');
    }

    public function test_a_rejeitada_se_corrige_na_edicao_e_gera_de_novo(): void
    {
        $desfazer = Repeater::fake();
        $nfe = $this->nfe(Nfe::factory()->comXmlGerado()->state(['status' => StatusNfe::Rejeitada, 'mensagens' => [['codigo' => '778', 'descricao' => 'NCM inexistente']]]));

        Livewire::test(ViewNfe::class, ['record' => $nfe->getKey()])
            ->assertActionVisible('corrigir')
            ->assertActionHasUrl('corrigir', NfeResource::getUrl('edit', ['record' => $nfe]))
            ->assertActionHasLabel('transmitir', 'Reenviar sem alterar')
            ->assertActionHasColor('transmitir', 'gray');

        Livewire::test(EditNfe::class, ['record' => $nfe->getKey()])
            ->assertSee('NCM inexistente')
            ->fillForm(['natureza_de_operacao_id' => NaturezaDeOperacao::factory()->create(['descricao' => 'VENDA CORRIGIDA'])->getKey()])
            ->callAction('salvarEGerarXml')
            ->assertHasNoFormErrors()
            ->assertNotified('XML gerado');

        $desfazer();
        $nfe->refresh();
        $this->assertSame([StatusNfe::XmlGerado, 'VENDA CORRIGIDA'], [$nfe->status, $nfe->natureza_operacao]);
        $this->assertCount(1, $nfe->itens);
    }

    public function test_na_duvida_a_consulta_fica_em_destaque_e_resolve(): void
    {
        $nfe = $this->nfe(Nfe::factory()->comXmlGerado()->state(['status' => StatusNfe::Indeterminada]));

        Livewire::test(ViewNfe::class, ['record' => $nfe->getKey()])
            ->assertActionHasColor('consultar', 'warning')
            ->callAction('consultar')
            ->assertNotified('Autorizada');
    }

    public function test_danfe_e_xml_se_baixam_da_nota(): void
    {
        $nfe = $this->nfe(Nfe::factory()->autorizada());

        Livewire::test(ViewNfe::class, ['record' => $nfe->getKey()])
            ->assertActionHasLabel('danfe', 'DANFE')
            ->callAction('danfe')
            ->assertFileDownloaded('danfe-'.NfeFactory::CHAVE.'.pdf', '%PDF-DANFE');
    }

    public function test_o_json_mostra_o_que_o_construtor_derivou(): void
    {
        $nfe = $this->nfe(Nfe::factory()->comItem());

        Livewire::test(ViewNfe::class, ['record' => $nfe->getKey()])
            ->mountAction('verJson')
            ->assertMountedActionModalSee(['infNFe', 'ICMSSN102', 'POST /v1/nfe/xml']);
    }

    public function test_a_lista_conta_por_situacao(): void
    {
        $this->nfe(Nfe::factory()->autorizada());

        Livewire::test(ListNfes::class)->assertSuccessful()->assertSee(__('Autorizada'));
    }

    public function test_o_status_da_sefaz_mostra_se_esta_no_ar(): void
    {
        $empresa = Empresa::factory()->comCertificado()->create();

        Livewire::test(StatusDaSefaz::class)
            ->fillForm(['empresa_id' => $empresa->getKey(), 'uf' => 'SP'])
            ->callAction('consultar')
            ->assertSee('SEFAZ SP em operação')
            ->assertSee('POST /v1/nfe/status');

        $this->assertSame(['SP'], $this->gateway->ufsConsultadas);
    }

    public function test_o_produto_se_cadastra_com_a_classificacao_fiscal(): void
    {
        Livewire::test(CreateProduto::class)
            ->fillForm(['codigo' => 'CAN-01', 'descricao' => 'Caneta', 'ncm' => '96081000', 'preco' => '2,50', 'regra_tributaria_id' => RegraTributaria::factory()->create()->getKey()])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame('5102', Produto::query()->sole()->cfop);
    }

    public function test_o_cfop_do_produto_e_o_de_dentro_do_estado(): void
    {
        Livewire::test(CreateProduto::class)
            ->fillForm(['codigo' => 'CAN-01', 'descricao' => 'Caneta', 'ncm' => '96081000', 'preco' => '2,50', 'cfop' => '6102'])
            ->call('create')
            ->assertHasFormErrors(['cfop']);
    }

    public function test_o_contador_da_nfe_tambem_nao_volta(): void
    {
        $nfe = Nfe::factory()->create(['serie' => '1', 'numero' => 42]);

        Livewire::test(EditEmpresa::class, ['record' => $nfe->empresa_id])
            ->fillForm(['serie_nfe' => '1', 'proximo_numero_nfe' => 30])
            ->call('save')
            ->assertHasFormErrors(['proximo_numero_nfe']);
    }

    public function test_a_serie_da_nfe_e_um_numero_de_ate_tres_digitos(): void
    {
        $empresa = Empresa::factory()->create();

        foreach (['A', '1000'] as $serie) {
            Livewire::test(EditEmpresa::class, ['record' => $empresa->getKey()])
                ->fillForm(['serie_nfe' => $serie])
                ->call('save')
                ->assertHasFormErrors(['serie_nfe']);
        }
    }

    public function test_contribuinte_precisa_de_ie_e_nao_contribuinte_a_perde(): void
    {
        $cliente = Cliente::factory()->create(['indicador_ie' => IndicadorDeIe::Contribuinte, 'inscricao_estadual' => '123']);

        Livewire::test(EditCliente::class, ['record' => $cliente->getKey()])
            ->fillForm(['inscricao_estadual' => ''])
            ->call('save')
            ->assertHasFormErrors(['inscricao_estadual' => 'required']);

        Livewire::test(EditCliente::class, ['record' => $cliente->getKey()])
            ->fillForm(['indicador_ie' => IndicadorDeIe::NaoContribuinte->value])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertNull($cliente->refresh()->inscricao_estadual);
    }

    public function test_a_rejeicao_reenviada_sem_alterar_volta_a_ser_rejeitada(): void
    {
        $this->gateway->responderTransmissaoDeNfeCom(new DesfechoDaNfe(SituacaoNaSefaz::Rejeitado, 778, 'NCM inexistente'));
        $nfe = $this->nfe(Nfe::factory()->comXmlGerado()->state(['status' => StatusNfe::Rejeitada]));

        Livewire::test(ViewNfe::class, ['record' => $nfe->getKey()])
            ->callAction('transmitir')
            ->assertNotified('Rejeitada');
    }

    private function nfe(NfeFactory $fabrica): Nfe
    {
        $nfe = $fabrica->create(['empresa_id' => Empresa::factory()->optanteDoSimples()->comCertificado()]);
        assert($nfe instanceof Nfe);

        return $nfe;
    }
}
