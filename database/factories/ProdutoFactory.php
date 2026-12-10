<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Enums\OrigemDaMercadoria;
use App\Models\Produto;
use App\Models\RegraTributaria;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Produto>
 */
class ProdutoFactory extends Factory
{
    protected $model = Produto::class;

    /**
     * Uma caneta, como no exemplo do Simples da própria API: NCM 9608.10.00,
     * venda de mercadoria de terceiros dentro do estado.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'codigo' => fake()->unique()->bothify('PRD-####'),
            'descricao' => 'CANETA ESFEROGRAFICA AZUL',
            'ncm' => '96081000',
            'unidade' => 'UN',
            'preco' => 2.5,
            'origem' => OrigemDaMercadoria::Nacional,
            'cfop' => '5102',
            'regra_tributaria_id' => RegraTributaria::factory(),
        ];
    }

    /** Tributado no regime normal, com IPI, DIFAL e PIS/COFINS. */
    public function doRegimeNormal(): static
    {
        return $this->state(fn (): array => ['regra_tributaria_id' => RegraTributaria::factory()->regimeNormal()]);
    }
}
