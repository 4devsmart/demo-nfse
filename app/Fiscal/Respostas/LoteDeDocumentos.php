<?php

declare(strict_types=1);

namespace App\Fiscal\Respostas;

/**
 * Uma pagina da distribuicao DF-e do ADN.
 *
 * O retorno da distribuicao vem cru, como o das consultas, e nele o lote e um
 * JSON no meio do texto da biblioteca fiscal, entre `XmlRetorno=` e a primeira
 * secao `[ArquivoN]`. Ler isso aqui e o preco de a API nao normalizar; a
 * alternativa seria a Action conhecer o formato da biblioteca.
 *
 * Cada `ArquivoXml` vem em base64 e, na pratica, gzipado por dentro. O gzip nao
 * esta no contrato, entao a decisao e pelo conteudo: comeca com a assinatura do
 * gzip, descompacta; nao comeca, e o XML direto.
 */
final readonly class LoteDeDocumentos
{
    private const MARCA_DO_RETORNO = 'XmlRetorno=';

    private const ASSINATURA_DO_GZIP = "\x1f\x8b";

    /** cStats da NF-e que mandam esperar uma hora: nada novo (137) e consumo indevido (656). */
    private const ESPERAR_UMA_HORA = [137, 656];

    /**
     * @param  list<DocumentoDistribuido>  $documentos
     * @param  int|null  $ultimoNsuInformado  o `ult_nsu` da NF-e; a NFS-e não o informa
     * @param  int|null  $maiorNsu  o `max_nsu` da NF-e: com o último igual a ele, acabou
     */
    public function __construct(
        public array $documentos,
        public ?int $ultimoNsuInformado = null,
        public ?int $maiorNsu = null,
        public int $cstat = 0,
        public string $motivo = '',
    ) {}

    /**
     * A página da distribuição da NF-e. Ao contrário da NFS-e, ela diz onde
     * parou e até onde vai, e o XML já chega descompactado.
     *
     * @param  array<string, mixed>  $corpo
     */
    public static function daDistribuicaoDaNfe(array $corpo): self
    {
        $resposta = new LeitorDaResposta($corpo);
        $documentos = [];

        foreach ($resposta->lista('documentos') as $item) {
            if (! is_array($item)) {
                continue;
            }

            $lido = new LeitorDaResposta($item);
            $documentos[] = new DocumentoDistribuido(
                nsu: (int) $lido->texto('nsu'),
                chave: $lido->texto('chave'),
                tipo: $lido->texto('tipo'),
                xml: base64_decode($lido->texto('xml_b64'), true) ?: '',
            );
        }

        return new self(
            documentos: $documentos,
            ultimoNsuInformado: $resposta->texto('ult_nsu') === '' ? null : (int) $resposta->texto('ult_nsu'),
            maiorNsu: $resposta->texto('max_nsu') === '' ? null : (int) $resposta->texto('max_nsu'),
            cstat: $resposta->inteiro('cstat', 0),
            motivo: $resposta->texto('motivo'),
        );
    }

    /**
     * Há página seguinte? Com o `max_nsu`, é a SEFAZ quem diz; sem ele, como
     * na NFS-e, página vazia é o fim.
     */
    public function temMais(): bool
    {
        if ($this->maiorNsu !== null && $this->ultimoNsuInformado !== null) {
            return $this->ultimoNsuInformado < $this->maiorNsu;
        }

        return ! $this->vazio();
    }

    private const DOCUMENTO_LOCALIZADO = 138;

    /** A SEFAZ pede uma hora de espera antes da próxima pergunta. */
    public function pedeEspera(): bool
    {
        return in_array($this->cstat, self::ESPERAR_UMA_HORA, true);
    }

    /**
     * A SEFAZ recusou o pedido (certificado de outro CNPJ, NSU acima do
     * máximo): não é fila vazia, e quem lê precisa saber por quê. O cStat 0 é
     * o da NFS-e, que não traz cStat; 138 é documento localizado.
     */
    public function foiRecusado(): bool
    {
        return $this->cstat !== 0 && $this->cstat !== self::DOCUMENTO_LOCALIZADO && ! $this->pedeEspera();
    }

    /**
     * @param  array<string, mixed>  $corpo
     */
    public static function doCorpoDaResposta(array $corpo): self
    {
        $documentos = [];

        foreach (self::loteDe((new LeitorDaResposta($corpo))->texto('resposta')) as $item) {
            if (! is_array($item)) {
                continue;
            }

            $lido = new LeitorDaResposta($item);

            $documentos[] = new DocumentoDistribuido(
                nsu: $lido->inteiro('NSU', 0),
                chave: $lido->texto('ChaveAcesso'),
                tipo: $lido->texto('TipoDocumento'),
                xml: self::documentoDe($lido->texto('ArquivoXml')),
            );
        }

        return new self($documentos);
    }

    public function comNsu(int $nsu): ?DocumentoDistribuido
    {
        foreach ($this->documentos as $documento) {
            if ($documento->nsu === $nsu) {
                return $documento;
            }
        }

        return null;
    }

    public function vazio(): bool
    {
        return $this->documentos === [];
    }

    /**
     * O maior NSU visto, que e por onde a proxima pagina comeca. O cursor e de
     * quem chama: a API nao guarda onde se parou.
     */
    public function ultimoNsu(int $anterior): int
    {
        if ($this->ultimoNsuInformado !== null) {
            return max($anterior, $this->ultimoNsuInformado);
        }

        foreach ($this->documentos as $documento) {
            $anterior = max($anterior, $documento->nsu);
        }

        return $anterior;
    }

    /**
     * @return array<int|string, mixed>
     */
    private static function loteDe(string $texto): array
    {
        $inicio = strpos($texto, self::MARCA_DO_RETORNO);

        if ($inicio === false) {
            return [];
        }

        $json = substr($texto, $inicio + strlen(self::MARCA_DO_RETORNO));
        $fim = strpos($json, "\n[");

        $lote = json_decode($fim === false ? $json : substr($json, 0, $fim), true);

        return is_array($lote) && is_array($lote['LoteDFe'] ?? null) ? $lote['LoteDFe'] : [];
    }

    private static function documentoDe(string $emBase64): string
    {
        $conteudo = base64_decode($emBase64, true);

        if (! is_string($conteudo)) {
            return '';
        }

        if (! str_starts_with($conteudo, self::ASSINATURA_DO_GZIP)) {
            return $conteudo;
        }

        return gzdecode($conteudo) ?: '';
    }
}
