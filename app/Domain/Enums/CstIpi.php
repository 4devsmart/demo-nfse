<?php

declare(strict_types=1);

namespace App\Domain\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * O CST do IPI. Os tributados (00, 49, 50, 99) vão no IPITrib, com base e
 * alíquota; os demais no IPINT, só com o código. Os de 00 a 49 são de
 * entrada, os de 50 a 99 de saída.
 */
enum CstIpi: string implements HasLabel
{
    case EntradaComCredito = '00';
    case EntradaAliquotaZero = '01';
    case EntradaIsenta = '02';
    case EntradaNaoTributada = '03';
    case EntradaImune = '04';
    case EntradaComSuspensao = '05';
    case OutrasEntradas = '49';
    case SaidaTributada = '50';
    case SaidaAliquotaZero = '51';
    case SaidaIsenta = '52';
    case SaidaNaoTributada = '53';
    case SaidaImune = '54';
    case SaidaComSuspensao = '55';
    case OutrasSaidas = '99';

    public function getLabel(): string
    {
        return match ($this) {
            self::EntradaComCredito => __('00 — entrada com recuperação de crédito'),
            self::EntradaAliquotaZero => __('01 — entrada tributada com alíquota zero'),
            self::EntradaIsenta => __('02 — entrada isenta'),
            self::EntradaNaoTributada => __('03 — entrada não tributada'),
            self::EntradaImune => __('04 — entrada imune'),
            self::EntradaComSuspensao => __('05 — entrada com suspensão'),
            self::OutrasEntradas => __('49 — outras entradas'),
            self::SaidaTributada => __('50 — saída tributada'),
            self::SaidaAliquotaZero => __('51 — saída tributada com alíquota zero'),
            self::SaidaIsenta => __('52 — saída isenta'),
            self::SaidaNaoTributada => __('53 — saída não tributada'),
            self::SaidaImune => __('54 — saída imune'),
            self::SaidaComSuspensao => __('55 — saída com suspensão'),
            self::OutrasSaidas => __('99 — outras saídas'),
        };
    }

    public function tributa(): bool
    {
        return in_array($this, [self::EntradaComCredito, self::OutrasEntradas, self::SaidaTributada, self::OutrasSaidas], true);
    }
}
