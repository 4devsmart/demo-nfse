<?php

declare(strict_types=1);

namespace App\Filament\Resources\Nfes\Schemas;

use App\Consultas\NaturezasDaNfe;
use App\Consultas\ProdutosAVenda;
use App\Domain\Enums\MeioDePagamento;
use App\Domain\Enums\ModalidadeDeFrete;
use App\Domain\Enums\PresencaDoComprador;
use App\Filament\Schemas\Campos;
use App\Filament\Schemas\SeletorDeEmitente;
use App\Filament\Schemas\SeletorDeTomador;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

/**
 * A NF-e de venda do Simples. O formulário pede só o que é escolha de quem
 * vende: o que o leiaute deriva (CFOP interestadual, rateio de frete e
 * desconto, totais, consumidor final) o `ConstrutorNfe` deriva.
 */
class NfeForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                self::partes(),
                self::itens(),
                self::entregaEPagamento(),
            ]);
    }

    private static function partes(): Section
    {
        $naturezas = app(NaturezasDaNfe::class);

        return Section::make(__('Partes e operação'))
            ->icon(Heroicon::OutlinedUsers)
            ->description(__('Quem vende, quem compra e o que é a operação. A UF das duas partes decide se a venda é interestadual.'))
            ->aside()
            ->columns(12)
            ->schema([
                SeletorDeEmitente::campo()
                    ->disabledOn('edit')
                    ->columnSpan(6),

                SeletorDeTomador::campo()
                    ->label(__('Destinatário'))
                    ->columnSpan(6),

                Select::make('natureza_de_operacao_id')
                    ->label(__('Natureza da operação'))
                    ->options(fn (): array => $naturezas->opcoes())
                    ->default(fn (): ?int => $naturezas->padrao())
                    ->helperText(__('Decide a finalidade, se é entrada ou saída e, na devolução, o CFOP dos itens.'))
                    ->selectablePlaceholder(false)
                    ->native(false)
                    ->required()
                    ->live()
                    ->columnSpan(6),

                Select::make('presenca')
                    ->label(__('Presença do comprador'))
                    ->options(PresencaDoComprador::class)
                    ->default(PresencaDoComprador::Presencial)
                    ->selectablePlaceholder(false)
                    ->native(false)
                    ->required()
                    ->columnSpan(6),

                Repeater::make('notas_referenciadas')
                    ->label(__('NF-e referenciadas'))
                    ->helperText(__('A chave da nota que esta devolve, complementa ou ajusta.'))
                    ->simple(
                        TextInput::make('chave')
                            ->required()
                            ->length(44)
                            ->regex('/^\d{44}$/')
                            ->placeholder(__('44 dígitos')),
                    )
                    ->minItems(1)
                    ->defaultItems(1)
                    ->addActionLabel(__('Citar outra nota'))
                    ->visible(fn (Get $get): bool => $naturezas->finalidadeDe($get('natureza_de_operacao_id'))?->exigeReferencia() === true)
                    ->columnSpan(12),
            ]);
    }

    /**
     * O item copia o produto ao salvar; o preço vem do cadastro e pode ser
     * mudado aqui. A ordem da lista é o nItem do XML.
     */
    private static function itens(): Section
    {
        $produtos = app(ProdutosAVenda::class);

        return Section::make(__('Itens'))
            ->icon(Heroicon::OutlinedCube)
            ->description(__('Os produtos vendidos. NCM, CFOP e a regra tributária vêm do cadastro de cada um.'))
            ->aside()
            ->schema([
                Repeater::make('itens')
                    ->hiddenLabel()
                    ->minItems(1)
                    ->defaultItems(1)
                    ->reorderable()
                    ->addActionLabel(__('Adicionar item'))
                    ->columns(12)
                    ->schema([
                        Select::make('produto_id')
                            ->label(__('Produto'))
                            ->required()
                            ->searchable()
                            ->native(false)
                            ->options(fn (): array => $produtos->procurar())
                            ->getSearchResultsUsing(fn (string $search): array => $produtos->procurar($search))
                            ->getOptionLabelUsing(fn (mixed $value): ?string => $produtos->rotuloDe(is_scalar($value) ? (string) $value : null))
                            ->live()
                            ->afterStateUpdated(fn (mixed $state, Set $set) => $set('valor_unitario', Campos::comoMoeda($produtos->precoDe(is_scalar($state) ? (string) $state : null))))
                            ->columnSpan(6),

                        TextInput::make('quantidade')
                            ->label(__('Quantidade'))
                            ->numeric()
                            ->minValue(0.0001)
                            ->default(1)
                            ->required()
                            ->columnSpan(2),

                        Campos::dinheiro('valor_unitario', __('Valor unitário'))
                            ->required()
                            ->rule(Campos::valorMinimo(0.01, __('O item precisa de valor.')))
                            ->columnSpan(4),
                    ]),
            ]);
    }

    private static function entregaEPagamento(): Section
    {
        return Section::make(__('Entrega e pagamento'))
            ->icon(Heroicon::OutlinedTruck)
            ->description(__('Frete e desconto entram no total e se rateiam pelos itens. Sem pagamento, a nota declara valor pago zero.'))
            ->aside()
            ->columns(12)
            ->schema([
                Select::make('modalidade_frete')
                    ->label(__('Frete'))
                    ->options(ModalidadeDeFrete::class)
                    ->default(ModalidadeDeFrete::SemFrete)
                    ->selectablePlaceholder(false)
                    ->native(false)
                    ->required()
                    ->columnSpan(6),

                Select::make('meio_pagamento')
                    ->label(__('Meio de pagamento'))
                    ->options(MeioDePagamento::class)
                    ->default(MeioDePagamento::Pix)
                    ->selectablePlaceholder(false)
                    ->native(false)
                    ->required()
                    ->columnSpan(6),

                Campos::dinheiro('valor_frete', __('Valor do frete'))->columnSpan(6),

                Campos::dinheiro('valor_desconto', __('Desconto'))->columnSpan(6),

                Textarea::make('informacoes_complementares')
                    ->label(__('Informações complementares'))
                    ->helperText(__('Para o optante do Simples, o aviso da LC 123 já vai na frente deste texto.'))
                    ->maxLength(2000)
                    ->rows(3)
                    ->columnSpan(12),
            ]);
    }
}
