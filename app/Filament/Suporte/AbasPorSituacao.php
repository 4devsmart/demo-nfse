<?php

declare(strict_types=1);

namespace App\Filament\Suporte;

use BackedEnum;
use Closure;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Illuminate\Database\Eloquent\Builder;

/**
 * As abas da lista de documentos, uma por situação, cada uma com a contagem:
 * dá para ver o que está pendente sem abrir. Serve à NFS-e e à NF-e.
 */
final class AbasPorSituacao
{
    /**
     * @template TSituacao of BackedEnum&HasLabel&HasColor&HasIcon
     *
     * @param  list<TSituacao>  $situacoes
     * @param  Closure(TSituacao): int  $quantidadePor
     * @return array<string, Tab>
     */
    public static function montar(array $situacoes, int $total, Closure $quantidadePor): array
    {
        $abas = ['todas' => Tab::make(__('Todas'))->badge($total)];

        foreach ($situacoes as $situacao) {
            $quantidade = $quantidadePor($situacao);

            $abas[(string) $situacao->value] = Tab::make($situacao->getLabel())
                ->icon($situacao->getIcon())
                ->badge($quantidade > 0 ? $quantidade : null)
                ->badgeColor($situacao->getColor())
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', $situacao));
        }

        return $abas;
    }
}
