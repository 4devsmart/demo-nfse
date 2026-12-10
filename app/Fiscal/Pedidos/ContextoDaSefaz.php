<?php

declare(strict_types=1);

namespace App\Fiscal\Pedidos;

use App\Domain\Enums\Ambiente;
use App\Fiscal\Certificado\CertificadoDigital;

/**
 * O que acompanha toda chamada assinada da NF-e: o ambiente e o certificado.
 * Diferente do contexto da NFS-e, não há município nem login de prefeitura: a
 * UF sai da chave, e o emitente, do XML.
 */
final readonly class ContextoDaSefaz
{
    public function __construct(
        private Ambiente $ambiente,
        private CertificadoDigital $certificado,
    ) {}

    /**
     * @return array{ambiente: string, certificado: array{pfx_b64: string, senha: string}}
     */
    public function paraApi(): array
    {
        return [
            'ambiente' => $this->ambiente->value,
            'certificado' => $this->certificado->paraApi(),
        ];
    }
}
