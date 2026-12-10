<?php

declare(strict_types=1);

namespace App\Fiscal\Contracts;

use App\Domain\Enums\TipoDeManifestacao;
use App\Domain\ValueObjects\CodigoIbge;
use App\Domain\ValueObjects\DocumentoFederal;
use App\Domain\ValueObjects\TextoDoEvento;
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
use App\Fiscal\Respostas\DpsGerada;
use App\Fiscal\Respostas\EventoRegistrado;
use App\Fiscal\Respostas\IdentificacaoDaApi;
use App\Fiscal\Respostas\Impresso;
use App\Fiscal\Respostas\LoteDeDocumentos;
use App\Fiscal\Respostas\MunicipioAtendido;
use App\Fiscal\Respostas\NfeGerada;
use App\Fiscal\Respostas\NotaTransmitida;
use App\Fiscal\Respostas\RespostaCrua;
use App\Fiscal\Respostas\RespostaDaSefaz;
use App\Fiscal\Respostas\StatusDoServico;

/**
 * A porta para a API fiscal. Os casos de uso dependem desta interface, nunca do
 * cliente HTTP: e o que permite testar a emissao inteira sem rede.
 */
interface GatewayFiscal
{
    /**
     * Monta a DPS. Nao assina, nao fala com a prefeitura, nao pede certificado.
     *
     * @throws FalhaFiscal
     */
    public function gerarDps(PayloadDps $dps): DpsGerada;

    /**
     * Assina e envia. Timeout aqui volta como DesfechoIndeterminado: nao repetir.
     *
     * @throws FalhaFiscal
     */
    public function transmitirDps(ContextoDoProvedor $contexto, string $xmlEmBase64): NotaTransmitida;

    /**
     * A DPS virou nota? E o fecho do modelo sem estado depois de um 502.
     *
     * @throws FalhaFiscal
     */
    public function consultarDps(ContextoDoProvedor $contexto, string $idDps): RespostaCrua;

    /**
     * Consulta a nota pela chave de acesso. Diferente de consultarDps, que
     * pergunta se a DPS virou nota, esta pergunta o estado de uma nota que ja
     * existe, util depois de um cancelamento sem resposta.
     *
     * @throws FalhaFiscal
     */
    public function consultarNota(ContextoDoProvedor $contexto, string $chave): RespostaCrua;

    /**
     * O desfecho de um lote assincrono, pelo protocolo que a transmissao
     * devolveu. Responde no formato da transmissao: e a segunda metade dela.
     *
     * @throws FalhaFiscal
     */
    public function consultarLote(ContextoDoProvedor $contexto, string $protocolo): NotaTransmitida;

    /**
     * @throws FalhaFiscal
     */
    public function cancelarNota(ContextoDoProvedor $contexto, NotaCancelada $nota, MotivoDoCancelamento $motivo): EventoRegistrado;

    /**
     * "Aquele RPS virou nota?", o mesmo par serie/numero que este sistema
     * controla. Nem todo provedor oferece.
     *
     * @throws FalhaFiscal
     */
    public function consultarPorRps(ContextoDoProvedor $contexto, ConsultaPorRps $consulta): RespostaCrua;

    /**
     * As consultas avulsas: por número, faixa, RPS, situação ou lote. O
     * retorno é o da biblioteca, cru: o formato varia por provedor.
     *
     * @throws FalhaFiscal
     */
    public function consultarNfses(ContextoDoProvedor $contexto, ConsultaDeNfse $consulta): RespostaCrua;

    /**
     * Emite a DPS substituta identificando a nota antiga. Chamada unica, como o
     * cancelamento. Nem todo provedor implementa: o Padrao Nacional faz
     * substituicao pelo grupo `subst` da DPS, que esta API nao expoe.
     *
     * @throws FalhaFiscal
     */
    public function substituirNota(
        ContextoDoProvedor $contexto,
        PayloadDps $substituta,
        NotaSubstituida $substituida,
        MotivoDoCancelamento $motivo,
    ): EventoRegistrado;

