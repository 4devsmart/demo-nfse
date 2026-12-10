<?php

declare(strict_types=1);

namespace App\Domain\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Os eventos que o emitente registra na própria NF-e, pelo código do leiaute.
 */
enum TipoDeEventoNfe: string implements HasLabel
{
    case Cancelamento = '110111';
    case CartaDeCorrecao = '110110';

    public function getLabel(): string
    {
        return match ($this) {
            self::Cancelamento => __('Cancelamento'),
            self::CartaDeCorrecao => __('Carta de correção'),
        };
    }

    /** O tamanho máximo do texto: justificativa no cancelamento, correção na CC-e. */
    public function tamanhoMaximoDoTexto(): int
    {
        return match ($this) {
            self::Cancelamento => 255,
            self::CartaDeCorrecao => 1000,
        };
    }
}
