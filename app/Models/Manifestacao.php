<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Enums\DesfechoNaSefaz;
use App\Domain\Enums\TipoDeManifestacao;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Uma manifestação do emitente sobre NF-e de terceiro, pela chave.
 *
 * @property int $id
 * @property int $empresa_id
 * @property string $chave
 * @property TipoDeManifestacao $tipo
 * @property string|null $justificativa
 * @property DesfechoNaSefaz $desfecho
 * @property int|null $cstat
 * @property string|null $motivo
 * @property string|null $protocolo
 * @property string|null $xml
 * @property-read Empresa $empresa
 */
#[Fillable(['chave', 'tipo', 'justificativa', 'desfecho', 'cstat', 'motivo', 'protocolo', 'xml'])]
class Manifestacao extends Model
{
    protected $table = 'manifestacoes';

    protected function casts(): array
    {
        return [
            'tipo' => TipoDeManifestacao::class,
            'desfecho' => DesfechoNaSefaz::class,
            'cstat' => 'integer',
        ];
    }

    /** @return BelongsTo<Empresa, $this> */
    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class);
    }
}
