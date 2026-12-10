<?php

declare(strict_types=1);

namespace App\Actions\Nfe;

use App\Domain\Recusa;
use App\Fiscal\Contracts\GatewayFiscal;
use App\Fiscal\Respostas\Impresso;
use App\Models\Nfe;

/**
 * `POST /v1/nfe/pdf`: o DANFE desenhado pela API. Do nfeProc ele vale; do XML
 * da geração, sai para conferência, e a resposta diz qual dos dois foi.
 */
final readonly class BaixarDanfe
{
    public function __construct(private GatewayFiscal $gateway) {}

    public function executar(Nfe $nfe): Impresso
    {
        Recusa::se($nfe->impedimentos()->paraImprimir());

        return $this->gateway->gerarDanfe((string) ($nfe->xml_autorizado ?: $nfe->xml_gerado));
    }
}
