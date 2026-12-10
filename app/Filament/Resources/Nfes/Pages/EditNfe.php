<?php

declare(strict_types=1);

namespace App\Filament\Resources\Nfes\Pages;

use App\Actions\Nfe\AlterarNfe;
use App\Actions\Nfe\GerarXmlDaNfe;
use App\Domain\Enums\StatusNfe;
use App\Filament\Resources\Nfes\Acoes\AcoesDaNfe;
use App\Filament\Resources\Nfes\NfeResource;
use App\Filament\Suporte\OperacaoFiscal;
use App\Models\ItemDaNfe;
use App\Models\Nfe;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;

/**
 * Onde a rejeitada se corrige: os mesmos dados, o que a SEFAZ apontou à
 * vista, e o XML gerado de novo com a mesma série e número.
 */
class EditNfe extends EditRecord
{
    private bool $salvou = false;

    protected static string $resource = NfeResource::class;

    public function getTitle(): string
    {
        return $this->obterNfe()->identificacao();
    }

    public function getSubheading(): ?string
    {
        $nfe = $this->obterNfe();

        if ($nfe->status === StatusNfe::Rascunho) {
            return null;
        }

        $descarte = __('Alterar os dados descarta o XML e a chave já gerados: eles descrevem a nota anterior. A série e o número continuam os mesmos.');
        $motivos = $nfe->mensagensDaSefaz()->emLinhas();

        return $nfe->status->pedeCorrecao() && $motivos !== ''
            ? __('A SEFAZ recusou: :motivos', ['motivos' => $motivos]).' '.$descarte
            : $descarte;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        return [
            ...$data,
            'itens' => $this->obterNfe()->itens->map(fn (ItemDaNfe $item): array => [
                'produto_id' => $item->produto_id,
                'quantidade' => $item->quantidade,
                'valor_unitario' => $item->valor_unitario,
            ])->all(),
        ];
    }

    /**
     * @return array<Action>
     */
    protected function getFormActions(): array
    {
        return [
            $this->getSaveFormAction(),
            $this->salvarEGerarXmlAction(),
            $this->getCancelFormAction(),
        ];
    }

    protected function salvarEGerarXmlAction(): Action
    {
        return Action::make('salvarEGerarXml')
            ->label(__('Salvar e gerar o XML'))
            ->icon(Heroicon::OutlinedDocumentText)
            ->color('gray')
            ->action(function (GerarXmlDaNfe $gerar): void {
                $this->salvou = false;
                $this->save(shouldRedirect: false, shouldSendSavedNotification: false);

                if (! $this->foiSalvo()) {
                    return;
                }

                $nfe = $this->obterNfe()->refresh();

                OperacaoFiscal::executar(
                    fn () => $gerar->executar($nfe),
                    fn () => AcoesDaNfe::avisarXmlGerado($nfe->refresh()),
                );

                $this->redirect($this->getRedirectUrl());
            });
    }

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->outlined()
                ->visible(fn (Nfe $record): bool => $record->status === StatusNfe::Rascunho),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        assert($record instanceof Nfe);

        return app(AlterarNfe::class)->executar($record, $data);
    }

    /**
     * O `save()` do Filament engole o `Halt` de um hook e volta sem erro: a
     * geração só segue se o registro foi mesmo gravado.
     */
    protected function afterSave(): void
    {
        $this->salvou = true;
    }

    private function foiSalvo(): bool
    {
        return $this->salvou;
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('view', ['record' => $this->getRecord()]);
    }

    private function obterNfe(): Nfe
    {
        $registro = $this->getRecord();
        assert($registro instanceof Nfe);

        return $registro;
    }
}
