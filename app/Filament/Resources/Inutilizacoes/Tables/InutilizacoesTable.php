<?php

declare(strict_types=1);

namespace App\Filament\Resources\Inutilizacoes\Tables;

use App\Filament\Suporte\Arquivo;
use App\Models\Inutilizacao;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InutilizacoesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->deferLoading()
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('empresa'))
            ->defaultSort('created_at', 'desc')
            ->striped()
            ->emptyStateIcon(Heroicon::OutlinedNoSymbol)
            ->emptyStateHeading(__('Nenhuma faixa inutilizada'))
            ->emptyStateDescription(__('Número que pulou (nota rejeitada e abandonada, falha na numeração) se declara à SEFAZ como não usado.'))
            ->columns([
                TextColumn::make('numero_inicial')
                    ->label(__('Faixa'))
                    ->formatStateUsing(fn (Inutilizacao $inutilizacao): string => $inutilizacao->faixa())
                    ->description(fn (Inutilizacao $inutilizacao): string => $inutilizacao->empresa->razao_social),
                TextColumn::make('desfecho')->label(__('Desfecho'))->badge(),
                TextColumn::make('motivo')
                    ->label(__('SEFAZ'))
                    ->formatStateUsing(fn (Inutilizacao $inutilizacao): string => trim("{$inutilizacao->cstat} {$inutilizacao->motivo}"))
                    ->wrap(),
                TextColumn::make('protocolo')->label(__('Protocolo'))->placeholder('—')->copyable(),
                TextColumn::make('justificativa')->label(__('Justificativa'))->limit(50)->toggleable(),
                TextColumn::make('ambiente')->label(__('Ambiente'))->badge()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')->label(__('Pedida em'))->dateTime('d/m/Y H:i'),
            ])
            ->recordActions([
                Action::make('xml')
                    ->label(__('procInutNFe'))
                    ->icon(Heroicon::OutlinedArrowDownTray)
                    ->visible(fn (Inutilizacao $inutilizacao): bool => $inutilizacao->temXml())
                    ->action(fn (Inutilizacao $inutilizacao): StreamedResponse => Arquivo::doBase64(
                        $inutilizacao->xml,
                        "inutilizacao-{$inutilizacao->serie}-{$inutilizacao->numero_inicial}-{$inutilizacao->numero_final}.xml",
                    )),
            ]);
    }
}
