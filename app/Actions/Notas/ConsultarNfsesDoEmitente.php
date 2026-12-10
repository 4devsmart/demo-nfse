<?php

declare(strict_types=1);

namespace App\Actions\Notas;

use App\Fiscal\Contracts\GatewayFiscal;
use App\Fiscal\Pedidos\ConsultaDeNfse;
use App\Fiscal\Respostas\RespostaCrua;
use App\Fiscal\Traducao\ContextoDaEmpresa;
use App\Models\Empresa;

/**
 * Uma consulta avulsa ao provedor do emitente, sem nota deste sistema por
 * trás: a nota pode ter sido emitida por outro sistema, ou nem existir.
 */
final readonly class ConsultarNfsesDoEmitente
{
    public function __construct(
        private GatewayFiscal $gateway,
        private ContextoDaEmpresa $contextoDaEmpresa,
    ) {}

    public function executar(Empresa $empresa, ConsultaDeNfse $consulta): RespostaCrua
    {
        return $this->gateway->consultarNfses($this->contextoDaEmpresa->montar($empresa), $consulta);
    }
}
