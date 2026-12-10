<?php

declare(strict_types=1);

namespace App\Fiscal;

/**
 * O corpo que vai à API, sem os campos vazios. A API recusa campo
 * desconhecido com 400, mas campo vazio vira XML com dado faltando: podar
 * antes de enviar é mais barato que descobrir depois. Zero não é vazio: nos
 * totais da NF-e ele é valor.
 */
final class CorpoDoPedido
{
    /**
     * @param  array<array-key, mixed>  $dados
     * @return array<array-key, mixed>
     */
    public static function semVazios(array $dados): array
    {
        $limpos = [];

        foreach ($dados as $chave => $valor) {
            $podado = is_array($valor) ? self::semVazios($valor) : $valor;

            if ($podado === null || $podado === '' || $podado === []) {
                continue;
            }

            $limpos[$chave] = $podado;
        }

        return $limpos;
    }
}
