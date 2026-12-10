<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Enums\DesfechoNaSefaz;
use App\Domain\Enums\StatusNfe;
use App\Filament\Resources\Inutilizacoes\Pages\ListInutilizacoes;
use App\Filament\Resources\Nfes\Pages\ViewNfe;
use App\Fiscal\Contracts\GatewayFiscal;
use App\Fiscal\Excecoes\FalhaFiscal;
use App\Fiscal\Respostas\RespostaDaSefaz;
use App\Models\Empresa;
use App\Models\EventoDaNfe;
use App\Models\Inutilizacao;
use App\Models\Nfe;
use App\Models\User;
use Database\Factories\NfeFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Apoio\GatewayFiscalFalso;
use Tests\TestCase;

class EventosDaNfeNaTelaTest extends TestCase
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

    public function test_cancelar_pela_tela(): void
    {
        $nfe = $this->autorizada();

        Livewire::test(ViewNfe::class, ['record' => $nfe->getKey()])
            ->callAction('cancelar', ['texto' => 'Venda desfeita a pedido do cliente'])
            ->assertHasNoFormErrors()
            ->assertNotified('NF-e cancelada');

        $this->assertSame(StatusNfe::Cancelada, $nfe->refresh()->status);
    }

    public function test_justificativa_curta_para_no_formulario(): void
    {
        Livewire::test(ViewNfe::class, ['record' => $this->autorizada()->getKey()])
            ->callAction('cancelar', ['texto' => 'curta'])
            ->assertHasFormErrors(['texto' => 'min']);

        $this->assertSame([], $this->gateway->pedidosASefaz);
    }

    /** A carta nova parte do texto da que vale: cada uma substitui a anterior. */
    public function test_a_carta_vem_preenchida_com_a_vigente(): void
    {
        $nfe = $this->autorizada();
        EventoDaNfe::factory()->create(['nfe_id' => $nfe->getKey(), 'texto' => 'Onde se lê caneta azul, leia-se preta.']);

        Livewire::test(ViewNfe::class, ['record' => $nfe->getKey()])
            ->mountAction('cartaDeCorrecao')
            ->assertSchemaStateSet(['texto' => 'Onde se lê caneta azul, leia-se preta.'], 'mountedActionSchema0')
            ->assertMountedActionModalSee('Carta de correção nº 2');
    }

    public function test_sem_resposta_o_aviso_diz_que_repetir_e_seguro(): void
    {
        $this->gateway->falharNaSefazCom(FalhaFiscal::semRespostaDepoisDeEnviar('timeout'));

        Livewire::test(ViewNfe::class, ['record' => $this->autorizada()->getKey()])
            ->callAction('cartaDeCorrecao', ['texto' => 'Corrige o endereço de entrega'])
            ->assertNotified('A SEFAZ não respondeu');
    }

    public function test_rascunho_nao_oferece_eventos(): void
    {
        $nfe = Nfe::factory()->comItem()->create();

        Livewire::test(ViewNfe::class, ['record' => $nfe->getKey()])
            ->assertActionHidden('cancelar')
            ->assertActionHidden('cartaDeCorrecao');
    }

    public function test_o_xml_do_cancelamento_se_baixa(): void
    {
        $nfe = $this->autorizada();
        EventoDaNfe::factory()->create(['nfe_id' => $nfe->getKey(), 'tipo' => '110111']);

        Livewire::test(ViewNfe::class, ['record' => $nfe->getKey()])
            ->callAction('xmlDoEvento110111')
            ->assertFileDownloaded(NfeFactory::CHAVE.'-110111-1-procEventoNFe.xml', '<procEventoNFe/>');
    }

    public function test_inutilizar_pela_tela(): void
    {
        $this->gateway->responderSefazCom(new RespostaDaSefaz(DesfechoNaSefaz::Registrado, 102, 'Inutilizacao de numero homologado', '7', '', base64_encode('<procInutNFe/>')));
        $empresa = Empresa::factory()->optanteDoSimples()->comCertificado()->create(['proximo_numero_nfe' => 3]);

        Livewire::test(ListInutilizacoes::class)
            ->callAction('inutilizar', [
                'empresa_id' => $empresa->getKey(),
                'serie' => '1',
                'numero_inicial' => 3,
                'numero_final' => 4,
                'justificativa' => 'Numeração pulada por falha no sistema',
            ])
            ->assertHasNoFormErrors()
            ->assertNotified('Faixa inutilizada');

        $this->assertSame(5, $empresa->refresh()->proximo_numero_nfe);
        $this->assertSame('1/3–4', Inutilizacao::query()->sole()->faixa());
    }

    public function test_faixa_invertida_para_no_formulario(): void
    {
        $empresa = Empresa::factory()->optanteDoSimples()->comCertificado()->create();

        Livewire::test(ListInutilizacoes::class)
            ->callAction('inutilizar', [
                'empresa_id' => $empresa->getKey(), 'serie' => '1', 'numero_inicial' => 9, 'numero_final' => 4,
                'justificativa' => 'Numeração pulada por falha no sistema',
            ])
            ->assertHasFormErrors(['numero_final']);
    }

    public function test_a_lista_mostra_a_prova_para_baixar(): void
    {
        $inutilizacao = Inutilizacao::factory()->create();

        Livewire::test(ListInutilizacoes::class)
            ->loadTable()
            ->assertCanSeeTableRecords([$inutilizacao])
            ->callTableAction('xml', $inutilizacao)
            ->assertFileDownloaded('inutilizacao-1-10-12.xml');
    }

    private function autorizada(): Nfe
    {
        $nfe = Nfe::factory()->autorizada()->create(['empresa_id' => Empresa::factory()->optanteDoSimples()->comCertificado()]);
        assert($nfe instanceof Nfe);

        return $nfe;
    }
}
