<?php

declare(strict_types=1);

namespace App\Domain\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * A origem da mercadoria (orig), da tabela A do CST do ICMS.
 */
enum OrigemDaMercadoria: int implements HasLabel
{
    case Nacional = 0;
    case EstrangeiraImportacaoDireta = 1;
    case EstrangeiraMercadoInterno = 2;
    case NacionalImportadoAcimaDe40 = 3;
    case NacionalProcessoBasico = 4;
    case NacionalImportadoAte40 = 5;
    case EstrangeiraSemSimilarDireta = 6;
    case EstrangeiraSemSimilarMercadoInterno = 7;
    case NacionalImportadoAcimaDe70 = 8;

    public function getLabel(): string
    {
        return match ($this) {
            self::Nacional => __('0 — nacional'),
            self::EstrangeiraImportacaoDireta => __('1 — estrangeira, importação direta'),
            self::EstrangeiraMercadoInterno => __('2 — estrangeira, adquirida no mercado interno'),
            self::NacionalImportadoAcimaDe40 => __('3 — nacional, mais de 40% importado'),
            self::NacionalProcessoBasico => __('4 — nacional, processo produtivo básico'),
            self::NacionalImportadoAte40 => __('5 — nacional, até 40% importado'),
            self::EstrangeiraSemSimilarDireta => __('6 — estrangeira sem similar, importação direta'),
            self::EstrangeiraSemSimilarMercadoInterno => __('7 — estrangeira sem similar, mercado interno'),
            self::NacionalImportadoAcimaDe70 => __('8 — nacional, mais de 70% importado'),
        };
    }
}
