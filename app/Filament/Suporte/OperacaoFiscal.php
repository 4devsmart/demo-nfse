<?php

declare(strict_types=1);

namespace App\Filament\Suporte;

use App\Domain\Enums\DesfechoNaSefaz;
use App\Domain\Nfe\ImpedimentosDaNfe;
use App\Domain\Notas\ImpedimentosDaNota;
use App\Fiscal\Excecoes\DesfechoIndeterminado;
use App\Fiscal\Excecoes\FalhaFiscal;
use App\Fiscal\Respostas\EventoRegistrado;
use App\Fiscal\Respostas\NotaDoEvento;
use App\Fiscal\Respostas\RespostaCrua;
use App\Models\EventoDaNfe;
use App\Models\Inutilizacao;
use App\Models\Manifestacao;
use App\Models\Nfe;
use App\Models\Nota;
use Closure;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Throwable;

/**
 * O que toda ação fiscal na tela precisa fazer igual: bloquear com um motivo
 * legível, executar, e transformar o desfecho em aviso.
 */
final class OperacaoFiscal
{
    private const LIMITE_DO_RETORNO_CRU = 400;

    /**
     * Desabilita a ação quando há impedimento e mostra o motivo no tooltip.
     * O botão continua na tela: ação que some deixa quem opera procurando o
     * que não há.
     *
     * Serve à NFS-e e à NF-e: cada uma traz os seus impedimentos, e a frase
     * que bloqueia é a mesma que o caso de uso lança.
     *
     * @param  (Closure(ImpedimentosDaNota): ?string)|(Closure(ImpedimentosDaNfe): ?string)  $impedimento
     */
    public static function bloqueadaQuando(Action $acao, Closure $impedimento): Action
    {
        return $acao
            ->disabled(fn (Nota|Nfe $record): bool => $impedimento($record->impedimentos()) !== null)
            ->tooltip(fn (Nota|Nfe $record): ?string => $impedimento($record->impedimentos()));
    }

    /**
     * Executa e avisa. O desfecho indeterminado tem tratamento próprio porque
     * ele é o único que NÃO autoriza repetir.
     *
     * @param  callable(): mixed  $chamada  o que a ação faz; o retorno é ignorado
     * @param  (callable(): mixed)|null  $aoConcluir  só roda se nada foi lançado
     */
    public static function executar(callable $chamada, ?callable $aoConcluir = null): void
    {
        $concluiu = self::obter(static function () use ($chamada): bool {
            $chamada();

            return true;
        });

        if ($concluiu === true && $aoConcluir !== null) {
            $aoConcluir();
        }
    }

    /**
     * Como `executar`, para quem precisa do que a chamada devolveu: um
     * documento para baixar, uma resposta para mostrar. Na falha, o aviso já
     * saiu e o retorno é `null`.
     *
     * @template T
     *
     * @param  callable(): T  $chamada
     * @return T|null
     */
    public static function obter(callable $chamada): mixed
    {
        try {
            return $chamada();
        } catch (DesfechoIndeterminado $falha) {
            self::avisarDesfechoIndeterminado($falha);
        } catch (Throwable $falha) {
            self::avisarFalha($falha);
        }

        return null;
    }

    /**
     * O estado em que a nota ficou depois de transmitir, com o que o provedor
     * respondeu.
     */
    public static function avisarDesfechoDaNota(Nota $nota): void
    {
        // Lote em processamento não é sucesso nem recusa: o aviso diz o que
        // fazer, e não pinta de vermelho um envio que chegou.
        if ($nota->status->aguardaLote()) {
            Notification::make()
                ->info()
                ->title($nota->status->getLabel())
                ->body(__(':passo Protocolo :protocolo.', ['passo' => $nota->status->proximoPasso(), 'protocolo' => $nota->protocolo]))
                ->persistent()
                ->send();

            return;
        }

        self::avisarDesfecho($nota->status->getColor() === 'success' ? 'success' : 'danger', $nota->status->getLabel(), $nota->mensagensDoProvedor()->emLinhas() ?: $nota->identificacao());
    }

    /**
     * O estado em que a NF-e ficou depois de falar com a SEFAZ, com o cStat e
     * o motivo. Em processamento o aviso é informativo, como o lote da NFS-e.
     */
    public static function avisarDesfechoDaNfe(Nfe $nfe): void
    {
        self::avisarDesfecho(
            match ($nfe->status->getColor()) {
                'success' => 'success',
                'info' => 'info',
                default => 'danger',
            },
            $nfe->status->getLabel(),
            implode("\n", array_filter([$nfe->mensagensDaSefaz()->emLinhas(), $nfe->status->proximoPasso()])) ?: $nfe->identificacao(),
        );
    }

