<?php

declare(strict_types=1);

namespace App\Filament\Resources\Nfes;

use App\Consultas\ResumoDeNfes;
use App\Filament\Resources\Nfes\Pages\CreateNfe;
use App\Filament\Resources\Nfes\Pages\EditNfe;
use App\Filament\Resources\Nfes\Pages\ListNfes;
use App\Filament\Resources\Nfes\Pages\ViewNfe;
use App\Filament\Resources\Nfes\Schemas\NfeForm;
use App\Filament\Resources\Nfes\Schemas\NfeInfolist;
use App\Filament\Resources\Nfes\Tables\NfesTable;
use App\Filament\Suporte\GrupoDoMenu;
use App\Models\Nfe;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class NfeResource extends Resource
{
    protected static ?string $model = Nfe::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShoppingBag;

    protected static ?int $navigationSort = 10;

    protected static ?string $slug = 'nfes';

    public static function getNavigationGroup(): GrupoDoMenu
    {
        return GrupoDoMenu::Nfe;
    }

    public static function getModelLabel(): string
    {
        return __('NF-e');
    }

    public static function getPluralModelLabel(): string
    {
        return __('notas de venda');
    }

    public static function getNavigationBadge(): ?string
    {
        $pendentes = app(ResumoDeNfes::class)->precisamDeAtencao();

        return $pendentes > 0 ? (string) $pendentes : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'danger';
    }

    public static function form(Schema $schema): Schema
    {
        return NfeForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return NfeInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return NfesTable::configure($table);
    }

    public static function canEdit(Model $record): bool
    {
        assert($record instanceof Nfe);

        return $record->status->permiteEditar();
    }

    public static function getPages(): array
    {
        return [
            'index' => ListNfes::route('/'),
            'create' => CreateNfe::route('/nova'),
            'view' => ViewNfe::route('/{record}'),
            'edit' => EditNfe::route('/{record}/editar'),
        ];
    }
}
