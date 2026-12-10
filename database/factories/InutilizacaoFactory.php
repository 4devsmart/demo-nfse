<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Enums\Ambiente;
use App\Domain\Enums\DesfechoNaSefaz;
use App\Models\Empresa;
use App\Models\Inutilizacao;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Inutilizacao>
 */
class InutilizacaoFactory extends Factory
{
    protected $model = Inutilizacao::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'empresa_id' => Empresa::factory()->optanteDoSimples(),
            'ambiente' => Ambiente::Homologacao,
            'serie' => '1',
            'numero_inicial' => 10,
            'numero_final' => 12,
            'justificativa' => 'Numeração pulada por falha no sistema.',
            'desfecho' => DesfechoNaSefaz::Registrado,
            'cstat' => 102,
            'motivo' => 'Inutilizacao de numero homologado',
            'protocolo' => '133260000000077',
            'xml' => base64_encode('<procInutNFe/>'),
        ];
    }
}
