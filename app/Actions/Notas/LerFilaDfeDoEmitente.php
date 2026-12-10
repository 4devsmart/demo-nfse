<?php

declare(strict_types=1);

namespace App\Actions\Notas;

use App\Fiscal\Contracts\GatewayFiscal;
use App\Fiscal\Respostas\LoteDeDocumentos;
use App\Fiscal\Traducao\ContextoDaEmpresa;
use App\Models\Empresa;

/**
 * Uma página da fila DF-e de NFS-e do emitente, a partir de um NSU. O cursor é
 * de quem chama: a API não guarda onde se parou.
 */
final readonly class LerFilaDfeDoEmitente
{
    public function __construct(
        private GatewayFiscal $gateway,
        private ContextoDaEmpresa $contextoDaEmpresa,
    ) {}

    public function executar(Empresa $empresa, int $nsu): LoteDeDocumentos
    {
        return $this->gateway->distribuirDocumentos($this->contextoDaEmpresa->montar($empresa), max(0, $nsu));
    }
}
