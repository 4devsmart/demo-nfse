<?php

declare(strict_types=1);

namespace App\Fiscal\Respostas;

/**
 * O PDF que a API desenha: o DANFSE da NFS-e ou o DANFE da NF-e. O da NF-e
 * diz se saiu do XML protocolado; sem protocolo ele é só conferência. A
 * NFS-e não informa, e o DANFSE só é pedido com o XML autorizado.
 */
final readonly class Impresso
{
    public function __construct(
        public string $pdfEmBase64,
        public bool $protocolado = true,
    ) {}

    /**
     * @param  array<string, mixed>  $corpo
     */
    public static function doCorpoDaResposta(array $corpo): self
    {
        $resposta = new LeitorDaResposta($corpo);

        return new self($resposta->texto('pdf_b64'), $resposta->logico('protocolado', true));
    }

    public function conteudo(): string
    {
        return base64_decode($this->pdfEmBase64, true) ?: '';
    }
}
