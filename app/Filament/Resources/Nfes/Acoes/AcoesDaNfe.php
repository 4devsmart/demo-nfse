<?php

declare(strict_types=1);

namespace App\Filament\Resources\Nfes\Acoes;

use App\Actions\Nfe\BaixarDanfe;
use App\Actions\Nfe\ConsultarNfeNaSefaz;
use App\Actions\Nfe\EmitirNfe;
use App\Actions\Nfe\GerarXmlDaNfe;
use App\Actions\Nfe\TransmitirNfe;
use App\Domain\Enums\TipoDeEventoNfe;
use App\Domain\Nfe\ImpedimentosDaNfe;
use App\Filament\Resources\Nfes\NfeResource;
use App\Filament\Suporte\Arquivo;
use App\Filament\Suporte\OperacaoFiscal;
use App\Filament\Suporte\TextosDoEnvio;
use App\Fiscal\Traducao\MontadorDaNfe;
use App\Models\Nfe;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Todas as ações da NF-e, uma rota da API por botão. Bloqueio, execução e
 * aviso passam por `OperacaoFiscal`, como na NFS-e: o motivo de um botão
 * desabilitado é a mesma frase que o caso de uso lança.
 */
final class AcoesDaNfe
{
    /** Gera e transmite em sequência; some quando já há XML, e sobra transmitir. */
    public static function emitir(): Action
    {
        $acao = Action::make('emitir')
            ->label(__('Emitir'))
            ->icon(Heroicon::OutlinedPaperAirplane)
            ->color('primary')
            ->requiresConfirmation()
            ->modalHeading(__('Emitir a NF-e'))
            ->modalDescription(__('Gera o XML e transmite à SEFAZ do estado, em sequência. Documento fiscal não se desfaz.'))
            ->modalSubmitActionLabel(__('Emitir'))
            ->visible(fn (Nfe $nfe): bool => $nfe->status->permiteTransmitir() && ! $nfe->temXmlGerado())
            ->action(fn (Nfe $nfe, EmitirNfe $emitir) => OperacaoFiscal::executar(
                fn () => $emitir->executar($nfe),
                fn () => OperacaoFiscal::avisarDesfechoDaNfe($nfe->refresh()),
            ))
            ->successRedirectUrl(fn (Nfe $nfe): string => NfeResource::getUrl('view', ['record' => $nfe]));

        return OperacaoFiscal::bloqueadaQuando($acao, fn (ImpedimentosDaNfe $impedimentos): ?string => $impedimentos->paraEmitir());
    }

    /**
     * `POST /v1/nfe/xml` sozinho: a chave e o XML, sem certificado e sem
     * SEFAZ. É onde se confere o documento antes de qualquer byte sair.
     */
    public static function gerarXml(): Action
    {
        $acao = Action::make('gerarXml')
            ->label(__('Só gerar o XML'))
            ->icon(Heroicon::OutlinedDocumentText)
            ->color('gray')
            ->visible(fn (Nfe $nfe): bool => $nfe->status->permiteTransmitir() && ! $nfe->temXmlGerado())
            ->action(fn (Nfe $nfe, GerarXmlDaNfe $gerar) => OperacaoFiscal::executar(
                fn () => $gerar->executar($nfe),
                fn () => self::avisarXmlGerado($nfe->refresh()),
            ));

        return OperacaoFiscal::bloqueadaQuando($acao, fn (ImpedimentosDaNfe $impedimentos): ?string => $impedimentos->paraGerarXml());
    }

    /**
     * A chave que nasceu e o que as regras da biblioteca acharam do XML. É o
     * mesmo aviso na página da nota e no "Salvar e gerar o XML" da edição.
     */
    public static function avisarXmlGerado(Nfe $nfe): void
    {
        $reprovacoes = $nfe->mensagensDaSefaz()->emLinhas();

        Notification::make()
            ->status($reprovacoes === '' ? 'success' : 'warning')
            ->title($reprovacoes === '' ? __('XML gerado') : __('XML gerado, com apontamentos'))
            ->body(implode("\n", array_filter([
                __('Chave :chave. Nada foi transmitido ainda.', ['chave' => $nfe->chave]),
                $reprovacoes,
            ])))
            ->duration($reprovacoes === '' ? 6000 : null)
            ->send();
    }

    /** Assina o XML gerado e envia; na rejeitada, vira "Reenviar sem alterar". */
    public static function transmitir(): Action
    {
        $textos = static fn (Nfe $nfe): array => TextosDoEnvio::Nfe->quando($nfe->status->pedeCorrecao());

        $acao = Action::make('transmitir')
            ->label(fn (Nfe $nfe): string => $textos($nfe)['rotulo'])
            ->icon(Heroicon::OutlinedPaperAirplane)
            ->color(fn (Nfe $nfe): string => $textos($nfe)['cor'])
            ->requiresConfirmation()
            ->modalHeading(fn (Nfe $nfe): string => $textos($nfe)['titulo'])
            ->modalDescription(fn (Nfe $nfe): string => $textos($nfe)['descricao'])
            ->modalSubmitActionLabel(fn (Nfe $nfe): string => $textos($nfe)['botao'])
            ->visible(fn (Nfe $nfe): bool => $nfe->status->permiteTransmitir() && $nfe->temXmlGerado())
            ->action(fn (Nfe $nfe, TransmitirNfe $transmitir) => OperacaoFiscal::executar(
                fn () => $transmitir->executar($nfe),
                fn () => OperacaoFiscal::avisarDesfechoDaNfe($nfe->refresh()),
            ));

        return OperacaoFiscal::bloqueadaQuando($acao, fn (ImpedimentosDaNfe $impedimentos): ?string => $impedimentos->paraTransmitir());
    }

