<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Actions\Nfe\ConsultarStatusDaSefaz;
use App\Consultas\EmpresasEmitentes;
use App\Domain\Enums\Uf;
use App\Filament\Schemas\SeletorDeEmitente;
use App\Filament\Suporte\GrupoDoMenu;
use App\Filament\Suporte\OperacaoFiscal;
use App\Fiscal\Respostas\StatusDoServico;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

/**
 * `POST /v1/nfe/status`: o webservice de autorização da UF está no ar? É a
 * primeira pergunta quando uma transmissão demora, e a SEFAZ pede certificado
 * até para ela.
 *
 * @property-read Schema $form
 */
class StatusDaSefaz extends Page
{
    protected string $view = 'filament.pages.consulta-avulsa';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSignal;

    protected static ?int $navigationSort = 30;

    /** @var array<string, mixed> */
    public ?array $data = [];

    /** @var array{codigo: int, texto: string, rota: string, titulo: string}|null */
    public ?array $retorno = null;

    public static function getNavigationGroup(): GrupoDoMenu
    {
        return GrupoDoMenu::Nfe;
    }

    public static function getNavigationLabel(): string
    {
        return __('Status da SEFAZ');
    }

    public function getTitle(): string
    {
        return __('Status do serviço da SEFAZ');
    }

    public function getSubheading(): string
    {
        return __('Pergunta à SEFAZ se a autorização de NF-e está no ar, com o certificado e no ambiente do emitente.');
    }

    public function mount(): void
    {
        $this->form->fill();
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->statePath('data')
            ->components([
                SeletorDeEmitente::campo(),
                Select::make('uf')
                    ->label(__('UF'))
                    ->placeholder(__('A do emitente'))
                    ->options(Uf::class)
                    ->native(false),
            ]);
    }

    public function consultarAction(): Action
    {
        return Action::make('consultar')
            ->label(__('Consultar'))
            ->icon(Heroicon::OutlinedSignal)
            ->action(function (ConsultarStatusDaSefaz $consultar, EmpresasEmitentes $empresas): void {
                $dados = $this->form->getState();
                $uf = $dados['uf'] instanceof Uf ? $dados['uf']->value : $dados['uf'];

                $status = OperacaoFiscal::obter(fn (): StatusDoServico => $consultar->executar(
                    $empresas->exigir($dados['empresa_id']),
                    filled($uf) ? (string) $uf : null,
                ));

                $this->retorno = $status === null ? null : self::comoRetorno($status);
            });
    }

    /**
     * @return array{codigo: int, texto: string, rota: string, titulo: string}
     */
    private static function comoRetorno(StatusDoServico $status): array
    {
        return [
            // O componente pinta de verde o código 0: aqui, "em operação".
            'codigo' => $status->emOperacao ? 0 : $status->cstat,
            'titulo' => (string) ($status->emOperacao
                ? __('SEFAZ :uf em operação', ['uf' => $status->uf])
                : __('SEFAZ :uf fora de operação', ['uf' => $status->uf])),
            'texto' => implode("\n", array_filter([
                "cStat {$status->cstat}: {$status->motivo}",
                $status->tempoMedioEmSegundos > 0 ? (string) __('Tempo médio de resposta: :s s', ['s' => $status->tempoMedioEmSegundos]) : null,
                $status->previsaoDeRetorno !== '' ? (string) __('Previsão de retorno: :quando', ['quando' => $status->previsaoDeRetorno]) : null,
                $status->observacao,
            ])),
            'rota' => 'POST /v1/nfe/status',
        ];
    }
}
