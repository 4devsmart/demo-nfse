<?php

declare(strict_types=1);

namespace App\Filament\Suporte;

use App\Consultas\EmpresasEmitentes;
use App\Filament\Schemas\SeletorDeEmitente;
use App\Fiscal\Respostas\DocumentoDistribuido;
use App\Fiscal\Respostas\LoteDeDocumentos;
use App\Models\Empresa;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontFamily;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Column;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A leitura de uma fila DF-e, página a página: a da NFS-e no ADN e a da NF-e
 * no Ambiente Nacional. O que muda entre as duas é a rota e o que cada linha
 * oferece; o cursor, a tabela e o download são estes.
 *
 * Só o que identifica o documento fica no estado da página. O XML é buscado de
 * novo na hora de baixar, pelo NSU: resposta de API não atravessa requisições.
 *
 * @property-read Schema $form
 */
abstract class PaginaDaFilaDfe extends Page implements HasTable
{
    use InteractsWithTable;

    protected string $view = 'filament.pages.fila-dfe';

    /** @var array<string, mixed> */
    public ?array $data = [];

    /** @var array<int, array<string, int|string|null>> */
    public array $documentos = [];

    public ?int $proximoNsu = null;

    /** Uma página da fila a partir do NSU, com o que o formulário pediu. */
    abstract protected function lerAPartirDe(Empresa $empresa, int $nsu): LoteDeDocumentos;

    public static function getNavigationLabel(): string
    {
        return __('Fila DF-e');
    }

    public function mount(): void
    {
        $this->form->fill(['nsu' => 0]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->statePath('data')
            ->components([
                SeletorDeEmitente::campo(),
                TextInput::make('nsu')
                    ->label(__('A partir do NSU'))
                    ->helperText(__('Lê os documentos com NSU acima deste. 0 é o começo da fila.'))
                    ->numeric()
                    ->minValue(0)
                    ->required(),
                ...$this->camposDoPedido(),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(fn (): array => $this->documentos)
            ->paginated(false)
            ->emptyStateHeading(__('Nenhum documento lido'))
            ->emptyStateDescription(__('Escolha o emitente e o NSU de partida, e leia a fila. NSU 0 é o começo.'))
            ->columns([
                TextColumn::make('nsu')->label(__('NSU')),
                TextColumn::make('tipo')->label(__('Tipo'))->badge(),
                TextColumn::make('chave')->label(__('Chave'))->copyable()->fontFamily(FontFamily::Mono),
                ...$this->colunasDaLinha(),
            ])
            ->recordActions([...$this->acoesDaLinha(), $this->baixarDocumentoAction()]);
    }

    public function lerAction(): Action
    {
        return Action::make('ler')
            ->label(__('Ler a fila'))
            ->icon(Heroicon::OutlinedInboxArrowDown)
            ->action(function (): void {
                $this->ler((int) $this->form->getState()['nsu']);
            });
    }

    public function proximaPaginaAction(): Action
    {
        return Action::make('proximaPagina')
            ->label(__('Próxima página'))
            ->icon(Heroicon::OutlinedChevronRight)
            ->color('gray')
            ->visible(fn (): bool => $this->proximoNsu !== null)
            ->action(function (): void {
                $this->ler((int) $this->proximoNsu);
            });
    }

    /**
     * Campos que o pedido de uma fila acrescenta ao emitente e ao NSU.
     *
     * @return array<Component>
     */
    protected function camposDoPedido(): array
    {
        return [];
    }

    /**
     * @return array<Column>
     */
    protected function colunasDaLinha(): array
    {
        return [];
    }

    /**
     * @return array<Action>
     */
    protected function acoesDaLinha(): array
    {
        return [];
    }

    /**
     * Mais dados de cada linha, além de NSU, tipo e chave.
     *
     * @param  list<DocumentoDistribuido>  $documentos
     * @return array<int, array<string, int|string|null>> por NSU
     */
    protected function detalhesDasLinhas(array $documentos): array
    {
        return [];
    }

    /** Por padrão, o documento de um NSU é o primeiro da página que começa logo antes dele. */
    protected function buscarDocumento(Empresa $empresa, int $nsu): ?DocumentoDistribuido
    {
        return $this->lerAPartirDe($empresa, $nsu - 1)->comNsu($nsu);
    }

    protected function emitente(): Empresa
    {
        return app(EmpresasEmitentes::class)->exigir($this->data['empresa_id'] ?? null);
    }

    /**
     * Lê uma página e guarda só a identificação de cada documento. A SEFAZ da
     * NF-e diz quando acabou e quando esperar; a da NFS-e, só com a página
     * vazia.
     */
    protected function ler(int $nsu): void
    {
        $lote = OperacaoFiscal::obter(fn (): LoteDeDocumentos => $this->lerAPartirDe($this->emitente(), $nsu));

        if ($lote === null) {
            return;
        }

        $this->data['nsu'] = $nsu;
        $detalhes = $this->detalhesDasLinhas($lote->documentos);
        $this->documentos = [];

        foreach ($lote->documentos as $documento) {
            $this->documentos[$documento->nsu] = [
                'nsu' => $documento->nsu,
                'tipo' => $documento->tipo,
                'chave' => $documento->chave,
                ...($detalhes[$documento->nsu] ?? []),
            ];
        }

        $this->proximoNsu = $lote->temMais() ? $lote->ultimoNsu($nsu) : null;

        if ($lote->foiRecusado()) {
            Notification::make()
                ->danger()
                ->title(__('A SEFAZ recusou a leitura'))
                ->body(__(':cstat — :motivo', ['cstat' => $lote->cstat, 'motivo' => $lote->motivo]))
                ->persistent()
                ->send();

            return;
        }

        if ($lote->pedeEspera()) {
            Notification::make()
                ->warning()
                ->title(__('A SEFAZ pede uma hora de espera'))
                ->body(__(':cstat — :motivo. Perguntar antes disso pode virar rejeição por consumo indevido.', ['cstat' => $lote->cstat, 'motivo' => $lote->motivo]))
                ->persistent()
                ->send();
        }
    }

    private function baixarDocumentoAction(): Action
    {
        return Action::make('baixarDocumento')
            ->label(__('Baixar XML'))
            ->icon(Heroicon::OutlinedArrowDownTray)
            ->action(function (array $record): ?StreamedResponse {
                $nsu = (int) $record['nsu'];
                $documento = OperacaoFiscal::obter(fn (): ?DocumentoDistribuido => $this->buscarDocumento($this->emitente(), $nsu));

                return $documento === null ? null : Arquivo::baixar($documento->xml, "dfe-{$documento->nsu}.xml");
            });
    }
}
