<?php

declare(strict_types=1);

namespace App\Domain;

use LogicException;

/**
 * A recusa de um caso de uso pela frase de impedimento, a mesma que a tela
 * mostra no botão desabilitado. `null` é "nada impede", e aí não acontece
 * nada: `Recusa::se($nota->impedimentos()->paraTransmitir())`.
 */
final class Recusa
{
    public static function se(?string $impedimento): void
    {
        if ($impedimento !== null) {
            throw new LogicException($impedimento);
        }
    }
}
