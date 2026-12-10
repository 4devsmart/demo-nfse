<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Enums\Ambiente;
use App\Domain\Enums\MeioDePagamento;
use App\Domain\Enums\ModalidadeDeFrete;
use App\Domain\Enums\PresencaDoComprador;
use App\Domain\Enums\StatusNfe;
use App\Models\Cliente;
use App\Models\Empresa;
use App\Models\ItemDaNfe;
use App\Models\NaturezaDeOperacao;
use App\Models\Nfe;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Nfe>
 */
class NfeFactory extends Factory
{
    protected $model = Nfe::class;

    /** Uma chave de 44 dígitos com o modelo 55 no lugar dele. */
    public const CHAVE = '33261219131243000197550010000000011000000015';

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'empresa_id' => Empresa::factory()->optanteDoSimples(),
            'cliente_id' => Cliente::factory(),
            'referencia' => (string) Str::ulid(),
            'serie' => '1',
            'numero' => fake()->unique()->numberBetween(1, 100000),
            'ambiente' => Ambiente::Homologacao,
            'status' => StatusNfe::Rascunho,
            'natureza_operacao' => 'VENDA DE MERCADORIA',
            'natureza_de_operacao_id' => NaturezaDeOperacao::factory(),
            'presenca' => PresencaDoComprador::Presencial,
            'modalidade_frete' => ModalidadeDeFrete::SemFrete,
            'meio_pagamento' => MeioDePagamento::Pix,
            'valor_frete' => 0,
            'valor_desconto' => 0,
        ];
    }

    public function comItem(): static
    {
        return $this->afterCreating(function (Nfe $nfe): void {
            ItemDaNfe::factory()->create(['nfe_id' => $nfe->getKey()]);
        });
    }

    public function comXmlGerado(): static
    {
        return $this->comItem()->state(fn (): array => [
            'status' => StatusNfe::XmlGerado,
            'chave' => self::CHAVE,
            'xml_gerado' => base64_encode('<NFe/>'),
        ]);
    }

    public function autorizada(): static
    {
        return $this->comXmlGerado()->state(fn (): array => [
            'status' => StatusNfe::Autorizada,
            'cstat' => 100,
            'protocolo' => '133260000000001',
            'xml_autorizado' => base64_encode('<nfeProc/>'),
            'transmitida_em' => now(),
        ]);
    }
}
