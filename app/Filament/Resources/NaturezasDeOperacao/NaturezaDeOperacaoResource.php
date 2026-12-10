<?php

declare(strict_types=1);

namespace App\Filament\Resources\NaturezasDeOperacao;

use App\Domain\Enums\FinalidadeDaNfe;
use App\Domain\Enums\TipoDeOperacaoNfe;
use App\Filament\Resources\NaturezasDeOperacao\Pages\ManageNaturezasDeOperacao;
use App\Filament\Suporte\GrupoDoMenu;
use App\Models\NaturezaDeOperacao;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontFamily;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * O que cada NF-e é: venda, devolução, complemento, ajuste. A natureza decide
 * o natOp, o finNFe, o tpNF e, quando tem um, o CFOP de todos os itens.
 */
class NaturezaDeOperacaoResource extends Resource
{
    protected static ?string $model = NaturezaDeOperacao::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    protected static ?int $navigationSort = 70;

    protected static ?string $recordTitleAttribute = 'descricao';

    protected static ?string $slug = 'naturezas-de-operacao';

    public static function getNavigationGroup(): GrupoDoMenu
    {
        return GrupoDoMenu::Nfe;
    }

    public static function getModelLabel(): string
    {
        return __('natureza de operação');
    }

    public static function getPluralModelLabel(): string
    {
        return __('naturezas de operação');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(12)
            ->components([
                TextInput::make('descricao')
                    ->label(__('Natureza da operação (natOp)'))
                    ->required()
                    ->maxLength(60)
                    ->unique()
                    ->columnSpan(12),

                Select::make('finalidade')
                    ->label(__('Finalidade'))
                    ->options(FinalidadeDaNfe::class)
                    ->default(FinalidadeDaNfe::Normal)
                    ->helperText(__('Fora da normal, a nota cita a chave da que a origina.'))
                    ->selectablePlaceholder(false)
                    ->native(false)
                    ->required()
                    ->columnSpan(6),

                Radio::make('tipo')
                    ->label(__('Tipo'))
                    ->options(TipoDeOperacaoNfe::class)
                    ->default(TipoDeOperacaoNfe::Saida)
                    ->inline()
                    ->required()
                    ->live()
                    ->columnSpan(6),

                TextInput::make('cfop')
                    ->label(__('CFOP de todos os itens'))
                    ->helperText(__('O da operação dentro do estado; fora dele, a nota troca o primeiro dígito. Em branco, cada item usa o CFOP do produto.'))
                    ->regex(fn (Get $get): string => self::tipoEscolhido($get) === TipoDeOperacaoNfe::Entrada ? '/^1\d{3}$/' : '/^5\d{3}$/')
                    ->validationMessages(['regex' => __('Na entrada o CFOP começa por 1; na saída, por 5.')])
                    ->columnSpan(12),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->deferLoading()
            ->defaultSort('descricao')
            ->striped()
            ->columns([
                TextColumn::make('descricao')->label(__('Natureza'))->searchable()->sortable(),
                TextColumn::make('finalidade')->label(__('Finalidade'))->badge()->color('gray'),
                TextColumn::make('tipo')->label(__('Tipo'))->badge()->color('gray'),
                TextColumn::make('cfop')->label(__('CFOP'))->fontFamily(FontFamily::Mono)->placeholder(__('o do produto')),
                TextColumn::make('nfes_count')->label(__('NF-e'))->counts('nfes')->alignCenter(),
            ])
            ->recordActions([
                EditAction::make()->label(__('Abrir')),
                DeleteAction::make()
                    ->disabled(fn (NaturezaDeOperacao $record): bool => $record->impedimentoParaApagar() !== null)
                    ->tooltip(fn (NaturezaDeOperacao $record): ?string => $record->impedimentoParaApagar()),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageNaturezasDeOperacao::route('/'),
        ];
    }

    private static function tipoEscolhido(Get $get): TipoDeOperacaoNfe
    {
        $tipo = $get('tipo');

        return $tipo instanceof TipoDeOperacaoNfe ? $tipo : (TipoDeOperacaoNfe::tryFrom((int) $tipo) ?? TipoDeOperacaoNfe::Saida);
    }
}
