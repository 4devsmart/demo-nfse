<?php

declare(strict_types=1);

namespace App\Fiscal\Nfe\Impostos;

/**
 * O que da nota muda o imposto de cada item: a UF das partes, quem compra e
 * se a nota devolve mercadoria.
 */
final readonly class CenarioDaVenda
{
    public function __construct(
        public bool $interestadual = false,
        public bool $consumidorFinal = false,
        public bool $naoContribuinte = false,
        public bool $devolucao = false,
    ) {}

    /**
     * O DIFAL (EC 87/2015): venda a consumidor final não contribuinte de outra
     * UF. O ICMS se divide entre a origem e o destino.
     */
    public function temDifal(): bool
    {
        return $this->interestadual && $this->consumidorFinal && $this->naoContribuinte;
    }
}
