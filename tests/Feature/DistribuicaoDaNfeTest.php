<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Nfe\ManifestarNfe;
use App\Domain\Enums\DesfechoNaSefaz;
use App\Domain\Enums\TipoDeManifestacao;
use App\Filament\Pages\FilaDfeNfe;
use App\Fiscal\Contracts\GatewayFiscal;
use App\Fiscal\Excecoes\FalhaFiscal;
use App\Fiscal\Respostas\DocumentoDistribuido;
use App\Fiscal\Respostas\LoteDeDocumentos;
use App\Models\Empresa;
use App\Models\Manifestacao;
use App\Models\User;
use Database\Factories\NfeFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Livewire\Livewire;
use Tests\Apoio\GatewayFiscalFalso;
use Tests\TestCase;

/**
 * As NF-e de fornecedores contra o emitente: a fila da distribuição e a
 * manifestação sobre cada uma.
 */
class DistribuicaoDaNfeTest extends TestCase
{
    use RefreshDatabase;

    private GatewayFiscalFalso $gateway;

    private Empresa $empresa;

    protected function setUp(): void
    {
        parent::setUp();

        $this->gateway = new GatewayFiscalFalso;
        $this->app->instance(GatewayFiscal::class, $this->gateway);
        $this->actingAs(User::factory()->create());
        $this->empresa = Empresa::factory()->optanteDoSimples()->comCertificado()->create();
    }

    public function test_a_manifestacao_fica_registrada_pela_chave(): void
    {
        $manifestacao = app(ManifestarNfe::class)->executar($this->empresa, NfeFactory::CHAVE, TipoDeManifestacao::Ciencia);

        $this->assertSame([DesfechoNaSefaz::Registrado, NfeFactory::CHAVE], [$manifestacao->desfecho, $manifestacao->chave]);
        $this->assertNull($this->gateway->pedidosASefaz[0]['pedido']['justificativa']);
    }

    public function test_nao_realizada_exige_justificativa(): void
    {
        $this->expectException(InvalidArgumentException::class);

        app(ManifestarNfe::class)->executar($this->empresa, NfeFactory::CHAVE, TipoDeManifestacao::NaoRealizada);
    }

    public function test_sem_resposta_a_manifestacao_fica_em_duvida(): void
    {
        $this->gateway->falharNaSefazCom(FalhaFiscal::semRespostaDepoisDeEnviar('timeout'));

        $manifestacao = app(ManifestarNfe::class)->executar($this->empresa, NfeFactory::CHAVE, TipoDeManifestacao::Confirmacao);

        $this->assertSame(DesfechoNaSefaz::Indeterminado, $manifestacao->desfecho);
    }

    public function test_a_fila_mostra_as_notas_e_segue_pelo_cursor_da_sefaz(): void
    {
        $this->gateway->responderDistribuicaoDaNfeCom($this->lote(ultimo: 52, maior: 90));

        Livewire::test(FilaDfeNfe::class)
            ->fillForm(['empresa_id' => $this->empresa->getKey(), 'nsu' => 0])
            ->callAction('ler')
            ->assertSet('proximoNsu', 52)
            ->assertCanSeeTableRecords([52])
            ->assertActionVisible('proximaPagina');

        $this->assertSame([['ult_nsu' => '0']], $this->gateway->perguntasADistribuicaoDaNfe);
    }

    public function test_nada_novo_avisa_a_espera_e_encerra(): void
    {
        Livewire::test(FilaDfeNfe::class)
            ->fillForm(['empresa_id' => $this->empresa->getKey(), 'nsu' => 90])
            ->callAction('ler')
            ->assertSet('proximoNsu', null)
            ->assertNotified('A SEFAZ pede uma hora de espera');
    }

    public function test_a_recusa_da_sefaz_aparece_e_nao_vira_fila_vazia(): void
    {
        $this->gateway->responderDistribuicaoDaNfeCom(new LoteDeDocumentos([], null, null, 593, 'CNPJ do certificado difere do interessado'));

        Livewire::test(FilaDfeNfe::class)
            ->fillForm(['empresa_id' => $this->empresa->getKey(), 'nsu' => 0])
            ->callAction('ler')
            ->assertNotified('A SEFAZ recusou a leitura')
            ->assertSet('proximoNsu', null);
    }

    public function test_pela_chave_a_leitura_pergunta_a_nota(): void
    {
        Livewire::test(FilaDfeNfe::class)
            ->fillForm(['empresa_id' => $this->empresa->getKey(), 'nsu' => 0, 'chave' => NfeFactory::CHAVE])
            ->callAction('ler');

        $this->assertSame([['chave' => NfeFactory::CHAVE]], $this->gateway->perguntasADistribuicaoDaNfe);
    }

    public function test_manifestar_pela_fila_marca_a_linha(): void
    {
        $this->gateway->responderDistribuicaoDaNfeCom($this->lote(ultimo: 52, maior: 52));

        Livewire::test(FilaDfeNfe::class)
            ->fillForm(['empresa_id' => $this->empresa->getKey(), 'nsu' => 0])
            ->callAction('ler')
            ->callTableAction('manifestar', 52, ['tipo' => TipoDeManifestacao::Ciencia->value])
            ->assertNotified('Manifestação registrada')
            ->assertSet('documentos.52.manifestacao', 'ciencia');

        $this->assertSame(1, Manifestacao::query()->count());
    }

    public function test_o_xml_da_linha_vem_pelo_nsu(): void
    {
        $this->gateway->responderDistribuicaoDaNfeCom($this->lote(ultimo: 52, maior: 52));

        Livewire::test(FilaDfeNfe::class)
            ->fillForm(['empresa_id' => $this->empresa->getKey(), 'nsu' => 0])
            ->callAction('ler')
            ->callTableAction('baixarDocumento', 52)
            ->assertFileDownloaded('dfe-52.xml', '<resNFe/>');

        $this->assertSame(['nsu' => '52'], $this->gateway->perguntasADistribuicaoDaNfe[1]);
    }

    private function lote(int $ultimo, int $maior): LoteDeDocumentos
    {
        return new LoteDeDocumentos(
            [new DocumentoDistribuido(52, NfeFactory::CHAVE, 'resNFe', '<resNFe/>')],
            $ultimo,
            $maior,
            138,
            'Documento localizado',
        );
    }
}
