<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Enums\DesfechoNaSefaz;
use App\Domain\Enums\TipoDeEventoNfe;
use App\Models\EventoDaNfe;
use App\Models\Nfe;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Uma carta de correção registrada numa NF-e autorizada.
 *
 * @extends Factory<EventoDaNfe>
 */
class EventoDaNfeFactory extends Factory
{
    protected $model = EventoDaNfe::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'nfe_id' => Nfe::factory()->autorizada(),
            'tipo' => TipoDeEventoNfe::CartaDeCorrecao,
            'sequencia' => 1,
            'texto' => 'Onde se lê caneta azul, leia-se caneta preta.',
            'desfecho' => DesfechoNaSefaz::Registrado,
            'cstat' => 135,
            'motivo' => 'Evento registrado e vinculado a NF-e',
            'protocolo' => '133260000000099',
            'xml' => base64_encode('<procEventoNFe/>'),
        ];
    }
}
