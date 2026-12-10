<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Enums\FinalidadeDaNfe;
use App\Domain\Enums\TipoDeOperacaoNfe;
use App\Models\NaturezaDeOperacao;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<NaturezaDeOperacao>
 */
class NaturezaDeOperacaoFactory extends Factory
{
    protected $model = NaturezaDeOperacao::class;

    /**
     * A venda: saída normal, com o CFOP de cada produto.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'descricao' => fake()->unique()->bothify('VENDA DE MERCADORIA ###'),
            'finalidade' => FinalidadeDaNfe::Normal,
            'tipo' => TipoDeOperacaoNfe::Saida,
            'cfop' => null,
        ];
    }

    public function devolucaoDeVenda(): static
    {
        return $this->state(fn (): array => ['finalidade' => FinalidadeDaNfe::Devolucao, 'tipo' => TipoDeOperacaoNfe::Entrada, 'cfop' => '1202']);
    }

    public function complementar(): static
    {
        return $this->state(fn (): array => ['finalidade' => FinalidadeDaNfe::Complementar]);
    }
}
