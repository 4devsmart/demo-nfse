<?php

declare(strict_types=1);

namespace App\Actions\Nfe;

use App\Domain\Recusa;
use App\Models\Nfe;

/**
 * Gera e transmite em sequência. A conferência vem antes do primeiro passo:
 * gerar para só então descobrir que falta certificado deixaria a nota com XML
 * novo e nada enviado.
 */
final readonly class EmitirNfe
{
    public function __construct(
        private GerarXmlDaNfe $gerar,
        private TransmitirNfe $transmitir,
    ) {}

    public function executar(Nfe $nfe): Nfe
    {
        Recusa::se($nfe->impedimentos()->paraEmitir());

        return $this->transmitir->executar($this->gerar->executar($nfe));
    }
}
