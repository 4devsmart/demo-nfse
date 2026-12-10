<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Enums\FinalidadeDaNfe;
use App\Domain\Enums\TipoDeOperacaoNfe;
use Database\Factories\NaturezaDeOperacaoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * O que a NF-e é: o texto do natOp, a finalidade, entrada ou saída e, quando a
 * operação tem um, o CFOP de todos os itens (dentro do estado; fora dele, a
 * nota troca o primeiro dígito).
 *
 * @property int $id
 * @property string $descricao
 * @property FinalidadeDaNfe $finalidade
 * @property TipoDeOperacaoNfe $tipo
 * @property string|null $cfop
 */
#[Fillable(['descricao', 'finalidade', 'tipo', 'cfop'])]
class NaturezaDeOperacao extends Model
{
    /** @use HasFactory<NaturezaDeOperacaoFactory> */
    use HasFactory;

    protected $table = 'naturezas_de_operacao';

    protected function casts(): array
    {
        return [
            'finalidade' => FinalidadeDaNfe::class,
            'tipo' => TipoDeOperacaoNfe::class,
        ];
    }

    /** @return HasMany<Nfe, $this> */
    public function nfes(): HasMany
    {
        return $this->hasMany(Nfe::class);
    }

    /**
     * Os campos que a nota copia da natureza. Na finalidade normal a nota
     * não cita outra: as chaves de uma natureza anterior saem.
     *
     * @return array<string, mixed>
     */
    public function paraNfe(): array
    {
        return [
            'natureza_de_operacao_id' => $this->id,
            'natureza_operacao' => $this->descricao,
            'finalidade' => $this->finalidade,
            'tipo_operacao' => $this->tipo,
            ...($this->finalidade->exigeReferencia() ? [] : ['notas_referenciadas' => null]),
        ];
    }

    /**
     * Os campos da natureza escolhida no formulário, ou nada sem escolha.
     *
     * @return array<string, mixed>
     */
    public static function camposDaEscolhida(mixed $id): array
    {
        $natureza = is_scalar($id) && filled($id) ? self::query()->find($id) : null;

        return $natureza instanceof self ? $natureza->paraNfe() : [];
    }

    public function impedimentoParaApagar(): ?string
    {
        return $this->nfes()->exists() ? (string) __('Há NF-e com esta natureza: ela fica para a história da nota.') : null;
    }
}