    /**
     * A fila DF-e do ADN a partir de um NSU. E onde o documento do evento fica:
     * a resposta do cancelamento nao o traz, e a consulta pela chave devolve a
     * NFS-e como foi autorizada, sem o evento.
     *
     * O cursor e de quem chama, a API nao guarda onde se parou. Nao chamar em
     * paralelo para o mesmo CNPJ.
     *
     * @throws FalhaFiscal
     */
    public function distribuirDocumentos(ContextoDoProvedor $contexto, int $nsu): LoteDeDocumentos;

    /**
     * DANFSE a partir do XML autorizado: render local, sem certificado.
     *
     * @throws FalhaFiscal
     */
    public function gerarDanfse(string $xmlEmBase64, CodigoIbge $municipio): Impresso;

    /**
     * Monta a NF-e e roda as regras da biblioteca. Não assina, não fala com a
     * SEFAZ, não pede certificado. Devolve a chave junto com o XML.
     *
     * @throws FalhaFiscal
     */
    public function gerarNfe(PayloadNfe $nfe): NfeGerada;

    /**
     * Assina, valida no XSD e envia à SEFAZ da UF da chave. Rejeitada e
     * denegada voltam como desfecho, não como falha; timeout volta como
     * DesfechoIndeterminado: não repetir, consultar pelo XML.
     *
     * @throws FalhaFiscal
     */
    public function transmitirNfe(ContextoDaSefaz $contexto, string $xmlEmBase64): DesfechoDaNfe;

    /**
     * A situação na SEFAZ. Pelo XML da geração, a nota autorizada volta com o
     * nfeProc; pela chave, só a situação.
     *
     * @throws FalhaFiscal
     */
    public function consultarNfe(ContextoDaSefaz $contexto, string $chave, string $xmlEmBase64 = ''): DesfechoDaNfe;

    /**
     * O webservice de autorização da UF está no ar? Pede certificado.
     *
     * @throws FalhaFiscal
     */
    public function statusDaSefaz(ContextoDaSefaz $contexto, string $uf): StatusDoServico;

    /**
     * Evento 110111. Rejeição volta como resposta (`Rejeitado`); a falta de
     * resposta, como DesfechoIndeterminado, e aí repetir é seguro.
     *
     * @throws FalhaFiscal
     */
    public function cancelarNfe(ContextoDaSefaz $contexto, string $chave, string $protocolo, TextoDoEvento $justificativa): RespostaDaSefaz;

    /**
     * Evento 110110. O texto é o da correção inteira, e a sequência, a da
     * carta anterior mais um: a API não guarda a última.
     *
     * @throws FalhaFiscal
     */
    public function corrigirNfe(ContextoDaSefaz $contexto, string $chave, TextoDoEvento $correcao, int $sequencia): RespostaDaSefaz;

    /**
     * @throws FalhaFiscal
     */
    public function inutilizarNumeracao(ContextoDaSefaz $contexto, FaixaDeNumeracao $faixa): RespostaDaSefaz;

    /**
     * Uma página da distribuição DF-e da NF-e no Ambiente Nacional: as notas
     * emitidas contra o interessado, em resumo até a ciência. Leitura, pode
     * ser repetida; a recusa da SEFAZ volta no lote, com cStat e motivo.
     *
     * @throws FalhaFiscal
     */
    public function distribuirNfe(ContextoDaSefaz $contexto, string $uf, DocumentoFederal $interessado, PerguntaADistribuicao $pergunta): LoteDeDocumentos;

    /**
     * A manifestação do destinatário, assinada com o certificado dele.
     *
     * @throws FalhaFiscal
     */
    public function manifestarNfe(ContextoDaSefaz $contexto, string $chave, DocumentoFederal $destinatario, TipoDeManifestacao $tipo, ?TextoDoEvento $justificativa = null): RespostaDaSefaz;

    /**
     * DANFE a partir do XML: render local, sem certificado. Do XML da geração
     * ele sai só para conferência.
     *
     * @throws FalhaFiscal
     */
    public function gerarDanfe(string $xmlEmBase64): Impresso;

    /**
     * O municipio e atendido, e por quem? Nao leva certificado.
     *
     * @throws FalhaFiscal
     */
    public function municipio(CodigoIbge $codigo): MunicipioAtendido;

    /**
     * @throws FalhaFiscal
     */
    public function identificacao(): IdentificacaoDaApi;
}
