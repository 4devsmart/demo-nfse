<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Enums\DesfechoNaSefaz;
use App\Domain\Enums\TipoDeEventoNfe;
use Database\Factories\EventoDaNfeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Uma tentativa de evento numa NF-e: cancelamento ou carta de correção. O
 * procEventoNFe da registrada se guarda junto com o nfeProc.
 *
 * @property int $id
 * @property int $nfe_id
 * @property TipoDeEventoNfe $tipo
 * @property int $sequencia
 * @property string $texto
 * @property DesfechoNaSefaz $desfecho
 * @property int|null $cstat
 * @property string|null $motivo
 * @property string|null $protocolo
 * @property string|null $registrado_em
 * @property string|null $xml
 * @property-read Nfe $nfe
 */
#[Fillable(['tipo', 'sequencia', 'texto', 'desfecho', 'cstat', 'motivo', 'protocolo', 'registrado_em', 'xml'])]
class EventoDaNfe extends Model
{
    /** @use HasFactory<EventoDaNfeFactory> */
    use HasFactory;

    protected $table = 'eventos_da_nfe';

    protected function casts(): array
    {
        return [
            'tipo' => TipoDeEventoNfe::class,
            'desfecho' => DesfechoNaSefaz::class,
            'sequencia' => 'integer',
            'cstat' => 'integer',
        ];
    }

    /** @return BelongsTo<Nfe, $this> */
    public function nfe(): BelongsTo
    {
        return $this->belongsTo(Nfe::class);
    }

    public function temXml(): bool
    {
        return filled($this->xml);
    }

    public function nomeDoArquivo(): string
    {
        return "{$this->nfe->chave}-{$this->tipo->value}-{$this->sequencia}-procEventoNFe.xml";
    }
}