    /** A rejeitada se corrige nela mesma, com a mesma série e número. */
    public static function corrigir(): Action
    {
        return Action::make('corrigir')
            ->label(__('Corrigir'))
            ->icon(Heroicon::OutlinedPencilSquare)
            ->color('primary')
            ->visible(fn (Nfe $nfe): bool => $nfe->status->pedeCorrecao())
            ->url(fn (Nfe $nfe): string => NfeResource::getUrl('edit', ['record' => $nfe]));
    }

    public static function editar(): Action
    {
        return Action::make('edit')
            ->label(__('Editar'))
            ->icon(Heroicon::OutlinedPencil)
            ->visible(fn (Nfe $nfe): bool => $nfe->status->permiteEditar() && ! $nfe->status->pedeCorrecao())
            ->url(fn (Nfe $nfe): string => NfeResource::getUrl('edit', ['record' => $nfe]));
    }

    /**
     * `POST /v1/nfe/consulta`. Em destaque quando a nota pede (dúvida ou
     * processamento); no menu, para qualquer nota com chave.
     */
    public static function consultar(): Action
    {
        $acao = Action::make('consultar')
            ->label(__('Consultar na SEFAZ'))
            ->icon(Heroicon::OutlinedMagnifyingGlass)
            ->color(fn (Nfe $nfe): string => $nfe->status->pedeConsulta() ? 'warning' : 'gray')
            ->visible(fn (Nfe $nfe): bool => $nfe->temXmlGerado() || filled($nfe->chave))
            ->action(fn (Nfe $nfe, ConsultarNfeNaSefaz $consultar) => OperacaoFiscal::executar(
                fn () => $consultar->executar($nfe),
                fn () => OperacaoFiscal::avisarDesfechoDaNfe($nfe->refresh()),
            ));

        return OperacaoFiscal::bloqueadaQuando($acao, fn (ImpedimentosDaNfe $impedimentos): ?string => $impedimentos->paraConsultar());
    }

    /** `POST /v1/nfe/pdf`. Sem protocolo, o DANFE sai só para conferência. */
    public static function danfe(): Action
    {
        $acao = Action::make('danfe')
            ->label(fn (Nfe $nfe): string => $nfe->temXmlAutorizado() ? __('DANFE') : __('DANFE de conferência'))
            ->icon(Heroicon::OutlinedDocumentCheck)
            ->color(fn (Nfe $nfe): string => $nfe->temXmlAutorizado() ? 'primary' : 'gray')
            ->visible(fn (Nfe $nfe): bool => $nfe->temXmlAutorizado() || $nfe->temXmlGerado())
            ->action(fn (Nfe $nfe, BaixarDanfe $baixar): ?StreamedResponse => OperacaoFiscal::obter(
                fn (): StreamedResponse => Arquivo::baixar($baixar->executar($nfe)->conteudo(), "danfe-{$nfe->chave}.pdf"),
            ));

        return OperacaoFiscal::bloqueadaQuando($acao, fn (ImpedimentosDaNfe $impedimentos): ?string => $impedimentos->paraImprimir());
    }

    /** O nfeProc, o XML gerado e o procEventoNFe dos eventos registrados. */
    public static function baixarXml(): ActionGroup
    {
        return ActionGroup::make([
            Action::make('xmlAutorizado')
                ->label(__('XML autorizado (nfeProc)'))
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->visible(fn (Nfe $nfe): bool => $nfe->temXmlAutorizado())
                ->action(fn (Nfe $nfe): StreamedResponse => Arquivo::doBase64($nfe->xml_autorizado, "{$nfe->chave}-procNFe.xml")),
            Action::make('xmlGerado')
                ->label(__('XML gerado (sem assinatura)'))
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->visible(fn (Nfe $nfe): bool => $nfe->temXmlGerado())
                ->action(fn (Nfe $nfe): StreamedResponse => Arquivo::doBase64($nfe->xml_gerado, "{$nfe->chave}-nfe.xml")),
            AcoesDeEventoDaNfe::xmlDoEvento(TipoDeEventoNfe::Cancelamento, __('XML do cancelamento')),
            AcoesDeEventoDaNfe::xmlDoEvento(TipoDeEventoNfe::CartaDeCorrecao, __('XML da carta de correção vigente')),
        ])
            ->label(__('Baixar XML'))
            ->icon(Heroicon::OutlinedCodeBracketSquare)
            ->dropdown();
    }

    /**
     * O corpo exato que iria para `POST /v1/nfe/xml`, com o que o construtor
     * derivou: CFOP, rateio, totais. Abrir não envia nada.
     */
    public static function verJson(): Action
    {
        return Action::make('verJson')
            ->label(__('Ver JSON da NF-e'))
            ->icon(Heroicon::OutlinedCodeBracket)
            ->color('gray')
            ->modalHeading(__('O corpo que vai para POST /v1/nfe/xml'))
            ->modalDescription(__('Montado pelo ConstrutorNfe a partir do cadastro. Nada é enviado ao abrir esta janela.'))
            ->modalSubmitAction(false)
            ->modalCancelActionLabel(__('Fechar'))
            ->modalContent(fn (Nfe $nfe, MontadorDaNfe $montador) => view('components.fiscal.codigo', [
                'conteudo' => self::jsonDaNfe($nfe, $montador),
            ]));
    }

    private static function jsonDaNfe(Nfe $nfe, MontadorDaNfe $montador): string
    {
        try {
            return $montador->montar($nfe)->emJson();
        } catch (Throwable $falha) {
            return '// '.__('A NF-e ainda não pode ser montada:')."\n// {$falha->getMessage()}";
        }
    }
}
