<?php

declare(strict_types=1);

namespace App\Filament\Resources\RegrasTributarias;

use App\Filament\Resources\RegrasTributarias\Pages\CreateRegraTributaria;
use App\Filament\Resources\RegrasTributarias\Pages\EditRegraTributaria;
use App\Filament\Resources\RegrasTributarias\Pages\ListRegrasTributarias;
use App\Filament\Resources\RegrasTributarias\Schemas\RegraTributariaForm;
use App\Filament\Resources\RegrasTributarias\Tables\RegrasTributariasTable;
use App\Filament\Suporte\GrupoDoMenu;
use App\Models\RegraTributaria;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

/**
 * As regras tributárias da NF-e: o cadastro que torna a tributação um
 * parâmetro, e não código.
 */
class RegraTributariaResource extends Resource
{
    protected static ?string $model = RegraTributaria::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedScale;

    protected static ?int $navigationSort = 60;

    protected static ?string $recordTitleAttribute = 'nome';

    protected static ?string $slug = 'regras-tributarias';

    public static function getNavigationGroup(): GrupoDoMenu
    {
        return GrupoDoMenu::Nfe;
    }

    public static function getModelLabel(): string
    {
        return __('regra tributária');
    }

    public static function getPluralModelLabel(): string
    {
        return __('regras tributárias');
    }

    public static function form(Schema $schema): Schema
    {
        return RegraTributariaForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return RegrasTributariasTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListRegrasTributarias::route('/'),
            'create' => CreateRegraTributaria::route('/nova'),
            'edit' => EditRegraTributaria::route('/{record}/editar'),
        ];
    }
}
