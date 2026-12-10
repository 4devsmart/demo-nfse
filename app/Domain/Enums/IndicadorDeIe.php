<?php

declare(strict_types=1);

namespace App\Domain\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * A relação do destinatário com o ICMS, o indIEDest da NF-e. Dela sai se a
 * venda é a consumidor final: quem não contribui não revende.
 */
enum IndicadorDeIe: int implements HasLabel
{
    case Contribuinte = 1;
    case Isento = 2;
    case NaoContribuinte = 9;

    public function getLabel(): string
    {
        return match ($this) {
            self::Contribuinte => __('Contribuinte do ICMS (tem IE)'),
            self::Isento => __('Contribuinte isento de IE'),
            self::NaoContribuinte => __('Não contribuinte'),
        };
    }

    public function exigeInscricaoEstadual(): bool
    {
        return $this === self::Contribuinte;
    }

    public function ehConsumidorFinal(): bool
    {
        return $this === self::NaoContribuinte;
    }
}
