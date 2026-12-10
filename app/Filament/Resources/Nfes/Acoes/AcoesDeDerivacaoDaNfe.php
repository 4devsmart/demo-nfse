<?php

declare(strict_types=1);

namespace App\Filament\Resources\Nfes\Acoes;

use App\Actions\Nfe\DerivarNfe;
use App\Consultas\NaturezasDaNfe;
use App\Domain\Enums\FinalidadeDaNfe;
use App\Domain\Nfe\ImpedimentosDaNfe;
use App\Filament\Resources\Nfes\NfeResource;
use App\Filament\Suporte\OperacaoFiscal;
use App\Models\Nfe;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Support\Icons\Heroicon;

/**
 * As notas que nascem de uma venda autorizada: a devolução e o complemento.
 * As duas abrem um rascunho que cita a chave da original e já traz os itens;
 * o que muda entre elas é a finalidade das naturezas oferecidas.
 */
final class AcoesDeDerivacaoDaNfe
{
    public static function devolver(): Action
    {
        return self::derivar(
            'devolver',
            FinalidadeDaNfe::Devolucao,
            __('Devolver'),
            Heroicon::OutlinedArrowUturnLeft,
            __('Abre uma NF-e de devolução com os itens desta, citando a chave dela. Ajuste as quantidades devolvidas antes de gerar.'),
        );
    }

    public static function complementar(): Action
    {
        return self::derivar(
            'complementar',
            FinalidadeDaNfe::Complementar,
            __('Complementar'),
            Heroicon::OutlinedPlusCircle,
            __('Abre uma NF-e complementar citando a chave desta. Deixe nos itens só o valor que faltou.'),
        );
    }

    private static function derivar(string $nome, FinalidadeDaNfe $finalidade, string $rotulo, Heroicon $icone, string $descricao): Action
    {
        $naturezas = app(NaturezasDaNfe::class);

        $acao = Action::make($nome)
            ->label($rotulo)
            ->icon($icone)
            ->visible(fn (Nfe $nfe): bool => $nfe->status->permiteEventos())
            ->modalHeading($rotulo)
            ->modalDescription($descricao)
            ->modalSubmitActionLabel(__('Abrir o rascunho'))
            ->schema([
                Select::make('natureza_de_operacao_id')
                    ->label(__('Natureza da operação'))
                    ->options(fn (): array => $naturezas->opcoesDe($finalidade))
                    ->default(fn (): ?int => array_key_first($naturezas->opcoesDe($finalidade)))
                    ->selectablePlaceholder(false)
                    ->native(false)
                    ->required(),
            ])
            ->action(function (Nfe $nfe, array $data, DerivarNfe $derivar, Action $action) use ($naturezas): void {
                $derivada = OperacaoFiscal::obter(fn (): Nfe => $derivar->executar($nfe, $naturezas->exigir($data['natureza_de_operacao_id'])));

                if ($derivada !== null) {
                    $action->redirect(NfeResource::getUrl('edit', ['record' => $derivada]));
                }
            });

        return OperacaoFiscal::bloqueadaQuando($acao, fn (ImpedimentosDaNfe $impedimentos): ?string => $impedimentos->paraDerivar());
    }
}
