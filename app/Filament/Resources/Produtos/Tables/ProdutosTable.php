<?php

declare(strict_types=1);

namespace App\Filament\Resources\Produtos\Tables;

use App\Models\Produto;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Support\Enums\FontFamily;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ProdutosTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->deferLoading()
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('regraTributaria'))
            ->defaultSort('descricao')
            ->striped()
            ->persistSearchInSession()
            ->emptyStateIcon(Heroicon::OutlinedCube)
            ->emptyStateHeading(__('Nenhum produto cadastrado'))
            ->emptyStateDescription(__('A NF-e vende produtos: cadastre ao menos um com NCM e CFOP.'))
            ->emptyStateActions([
                CreateAction::make()->label(__('Cadastrar produto')),
            ])
            ->columns([
                TextColumn::make('descricao')
                    ->label(__('Produto'))
                    ->searchable(['descricao', 'codigo'])
                    ->sortable()
                    ->description(fn (Produto $produto): string => $produto->codigo),

                TextColumn::make('ncm')->label(__('NCM'))->fontFamily(FontFamily::Mono)->searchable(),

                TextColumn::make('cfop')->label(__('CFOP'))->fontFamily(FontFamily::Mono),

                TextColumn::make('regraTributaria.nome')->label(__('Regra tributária'))->badge()->color('gray'),

                TextColumn::make('preco')
                    ->label(__('Preço'))
                    ->money('BRL')
                    ->alignEnd()
                    ->sortable(),

                TextColumn::make('itens_vendidos_count')
                    ->label(__('Vendas'))
                    ->counts('itensVendidos')
                    ->alignCenter()
                    ->toggleable(),
            ])
            ->recordActions([
                EditAction::make()->label(__('Abrir')),
            ]);
    }
}
