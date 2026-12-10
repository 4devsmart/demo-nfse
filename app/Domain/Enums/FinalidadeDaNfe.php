<?php

declare(strict_types=1);

namespace App\Domain\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * O finNFe. Fora da normal, a nota existe por causa de outra, e cita a chave
 * dela (NFref).
 */
enum FinalidadeDaNfe: int implements HasLabel
{
    case Normal = 1;
    case Complementar = 2;
    case Ajuste = 3;
    case Devolucao = 4;

    public function getLabel(): string
    {
        return match ($this) {
            self::Normal => __('Normal'),
            self::Complementar => __('Complementar'),
            self::Ajuste => __('Ajuste'),
            self::Devolucao => __('Devolução de mercadoria'),
        };
    }

    public function exigeReferencia(): bool
    {
        return $this !== self::Normal;
    }

    /** Ajuste e devolução não recebem: o pagamento sai como 90, sem valor. */
    public function semPagamento(): bool
    {
        return in_array($this, [self::Ajuste, self::Devolucao], true);
    }
}
