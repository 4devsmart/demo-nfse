<?php

declare(strict_types=1);

namespace App\Filament\Resources\Inutilizacoes;

use App\Filament\Resources\Inutilizacoes\Pages\ListInutilizacoes;
use App\Filament\Resources\Inutilizacoes\Tables\InutilizacoesTable;
use App\Filament\Suporte\GrupoDoMenu;
use App\Models\Inutilizacao;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

/**
 * As faixas de numeração da NF-e inutilizadas. Só lista e cria: inutilização
 * registrada não se desfaz nem se edita.
 */
class InutilizacaoResource extends Resource
{
    protected static ?string $model = Inutilizacao::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedNoSymbol;

    protected static ?int $navigationSort = 20;

    protected static ?string $slug = 'inutilizacoes';

    public static function getNavigationGroup(): GrupoDoMenu
    {
        return GrupoDoMenu::Nfe;
    }

    public static function getModelLabel(): string
    {
        return __('inutilização');
    }

    public static function getPluralModelLabel(): string
    {
        return __('inutilizações');
    }

    public static function table(Table $table): Table
    {
        return InutilizacoesTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListInutilizacoes::route('/'),
        ];
    }
}
