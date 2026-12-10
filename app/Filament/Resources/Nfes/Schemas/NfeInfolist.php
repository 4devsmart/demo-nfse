<?php

declare(strict_types=1);

namespace App\Filament\Resources\Nfes\Schemas;

use App\Domain\Enums\TipoDeEventoNfe;
use App\Filament\Resources\Empresas\EmpresaResource;
use App\Filament\Resources\Nfes\Acoes\AcoesDaNfe;
use App\Filament\Resources\Nfes\NfeResource;
use App\Models\EventoDaNfe;
use App\Models\ItemDaNfe;
use App\Models\Nfe;
use Filament\Actions\Action;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontFamily;
use Filament\Support\Icons\Heroicon;

class NfeInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(12)
            ->components([
                self::proximoPasso(),

                Group::make()
                    ->columnSpan(8)
                    ->schema([self::partes(), self::itens(), self::eventos()]),

                Group::make()
                    ->columnSpan(4)
                    ->schema([self::totais(), self::naSefaz()]),
            ]);
    }

    /**
     * O que fazer agora e qual rota da API faz isso. Autorizada, o documento à
     * mão e a próxima venda.
     */
    private static function proximoPasso(): Callout
    {
        return Callout::make(fn (Nfe $nfe): string => $nfe->status->getLabel())
            ->description(fn (Nfe $nfe): string => implode(' ', array_filter([
                $nfe->status->proximoPasso(),
                $nfe->status->chamadaQueAvanca() !== null ? (string) __('Próxima chamada: :rota.', ['rota' => $nfe->status->chamadaQueAvanca()]) : null,
            ])))
            ->color(fn (Nfe $nfe): string => $nfe->status->getColor())
            ->icon(fn (Nfe $nfe): Heroicon => $nfe->status->getIcon())
            ->columnSpanFull()
            ->footerActions([
                Action::make('enviarCertificado')
                    ->label(__('Enviar certificado A1'))
                    ->icon(Heroicon::OutlinedKey)
                    ->link()
                    ->visible(fn (Nfe $nfe): bool => ! $nfe->empresa->temCertificado())
                    ->url(fn (Nfe $nfe): string => EmpresaResource::getUrl('edit', ['record' => $nfe->empresa])),

                Action::make('novaNfe')
                    ->label(__('Nova NF-e'))
                    ->icon(Heroicon::OutlinedPlus)
                    ->link()
                    ->visible(fn (Nfe $nfe): bool => $nfe->temXmlAutorizado())
                    ->url(fn (): string => NfeResource::getUrl('create')),
            ]);
    }

    private static function partes(): Section
    {
        return Section::make(__('Partes e operação'))
            ->icon(Heroicon::OutlinedUsers)
            ->columns(2)
            ->schema([
                TextEntry::make('empresa.razao_social')
                    ->label(__('Emitente'))
                    ->helperText(fn (Nfe $nfe): string => __('IE :ie · :municipio', ['ie' => $nfe->empresa->inscricao_estadual ?: '—', 'municipio' => $nfe->empresa->cidade->nomeComUf()])),
                TextEntry::make('cliente.razao_social')
                    ->label(__('Destinatário'))
                    ->helperText(fn (Nfe $nfe): string => "{$nfe->cliente->indicador_ie->getLabel()} · {$nfe->cliente->cidade->nomeComUf()}"),
                TextEntry::make('natureza_operacao')
                    ->label(__('Natureza da operação'))
                    ->helperText(fn (Nfe $nfe): string => "{$nfe->finalidade->getLabel()} · {$nfe->tipo_operacao->getLabel()}"),
                TextEntry::make('presenca')->label(__('Presença')),
                TextEntry::make('destino')
                    ->label(__('Destino'))
                    ->state(fn (Nfe $nfe): string => $nfe->ehInterestadual() ? __('Interestadual') : __('Dentro do estado')),
                TextEntry::make('notas_referenciadas')
                    ->label(__('NF-e referenciadas'))
                    ->fontFamily(FontFamily::Mono)
                    ->listWithLineBreaks()
                    ->copyable()
                    ->visible(fn (Nfe $nfe): bool => filled($nfe->notas_referenciadas)),
                TextEntry::make('informacoes_complementares')->label(__('Informações complementares'))->placeholder('—'),
            ]);
    }

    private static function itens(): Section
    {
        return Section::make(__('Itens'))
            ->icon(Heroicon::OutlinedCube)
            ->schema([
                RepeatableEntry::make('itens')
                    ->hiddenLabel()
                    ->table([
                        RepeatableEntry\TableColumn::make(__('Produto')),
                        RepeatableEntry\TableColumn::make(__('NCM')),
                        RepeatableEntry\TableColumn::make(__('CFOP')),
                        RepeatableEntry\TableColumn::make(__('ICMS')),
                        RepeatableEntry\TableColumn::make(__('Qtd.')),
                        RepeatableEntry\TableColumn::make(__('Unitário')),
                        RepeatableEntry\TableColumn::make(__('Total')),
                    ])
                    ->schema([
                        TextEntry::make('descricao'),
                        TextEntry::make('ncm')->fontFamily(FontFamily::Mono),
                        TextEntry::make('cfop')
                            ->fontFamily(FontFamily::Mono)
                            ->state(fn (ItemDaNfe $item): string => $item->cfopDaOperacao()),
                        TextEntry::make('tributacao')
                            ->badge()
                            ->color('gray')
                            ->state(fn (ItemDaNfe $item): string => $item->tributacao()->rotulo()),
                        TextEntry::make('quantidade')->numeric(locale: 'pt_BR'),
                        TextEntry::make('valor_unitario')->money('BRL'),
                        TextEntry::make('total')->money('BRL')->state(fn (ItemDaNfe $item): string => (string) $item->valorTotal()),
                    ]),
            ]);
    }

    /**
     * Toda tentativa de evento, também a recusada e a sem resposta: é o que
     * explica a sequência da próxima carta.
     */
    private static function eventos(): Section
    {
        return Section::make(__('Eventos'))
            ->icon(Heroicon::OutlinedClipboardDocumentList)
            ->visible(fn (Nfe $nfe): bool => $nfe->eventos->isNotEmpty())
            ->schema([
                RepeatableEntry::make('eventos')
                    ->hiddenLabel()
                    ->table([
                        RepeatableEntry\TableColumn::make(__('Evento')),
                        RepeatableEntry\TableColumn::make(__('Desfecho')),
                        RepeatableEntry\TableColumn::make(__('SEFAZ')),
                        RepeatableEntry\TableColumn::make(__('Texto')),
                    ])
                    ->schema([
                        TextEntry::make('tipo')
                            ->formatStateUsing(fn (EventoDaNfe $evento): string => $evento->tipo === TipoDeEventoNfe::CartaDeCorrecao
                                ? __('Carta nº :sequencia', ['sequencia' => $evento->sequencia])
                                : $evento->tipo->getLabel()),
                        TextEntry::make('desfecho')->badge(),
                        TextEntry::make('motivo')
                            ->state(fn (EventoDaNfe $evento): string => trim("{$evento->cstat} {$evento->motivo}"))
                            ->placeholder('—'),
                        TextEntry::make('texto')->limit(80)->tooltip(fn (EventoDaNfe $evento): string => $evento->texto),
                    ]),
            ]);
    }

    /** Os valores do ICMSTot que a tela mostra quando não são zero. */
    private const IMPOSTOS_DOS_TOTAIS = [
        'vICMS' => 'ICMS',
        'vFCP' => 'FCP',
        'vST' => 'ICMS-ST',
        'vFCPST' => 'FCP-ST',
        'vIPI' => 'IPI',
        'vIPIDevol' => 'IPI devolvido',
        'vPIS' => 'PIS',
        'vCOFINS' => 'COFINS',
        'vICMSUFDest' => 'DIFAL do destino',
        'vFCPUFDest' => 'FCP do destino',
    ];

    /**
     * Produtos, frete e desconto, os impostos que a nota destaca e o vNF,
     * que já soma ST e IPI.
     */
    private static function totais(): Section
    {
        return Section::make(__('Totais'))
            ->icon(Heroicon::OutlinedCalculator)
            ->schema([
                TextEntry::make('produtos')->label(__('Produtos'))->money('BRL')->state(fn (Nfe $nfe): string => (string) $nfe->valorDosProdutos()),
                TextEntry::make('valor_frete')->label(__('Frete'))->money('BRL'),
                TextEntry::make('valor_desconto')->label(__('Desconto'))->money('BRL'),
                ...array_map(
                    static fn (string $campo, string $rotulo): TextEntry => TextEntry::make("imposto_{$campo}")
                        ->label($rotulo)
                        ->money('BRL')
                        ->state(fn (Nfe $nfe): string => (string) $nfe->totalDe($campo))
                        ->visible(fn (Nfe $nfe): bool => ! $nfe->totalDe($campo)->ehZero()),
                    array_keys(self::IMPOSTOS_DOS_TOTAIS),
                    self::IMPOSTOS_DOS_TOTAIS,
                ),
                TextEntry::make('total')->label(__('Total da nota'))->weight('bold')->money('BRL')->state(fn (Nfe $nfe): string => (string) $nfe->valorTotal()),
                TextEntry::make('meio_pagamento')->label(__('Pagamento')),
                TextEntry::make('modalidade_frete')->label(__('Frete por conta')),
            ]);
    }

    /**
     * O que a API e a SEFAZ devolveram. A chave nasce na geração, antes de
     * transmitir; o protocolo, só na autorização.
     */
    private static function naSefaz(): Section
    {
        return Section::make(__('Na SEFAZ'))
            ->icon(Heroicon::OutlinedBuildingLibrary)
            ->schema([
                TextEntry::make('ambiente')->label(__('Ambiente'))->badge(),
                TextEntry::make('chave')->label(__('Chave de acesso'))->fontFamily(FontFamily::Mono)->copyable()->placeholder(__('Nasce ao gerar o XML')),
                TextEntry::make('protocolo')->label(__('Protocolo'))->fontFamily(FontFamily::Mono)->copyable()->placeholder('—'),
                TextEntry::make('cstat')->label(__('cStat'))->placeholder('—'),
                TextEntry::make('mensagens')
                    ->label(__('Retorno'))
                    ->state(fn (Nfe $nfe): string => $nfe->mensagensDaSefaz()->emLinhas())
                    ->placeholder('—'),
                TextEntry::make('transmitida_em')->label(__('Transmitida em'))->dateTime('d/m/Y H:i')->placeholder('—'),
            ])
            ->footerActions([
                AcoesDaNfe::danfe()->link(),
                AcoesDaNfe::baixarXml(),
            ]);
    }
}
