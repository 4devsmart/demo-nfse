<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Actions\Nfe\LerDistribuicaoDaNfe;
use App\Actions\Nfe\ManifestarNfe;
use App\Consultas\ManifestacoesDoEmitente;
use App\Domain\Enums\TipoDeManifestacao;
use App\Filament\Schemas\Campos;
use App\Filament\Suporte\GrupoDoMenu;
use App\Filament\Suporte\OperacaoFiscal;
use App\Filament\Suporte\PaginaDaFilaDfe;
use App\Fiscal\Pedidos\PerguntaADistribuicao;
use App\Fiscal\Respostas\DocumentoDistribuido;
use App\Fiscal\Respostas\LoteDeDocumentos;
use App\Models\Empresa;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;

/**
 * A distribuição DF-e da NF-e (`POST /v1/nfe/distribuicao`): as notas que
 * fornecedores emitiram contra o emitente. Até a ciência vem só o resumo
 * (`resNFe`); manifestada a ciência ou a confirmação, a nota inteira
 * (`procNFe`) aparece numa leitura seguinte.
 */
class FilaDfeNfe extends PaginaDaFilaDfe
{
    /** Os tipos de documento que são uma nota, e portanto se manifestam. */
    private const TIPOS_DE_NOTA = ['resNFe', 'procNFe'];

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInboxStack;

    protected static ?int $navigationSort = 40;

    protected static ?string $slug = 'fila-dfe-nfe';

    public static function getNavigationGroup(): GrupoDoMenu
    {
        return GrupoDoMenu::Nfe;
    }

    public function getTitle(): string
    {
        return __('Fila DF-e da NF-e');
    }

    public function getSubheading(): string
    {
        return __('As NF-e emitidas contra o emitente, como destinatário, e os eventos delas. Com nada novo, a SEFAZ pede uma hora antes da próxima pergunta.');
    }

    protected function camposDoPedido(): array
    {
        return [
            TextInput::make('chave')
                ->label(__('Ou uma nota pela chave'))
                ->helperText(__('Preenchida, a leitura traz os documentos desta NF-e em vez da página do NSU.'))
                ->length(44)
                ->regex('/^\d{44}$/'),
        ];
    }

    protected function lerAPartirDe(Empresa $empresa, int $nsu): LoteDeDocumentos
    {
        $chave = (string) ($this->data['chave'] ?? '');

        return app(LerDistribuicaoDaNfe::class)->executar(
            $empresa,
            $chave !== '' ? PerguntaADistribuicao::daChave($chave) : PerguntaADistribuicao::depoisDoNsu($nsu),
        );
    }

    /** A distribuição da NF-e busca um documento pelo NSU, sem ler a página. */
    protected function buscarDocumento(Empresa $empresa, int $nsu): ?DocumentoDistribuido
    {
        return app(LerDistribuicaoDaNfe::class)->executar($empresa, PerguntaADistribuicao::doNsu($nsu))->comNsu($nsu);
    }

    protected function colunasDaLinha(): array
    {
        return [
            TextColumn::make('manifestacao')
                ->label(__('Manifestação'))
                ->badge()
                ->formatStateUsing(fn (?string $state): string => TipoDeManifestacao::tryFrom((string) $state)?->getLabel() ?? '—')
                ->color(fn (?string $state): string => TipoDeManifestacao::tryFrom((string) $state)?->getColor() ?? 'gray')
                ->placeholder('—'),
        ];
    }

    protected function detalhesDasLinhas(array $documentos): array
    {
        $manifestadas = app(ManifestacoesDoEmitente::class)->registradasPorChave(
            $this->data['empresa_id'] ?? null,
            array_values(array_unique(array_map(static fn (DocumentoDistribuido $documento): string => $documento->chave, $documentos))),
        );

        $detalhes = [];

        foreach ($documentos as $documento) {
            $detalhes[$documento->nsu] = ['manifestacao' => ($manifestadas[$documento->chave] ?? null)?->value];
        }

        return $detalhes;
    }

    protected function acoesDaLinha(): array
    {
        return [$this->manifestarAction()];
    }

    /**
     * `POST /v1/nfe/eventos/manifestacao`, assinada pelo emitente como
     * destinatário. Depois da ciência ou da confirmação, a nota inteira vem
     * na próxima leitura.
     */
    private function manifestarAction(): Action
    {
        return Action::make('manifestar')
            ->label(__('Manifestar'))
            ->icon(Heroicon::OutlinedHandRaised)
            ->color('gray')
            ->visible(fn (array $record): bool => in_array($record['tipo'], self::TIPOS_DE_NOTA, true))
            ->modalHeading(__('Manifestação do destinatário'))
            ->modalDescription(fn (array $record): string => __('Chave :chave. A manifestação é assinada com o certificado do emitente e fica registrada no Ambiente Nacional.', ['chave' => $record['chave']]))
            ->schema([
                Radio::make('tipo')
                    ->label(__('Manifestação'))
                    ->options(TipoDeManifestacao::class)
                    ->default(TipoDeManifestacao::Ciencia)
                    ->required()
                    ->live(),
                Campos::textoDoEvento('justificativa', __('Por que a operação não aconteceu'))
                    ->visible(fn (Get $get): bool => $get->enum('tipo', TipoDeManifestacao::class, isNullable: true)?->exigeJustificativa() ?? false),
            ])
            ->action(function (array $record, array $data, ManifestarNfe $manifestar): void {
                $tipo = $data['tipo'] instanceof TipoDeManifestacao ? $data['tipo'] : TipoDeManifestacao::from((string) $data['tipo']);

                OperacaoFiscal::executar(
                    fn () => OperacaoFiscal::avisarRespostaDaSefaz(
                        $manifestar->executar($this->emitente(), (string) $record['chave'], $tipo, $data['justificativa'] ?? null),
                        aoRegistrar: __('Manifestação registrada'),
                        aoRecusar: __('Manifestação recusada'),
                    ),
                    fn () => $this->marcarManifestada((string) $record['chave'], $tipo),
                );
            });
    }

    /** A coluna se atualiza sem reler a fila: reler à toa gasta a cota da SEFAZ. */
    private function marcarManifestada(string $chave, TipoDeManifestacao $tipo): void
    {
        $registrada = app(ManifestacoesDoEmitente::class)->registradasPorChave($this->data['empresa_id'] ?? null, [$chave])[$chave] ?? null;

        if ($registrada !== $tipo) {
            return;
        }

        foreach ($this->documentos as $nsu => $linha) {
            if ($linha['chave'] === $chave) {
                $this->documentos[$nsu]['manifestacao'] = $tipo->value;
            }
        }
    }
}
