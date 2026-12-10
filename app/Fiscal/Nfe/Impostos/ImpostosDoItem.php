<?php

declare(strict_types=1);

namespace App\Fiscal\Nfe\Impostos;

/**
 * O resultado do cálculo de um item: os grupos que vão ao XML e o que ele
 * soma aos totais da nota.
 */
final readonly class ImpostosDoItem
{
    /**
     * @param  array<string, mixed>  $imposto  o grupo `imposto` do det
     * @param  array<string, mixed>|null  $impostoDevolvido  o `impostoDevol`, só na devolução com IPI
     */
    public function __construct(
        public array $imposto,
        public ?array $impostoDevolvido,
        public TotaisDeImpostos $totais,
    ) {}
}
