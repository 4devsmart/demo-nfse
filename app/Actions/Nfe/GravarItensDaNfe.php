<?php

declare(strict_types=1);

namespace App\Actions\Nfe;

use App\Models\Nfe;
use App\Models\Produto;

/**
 * Troca os itens da NF-e pelos do formulário, na ordem em que vieram: a
 * posição é o nItem. Cada item copia o produto como ele está agora, com os
 * parâmetros da regra tributária dele, e o preço digitado na nota vale sobre o
 * do cadastro. O CFOP da natureza da operação, quando ela tem um, vale sobre o
 * do produto: na devolução todos os itens saem com o da devolução.
 */
final readonly class GravarItensDaNfe
{
    /**
     * @param  list<array{produto_id: int|string, quantidade: float|int|string, valor_unitario?: float|int|string|null}>  $itens
     */
    public function executar(Nfe $nfe, array $itens): void
    {
        $produtos = Produto::query()->with('regraTributaria')->findMany(array_column($itens, 'produto_id'))->keyBy('id');
        $cfopDaOperacao = $nfe->naturezaDeOperacao?->cfop;

        $nfe->itens()->delete();

        foreach (array_values($itens) as $posicao => $item) {
            $produto = $produtos->get($item['produto_id']);
            assert($produto instanceof Produto);

            $nfe->itens()->create([
                ...$produto->paraItem(),
                'cfop' => $cfopDaOperacao ?? $produto->cfop,
                'ordem' => $posicao + 1,
                'quantidade' => $item['quantidade'],
                'valor_unitario' => filled($item['valor_unitario'] ?? null) ? $item['valor_unitario'] : $produto->preco,
            ]);
        }

        $nfe->unsetRelation('itens');
    }
}