    /**
     * O desfecho de um evento da NF-e, de uma manifestação ou de uma
     * inutilização. Sem resposta
     * não é erro de tela: nestes pedidos repetir é seguro, e o aviso diz isso,
     * ao contrário da transmissão, em que repetir duplicaria.
     */
    public static function avisarRespostaDaSefaz(EventoDaNfe|Inutilizacao|Manifestacao $registro, string $aoRegistrar, string $aoRecusar): void
    {
        $desfecho = $registro->desfecho;

        Notification::make()
            ->status(match ($desfecho) {
                DesfechoNaSefaz::Registrado => 'success',
                DesfechoNaSefaz::Rejeitado => 'danger',
                DesfechoNaSefaz::Indeterminado => 'warning',
            })
            ->title(match ($desfecho) {
                DesfechoNaSefaz::Registrado => $aoRegistrar,
                DesfechoNaSefaz::Rejeitado => $aoRecusar,
                DesfechoNaSefaz::Indeterminado => __('A SEFAZ não respondeu'),
            })
            ->body(match ($desfecho) {
                DesfechoNaSefaz::Registrado => __('Protocolo :protocolo. :motivo', ['protocolo' => $registro->protocolo ?? '—', 'motivo' => $registro->motivo]),
                DesfechoNaSefaz::Rejeitado => "{$registro->cstat} — {$registro->motivo}",
                DesfechoNaSefaz::Indeterminado => __('O pedido pode ter chegado. Aqui repetir é seguro: o que já foi registrado volta como duplicidade, sem registrar de novo.'),
            })
            ->persistent()
            ->send();
    }

    /**
     * Consultas devolvem o retorno da biblioteca sem reinterpretação: o formato
     * varia por provedor. Mostrar cru é honesto, inventar estrutura não seria.
     *
     * O corpo do aviso é renderizado como HTML (`str($body)->sanitizeHtml()` no
     * Filament), e no Padrão Nacional o retorno traz a NFS-e inteira depois de
     * `XmlRetorno=`. Sem escapar, o sanitizador comia o XML tag por tag e a
     * consulta bem-sucedida aparecia terminando em `XmlRetorno=` e mais nada:
     * o operador via vazio onde o provedor tinha respondido o documento todo.
     */
    public static function avisarRetornoCru(RespostaCrua $resposta): void
    {
        Notification::make()
            ->status($resposta->foiSucesso() ? 'success' : 'warning')
            ->title(__('Retorno do provedor (código :codigo)', ['codigo' => $resposta->codigo]))
            ->body(e(str($resposta->resposta)->limit(self::LIMITE_DO_RETORNO_CRU)->toString()))
            ->persistent()
            ->send();
    }

    /**
     * Diz qual nota o evento atingiu, tambem na recusa: "ja esta cancelada" sem
     * dizer de qual nota deixa quem opera sem saber o que conferir.
     *
     * A recusa por nota ja cancelada sai como aviso, e nao como erro: nada foi
     * registrado agora, mas a nota existe cancelada no provedor. A nota daqui
     * nao muda; quem decide o que fazer e quem opera.
     */
    public static function avisarEvento(EventoRegistrado $evento, string $aoConcluir, string $aoRecusar): void
    {
        $jaCancelada = $evento->recusouPorJaEstarCancelada();

        Notification::make()
            ->status(match (true) {
                $evento->foiConcluido() => 'success',
                $jaCancelada => 'warning',
                default => 'danger',
            })
            ->title(match (true) {
                $evento->foiConcluido() => $aoConcluir,
                $jaCancelada => __('A nota já estava cancelada no provedor'),
                default => $aoRecusar,
            })
            ->body(implode("\n", array_filter([
                $evento->nfse?->emLinha(),
                $evento->foiConcluido() && $evento->substituta instanceof NotaDoEvento
                    ? __('Substituta: :nota', ['nota' => $evento->substituta->emLinha()])
                    : null,
                $evento->mensagens->emLinhas() ?: __('Protocolo :protocolo', ['protocolo' => $evento->protocolo]),
            ])))
            ->persistent()
            ->send();
    }

    /**
     * Vale para toda rota que grava documento fiscal. O caminho de volta vem
     * do código da falha, que nomeia a consulta de cada documento.
     */
    private static function avisarDesfechoIndeterminado(DesfechoIndeterminado $falha): void
    {
        Notification::make()
            ->warning()
            ->persistent()
            ->title(__('Desfecho indeterminado'))
            ->body(__('O documento PODE ter sido registrado. :oQueFazer :resumo', [
                'oQueFazer' => $falha->oQueFazer(),
                'resumo' => $falha->resumo(),
            ]))
            ->send();
    }

    /**
     * @param  'success'|'info'|'danger'  $tom
     */
    private static function avisarDesfecho(string $tom, ?string $titulo, string $corpo): void
    {
        Notification::make()
            ->status($tom)
            ->title($titulo)
            ->body($corpo)
            ->persistent()
            ->send();
    }

    private static function avisarFalha(Throwable $falha): void
    {
        Notification::make()
            ->danger()
            ->persistent()
            ->title(__('A chamada não passou'))
            ->body($falha instanceof FalhaFiscal ? self::corpoDaFalha($falha) : $falha->getMessage())
            ->send();
    }

    /**
     * O resumo diz o que houve; a linha seguinte diz o que fazer, que é a
     * pergunta de quem está com a nota parada.
     *
     * `oQueFazer()` responde por código. Código que esta versão não conhece
     * fica sem orientação própria, e aí vale o lado seguro: repetir uma
     * transmissão que chegou duplicaria documento fiscal, e o custo de
     * consultar antes é um clique.
     */
    private static function corpoDaFalha(FalhaFiscal $falha): string
    {
        $orientacao = $falha->oQueFazer() ?: __('Não repita sem antes consultar o documento no provedor.');

        return $falha->resumo()."\n".$orientacao;
    }
}
