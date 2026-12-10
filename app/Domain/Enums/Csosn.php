<?php

declare(strict_types=1);

namespace App\Domain\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * O CSOSN do ICMS no Simples Nacional. Cada código diz que grupo vai ao XML e
 * o que ele carrega: crédito para o adquirente (101, 201, 900), substituição
 * cobrada nesta venda (201, 202, 203, 900) ou já cobrada antes (500).
 */
enum Csosn: string implements HasLabel
{
    case TributadaComCredito = '101';
    case TributadaSemCredito = '102';
    case IsencaoPorFaixa = '103';
    case ComCreditoESubstituicao = '201';
    case SemCreditoComSubstituicao = '202';
    case IsencaoPorFaixaComSubstituicao = '203';
    case Imune = '300';
    case NaoTributada = '400';
    case SubstituicaoCobradaAnteriormente = '500';
    case Outros = '900';

    public function getLabel(): string
    {
        return match ($this) {
            self::TributadaComCredito => __('101 — tributada, com permissão de crédito'),
            self::TributadaSemCredito => __('102 — tributada, sem permissão de crédito'),
            self::IsencaoPorFaixa => __('103 — isenção do ICMS por faixa de receita'),
            self::ComCreditoESubstituicao => __('201 — com crédito e com ICMS-ST'),
            self::SemCreditoComSubstituicao => __('202 — sem crédito e com ICMS-ST'),
            self::IsencaoPorFaixaComSubstituicao => __('203 — isenção por faixa e com ICMS-ST'),
            self::Imune => __('300 — imune'),
            self::NaoTributada => __('400 — não tributada'),
            self::SubstituicaoCobradaAnteriormente => __('500 — ICMS cobrado antes por substituição'),
            self::Outros => __('900 — outros'),
        };
    }

    /** O grupo do XML: vários códigos dividem o mesmo. */
    public function grupo(): string
    {
        return match ($this) {
            self::TributadaComCredito => 'ICMSSN101',
            self::TributadaSemCredito, self::IsencaoPorFaixa, self::Imune, self::NaoTributada => 'ICMSSN102',
            self::ComCreditoESubstituicao => 'ICMSSN201',
            self::SemCreditoComSubstituicao, self::IsencaoPorFaixaComSubstituicao => 'ICMSSN202',
            self::SubstituicaoCobradaAnteriormente => 'ICMSSN500',
            self::Outros => 'ICMSSN900',
        };
    }

    /** Declara o crédito que o comprador pode aproveitar (pCredSN). */
    public function temCredito(): bool
    {
        return in_array($this, [self::TributadaComCredito, self::ComCreditoESubstituicao, self::Outros], true);
    }

    /** O emitente cobra o ICMS-ST nesta venda. */
    public function temSubstituicao(): bool
    {
        return in_array($this, [self::ComCreditoESubstituicao, self::SemCreditoComSubstituicao, self::IsencaoPorFaixaComSubstituicao, self::Outros], true);
    }

    /** Só o 900 destaca ICMS próprio, como o regime normal. */
    public function destacaIcms(): bool
    {
        return $this === self::Outros;
    }
}
