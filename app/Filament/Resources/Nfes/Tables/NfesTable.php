<?php

declare(strict_types=1);

namespace App\Filament\Resources\Nfes\Tables;

use App\Filament\Resources\Nfes\Acoes\AcoesDaNfe;
use App\Filament\Resources\Nfes\NfeResource;
use App\Models\Nfe;
use Filament\Actions\CreateAction;
use Filament\Actions\ViewAction;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class NfesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->deferLoading()
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['empresa', 'cliente', 'itens']))
            ->defaultSort('created_at', 'desc')
            ->striped()
            ->emptyStateIcon(Heroicon::OutlinedShoppingBag)
            ->emptyStateHeading(__('Nenhuma NF-e ainda'))
            ->emptyStateDescription(__('A NF-e vende mercadoria e vai à SEFAZ do estado. Cadastre um produto e abra a primeira.'))
            ->emptyStateActions([
                CreateAction::make()->label(__('Nova NF-e')),
            ])
            ->columns([
                TextColumn::make('numero')
                    ->label(__('Nota'))
                    ->formatStateUsing(fn (Nfe $nfe): string => $nfe->identificacao())
                    ->description(fn (Nfe $nfe): string => $nfe->empresa->razao_social)
                    ->sortable(),

                TextColumn::make('cliente.razao_social')
                    ->label(__('Destinatário'))
                    ->searchable(),

                TextColumn::make('total')
                    ->label(__('Total'))
                    ->state(fn (Nfe $nfe): string => (string) $nfe->valorTotal())
                    ->money('BRL')
                    ->alignEnd(),

                TextColumn::make('status')
                    ->label(__('Situação'))
                    ->badge(),

                TextColumn::make('ambiente')
                    ->label(__('Ambiente'))
                    ->badge()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('created_at')
                    ->label(__('Aberta em'))
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->toggleable(),
            ])
            ->recordUrl(fn (Nfe $nfe): string => NfeResource::getUrl('view', ['record' => $nfe]))
            ->recordActions([
                ViewAction::make()->label(__('Abrir')),
                AcoesDaNfe::danfe()->iconButton(),
            ]);
    }
}
