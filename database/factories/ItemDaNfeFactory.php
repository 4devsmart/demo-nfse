<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\ItemDaNfe;
use App\Models\Nfe;
use App\Models\Produto;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ItemDaNfe>
 */
class ItemDaNfeFactory extends Factory
{
    protected $model = ItemDaNfe::class;

    /**
     * Três canetas, copiadas de um produto como a venda faz.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        // O item é cópia de um produto do catálogo, como na tela.
        $produto = Produto::factory()->create();

        return [
            'nfe_id' => Nfe::factory(),
            'ordem' => 1,
            'quantidade' => 3,
            ...$produto->paraItem(),
        ];
    }
}
