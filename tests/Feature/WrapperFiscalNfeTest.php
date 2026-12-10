<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Enums\Ambiente;
use App\Domain\Enums\DesfechoNaSefaz;
use App\Domain\Enums\TipoDeManifestacao;
use App\Domain\ValueObjects\DocumentoFederal;
use App\Domain\ValueObjects\TextoDoEvento;
use App\Fiscal\Certificado\CertificadoDigital;
use App\Fiscal\Excecoes\DesfechoIndeterminado;
use App\Fiscal\Excecoes\FalhaFiscal;
use App\Fiscal\Http\WrapperFiscal;
use App\Fiscal\Pedidos\ContextoDaSefaz;
use App\Fiscal\Pedidos\FaixaDeNumeracao;
use App\Fiscal\Pedidos\PayloadNfe;
use App\Fiscal\Pedidos\PerguntaADistribuicao;
use App\Fiscal\Respostas\SituacaoNaSefaz;
use Illuminate\Http\Client\Factory as ClienteHttp;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * As rotas `/v1/nfe/*` como o cliente HTTP as fala: o que vai no corpo e como
 * cada status volta.
 */
class WrapperFiscalNfeTest extends TestCase
{
    private const URL = 'http://fiscal.teste';

    private const CHAVE = '33261211222333000181550010000000011816879294';

    public function test_a_geracao_devolve_a_chave_e_o_que_as_regras_acharam(): void
    {
        Http::fake([self::URL.'/v1/nfe/xml' => Http::response([
            'chave' => self::CHAVE,
            'xml_b64' => base64_encode('<NFe/>'),
            'validacao' => ['ok' => false, 'mensagens' => ['209-Rejeição: IE do emitente inválida']],
        ])]);

        $gerada = $this->wrapper()->gerarNfe(new PayloadNfe(['infNFe' => []]));

        $this->assertSame(self::CHAVE, $gerada->chave);
        $this->assertFalse($gerada->passouNasRegras);
        $this->assertSame(['209-Rejeição: IE do emitente inválida'], $gerada->rejeicoes);
    }

    public function test_a_rejeicao_na_transmissao_e_desfecho_e_nao_falha(): void
    {
        Http::fake([self::URL.'/v1/nfe/transmissao' => Http::response(['chave' => self::CHAVE, 'status' => 'rejeitado', 'cstat' => 539, 'motivo' => 'Duplicidade'], 422)]);

        $desfecho = $this->wrapper()->transmitirNfe($this->contexto(), base64_encode('<NFe/>'));

        $this->assertSame([SituacaoNaSefaz::Rejeitado, 539], [$desfecho->situacao, $desfecho->cstat]);
        Http::assertSent(fn (Request $pedido): bool => $pedido['ambiente'] === 'homologacao' && isset($pedido['certificado']['pfx_b64']));
    }

    public function test_xml_fora_do_schema_e_falha_antes_de_sair(): void
    {
        Http::fake([self::URL.'/v1/nfe/transmissao' => Http::response(['erro' => ['codigo' => 'schema_invalido', 'mensagem' => 'cProd vazio']], 422)]);

        $this->expectException(FalhaFiscal::class);

        $this->wrapper()->transmitirNfe($this->contexto(), base64_encode('<NFe/>'));
    }

    public function test_transmissao_sem_resposta_e_duvida(): void
    {
        Http::fake([self::URL.'/v1/nfe/transmissao' => Http::response(['erro' => ['codigo' => 'desfecho_indeterminado', 'mensagem' => 'timeout']], 502)]);

        $this->expectException(DesfechoIndeterminado::class);

        $this->wrapper()->transmitirNfe($this->contexto(), base64_encode('<NFe/>'));
    }

