<?php

declare(strict_types=1);

namespace App\Fiscal\Respostas;

use DOMDocument;
use DOMElement;

/**
 * Retorno de POST /v1/nfse/transmissao e de POST /v1/nfse/transmissao/lote.
 * Rejeicao do provedor nao e erro de protocolo: volta 422 com este mesmo corpo,
 * e `status` diz o desfecho. Lote ainda sem decisao volta 202.
 */
final readonly class NotaTransmitida
{
    public function __construct(
        public string $status,
        public string $numero,
        public string $chave,
        public string $codigoDeVerificacao,
        public string $protocolo,
        public string $situacao,
        public string $xmlEmBase64,
        public Mensagens $erros,
        public Mensagens $alertas,
    ) {}

    /**
     * @param  array<string, mixed>  $corpo
     */
    public static function doCorpoDaResposta(array $corpo): self
    {
        $resposta = new LeitorDaResposta($corpo);

        return new self(
            status: $resposta->texto('status', 'erro'),
            numero: $resposta->texto('numero'),
            chave: $resposta->texto('chave') ?: self::chaveDoDocumento($resposta->texto('xml_b64')),
            codigoDeVerificacao: $resposta->texto('codigo_verificacao'),
            protocolo: $resposta->texto('protocolo'),
            situacao: $resposta->texto('situacao'),
            xmlEmBase64: $resposta->texto('xml_b64'),
            erros: Mensagens::daLista($resposta->lista('erros')),
            alertas: Mensagens::daLista($resposta->lista('alertas')),
        );
    }

    /**
     * O ISSNet de Brasilia no leiaute nacional autoriza sem mandar `chave` no
     * corpo. Sem ela a nota nao cancela nem se consulta, e a chave esta no
     * proprio documento autorizado: o `Id` do `<infNFSe>` e "NFS" seguido dos 50
     * digitos. Qualquer outra coisa, inclusive o RPS que volta com o lote em
     * processamento, nao tem esse `Id`, e a resposta segue sem chave.
     */
    private static function chaveDoDocumento(string $xmlEmBase64): string
    {
        $conteudo = base64_decode($xmlEmBase64, true);

        if (! is_string($conteudo) || ! str_starts_with(ltrim($conteudo), '<')) {
            return '';
        }

        $documento = new DOMDocument;

        if (! @$documento->loadXML($conteudo, LIBXML_NONET)) {
            return '';
        }

        $informacoes = $documento->getElementsByTagNameNS('*', 'infNFSe')->item(0);

        if (! $informacoes instanceof DOMElement) {
            return '';
        }

        return preg_match('/^NFS(\d{50})$/', $informacoes->getAttribute('Id'), $partes) === 1 ? $partes[1] : '';
    }

    public function foiAutorizada(): bool
    {
        return $this->status === 'autorizado';
    }

    /**
     * O provedor recebeu o lote e ainda nao decidiu. Nao ha nota nem recusa, so
     * o protocolo, que e por onde se pergunta o desfecho.
     */
    public function estaEmProcessamento(): bool
    {
        return $this->status === 'processando';
    }
}
