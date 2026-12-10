<?php

declare(strict_types=1);

namespace App\Domain\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Como o comprador estava na venda (indPres).
 */
enum PresencaDoComprador: int implements HasLabel
{
    case NaoSeAplica = 0;
    case Presencial = 1;
    case Internet = 2;
    case Teleatendimento = 3;
    case EntregaEmDomicilio = 4;
    case PresencialForaDoEstabelecimento = 5;
    case Outros = 9;

    public function getLabel(): string
    {
        return match ($this) {
            self::NaoSeAplica => __('Não se aplica'),
            self::Presencial => __('Presencial'),
            self::Internet => __('Pela internet'),
            self::Teleatendimento => __('Teleatendimento'),
            self::EntregaEmDomicilio => __('Entrega em domicílio'),
            self::PresencialForaDoEstabelecimento => __('Presencial, fora do estabelecimento'),
            self::Outros => __('Outros'),
        };
    }
}
