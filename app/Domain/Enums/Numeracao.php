<?php

declare(strict_types=1);

namespace App\Domain\Enums;

/**
 * As numerações que o emitente controla, cada uma com o seu contador. A DPS e
 * a NF-e não dividem número: são séries de documentos diferentes.
 */
enum Numeracao
{
    case Dps;
    case Nfe;

    public function coluna(): string
    {
        return match ($this) {
            self::Dps => 'proximo_numero_dps',
            self::Nfe => 'proximo_numero_nfe',
        };
    }

    public function colunaDaSerie(): string
    {
        return match ($this) {
            self::Dps => 'serie_dps',
            self::Nfe => 'serie_nfe',
        };
    }

    /** O documento que a série numera, como aparece nos rótulos. */
    public function documento(): string
    {
        return match ($this) {
            self::Dps => __('DPS'),
            self::Nfe => __('NF-e'),
        };
    }

    /** O tamanho da série: a da NF-e é numérica, de 0 a 999 (e a coluna tem 3). */
    public function tamanhoDaSerie(): int
    {
        return match ($this) {
            self::Dps => 5,
            self::Nfe => 3,
        };
    }

    /** A série da NF-e vai ao XML como número; a da DPS aceita letras. */
    public function serieSoComDigitos(): bool
    {
        return $this === self::Nfe;
    }
}
