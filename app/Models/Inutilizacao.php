<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Enums\Ambiente;
use App\Domain\Enums\DesfechoNaSefaz;
use Database\Factories\InutilizacaoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Uma faixa de numeração da NF-e declarada à SEFAZ como não usada.
 *
 * @property int $id
 * @property int $empresa_id
 * @property Ambiente $ambiente
 * @property string $serie
 * @property int $numero_inicial
 * @property int $numero_final
 * @property int|null $ano
 * @property string $justificativa
 * @property DesfechoNaSefaz $desfecho
 * @property int|null $cstat
 * @property string|null $motivo
 * @property string|null $protocolo
 * @property string|null $xml
 * @property Carbon $created_at
 * @property-read Empresa $empresa
 */
#[Fillable(['empresa_id', 'ambiente', 'serie', 'numero_inicial', 'numero_final', 'ano', 'justificativa', 'desfecho', 'cstat', 'motivo', 'protocolo', 'xml'])]
class Inutilizacao extends Model
{
    /** @use HasFactory<InutilizacaoFactory> */
    use HasFactory;

    protected $table = 'inutilizacoes';

    protected function casts(): array
    {
        return [
            'ambiente' => Ambiente::class,
            'desfecho' => DesfechoNaSefaz::class,
            'numero_inicial' => 'integer',
            'numero_final' => 'integer',
            'ano' => 'integer',
            'cstat' => 'integer',
        ];
    }

    /** @return BelongsTo<Empresa, $this> */
    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class);
    }

    public function faixa(): string
    {
        return $this->numero_inicial === $this->numero_final
            ? "{$this->serie}/{$this->numero_inicial}"
            : "{$this->serie}/{$this->numero_inicial}–{$this->numero_final}";
    }

    public function temXml(): bool
    {
        return filled($this->xml);
    }
}
