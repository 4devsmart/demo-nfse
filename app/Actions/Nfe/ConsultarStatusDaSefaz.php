<?php

declare(strict_types=1);

namespace App\Actions\Nfe;

use App\Fiscal\Contracts\GatewayFiscal;
use App\Fiscal\Respostas\StatusDoServico;
use App\Fiscal\Traducao\ContextoDaEmpresa;
use App\Models\Empresa;

/**
 * `POST /v1/nfe/status`: o webservice de autorização da UF está no ar? A
 * SEFAZ exige certificado até aqui, então a pergunta é feita em nome de um
 * emitente, no ambiente dele.
 */
final readonly class ConsultarStatusDaSefaz
{
    public function __construct(
        private GatewayFiscal $gateway,
        private ContextoDaEmpresa $contextoDaEmpresa,
    ) {}

    public function executar(Empresa $empresa, ?string $uf = null): StatusDoServico
    {
        return $this->gateway->statusDaSefaz(
            $this->contextoDaEmpresa->paraSefaz($empresa),
            strtoupper($uf ?? $empresa->cidade->uf),
        );
    }
}
