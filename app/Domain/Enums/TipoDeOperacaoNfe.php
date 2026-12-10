<?php

declare(strict_types=1);

namespace App\Domain\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * O tpNF. A nota de entrada também é emitida por este emitente: a devolução
 * que o cliente faz sem emitir a dele, por exemplo.
 */
enum TipoDeOperacaoNfe: int implements HasLabel
{
    case Entrada = 0;
    case Saida = 1;

    public function getLabel(): string
    {
        return match ($this) {
            self::Entrada => __('Entrada'),
            self::Saida => __('Saída'),
        };
    }
}
