<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Nfe\AbrirNfe;
use App\Actions\Nfe\AlterarNfe;
use App\Actions\Nfe\BaixarDanfe;
use App\Actions\Nfe\ConsultarNfeNaSefaz;
use App\Actions\Nfe\EmitirNfe;
use App\Actions\Nfe\GerarXmlDaNfe;
use App\Actions\Nfe\TransmitirNfe;
use App\Domain\Enums\StatusNfe;
use App\Fiscal\Contracts\GatewayFiscal;
use App\Fiscal\Excecoes\DesfechoIndeterminado;
use App\Fiscal\Excecoes\FalhaFiscal;
use App\Fiscal\Respostas\DesfechoDaNfe;
use App\Fiscal\Respostas\NfeGerada;
use App\Fiscal\Respostas\SituacaoNaSefaz;
use App\Models\Cliente;
use App\Models\Empresa;
use App\Models\Nfe;
use App\Models\Produto;
use Database\Factories\NfeFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\Apoio\GatewayFiscalFalso;
use Tests\TestCase;

/**
 * O ciclo da NF-e: abrir com número próprio, gerar, transmitir, e o que fazer
 * com cada desfecho. Rejeitada se corrige com o mesmo número; sem resposta,
 * consulta-se pelo XML da geração, nunca se reenvia às cegas.
 */
class EmissaoDaNfeTest extends TestCase
{
    use RefreshDatabase;

    private GatewayFiscalFalso $gateway;

    protected function setUp(): void
    {
        parent::setUp();

        $this->gateway = new GatewayFiscalFalso;
        $this->app->instance(GatewayFiscal::class, $this->gateway);
    }

    public function test_abrir_reserva_o_numero_da_nfe_e_copia_os_produtos(): void
    {
        $empresa = Empresa::factory()->optanteDoSimples()->create(['proximo_numero_nfe' => 42, 'serie_nfe' => '2']);
        $produto = Produto::factory()->create(['preco' => 9.9]);

        $nfe = app(AbrirNfe::class)->executar([
            ...Nfe::factory()->make(['empresa_id' => $empresa->getKey(), 'cliente_id' => Cliente::factory()])->only(['empresa_id', 'cliente_id', 'natureza_operacao', 'presenca', 'modalidade_frete', 'meio_pagamento']),
            'itens' => [['produto_id' => $produto->getKey(), 'quantidade' => 2, 'valor_unitario' => null]],
        ]);

        $this->assertSame(['2', 42, StatusNfe::Rascunho], [$nfe->serie, $nfe->numero, $nfe->status]);
        $this->assertSame(43, $empresa->refresh()->proximo_numero_nfe);
        $this->assertSame(19.8, $nfe->valorDosProdutos()->emReais());
        $this->assertSame($produto->ncm, $nfe->itens->sole()->ncm);
    }

    public function test_gerar_guarda_a_chave_e_o_xml_antes_de_transmitir(): void
    {
        $nfe = $this->nfe(Nfe::factory()->comItem());

        app(GerarXmlDaNfe::class)->executar($nfe);

        $this->assertSame(StatusNfe::XmlGerado, $nfe->status);
        $this->assertSame(NfeFactory::CHAVE, $nfe->chave);
        $this->assertNotNull($nfe->xml_gerado);
        $this->assertSame($nfe->numero, $this->gateway->ultimaNfeMontada?->paraApi()['infNFe']['ide']['nNF']);
    }

    public function test_o_que_as_regras_reprovam_fica_na_nota_sem_impedir_a_geracao(): void
    {
        $this->gateway->responderGeracaoDeNfeCom(new NfeGerada(NfeFactory::CHAVE, base64_encode('<NFe/>'), false, ['cProd vazio']));
        $nfe = $this->nfe(Nfe::factory()->comItem());

        app(GerarXmlDaNfe::class)->executar($nfe);

        $this->assertSame(StatusNfe::XmlGerado, $nfe->status);
        $this->assertSame([['codigo' => 'validacao', 'descricao' => 'cProd vazio']], $nfe->mensagens);
    }

    public function test_emitir_autorizada_guarda_protocolo_e_nfeproc(): void
    {
        $nfe = $this->nfe(Nfe::factory()->comItem());

        app(EmitirNfe::class)->executar($nfe);

        $this->assertSame(StatusNfe::Autorizada, $nfe->status);
        $this->assertSame('133260000000001', $nfe->protocolo);
        $this->assertSame(base64_encode('<nfeProc/>'), $nfe->xml_autorizado);
        $this->assertNotNull($nfe->transmitida_em);
    }

