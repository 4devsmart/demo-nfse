<?php

declare(strict_types=1);

namespace App\Domain\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * O CST do ICMS no regime normal. Cada código diz o que o grupo do XML leva:
 * ICMS próprio, redução de base, substituição cobrada nesta venda,
 * diferimento. Os monofásicos de combustível (02, 15, 53, 61) não entram:
 * cobram por quantidade, não por valor.
 */
enum CstIcms: string implements HasLabel
{
    case Tributada = '00';
    case TributadaComSubstituicao = '10';
    case ComReducaoDeBase = '20';
    case IsentaComSubstituicao = '30';
    case Isenta = '40';
    case NaoTributada = '41';
    case Suspensao = '50';
    case Diferimento = '51';
    case SubstituicaoCobradaAnteriormente = '60';
    case ReducaoDeBaseComSubstituicao = '70';
    case Outras = '90';

    public function getLabel(): string
    {
        return match ($this) {
            self::Tributada => __('00 — tributada integralmente'),
            self::TributadaComSubstituicao => __('10 — tributada e com ICMS-ST'),
            self::ComReducaoDeBase => __('20 — com redução de base de cálculo'),
            self::IsentaComSubstituicao => __('30 — isenta ou não tributada, com ICMS-ST'),
            self::Isenta => __('40 — isenta'),
            self::NaoTributada => __('41 — não tributada'),
            self::Suspensao => __('50 — suspensão'),
            self::Diferimento => __('51 — diferimento'),
            self::SubstituicaoCobradaAnteriormente => __('60 — ICMS cobrado antes por substituição'),
            self::ReducaoDeBaseComSubstituicao => __('70 — redução de base e ICMS-ST'),
            self::Outras => __('90 — outras'),
        };
    }

    /** O grupo do XML: 40, 41 e 50 dividem o ICMS40. */
    public function grupo(): string
    {
        return match ($this) {
            self::Isenta, self::NaoTributada, self::Suspensao => 'ICMS40',
            default => 'ICMS'.$this->value,
        };
    }

    public function destacaIcms(): bool
    {
        return in_array($this, [self::Tributada, self::TributadaComSubstituicao, self::ComReducaoDeBase, self::Diferimento, self::ReducaoDeBaseComSubstituicao, self::Outras], true);
    }

    public function reduzBase(): bool
    {
        return in_array($this, [self::ComReducaoDeBase, self::Diferimento, self::ReducaoDeBaseComSubstituicao, self::Outras], true);
    }

    public function temSubstituicao(): bool
    {
        return in_array($this, [self::TributadaComSubstituicao, self::IsentaComSubstituicao, self::ReducaoDeBaseComSubstituicao, self::Outras], true);
    }

    public function difere(): bool
    {
        return $this === self::Diferimento;
    }
}
