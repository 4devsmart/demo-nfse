<?php

declare(strict_types=1);

namespace App\Filament\Resources\Notas\Pages;

use App\Actions\Notas\AlterarNota;
use App\Actions\Notas\GerarDps;
use App\Domain\Enums\StatusNota;
use App\Filament\Resources\Notas\Acoes\AcoesDeEmissao;
use App\Filament\Resources\Notas\NotaResource;
use App\Filament\Suporte\OperacaoFiscal;
use App\Models\Nota;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;

class EditNota extends EditRecord
{
    private bool $salvou = false;

    protected static string $resource = NotaResource::class;

    public function getTitle(): string
    {
        return $this->obterNota()->identificacao();
    }

    /**
     * Na rejeitada, o que o provedor apontou fica à vista enquanto se corrige:
     * é a lista do que mudar. Ao salvar, as mensagens saem junto com a DPS
     * recusada, e só voltariam numa nova recusa.
     */
    public function getSubheading(): ?string
    {
        $nota = $this->obterNota();

        if ($nota->status === StatusNota::Rascunho) {
            return null;
        }

        $descarte = __('Alterar os dados descarta a DPS já montada: ela descreve a nota anterior. A série e o número continuam os mesmos.');
        $motivos = $nota->mensagensDoProvedor()->emLinhas();

        if (! $nota->status->pedeCorrecao() || $motivos === '') {
            return $descarte;
        }

        return __('O provedor recusou: :motivos', ['motivos' => $motivos]).' '.$descarte;
    }

    /**
     * @return array<Action>
     */
    protected function getFormActions(): array
    {
        return [
            $this->getSaveFormAction(),
            $this->salvarEGerarDpsAction(),
            $this->getCancelFormAction(),
        ];
    }

    /**
     * Salvar e montar a DPS de novo numa ação só: é o que quem corrige uma
     * rejeição quer fazer em seguida. A geração continua sendo a chamada
     * `POST /v1/nfse/xml`, à parte da transmissão, para conferir o XML antes
     * de qualquer byte sair.
     */
    protected function salvarEGerarDpsAction(): Action
    {
        return Action::make('salvarEGerarDps')
            ->label(__('Salvar e gerar a DPS'))
            ->icon(Heroicon::OutlinedDocumentText)
            ->color('gray')
            ->action(function (GerarDps $gerar): void {
                $this->salvou = false;
                $this->save(shouldRedirect: false, shouldSendSavedNotification: false);

                if (! $this->foiSalvo()) {
                    return;
                }

                $nota = $this->obterNota()->refresh();

                OperacaoFiscal::executar(
                    fn () => $gerar->executar($nota),
                    fn () => AcoesDeEmissao::avisarDpsMontada($nota->refresh()),
                );

                $this->redirect($this->getRedirectUrl());
            });
    }

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()->outlined(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        assert($record instanceof Nota);

        return app(AlterarNota::class)->executar($record, $data);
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

    /**
     * `getRecord()` é declarado como Model porque a página base serve a
     * qualquer recurso. Aqui sabemos qual é, e `assert` deixa isso escrito.
     */
    private function obterNota(): Nota
    {
        $registro = $this->getRecord();
        assert($registro instanceof Nota);

        return $registro;
    }
}
