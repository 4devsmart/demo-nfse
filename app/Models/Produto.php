<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Enums\OrigemDaMercadoria;
use Database\Factories\ProdutoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A mercadoria vendida na NF-e. O item da nota copia estes campos na venda.
 *
 * @property int $id
 * @property string $codigo o cProd, código interno do emitente
 * @property string $descricao
 * @property string $ncm 8 dígitos
 * @property string|null $cest
 * @property string|null $gtin código de barras; vazio vira SEM GTIN
 * @property string $unidade
 * @property string $preco
 * @property OrigemDaMercadoria $origem
 * @property string $cfop o da venda dentro do estado; fora dele, o 5 vira 6
 * @property int $regra_tributaria_id
 * @property-read RegraTributaria $regraTributaria
 */
#[Fillable(['codigo', 'descricao', 'ncm', 'cest', 'gtin', 'unidade', 'preco', 'origem', 'cfop', 'regra_tributaria_id'])]
class Produto extends Model
{
    /** @use HasFactory<ProdutoFactory> */
    use HasFactory;

    protected $table = 'produtos';

    protected function casts(): array
    {
        return [
            'preco' => 'decimal:4',
            'origem' => OrigemDaMercadoria::class,
        ];
    }

    /** @return BelongsTo<RegraTributaria, $this> */
    public function regraTributaria(): BelongsTo
    {
        return $this->belongsTo(RegraTributaria::class);
    }

    /** @return HasMany<ItemDaNfe, $this> */
    public function itensVendidos(): HasMany
    {
        return $this->hasMany(ItemDaNfe::class);
    }

    /**
     * Os campos que o item da nota copia, como estão agora: os parâmetros
     * fiscais vêm da regra, normalizados.
     *
     * @return array<string, mixed>
     */
    public function paraItem(): array
    {
        return [
            'produto_id' => $this->getKey(),
            'codigo' => $this->codigo,
            'descricao' => $this->descricao,
            'ncm' => $this->ncm,
            'cest' => $this->cest,
            'gtin' => $this->gtin,
            'unidade' => $this->unidade,
            'origem' => $this->origem,
            'cfop' => $this->cfop,
            'parametros' => $this->regraTributaria->tributacao()->paraArray(),
            'valor_unitario' => $this->preco,
        ];
    }
}
