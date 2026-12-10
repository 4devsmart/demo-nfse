<?php

declare(strict_types=1);

namespace App\Filament\Resources\RegrasTributarias\Tables;

use App\Models\RegraTributaria;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class RegrasTributariasTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->deferLoading()
            ->defaultSort('nome')
            ->striped()
            ->emptyStateIcon(Heroicon::OutlinedScale)
            ->emptyStateHeading(__('Nenhuma regra tributária'))
            ->emptyStateDescription(__('Cada produto da NF-e tributa por uma regra: CSOSN no Simples, CST no regime normal.'))
            ->emptyStateActions([
                CreateAction::make()->label(__('Cadastrar regra')),
            ])
            ->columns([
                TextColumn::make('nome')->label(__('Regra'))->searchable()->sortable(),

                TextColumn::make('icms')
                    ->label(__('ICMS'))
                    ->badge()
                    ->color(fn (RegraTributaria $regra): string => $regra->tributacao()->doSimplesNacional() ? 'info' : 'warning')
                    ->state(fn (RegraTributaria $regra): string => $regra->tributacao()->rotulo()),

                TextColumn::make('resumo')
                    ->label(__('O que destaca'))
                    ->state(fn (RegraTributaria $regra): string => self::resumo($regra))
                    ->color('gray'),

                TextColumn::make('produtos_count')->label(__('Produtos'))->counts('produtos')->alignCenter(),
            ])
            ->recordActions([
                EditAction::make()->label(__('Abrir')),
            ]);
    }

    /** Os impostos que a regra destaca, em poucas palavras: "ICMS 18% · ST · IPI 5%". */
    private static function resumo(RegraTributaria $regra): string
    {
        $tributacao = $regra->tributacao();

        return implode(' · ', array_filter([
            $tributacao->destacaIcms() ? 'ICMS '.$tributacao->aliquotaIcms.'%' : null,
            $tributacao->temSubstituicao() ? 'ST' : null,
            $tributacao->admiteDifal() && $tributacao->aliquotaIcmsDestino > 0 ? 'DIFAL' : null,
            $tributacao->cstIpi?->tributa() === true ? 'IPI '.$tributacao->aliquotaIpi.'%' : null,
            $tributacao->aliquotaPis > 0 ? 'PIS/COFINS' : null,
        ])) ?: (string) __('Sem destaque');
    }
}
