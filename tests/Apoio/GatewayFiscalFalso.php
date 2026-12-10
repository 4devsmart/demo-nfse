<?php

declare(strict_types=1);

namespace Tests\Apoio;

use App\Domain\Enums\DesfechoNaSefaz;
use App\Domain\Enums\TipoDeManifestacao;
use App\Domain\ValueObjects\CodigoIbge;
use App\Domain\ValueObjects\DocumentoFederal;
use App\Domain\ValueObjects\TextoDoEvento;
use App\Fiscal\Contracts\GatewayFiscal;
use App\Fiscal\Excecoes\FalhaFiscal;
use App\Fiscal\Pedidos\ConsultaDeNfse;
use App\Fiscal\Pedidos\ConsultaPorRps;
use App\Fiscal\Pedidos\ContextoDaSefaz;
use App\Fiscal\Pedidos\ContextoDoProvedor;
use App\Fiscal\Pedidos\FaixaDeNumeracao;
use App\Fiscal\Pedidos\MotivoDoCancelamento;
use App\Fiscal\Pedidos\NotaCancelada;
use App\Fiscal\Pedidos\NotaSubstituida;
use App\Fiscal\Pedidos\PayloadDps;
use App\Fiscal\Pedidos\PayloadNfe;
use App\Fiscal\Pedidos\PerguntaADistribuicao;
use App\Fiscal\Respostas\DesfechoDaNfe;
use App\Fiscal\Respostas\DocumentoDistribuido;
use App\Fiscal\Respostas\DpsGerada;
use App\Fiscal\Respostas\EventoRegistrado;
use App\Fiscal\Respostas\IdentificacaoDaApi;
use App\Fiscal\Respostas\Impresso;
use App\Fiscal\Respostas\LoteDeDocumentos;
use App\Fiscal\Respostas\Mensagens;
use App\Fiscal\Respostas\MunicipioAtendido;
use App\Fiscal\Respostas\NfeGerada;
use App\Fiscal\Respostas\NotaTransmitida;
use App\Fiscal\Respostas\RespostaCrua;
use App\Fiscal\Respostas\RespostaDaSefaz;
use App\Fiscal\Respostas\SituacaoNaSefaz;
use App\Fiscal\Respostas\StatusDoServico;
use Database\Factories\NfeFactory;
use Throwable;

/**
 * O dublê do gateway. Existe porque os casos de uso dependem da interface, e nao
 * do cliente HTTP: a emissao inteira e testavel sem rede.
 */
final class GatewayFiscalFalso implements GatewayFiscal
{
    private const DOCUMENTOS_POR_PAGINA = 2;

    public ?PayloadDps $ultimaDpsMontada = null;

    public ?string $ultimoXmlTransmitido = null;

    public ?FalhaFiscal $falhaNaTransmissao = null;

    public ?FalhaFiscal $falhaNaSubstituicao = null;

    public ?FalhaFiscal $falhaNoCancelamento = null;

    /** Como a nota foi identificada no ultimo cancelamento: chave ou numero. */
    public ?NotaCancelada $ultimaNotaCancelada = null;

    public ?FalhaFiscal $falhaNoDanfse = null;

    /** Quantas vezes a tabela de provedores foi perguntada, para cobrar o cache. */
    public int $municipiosConsultados = 0;

    /** O commit que o `/v1/ping` responde: trocar e o mesmo que subir outra imagem da API. */
    public string $commitDaApi = 'abc1234';

    /** Os NSU pedidos, na ordem: e por eles que se ve o cursor andar. */
    /** @var list<int> */
    public array $nsuPedidos = [];

    /** @var list<DocumentoDistribuido> */
    private array $filaDfe = [];

    /** @var list<string> */
    public array $protocolosConsultados = [];

    /** @var list<ConsultaDeNfse> */
    public array $consultasAvulsas = [];

    /** @var list<string> numero/serie, na ordem em que foram perguntados */
    public array $rpsConsultados = [];

    private ?string $retornoDoRps = null;

    private ?NotaTransmitida $respostaDaTransmissao = null;

    private ?EventoRegistrado $respostaDoCancelamento = null;

    private ?NotaTransmitida $respostaDoLote = null;

    private ?MunicipioAtendido $respostaDoMunicipio = null;

    private ?Throwable $falhaNoMunicipio = null;

    public function responderTransmissaoCom(NotaTransmitida $resposta): void
    {
        $this->respostaDaTransmissao = $resposta;
    }

    public function falharNaTransmissaoCom(FalhaFiscal $falha): void
    {
        $this->falhaNaTransmissao = $falha;
    }

    public function responderRpsCom(string $retornoDaBiblioteca): void
    {
        $this->retornoDoRps = $retornoDaBiblioteca;
    }

    public function responderLoteCom(NotaTransmitida $resposta): void
    {
        $this->respostaDoLote = $resposta;
    }

