<?php

declare(strict_types=1);

namespace App\Filament\Resources\Notas\Acoes;

use App\Actions\Notas\CancelarNota;
use App\Actions\Notas\SubstituirNota;
use App\Domain\Notas\ImpedimentosDaNota;
use App\Filament\Resources\Notas\NotaResource;
use App\Filament\Schemas\Campos;
use App\Filament\Suporte\OperacaoFiscal;
use App\Fiscal\Pedidos\MotivoDoCancelamento;
use App\Models\Nota;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Support\Icons\Heroicon;

/**
 * O que fazer quando a nota saiu errada. São três respostas, e a diferença
 * entre elas é o quanto já saiu:
 *
 *   - nada saiu           → editar, e a DPS montada é descartada;
 *   - o provedor recusou  → corrigir a mesma nota, e a DPS é montada de novo;
 *   - a nota foi autorizada → cancelar, ou substituir por outra corrigida.
 */
final class AcoesDeCorrecao
{
    /**
     * Chamada única: a biblioteca não expõe o XML do evento antes de enviá-lo.
     * Se o cancelamento se perder, a recuperação é consultar a nota.
     */
    public static function cancelar(): Action
    {
        $acao = Action::make('cancelar')
            ->label(__('Cancelar nota'))
            ->icon(Heroicon::OutlinedArchiveBoxXMark)
            ->color('danger')
            ->visible(fn (Nota $nota): bool => $nota->status->permiteCancelar())
            ->schema([Campos::textoDoEvento('motivo', __('Motivo do cancelamento'))])
            ->action(fn (Nota $nota, array $data, CancelarNota $cancelar) => OperacaoFiscal::executar(
                fn () => OperacaoFiscal::avisarEvento(
                    $cancelar->executar($nota, MotivoDoCancelamento::descrito((string) $data['motivo'])),
                    aoConcluir: __('Nota cancelada'),
                    aoRecusar: __('Cancelamento recusado'),
                ),
            ));

        return OperacaoFiscal::bloqueadaQuando($acao, fn (ImpedimentosDaNota $impedimentos): ?string => $impedimentos->paraCancelar());
    }

    /**
     * Troca a nota por outra corrigida: a substituta nasce como cópia da
     * original e o evento leva as duas.
     *
     * Nenhum provedor testado oferece este webservice, o Padrão Nacional faz
     * substituição por outro caminho, que esta API não expõe. Quando a recusa
     * vem, a substituta fica como rascunho com as correções já digitadas.
     */
    public static function substituir(): Action
    {
        $acao = Action::make('substituir')
            ->label(__('Substituir'))
            ->icon(Heroicon::OutlinedArrowPathRoundedSquare)
            ->color('warning')
            ->modalHeading(__('Substituir esta NFS-e'))
            ->modalDescription(__('Emite uma nota nova referenciando esta, que passa a constar como substituída. Nem todo provedor implementa: o Padrão Nacional faz substituição por outro caminho, que esta API não expõe.'))
            ->modalSubmitActionLabel(__('Substituir'))
            ->visible(fn (Nota $nota): bool => $nota->status->permiteCancelar() && filled($nota->numero_nfse))
            ->schema([
                Campos::textoDoEvento('motivo', __('Motivo da substituição')),

                Campos::dinheiro('valor_servico', __('Valor corrigido do serviço'))
                    ->required()
                    ->default(fn (Nota $nota): string => (string) $nota->valor_servico),

                Textarea::make('descricao_servico')
                    ->label(__('Discriminação corrigida'))
                    ->required()
                    ->rows(3)
                    ->default(fn (Nota $nota): string => $nota->descricao_servico),
            ])
            ->action(fn (Nota $nota, array $data, SubstituirNota $substituir) => OperacaoFiscal::executar(
                fn () => OperacaoFiscal::avisarEvento(
                    $substituir->executar(
                        $nota,
                        [
                            'valor_servico' => $data['valor_servico'],
                            'descricao_servico' => $data['descricao_servico'],
                        ],
                        MotivoDoCancelamento::descrito((string) $data['motivo']),
                    ),
                    aoConcluir: __('Nota substituída'),
                    aoRecusar: __('Substituição recusada'),
                ),
            ));

        return OperacaoFiscal::bloqueadaQuando($acao, fn (ImpedimentosDaNota $impedimentos): ?string => $impedimentos->paraSubstituir());
    }

    /**
     * Enquanto nada saiu com sucesso, a nota ainda é um rascunho que por acaso
     * tem XML montado. Alterar descarta essa DPS: ela descreve a nota anterior.
     */
    /**
     * Fora da rejeição, editar é uma opção entre outras e fica no menu. Na
     * rejeitada ele é o próximo passo, e quem o mostra é `corrigir()`.
     */
    public static function editar(): Action
    {
        return EditAction::make()
            ->label(__('Editar'))
            ->visible(fn (Nota $nota): bool => $nota->status->permiteEditar() && ! $nota->status->pedeCorrecao());
    }

    /**
     * A rejeição pede correção, não reenvio: a DPS recusada descreve a nota
     * errada. Corrigir abre a mesma nota, com os motivos do provedor à vista,
     * e não cria outra: a série e o número continuam os dela.
     */
    public static function corrigir(): Action
    {
        return Action::make('corrigir')
            ->label(__('Corrigir'))
            ->tooltip(__('Abre esta mesma nota para ajustar o que o provedor apontou. A série e o número não mudam.'))
            ->icon(Heroicon::OutlinedPencilSquare)
            ->color('primary')
            ->url(fn (Nota $nota): string => NotaResource::getUrl('edit', ['record' => $nota]))
            ->visible(fn (Nota $nota): bool => $nota->status->pedeCorrecao());
    }
}
