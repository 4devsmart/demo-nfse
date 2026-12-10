<?php

declare(strict_types=1);

namespace App\Domain\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * O meio de pagamento (tPag), nos casos que dispensam grupo próprio. Cartão
 * pede o grupo card, que esta demonstração ainda não pergunta.
 */
enum MeioDePagamento: string implements HasLabel
{
    case Dinheiro = '01';
    case Boleto = '15';
    case Pix = '17';
    case Transferencia = '18';
    case SemPagamento = '90';

    public function getLabel(): string
    {
        return match ($this) {
            self::Dinheiro => __('Dinheiro'),
            self::Boleto => __('Boleto'),
            self::Pix => __('PIX'),
            self::Transferencia => __('Transferência bancária'),
            self::SemPagamento => __('Sem pagamento'),
        };
    }

    /** Sem pagamento é a única forma que declara valor zero. */
    public function recebeValor(): bool
    {
        return $this !== self::SemPagamento;
    }
}
