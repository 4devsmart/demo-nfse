<?php

declare(strict_types=1);

namespace App\Domain\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * O que a SEFAZ fez com um pedido avulso: evento ou inutilização. Sem
 * resposta é dúvida, e nestes pedidos repetir é seguro: o que já foi
 * registrado volta como duplicidade, sem registrar de novo.
 */
enum DesfechoNaSefaz: string implements HasColor, HasLabel
{
    case Registrado = 'registrado';
    case Rejeitado = 'rejeitado';
    case Indeterminado = 'indeterminado';

    public function getLabel(): string
    {
        return match ($this) {
            self::Registrado => __('Registrado'),
            self::Rejeitado => __('Rejeitado'),
            self::Indeterminado => __('Sem resposta'),
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Registrado => 'success',
            self::Rejeitado => 'danger',
            self::Indeterminado => 'warning',
        };
    }
}