    public function responderCancelamentoCom(EventoRegistrado $evento): void
    {
        $this->respostaDoCancelamento = $evento;
    }

    /**
     * @param  list<DocumentoDistribuido>  $documentos
     */
    public function encherAFilaDfeCom(array $documentos): void
    {
        $this->filaDfe = $documentos;
    }

    public function falharNoDanfseCom(FalhaFiscal $falha): void
    {
        $this->falhaNoDanfse = $falha;
    }

    public function responderMunicipioCom(MunicipioAtendido $municipio): void
    {
        $this->respostaDoMunicipio = $municipio;
    }

    /**
     * `Throwable`, e nao `FalhaFiscal`: API fora do ar chega como
     * `ConnectionException`, e e justamente esse caso que a previsao do
     * provedor precisa aguentar sem virar informacao fiscal.
     */
    public function falharNoMunicipioCom(?Throwable $falha): void
    {
        $this->falhaNoMunicipio = $falha;
    }

    // --- NF-e --------------------------------------------------------------

    public ?PayloadNfe $ultimaNfeMontada = null;

    public ?string $ultimoXmlDeNfeTransmitido = null;

    /** @var list<array{chave: string, xml: string}> */
    public array $consultasDeNfe = [];

    /** @var list<string> */
    public array $ufsConsultadas = [];

    private ?NfeGerada $respostaDaGeracaoDeNfe = null;

    private ?DesfechoDaNfe $desfechoDaTransmissaoDeNfe = null;

    private ?DesfechoDaNfe $desfechoDaConsultaDeNfe = null;

    private ?FalhaFiscal $falhaNaTransmissaoDeNfe = null;

    public function responderGeracaoDeNfeCom(NfeGerada $gerada): void
    {
        $this->respostaDaGeracaoDeNfe = $gerada;
    }

    public function responderTransmissaoDeNfeCom(DesfechoDaNfe $desfecho): void
    {
        $this->desfechoDaTransmissaoDeNfe = $desfecho;
    }

    public function falharNaTransmissaoDeNfeCom(FalhaFiscal $falha): void
    {
        $this->falhaNaTransmissaoDeNfe = $falha;
    }

    public function responderConsultaDeNfeCom(DesfechoDaNfe $desfecho): void
    {
        $this->desfechoDaConsultaDeNfe = $desfecho;
    }

    public function gerarNfe(PayloadNfe $nfe): NfeGerada
    {
        $this->ultimaNfeMontada = $nfe;

        return $this->respostaDaGeracaoDeNfe
            ?? new NfeGerada(NfeFactory::CHAVE, base64_encode('<NFe numero="'.($nfe->paraApi()['infNFe']['ide']['nNF'] ?? '').'"/>'), true, []);
    }

    public function transmitirNfe(ContextoDaSefaz $contexto, string $xmlEmBase64): DesfechoDaNfe
    {
        $this->ultimoXmlDeNfeTransmitido = $xmlEmBase64;

        if ($this->falhaNaTransmissaoDeNfe instanceof FalhaFiscal) {
            throw $this->falhaNaTransmissaoDeNfe;
        }

        return $this->desfechoDaTransmissaoDeNfe ?? self::autorizada();
    }

    public function consultarNfe(ContextoDaSefaz $contexto, string $chave, string $xmlEmBase64 = ''): DesfechoDaNfe
    {
        $this->consultasDeNfe[] = ['chave' => $chave, 'xml' => $xmlEmBase64];

        return $this->desfechoDaConsultaDeNfe ?? self::autorizada();
    }

    public function statusDaSefaz(ContextoDaSefaz $contexto, string $uf): StatusDoServico
    {
        $this->ufsConsultadas[] = $uf;

        return new StatusDoServico($uf, true, 107, 'Servico em Operacao', 1, '', '');
    }

    public function gerarDanfe(string $xmlEmBase64): Impresso
    {
        return new Impresso(base64_encode('%PDF-DANFE'), protocolado: str_contains((string) base64_decode($xmlEmBase64, true), 'nfeProc'));
    }

    /** @var list<array{rota: string, pedido: array<string, mixed>}> */
    public array $pedidosASefaz = [];

    private ?RespostaDaSefaz $respostaDaSefaz = null;

    private ?FalhaFiscal $falhaNaSefaz = null;

    /** Vale para cancelamento, carta de correção e inutilização. */
    public function responderSefazCom(RespostaDaSefaz $resposta): void
    {
        $this->respostaDaSefaz = $resposta;
    }

    public function falharNaSefazCom(FalhaFiscal $falha): void
    {
        $this->falhaNaSefaz = $falha;
    }

    public function cancelarNfe(ContextoDaSefaz $contexto, string $chave, string $protocolo, TextoDoEvento $justificativa): RespostaDaSefaz
    {
        return $this->responderASefaz('cancelamento', ['chave' => $chave, 'protocolo' => $protocolo, 'justificativa' => $justificativa->texto]);
    }