    /** Com o XML, a consulta recupera o nfeProc; a chave só vai sem ele. */
    public function test_a_consulta_pergunta_pelo_xml_quando_ha(): void
    {
        Http::fake([self::URL.'/v1/nfe/consulta' => Http::response(['status' => 'autorizado', 'cstat' => 100, 'protocolo' => '1', 'xml_b64' => 'eA=='])]);

        $this->wrapper()->consultarNfe($this->contexto(), self::CHAVE, 'PE5GZS8+');
        $this->wrapper()->consultarNfe($this->contexto(), self::CHAVE);

        Http::assertSent(fn (Request $pedido): bool => ($pedido->data()['xml_b64'] ?? null) === 'PE5GZS8+' && ! isset($pedido['chave']));
        Http::assertSent(fn (Request $pedido): bool => ($pedido->data()['chave'] ?? null) === self::CHAVE && ! isset($pedido['xml_b64']));
    }

    public function test_o_cancelamento_leva_o_protocolo_da_autorizacao(): void
    {
        Http::fake([self::URL.'/v1/nfe/eventos/cancelamento' => Http::response(['status' => 'registrado', 'cstat' => 135, 'protocolo' => '9', 'xml_b64' => 'eA=='])]);

        $resposta = $this->wrapper()->cancelarNfe($this->contexto(), self::CHAVE, '133260000000001', TextoDoEvento::de('Venda desfeita a pedido do cliente'));

        $this->assertSame(DesfechoNaSefaz::Registrado, $resposta->desfecho);
        Http::assertSent(fn (Request $pedido): bool => $pedido['protocolo'] === '133260000000001' && $pedido['justificativa'] === 'Venda desfeita a pedido do cliente');
    }

    /** 573 é "já existe": o pedido repetido não registra de novo, mas o evento está lá. */
    public function test_duplicidade_do_evento_conta_como_registrado(): void
    {
        Http::fake([self::URL.'/v1/nfe/eventos/carta-correcao' => Http::response(['status' => 'rejeitado', 'cstat' => 573, 'motivo' => 'Duplicidade de evento'], 422)]);

        $resposta = $this->wrapper()->corrigirNfe($this->contexto(), self::CHAVE, TextoDoEvento::de('Corrige o endereço de entrega', 1000), 2);

        $this->assertSame(DesfechoNaSefaz::Registrado, $resposta->desfecho);
        Http::assertSent(fn (Request $pedido): bool => $pedido['sequencia'] === 2);
    }

    public function test_evento_recusado_volta_com_o_motivo(): void
    {
        Http::fake([self::URL.'/v1/nfe/eventos/cancelamento' => Http::response(['status' => 'rejeitado', 'cstat' => 501, 'motivo' => 'Prazo de cancelamento superior ao previsto'], 422)]);

        $resposta = $this->wrapper()->cancelarNfe($this->contexto(), self::CHAVE, '1', TextoDoEvento::de('Venda desfeita a pedido do cliente'));

        $this->assertSame([DesfechoNaSefaz::Rejeitado, 501], [$resposta->desfecho, $resposta->cstat]);
    }

    public function test_a_inutilizacao_manda_a_faixa(): void
    {
        Http::fake([self::URL.'/v1/nfe/inutilizacao' => Http::response(['status' => 'inutilizado', 'cstat' => 102, 'protocolo' => '7'])]);

        $resposta = $this->wrapper()->inutilizarNumeracao($this->contexto(), new FaixaDeNumeracao(
            'RJ', DocumentoFederal::deCpfOuCnpj('11222333000181'), '1', 10, 12, TextoDoEvento::de('Numeração pulada por falha'),
        ));

        $this->assertSame(DesfechoNaSefaz::Registrado, $resposta->desfecho);
        Http::assertSent(fn (Request $pedido): bool => $pedido['uf'] === 'RJ' && $pedido['serie'] === 1
            && $pedido['numero_inicial'] === 10 && $pedido['numero_final'] === 12 && ! isset($pedido['ano']));
    }

