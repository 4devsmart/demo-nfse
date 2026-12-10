<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Nfe\AbrirNfe;
use App\Actions\Nfe\AlterarNfe;
use App\Actions\Nfe\DerivarNfe;
use App\Actions\Nfe\GerarXmlDaNfe;
use App\Domain\Enums\CstIcms;
use App\Domain\Enums\FinalidadeDaNfe;
use App\Domain\Enums\StatusNfe;
use App\Domain\Enums\TipoDeOperacaoNfe;
use App\Filament\Resources\NaturezasDeOperacao\Pages\ManageNaturezasDeOperacao;
use App\Filament\Resources\Nfes\NfeResource;
use App\Filament\Resources\Nfes\Pages\ViewNfe;
use App\Filament\Resources\RegrasTributarias\Pages\CreateRegraTributaria;
use App\Filament\Resources\RegrasTributarias\Pages\EditRegraTributaria;
use App\Fiscal\Contracts\GatewayFiscal;
use App\Models\Cidade;
use App\Models\Cliente;
use App\Models\Empresa;
use App\Models\NaturezaDeOperacao;
use App\Models\Nfe;
use App\Models\Produto;
use App\Models\RegraTributaria;
use App\Models\User;
use Database\Factories\NfeFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use LogicException;
use Tests\Apoio\GatewayFiscalFalso;
use Tests\TestCase;

/**
 * A tributação da NF-e como cadastro: a regra no produto, a natureza na nota,
 * e as notas que nascem de outra (devolução e complemento).
 */
class TributacaoDaNfeTest extends TestCase
{
    use RefreshDatabase;

    private GatewayFiscalFalso $gateway;

    protected function setUp(): void
    {
        parent::setUp();

        $this->gateway = new GatewayFiscalFalso;
        $this->app->instance(GatewayFiscal::class, $this->gateway);
        $this->actingAs(User::factory()->create());
    }

    public function test_a_regra_do_regime_normal_se_cadastra_pela_tela_so_com_o_que_o_cst_usa(): void
    {
        Livewire::test(CreateRegraTributaria::class)
            ->fillForm(['nome' => 'Lâmpada com ST', 'regime' => 'normal'])
            ->fillForm(['parametros.cst_icms' => CstIcms::TributadaComSubstituicao->value])
            ->assertFormFieldVisible('parametros.mva_st')
            ->assertFormFieldHidden('parametros.diferimento')
            ->assertFormFieldHidden('parametros.csosn')
            ->fillForm(['parametros.aliquota_icms' => '18', 'parametros.mva_st' => '140', 'parametros.aliquota_icms_st' => '18'])
            ->call('create')
            ->assertHasNoFormErrors();

        $tributacao = RegraTributaria::query()->sole()->tributacao();

        $this->assertSame([CstIcms::TributadaComSubstituicao, null, 18.0, 140.0], [$tributacao->cstIcms, $tributacao->csosn, $tributacao->aliquotaIcms, $tributacao->mvaSt]);
        $this->assertNull($tributacao->aliquotaIcmsInterestadual, 'interestadual em branco vale a interna');
    }

    public function test_a_regra_sem_codigo_do_icms_e_recusada(): void
    {
        Livewire::test(CreateRegraTributaria::class)
            ->fillForm(['nome' => 'Sem código', 'regime' => 'simples'])
            ->call('create')
            ->assertHasFormErrors(['parametros.csosn' => 'required']);
    }

    public function test_regra_em_uso_nao_se_apaga(): void
    {
        $produto = Produto::factory()->create();

        Livewire::test(EditRegraTributaria::class, ['record' => $produto->regra_tributaria_id])
            ->assertActionDisabled('delete');
    }

    public function test_a_natureza_confere_o_cfop_com_o_tipo(): void
    {
        Livewire::test(ManageNaturezasDeOperacao::class)
            ->callAction('create', ['descricao' => 'DEVOLUCAO', 'finalidade' => FinalidadeDaNfe::Devolucao->value, 'tipo' => TipoDeOperacaoNfe::Entrada->value, 'cfop' => '5202'])
            ->assertHasFormErrors(['cfop' => 'regex']);

        Livewire::test(ManageNaturezasDeOperacao::class)
            ->callAction('create', ['descricao' => 'DEVOLUCAO', 'finalidade' => FinalidadeDaNfe::Devolucao->value, 'tipo' => TipoDeOperacaoNfe::Entrada->value, 'cfop' => '1202'])
            ->assertHasNoFormErrors();

        $this->assertSame('1202', NaturezaDeOperacao::query()->sole()->cfop);
    }

