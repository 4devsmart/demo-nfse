<?php

declare(strict_types=1);

namespace App\Fiscal\Pedidos;

/**
 * O corpo pronto de POST /v1/nfse/xml. Nasce so do ConstrutorDps: quem chama a
 * API nao monta array a mao.
 */
final readonly class PayloadDps extends CorpoMontado {}
