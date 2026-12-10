<?php

declare(strict_types=1);

namespace App\Filament\Resources\Produtos;

use App\Filament\Resources\Produtos\Pages\CreateProduto;
use App\Filament\Resources\Produtos\Pages\EditProduto;
use App\Filament\Resources\Produtos\Pages\ListProdutos;
use App\Filament\Resources\Produtos\Schemas\ProdutoForm;
use App\Filament\Resources\Produtos\Tables\ProdutosTable;
use App\Filament\Suporte\GrupoDoMenu;
use App\Models\Produto;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

/**
 * As mercadorias que a NF-e vende, com a classificação fiscal pronta. O item
 * da nota copia o produto: mudar o cadastro depois não reescreve nota antiga.
 */
class ProdutoResource extends Resource
{
    protected static ?string $model = Produto::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCube;

    protected static ?int $navigationSort = 30;

    protected static ?string $recordTitleAttribute = 'descricao';

    public static function getNavigationGroup(): GrupoDoMenu
    {
        return GrupoDoMenu::Cadastros;
    }

    public static function getModelLabel(): string
    {
        return __('produto');
    }

    public static function getPluralModelLabel(): string
    {
        return __('produtos');
    }

    /**
     * @return array<int, string>
     */
    public static function getGloballySearchableAttributes(): array
    {
        return ['codigo', 'descricao', 'ncm', 'gtin'];
    }

    public static function form(Schema $schema): Schema
    {
        return ProdutoForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ProdutosTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListProdutos::route('/'),
            'create' => CreateProduto::route('/novo'),
            'edit' => EditProduto::route('/{record}/editar'),
        ];
    }
}