    public function test_status_e_danfe(): void
    {
        Http::fake([
            self::URL.'/v1/nfe/status' => Http::response(['uf' => 'RJ', 'em_operacao' => true, 'cstat' => 107, 'motivo' => 'Servico em Operacao']),
            self::URL.'/v1/nfe/pdf' => Http::response(['pdf_b64' => base64_encode('%PDF'), 'protocolado' => false]),
        ]);

        $this->assertTrue($this->wrapper()->statusDaSefaz($this->contexto(), 'RJ')->emOperacao);
        $this->assertFalse($this->wrapper()->gerarDanfe('eA==')->protocolado);
    }

    public function test_a_distribuicao_traz_o_cursor_e_o_xml_descompactado(): void
    {
        Http::fake([self::URL.'/v1/nfe/distribuicao' => Http::response([
            'status' => 'localizado', 'cstat' => 138, 'motivo' => 'Documento localizado', 'ult_nsu' => '000000000000052', 'max_nsu' => '000000000000090',
            'documentos' => [['nsu' => '000000000000052', 'tipo' => 'resNFe', 'chave' => self::CHAVE, 'xml_b64' => base64_encode('<resNFe/>')]],
        ])]);

        $lote = $this->wrapper()->distribuirNfe($this->contexto(), 'RJ', DocumentoFederal::deCpfOuCnpj('11222333000181'), PerguntaADistribuicao::depoisDoNsu(51));

        $this->assertSame([52, '<resNFe/>'], [$lote->documentos[0]->nsu, $lote->documentos[0]->xml]);
        $this->assertTrue($lote->temMais());
        $this->assertSame(52, $lote->ultimoNsu(51));
        Http::assertSent(fn (Request $pedido): bool => $pedido['ult_nsu'] === '51' && $pedido['interessado'] === '11222333000181' && ! isset($pedido['chave']));
    }

    /** Com o último NSU igual ao maior, acabou, mesmo com documentos na página. */
    public function test_a_distribuicao_acaba_no_maior_nsu_e_pede_espera_sem_nada_novo(): void
    {
        Http::fake([self::URL.'/v1/nfe/distribuicao' => Http::response(['status' => 'nenhum', 'cstat' => 137, 'motivo' => 'Nenhum documento localizado', 'ult_nsu' => '90', 'max_nsu' => '90'])]);

        $lote = $this->wrapper()->distribuirNfe($this->contexto(), 'RJ', DocumentoFederal::deCpfOuCnpj('11222333000181'), PerguntaADistribuicao::daChave(self::CHAVE));

        $this->assertFalse($lote->temMais());
        $this->assertTrue($lote->pedeEspera());
        Http::assertSent(fn (Request $pedido): bool => $pedido['chave'] === self::CHAVE);
    }

    public function test_a_manifestacao_leva_a_justificativa_so_quando_ha(): void
    {
        Http::fake([self::URL.'/v1/nfe/eventos/manifestacao' => Http::response(['status' => 'registrado', 'cstat' => 135])]);
        $destinatario = DocumentoFederal::deCpfOuCnpj('11222333000181');

        $this->wrapper()->manifestarNfe($this->contexto(), self::CHAVE, $destinatario, TipoDeManifestacao::Ciencia);
        $this->wrapper()->manifestarNfe($this->contexto(), self::CHAVE, $destinatario, TipoDeManifestacao::NaoRealizada, TextoDoEvento::de('Mercadoria nunca foi pedida'));

        Http::assertSent(fn (Request $pedido): bool => $pedido['tipo'] === 'ciencia' && ! isset($pedido['justificativa']));
        Http::assertSent(fn (Request $pedido): bool => $pedido['tipo'] === 'nao_realizada' && $pedido['justificativa'] === 'Mercadoria nunca foi pedida');
    }

    private function wrapper(): WrapperFiscal
    {
        return new WrapperFiscal(app(ClienteHttp::class), self::URL, 'token-de-teste', 5);
    }

    private function contexto(): ContextoDaSefaz
    {
        return new ContextoDaSefaz(Ambiente::Homologacao, CertificadoDigital::deConteudoBinario('pfx', 'senha'));
    }
}