    /**
     * Do cadastro ao XML: emitente do regime normal, venda a consumidor de
     * outra UF, produto com IPI. O que vai à API leva ICMS, IPI e DIFAL, e a
     * nota guarda os totais.
     */
    public function test_a_venda_do_regime_normal_vai_a_api_com_os_impostos_e_guarda_os_totais(): void
    {
        $nfe = $this->abrir(
            Empresa::factory()->comCertificado()->create(),
            Cliente::factory()->create(['cidade_id' => Cidade::factory()->create(['uf' => 'SP'])->getKey()]),
            Produto::factory()->doRegimeNormal()->create(['preco' => 200]),
        );

        $this->assertSame([10.0, 210.0], [$nfe->totalDe('vIPI')->emReais(), $nfe->valorTotal()->emReais()]);

        app(GerarXmlDaNfe::class)->executar($nfe);

        $inf = $this->gateway->ultimaNfeMontada?->paraApi()['infNFe'];
        $this->assertSame(['ICMS00'], array_keys($inf['det'][0]['imposto']['ICMS'] ?? []));
        $this->assertSame([25.2, 16.8, 3], [$inf['total']['ICMSTot']['vICMS'], $inf['total']['ICMSTot']['vICMSUFDest'], $inf['emit']['CRT']]);
    }

    public function test_item_do_simples_em_emitente_do_regime_normal_impede_gerar(): void
    {
        $nfe = $this->abrir(Empresa::factory()->create(), Cliente::factory()->create(), Produto::factory()->create(['descricao' => 'CANETA']));

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('O item CANETA tributa pelo CSOSN do Simples');

        app(GerarXmlDaNfe::class)->executar($nfe);
    }

    public function test_devolucao_sem_a_chave_da_venda_nao_gera(): void
    {
        $nfe = Nfe::factory()->comItem()->create(['finalidade' => FinalidadeDaNfe::Devolucao, 'empresa_id' => Empresa::factory()->optanteDoSimples()]);

        $this->assertSame('Uma NF-e de devolução de mercadoria cita a nota que a origina: informe a chave dela.', $nfe->impedimentos()->paraGerarXml());
    }

    public function test_voltar_a_natureza_para_venda_tira_as_chaves_citadas(): void
    {
        $nfe = Nfe::factory()->comItem()->create(['finalidade' => FinalidadeDaNfe::Devolucao, 'notas_referenciadas' => [NfeFactory::CHAVE]]);

        app(AlterarNfe::class)->executar($nfe, ['natureza_de_operacao_id' => NaturezaDeOperacao::factory()->create()->getKey()]);

        $this->assertSame([FinalidadeDaNfe::Normal, null], [$nfe->refresh()->finalidade, $nfe->notas_referenciadas]);
    }

    /**
     * A devolução nasce da venda: entrada, finalidade 4, a chave da venda
     * citada e os itens copiados com o CFOP da devolução.
     */
    public function test_devolver_pela_tela_abre_o_rascunho_que_cita_a_venda(): void
    {
        $venda = Nfe::factory()->autorizada()->create(['empresa_id' => Empresa::factory()->optanteDoSimples()->comCertificado()]);
        $natureza = NaturezaDeOperacao::factory()->devolucaoDeVenda()->create();

        Livewire::test(ViewNfe::class, ['record' => $venda->getKey()])
            ->assertActionEnabled('devolver')
            ->callAction('devolver', ['natureza_de_operacao_id' => $natureza->getKey()])
            ->assertHasNoActionErrors()
            ->assertRedirect(NfeResource::getUrl('edit', ['record' => Nfe::query()->latest('id')->first()]));

        $devolucao = Nfe::query()->latest('id')->firstOrFail();

        $this->assertSame([StatusNfe::Rascunho, FinalidadeDaNfe::Devolucao, TipoDeOperacaoNfe::Entrada, [NfeFactory::CHAVE]], [
            $devolucao->status, $devolucao->finalidade, $devolucao->tipo_operacao, $devolucao->notas_referenciadas,
        ]);
        $this->assertSame(['1202'], $devolucao->itens->pluck('cfop')->all());
        $this->assertSame($venda->itens->first()?->parametros, $devolucao->itens->first()?->parametros);
        $this->assertNotSame($venda->numero, $devolucao->numero);
    }

    public function test_so_a_venda_autorizada_se_deriva(): void
    {
        $complemento = Nfe::factory()->autorizada()->create(['finalidade' => FinalidadeDaNfe::Complementar, 'notas_referenciadas' => [NfeFactory::CHAVE]]);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('já é de complementar');

        app(DerivarNfe::class)->executar($complemento, NaturezaDeOperacao::factory()->complementar()->create());
    }

    public function test_a_tela_mostra_os_impostos_que_a_nota_destaca(): void
    {
        $nfe = $this->abrir(
            Empresa::factory()->comCertificado()->create(),
            Cliente::factory()->create(),
            Produto::factory()->doRegimeNormal()->create(['preco' => 200]),
        );

        Livewire::test(ViewNfe::class, ['record' => $nfe->getKey()])
            ->assertSee('CST 00')
            ->assertSee('IPI')
            ->assertSee('37,80')
            ->assertDontSee('DIFAL do destino');
    }

    private function abrir(Empresa $empresa, Cliente $cliente, Produto $produto): Nfe
    {
        return app(AbrirNfe::class)->executar([
            'empresa_id' => $empresa->getKey(),
            'cliente_id' => $cliente->getKey(),
            'natureza_de_operacao_id' => NaturezaDeOperacao::factory()->create()->getKey(),
            'presenca' => 1,
            'modalidade_frete' => 9,
            'meio_pagamento' => '17',
            'itens' => [['produto_id' => $produto->getKey(), 'quantidade' => 1]],
        ]);
    }
}
