<?php

declare(strict_types=1);

namespace App\Filament\Resources\Nfes\Acoes;

use App\Actions\Nfe\CancelarNfe;
use App\Actions\Nfe\EnviarCartaDeCorrecao;
use App\Domain\Enums\TipoDeEventoNfe;
use App\Domain\Nfe\ImpedimentosDaNfe;
use App\Filament\Schemas\Campos;
use App\Filament\Suporte\Arquivo;
use App\Filament\Suporte\OperacaoFiscal;
use App\Models\EventoDaNfe;
use App\Models\Nfe;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Os eventos da NF-e autorizada: cancelar e corrigir por carta. O que vale
 * para os dois (o texto, o aviso do desfecho) vem dos mesmos lugares que a
 * NFS-e usa.
 */
final class AcoesDeEventoDaNfe
{
    /** `POST /v1/nfe/eventos/cancelamento`, dentro do prazo da SEFAZ. */
    public static function cancelar(): Action
    {
        $tipo = TipoDeEventoNfe::Cancelamento;

        $acao = Action::make('cancelar')
            ->label(__('Cancelar NF-e'))
            ->icon(Heroicon::OutlinedArchiveBoxXMark)
            ->color('danger')
            ->visible(fn (Nfe $nfe): bool => $nfe->status->permiteEventos())
            ->modalHeading(__('Cancelar a NF-e'))
            ->modalDescription(__('Envia o evento de cancelamento à SEFAZ, com o protocolo da autorização. O prazo é dela, em geral 24 horas; fora dele a recusa diz o motivo.'))
            ->modalSubmitActionLabel(__('Cancelar a NF-e'))
            ->schema([Campos::textoDoEvento('texto', __('Justificativa'), $tipo->tamanhoMaximoDoTexto())])
            ->action(fn (Nfe $nfe, array $data, CancelarNfe $cancelar) => OperacaoFiscal::executar(
                fn () => OperacaoFiscal::avisarRespostaDaSefaz(
                    $cancelar->executar($nfe, (string) $data['texto']),
                    aoRegistrar: __('NF-e cancelada'),
                    aoRecusar: __('Cancelamento recusado'),
                ),
            ));

        return OperacaoFiscal::bloqueadaQuando($acao, fn (ImpedimentosDaNfe $impedimentos): ?string => $impedimentos->paraCancelar());
    }

    /**
     * `POST /v1/nfe/eventos/carta-correcao`. Cada carta substitui a anterior,
     * então o campo já vem com o texto da que vale: corrige-se em cima dele.
     */
    public static function cartaDeCorrecao(): Action
    {
        $tipo = TipoDeEventoNfe::CartaDeCorrecao;

        $acao = Action::make('cartaDeCorrecao')
            ->label(__('Carta de correção'))
            ->icon(Heroicon::OutlinedPencilSquare)
            ->color('gray')
            ->visible(fn (Nfe $nfe): bool => $nfe->status->permiteEventos())
            ->modalHeading(fn (Nfe $nfe): string => __('Carta de correção nº :sequencia', ['sequencia' => $nfe->proximaSequenciaDaCarta()]))
            ->modalDescription(__('Não corrige valor, imposto, remetente, destinatário nem data. A carta nova substitui as anteriores: escreva a correção inteira, com o que ainda vale das outras.'))
            ->modalSubmitActionLabel(__('Enviar carta'))
            ->fillForm(fn (Nfe $nfe): array => ['texto' => ($nfe->cartaEmDuvida() ?? $nfe->cartaVigente())?->texto])
            ->schema([Campos::textoDoEvento('texto', __('Correção'), $tipo->tamanhoMaximoDoTexto())->rows(5)])
            ->action(fn (Nfe $nfe, array $data, EnviarCartaDeCorrecao $enviar) => OperacaoFiscal::executar(
                fn () => OperacaoFiscal::avisarRespostaDaSefaz(
                    $enviar->executar($nfe, (string) $data['texto']),
                    aoRegistrar: __('Carta de correção registrada'),
                    aoRecusar: __('Carta de correção recusada'),
                ),
            ));

        return OperacaoFiscal::bloqueadaQuando($acao, fn (ImpedimentosDaNfe $impedimentos): ?string => $impedimentos->paraCorrigir());
    }

    /**
     * O procEventoNFe registrado do tipo, para o grupo "Baixar XML". Do
     * cancelamento há um; da carta, a que vale.
     */
    public static function xmlDoEvento(TipoDeEventoNfe $tipo, string $rotulo): Action
    {
        $evento = static fn (Nfe $nfe): ?EventoDaNfe => $nfe->eventosRegistrados($tipo)->filter->temXml()->sortByDesc('sequencia')->first();

        return Action::make("xmlDoEvento{$tipo->value}")
            ->label($rotulo)
            ->icon(Heroicon::OutlinedArrowDownTray)
            ->visible(fn (Nfe $nfe): bool => $evento($nfe) instanceof EventoDaNfe)
            ->action(function (Nfe $nfe) use ($evento): ?StreamedResponse {
                $registrado = $evento($nfe);

                return $registrado === null ? null : Arquivo::doBase64($registrado->xml, $registrado->nomeDoArquivo());
            });
    }
}
