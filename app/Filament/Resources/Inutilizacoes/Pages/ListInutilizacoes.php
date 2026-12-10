<?php

declare(strict_types=1);

namespace App\Filament\Resources\Inutilizacoes\Pages;

use App\Actions\Nfe\InutilizarNumeracao;
use App\Consultas\EmpresasEmitentes;
use App\Filament\Resources\Inutilizacoes\InutilizacaoResource;
use App\Filament\Schemas\Campos;
use App\Filament\Schemas\SeletorDeEmitente;
use App\Filament\Suporte\OperacaoFiscal;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;

class ListInutilizacoes extends ListRecords
{
    protected static string $resource = InutilizacaoResource::class;

    public function getSubheading(): string
    {
        return __('POST /v1/nfe/inutilizacao. Número que já foi à SEFAZ não se inutiliza; o da nota rejeitada e abandonada, sim.');
    }

    protected function getHeaderActions(): array
    {
        return [$this->inutilizarAction()];
    }

    /**
     * Repetir é seguro: a faixa já inutilizada volta 563, com o protocolo.
     */
    public function inutilizarAction(): Action
    {
        return Action::make('inutilizar')
            ->label(__('Inutilizar faixa'))
            ->icon(Heroicon::OutlinedNoSymbol)
            ->color('danger')
            ->modalHeading(__('Inutilizar numeração da NF-e'))
            ->modalDescription(__('Declara à SEFAZ do estado do emitente que a faixa não foi nem será usada. Se ela passa do próximo número do emitente, o contador pula a faixa.'))
            ->modalSubmitActionLabel(__('Inutilizar'))
            ->schema([
                SeletorDeEmitente::campo(),
                TextInput::make('serie')->label(__('Série'))->default('1')->required()->maxLength(3),
                TextInput::make('numero_inicial')->label(__('Do número'))->numeric()->minValue(1)->required()->live(onBlur: true),
                TextInput::make('numero_final')
                    ->label(__('Até o número'))
                    ->helperText(__('Igual ao inicial para um número só.'))
                    ->numeric()
                    ->required()
                    ->minValue(fn (Get $get): int => max(1, (int) $get('numero_inicial'))),
                TextInput::make('ano')
                    ->label(__('Ano da numeração'))
                    ->placeholder(__('O corrente'))
                    ->numeric()
                    ->minValue(2010)
                    ->maxValue(2099),
                Campos::textoDoEvento('justificativa', __('Justificativa')),
            ])
            ->action(fn (array $data, InutilizarNumeracao $inutilizar, EmpresasEmitentes $empresas) => OperacaoFiscal::executar(
                fn () => OperacaoFiscal::avisarRespostaDaSefaz(
                    $inutilizar->executar(
                        $empresas->exigir($data['empresa_id']),
                        (string) $data['serie'],
                        (int) $data['numero_inicial'],
                        (int) $data['numero_final'],
                        (string) $data['justificativa'],
                        filled($data['ano'] ?? null) ? (int) $data['ano'] : null,
                    ),
                    aoRegistrar: __('Faixa inutilizada'),
                    aoRecusar: __('Inutilização recusada'),
                ),
            ));
    }
}
