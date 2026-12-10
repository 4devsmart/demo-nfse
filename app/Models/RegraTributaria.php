<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Nfe\Tributacao;
use Database\Factories\RegraTributariaFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Uma regra tributária da NF-e. Os parâmetros são os de `Tributacao`, no
 * formato da coluna: o produto aponta para a regra, e o item copia os
 * parâmetros na venda.
 *
 * @property int $id
 * @property string $nome
 * @property array<string, mixed> $parametros
 */
#[Fillable(['nome', 'parametros'])]
class RegraTributaria extends Model
{
    /** @use HasFactory<RegraTributariaFactory> */
    use HasFactory;

    protected $table = 'regras_tributarias';

    /**
     * Grava os parâmetros normalizados: os que a regra não usa saem com o
     * padrão, e um conjunto sem código do ICMS é recusado antes do banco.
     */
    protected static function booted(): void
    {
        static::saving(function (self $regra): void {
            $regra->parametros = $regra->tributacao()->paraArray();
        });
    }

    protected function casts(): array
    {
        return ['parametros' => 'array'];
    }

    /** @return HasMany<Produto, $this> */
    public function produtos(): HasMany
    {
        return $this->hasMany(Produto::class);
    }

    public function tributacao(): Tributacao
    {
        return Tributacao::doArray($this->parametros);
    }

    /** Produto que aponta para a regra a segura: o item novo copiaria nada. */
    public function impedimentoParaApagar(): ?string
    {
        return $this->produtos()->exists() ? (string) __('Há produto com esta regra. Troque a regra dele antes.') : null;
    }
}