    public function test_emitir_sem_certificado_nao_chega_a_gerar(): void
    {
        $nfe = Nfe::factory()->comItem()->create();

        try {
            app(EmitirNfe::class)->executar($nfe);
            $this->fail('Emitiu sem certificado.');
        } catch (LogicException) {
            $this->assertNull($this->gateway->ultimaNfeMontada);
            $this->assertSame(StatusNfe::Rascunho, $nfe->refresh()->status);
        }
    }

    public function test_a_rejeitada_se_corrige_com_o_mesmo_numero(): void
    {
        $this->gateway->responderTransmissaoDeNfeCom(new DesfechoDaNfe(SituacaoNaSefaz::Rejeitado, 539, 'Duplicidade de NF-e'));
        $nfe = $this->nfe(Nfe::factory()->comXmlGerado());

        app(TransmitirNfe::class)->executar($nfe);

        $this->assertSame(StatusNfe::Rejeitada, $nfe->status);
        $this->assertSame([['codigo' => '539', 'descricao' => 'Duplicidade de NF-e']], $nfe->mensagens);

        $numero = $nfe->numero;
        app(AlterarNfe::class)->executar($nfe, ['natureza_operacao' => 'VENDA CORRIGIDA']);

        $this->assertSame([StatusNfe::Rascunho, $numero, null, null], [$nfe->status, $nfe->numero, $nfe->chave, $nfe->xml_gerado]);
    }

    public function test_a_autorizada_nao_se_altera(): void
    {
        $this->expectException(LogicException::class);

        app(AlterarNfe::class)->executar($this->nfe(Nfe::factory()->autorizada()), ['natureza_operacao' => 'OUTRA']);
    }

    public function test_sem_resposta_a_nota_fica_indeterminada_e_a_consulta_vai_pelo_xml(): void
    {
        $this->gateway->falharNaTransmissaoDeNfeCom(FalhaFiscal::semRespostaDepoisDeEnviar('timeout'));
        $nfe = $this->nfe(Nfe::factory()->comXmlGerado());

        try {
            app(TransmitirNfe::class)->executar($nfe);
            $this->fail('A falha sumiu.');
        } catch (DesfechoIndeterminado) {
            $this->assertSame(StatusNfe::Indeterminada, $nfe->refresh()->status);
        }

        app(ConsultarNfeNaSefaz::class)->executar($nfe);

        $this->assertSame([['chave' => NfeFactory::CHAVE, 'xml' => base64_encode('<NFe/>')]], $this->gateway->consultasDeNfe);
        $this->assertSame(StatusNfe::Autorizada, $nfe->status);
    }

    public function test_inexistente_depois_da_duvida_libera_o_reenvio(): void
    {
        $this->gateway->responderConsultaDeNfeCom(new DesfechoDaNfe(SituacaoNaSefaz::Inexistente, 217, 'NF-e não consta na base'));
        $nfe = $this->nfe(Nfe::factory()->comXmlGerado()->state(['status' => StatusNfe::Indeterminada]));

        app(ConsultarNfeNaSefaz::class)->executar($nfe);

        $this->assertSame(StatusNfe::XmlGerado, $nfe->status);
        $this->assertNull($nfe->impedimentos()->paraTransmitir());
    }

    public function test_danfe_sai_do_nfeproc_quando_ha(): void
    {
        $this->assertTrue(app(BaixarDanfe::class)->executar($this->nfe(Nfe::factory()->autorizada()))->protocolado);
        $this->assertFalse(app(BaixarDanfe::class)->executar($this->nfe(Nfe::factory()->comXmlGerado()))->protocolado);
    }

    public function test_responsavel_tecnico_sem_cnpj_nao_vai_ao_xml(): void
    {
        config(['fiscal.responsavel_tecnico' => ['CNPJ' => '', 'xContato' => '', 'email' => 'dev@demo.test', 'fone' => '']]);
        $nfe = Nfe::factory()->comItem()->create(['empresa_id' => Empresa::factory()->optanteDoSimples()]);

        app(GerarXmlDaNfe::class)->executar($nfe);

        $this->assertArrayNotHasKey('infRespTec', $this->gateway->ultimaNfeMontada?->paraApi()['infNFe'] ?? []);
    }

    private function nfe(NfeFactory $fabrica): Nfe
    {
        $nfe = $fabrica->create(['empresa_id' => Empresa::factory()->optanteDoSimples()->comCertificado()]);
        assert($nfe instanceof Nfe);

        return $nfe;
    }
}
