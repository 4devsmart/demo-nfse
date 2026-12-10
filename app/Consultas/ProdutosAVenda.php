<?php

declare(strict_types=1);

namespace App\Consultas;

use App\Models\Produto;

/**
 * O que o item da NF-e escolhe: o produto e o preço sugerido.
 */
final readonly class ProdutosAVenda
{
    private const LIMITE = 40;

    /**
     * @return array<int, string>
     */
    public function procurar(string $termo = ''): array
    {
        return Produto::query()
            ->when($termo !== '', fn ($consulta) => $consulta->where(fn ($busca) => $busca
                ->where('descricao', 'like', "%{$termo}%")
                ->orWhere('codigo', 'like', "%{$termo}%")))
            ->orderBy('descricao')
            ->limit(self::LIMITE)
            ->get()
            ->mapWithKeys(fn (Produto $produto): array => [$produto->getKey() => $this->rotulo($produto)])
            ->all();
    }

    public function rotuloDe(int|string|null $id): ?string
    {
        $produto = $this->encontrar($id);

        return $produto instanceof Produto ? $this->rotulo($produto) : null;
    }

    public function precoDe(int|string|null $id): ?string
    {
        return $this->encontrar($id)?->preco;
    }

    private function encontrar(int|string|null $id): ?Produto
    {
        return blank($id) ? null : Produto::query()->find($id);
    }

    private function rotulo(Produto $produto): string
    {
        return "{$produto->codigo} — {$produto->descricao}";
    }
}
