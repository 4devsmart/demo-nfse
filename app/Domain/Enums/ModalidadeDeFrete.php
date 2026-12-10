<?php

declare(strict_types=1);

namespace App\Domain\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Por conta de quem corre o frete (modFrete).
 */
enum ModalidadeDeFrete: int implements HasLabel
{
    case PorContaDoEmitente = 0;
    case PorContaDoDestinatario = 1;
    case PorContaDeTerceiros = 2;
    case ProprioPeloEmitente = 3;
    case ProprioPeloDestinatario = 4;
    case SemFrete = 9;

    public function getLabel(): string
    {
        return match ($this) {
            self::PorContaDoEmitente => __('Por conta do emitente (CIF)'),
            self::PorContaDoDestinatario => __('Por conta do destinatário (FOB)'),
            self::PorContaDeTerceiros => __('Por conta de terceiros'),
            self::ProprioPeloEmitente => __('Transporte próprio do emitente'),
            self::ProprioPeloDestinatario => __('Transporte próprio do destinatário'),
            self::SemFrete => __('Sem frete'),
        };
    }
}
