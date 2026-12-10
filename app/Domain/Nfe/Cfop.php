<?php

declare(strict_types=1);

namespace App\Domain\Nfe;

/**
 * O CFOP cadastrado é o da operação dentro do estado: 5xxx na saída, 1xxx na
 * entrada. Com a outra parte em outra UF, o primeiro dígito vira 6 ou 2, e a
 * operação é a mesma.
 */
final class Cfop
{
    private const INTERESTADUAL = ['1' => '2', '5' => '6'];

    public static function daOperacao(string $cfop, bool $interestadual): string
    {
        $primeiro = substr($cfop, 0, 1);

        return $interestadual && isset(self::INTERESTADUAL[$primeiro]) ? self::INTERESTADUAL[$primeiro].substr($cfop, 1) : $cfop;
    }
}