    public function corrigirNfe(ContextoDaSefaz $contexto, string $chave, TextoDoEvento $correcao, int $sequencia): RespostaDaSefaz
    {
        return $this->responderASefaz('carta-correcao', ['chave' => $chave, 'correcao' => $correcao->texto, 'sequencia' => $sequencia]);
    }

    public function inutilizarNumeracao(ContextoDaSefaz $contexto, FaixaDeNumeracao $faixa): RespostaDaSefaz
    {
        return $this->responderASefaz('inutilizacao', $faixa->paraApi());
    }

    /**
     * @param  array<string, mixed>  $pedido
     */
    private function responderASefaz(string $rota, array $pedido): RespostaDaSefaz
    {
        $this->pedidosASefaz[] = ['rota' => $rota, 'pedido' => $pedido];

        if ($this->falhaNaSefaz instanceof FalhaFiscal) {
            throw $this->falhaNaSefaz;
        }

        return $this->respostaDaSefaz
            ?? new RespostaDaSefaz(DesfechoNaSefaz::Registrado, 135, 'Evento registrado e vinculado a NF-e', '133260000000099', '2026-12-10T10:00:00-03:00', base64_encode('<procEventoNFe/>'));
    }

    /** @var list<array<string, string>> */
    public array $perguntasADistribuicaoDaNfe = [];

    private ?LoteDeDocumentos $loteDaNfe = null;

    public function responderDistribuicaoDaNfeCom(LoteDeDocumentos $lote): void
    {
        $this->loteDaNfe = $lote;
    }

    public function distribuirNfe(ContextoDaSefaz $contexto, string $uf, DocumentoFederal $interessado, PerguntaADistribuicao $pergunta): LoteDeDocumentos
    {
        $this->perguntasADistribuicaoDaNfe[] = $pergunta->paraApi();

        return $this->loteDaNfe ?? new LoteDeDocumentos([], 0, 0, 137, 'Nenhum documento localizado');
    }

    public function manifestarNfe(ContextoDaSefaz $contexto, string $chave, DocumentoFederal $destinatario, TipoDeManifestacao $tipo, ?TextoDoEvento $justificativa = null): RespostaDaSefaz
    {
        return $this->responderASefaz('manifestacao', ['chave' => $chave, 'tipo' => $tipo->value, 'justificativa' => $justificativa?->texto]);
    }

    public static function autorizada(): DesfechoDaNfe
    {
        return new DesfechoDaNfe(SituacaoNaSefaz::Autorizado, 100, 'Autorizado o uso da NF-e', NfeFactory::CHAVE, '133260000000001', base64_encode('<nfeProc/>'));
    }

    // --- NFS-e -------------------------------------------------------------

    public function gerarDps(PayloadDps $dps): DpsGerada
    {
        $this->ultimaDpsMontada = $dps;

        return new DpsGerada(
            idDps: 'DPS330455721913124300019700001000000000000001',
            xmlEmBase64: base64_encode('<DPS/>'),
            layout: 'padrao_nacional',
            provedor: 'PadraoNacional',
        );
    }

    public function transmitirDps(ContextoDoProvedor $contexto, string $xmlEmBase64): NotaTransmitida
    {
        $this->ultimoXmlTransmitido = $xmlEmBase64;

        if ($this->falhaNaTransmissao instanceof FalhaFiscal) {
            throw $this->falhaNaTransmissao;
        }

        return $this->respostaDaTransmissao ?? new NotaTransmitida(
            status: 'autorizado',
            numero: '202600000001',
            chave: str_repeat('3', 50),
            codigoDeVerificacao: 'ABC123',
            protocolo: 'PROTO-1',
            situacao: 'autorizada',
            xmlEmBase64: base64_encode('<NFSe/>'),
            erros: Mensagens::vazia(),
            alertas: Mensagens::vazia(),
        );
    }

    public function consultarLote(ContextoDoProvedor $contexto, string $protocolo): NotaTransmitida
    {
        $this->protocolosConsultados[] = $protocolo;

        return $this->respostaDoLote ?? new NotaTransmitida(
            status: 'processando',
            numero: '',
            chave: '',
            codigoDeVerificacao: '',
            protocolo: $protocolo,
            situacao: '',
            xmlEmBase64: '',
            erros: Mensagens::vazia(),
            alertas: Mensagens::vazia(),
        );
    }

    public function consultarDps(ContextoDoProvedor $contexto, string $idDps): RespostaCrua
    {
        return new RespostaCrua(0, "nota encontrada para {$idDps}", base64_encode('<NFSe/>'));
    }

