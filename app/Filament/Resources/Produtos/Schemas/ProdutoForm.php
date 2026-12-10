<?php

declare(strict_types=1);

namespace App\Filament\Resources\Produtos\Schemas;

use App\Domain\Enums\OrigemDaMercadoria;
use App\Filament\Schemas\Campos;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class ProdutoForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                self::identificacao(),
                self::classificacao(),
            ]);
    }

    private static function identificacao(): Section
    {
        return Section::make(__('Identificação'))
            ->icon(Heroicon::OutlinedCube)
            ->description(__('Como o produto aparece no item da NF-e e no DANFE.'))
            ->aside()
            ->columns(12)
            ->schema([
                TextInput::make('codigo')
                    ->label(__('Código'))
                    ->required()
                    ->maxLength(60)
                    ->unique()
                    ->columnSpan(4),

                TextInput::make('descricao')
                    ->label(__('Descrição'))
                    ->required()
                    ->maxLength(120)
                    ->columnSpan(8),

                TextInput::make('unidade')
                    ->label(__('Unidade'))
                    ->placeholder('UN')
                    ->default('UN')
                    ->required()
                    ->maxLength(6)
                    ->columnSpan(4),

                Campos::dinheiro('preco', __('Preço de venda'))
                    ->required()
                    ->columnSpan(4),

                TextInput::make('gtin')
                    ->label(__('GTIN (código de barras)'))
                    ->placeholder(__('Em branco sai "SEM GTIN"'))
                    ->regex('/^(\d{8}|\d{12,14})$/')
                    ->columnSpan(4),
            ]);
    }

    /**
     * O que a SEFAZ confere no item. O imposto vem da regra tributária; o CFOP
     * é o da venda dentro do estado, e a nota o troca para o interestadual
     * sozinha.
     */
    private static function classificacao(): Section
    {
        return Section::make(__('Classificação fiscal'))
            ->icon(Heroicon::OutlinedScale)
            ->description(__('NCM, CFOP e a regra tributária. O CFOP é o da venda dentro do estado (5xxx): para outro estado a NF-e usa o 6xxx correspondente.'))
            ->aside()
            ->columns(12)
            ->schema([
                TextInput::make('ncm')
                    ->label(__('NCM'))
                    ->required()
                    ->length(8)
                    ->regex('/^\d{8}$/')
                    ->columnSpan(4),

                TextInput::make('cest')
                    ->label(__('CEST'))
                    ->regex('/^\d{7}$/')
                    ->helperText(__('Só para mercadoria sujeita a substituição tributária.'))
                    ->columnSpan(4),

                TextInput::make('cfop')
                    ->label(__('CFOP'))
                    ->default('5102')
                    ->required()
                    ->regex('/^5\d{3}$/')
                    ->validationMessages(['regex' => __('Informe o CFOP de venda dentro do estado, que começa por 5.')])
                    ->columnSpan(4),

                Select::make('origem')
                    ->label(__('Origem da mercadoria'))
                    ->options(OrigemDaMercadoria::class)
                    ->default(OrigemDaMercadoria::Nacional)
                    ->selectablePlaceholder(false)
                    ->native(false)
                    ->required()
                    ->columnSpan(6),

                Select::make('regra_tributaria_id')
                    ->label(__('Regra tributária'))
                    ->relationship('regraTributaria', 'nome')
                    ->helperText(__('CSOSN ou CST do ICMS, alíquotas, ST, IPI e PIS/COFINS. O item da nota copia a regra na venda.'))
                    ->searchable()
                    ->preload()
                    ->native(false)
                    ->required()
                    ->columnSpan(6),
            ]);
    }
}
