<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Enums\OrigemDaMercadoria;
use App\Domain\Nfe\Cfop;
use App\Domain\Nfe\Tributacao;
use App\Domain\ValueObjects\Dinheiro;
use Database\Factories\ItemDaNfeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Um item da NF-e: a cópia do produto como foi vendido, com quantidade e
 * preço. A ordem é o nItem do XML.
 *
 * @property int $id
 * @property int $nfe_id
 * @property int|null $produto_id
 * @property int $ordem
 * @property string $codigo
 * @property string $descricao
 * @property string $ncm
 * @property string|null $cest
 * @property string|null $gtin
 * @property string $unidade
 * @property OrigemDaMercadoria $origem
 * @property string $cfop
 * @property array<string, mixed> $parametros a cópia dos parâmetros da regra tributária
 * @property string $quantidade
 * @property string $valor_unitario
 * @property-read Nfe $nfe
 */
#[Fillable([
    'nfe_id', 'produto_id', 'ordem', 'codigo', 'descricao', 'ncm', 'cest', 'gtin',
    'unidade', 'origem', 'cfop', 'parametros', 'quantidade', 'valor_unitario',
])]
class ItemDaNfe extends Model
{
    /** @use HasFactory<ItemDaNfeFactory> */
    use HasFactory;

    public $timestamps = false;

    protected $table = 'itens_da_nfe';

    protected function casts(): array
    {
        return [
            'quantidade' => 'decimal:4',
            'valor_unitario' => 'decimal:4',
            'origem' => OrigemDaMercadoria::class,
            'parametros' => 'array',
        ];
    }

    /** @return BelongsTo<Nfe, $this> */
    public function nfe(): BelongsTo
    {
        return $this->belongsTo(Nfe::class);
    }

    /**
     * Quantidade vezes preço, em centavos: é o vProd do item, e a soma deles
     * é o vProd da nota.
     */
    public function valorTotal(): Dinheiro
    {
        return Dinheiro::daQuantidade((float) $this->quantidade, (float) $this->valor_unitario);
    }

    public function tributacao(): Tributacao
    {
        return Tributacao::doArray($this->parametros);
    }

    /** O CFOP que vai no XML: o do cadastro, ou o 6xxx na venda para fora do estado. */
    public function cfopDaOperacao(): string
    {
        return Cfop::daOperacao($this->cfop, $this->nfe->ehInterestadual());
    }
}