    /**
     * O retorno vem no formato da biblioteca fiscal: linhas de cabecalho e, no
     * Padrao Nacional, a NFS-e inteira depois de `XmlRetorno=`. E XML dentro de
     * texto, e e por isso que a tela precisa escapa-lo.
     */
    public function consultarNota(ContextoDoProvedor $contexto, string $chave): RespostaCrua
    {
        $resposta = "[ConsultaNFSe]\nMetodo=24\nSituacao=\nXmlEnvio=/nfse/{$chave}\n"
            .'XmlRetorno=<?xml version="1.0" encoding="utf-8"?><NFSe><infNFSe><nNFSe>18</nNFSe></infNFSe></NFSe>';

        return new RespostaCrua(0, $resposta, base64_encode('<NFSe/>'));
    }

    public function cancelarNota(ContextoDoProvedor $contexto, NotaCancelada $nota, MotivoDoCancelamento $motivo): EventoRegistrado
    {
        $this->ultimaNotaCancelada = $nota;

        if ($this->falhaNoCancelamento instanceof FalhaFiscal) {
            throw $this->falhaNoCancelamento;
        }

        return $this->respostaDoCancelamento ?? new EventoRegistrado(
            tipo: 'cancelamento',
            status: 'concluido',
            chave: $nota->chave,
            protocolo: 'PROTO-CANC',
            dataHora: now()->toIso8601String(),
            xmlEmBase64: base64_encode('<evento/>'),
            mensagens: Mensagens::vazia(),
        );
    }

    /**
     * Pagina como o ADN: devolve o que esta acima do NSU pedido, ate o tamanho
     * da pagina, e fila vazia quando nao ha mais nada.
     */
    public function distribuirDocumentos(ContextoDoProvedor $contexto, int $nsu): LoteDeDocumentos
    {
        $this->nsuPedidos[] = $nsu;

        $acima = array_values(array_filter(
            $this->filaDfe,
            fn (DocumentoDistribuido $documento): bool => $documento->nsu > $nsu,
        ));

        return new LoteDeDocumentos(array_slice($acima, 0, self::DOCUMENTOS_POR_PAGINA));
    }

    public function consultarNfses(ContextoDoProvedor $contexto, ConsultaDeNfse $consulta): RespostaCrua
    {
        $this->consultasAvulsas[] = $consulta;

        return new RespostaCrua(0, "[Consulta]\nTipo={$consulta->tipo->value}", '');
    }

    public function consultarPorRps(ContextoDoProvedor $contexto, ConsultaPorRps $consulta): RespostaCrua
    {
        $this->rpsConsultados[] = "{$consulta->numero}/{$consulta->serie}";

        return new RespostaCrua(0, $this->retornoDoRps ?? "RPS {$consulta->serie}/{$consulta->numero} encontrado", base64_encode('<NFSe/>'));
    }

    public function substituirNota(
        ContextoDoProvedor $contexto,
        PayloadDps $substituta,
        NotaSubstituida $substituida,
        MotivoDoCancelamento $motivo,
    ): EventoRegistrado {
        if ($this->falhaNaSubstituicao instanceof FalhaFiscal) {
            throw $this->falhaNaSubstituicao;
        }

        // O corpo como a API responde desde a v1.4.0: a nota nova vem no grupo
        // `substituta`, e o primeiro nivel nunca trouxe numero nem codigo de
        // verificacao. Passar pela leitura real e o que cobra isso.
        return EventoRegistrado::doCorpoDaResposta([
            'tipo' => 'substituicao',
            'status' => 'concluido',
            'chave' => str_repeat('9', 50),
            'protocolo' => 'PROTO-SUBST',
            'data_hora' => now()->toIso8601String(),
            'xml_b64' => base64_encode('<NFSe substituta/>'),
            'nfse' => ['numero' => $substituida->numero, 'codigo_verificacao' => $substituida->codigoDeVerificacao],
            'substituta' => [
                'chave' => str_repeat('9', 50),
                'numero' => '202600000002',
                'codigo_verificacao' => 'SUBST01',
            ],
        ]);
    }

    public function gerarDanfse(string $xmlEmBase64, CodigoIbge $municipio): Impresso
    {
        if ($this->falhaNoDanfse instanceof FalhaFiscal) {
            throw $this->falhaNoDanfse;
        }

        return new Impresso(base64_encode('%PDF-1.4 fake'));
    }

    public function municipio(CodigoIbge $codigo): MunicipioAtendido
    {
        $this->municipiosConsultados++;

        if ($this->falhaNoMunicipio instanceof Throwable) {
            throw $this->falhaNoMunicipio;
        }

        return $this->respostaDoMunicipio ?? new MunicipioAtendido($codigo, 'PadraoNacional', 'padrao_nacional', true);
    }

    public function identificacao(): IdentificacaoDaApi
    {
        return new IdentificacaoDaApi($this->commitDaApi, '', '/v1', []);
    }
}
