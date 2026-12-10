<?php

declare(strict_types=1);

namespace App\Domain\Enums;

/**
 * As numerações que o emitente controla, cada uma com o seu contador.
 */
enum Numeracao
{
    case Dps;

    public function coluna(): string
    {
        return match ($this) {
            self::Dps => 'proximo_numero_dps',
        };
    }

    public function colunaDaSerie(): string
    {
        return match ($this) {
            self::Dps => 'serie_dps',
        };
    }

    /** O documento que a série numera, como aparece nos rótulos. */
    public function documento(): string
    {
        return match ($this) {
            self::Dps => __('DPS'),
        };
    }
}
