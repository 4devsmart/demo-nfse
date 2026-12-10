<?php

declare(strict_types=1);

namespace App\Consultas;

use App\Domain\Enums\FinalidadeDaNfe;
use App\Domain\Enums\TipoDeOperacaoNfe;
use App\Models\NaturezaDeOperacao;

/**
 * As naturezas de operação para o formulário da NF-e.
 */
final readonly class NaturezasDaNfe
{
    /**
     * @return array<int, string>
     */
    public function opcoes(): array
    {
        return NaturezaDeOperacao::query()->orderBy('descricao')->pluck('descricao', 'id')->all();
    }

    /**
     * As naturezas de uma finalidade, para a nota derivada.
     *
     * @return array<int, string>
     */
    public function opcoesDe(FinalidadeDaNfe $finalidade): array
    {
        return NaturezaDeOperacao::query()->where('finalidade', $finalidade)->orderBy('id')->pluck('descricao', 'id')->all();
    }

    /** A venda: a primeira natureza de saída normal. */
    public function padrao(): ?int
    {
        $id = NaturezaDeOperacao::query()
            ->where('finalidade', FinalidadeDaNfe::Normal)
            ->where('tipo', TipoDeOperacaoNfe::Saida)
            ->orderBy('id')
            ->value('id');

        return $id === null ? null : (int) $id;
    }

    public function finalidadeDe(mixed $id): ?FinalidadeDaNfe
    {
        $natureza = is_scalar($id) && filled($id) ? NaturezaDeOperacao::query()->find($id) : null;

        return $natureza instanceof NaturezaDeOperacao ? $natureza->finalidade : null;
    }

    public function exigir(mixed $id): NaturezaDeOperacao
    {
        return NaturezaDeOperacao::query()->whereKey(is_scalar($id) ? $id : null)->firstOrFail();
    }
}
