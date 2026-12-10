<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Actions\Notas\ConsultarNfsesDoEmitente;
use App\Consultas\EmpresasEmitentes;
use App\Domain\Enums\TipoDeConsultaNfse;
use App\Filament\Schemas\SeletorDeEmitente;
use App\Filament\Suporte\GrupoDoMenu;
use App\Filament\Suporte\OperacaoFiscal;
use App\Fiscal\Pedidos\ConsultaDeNfse;
use App\Fiscal\Respostas\RespostaCrua;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\TextInput;
use Filament\Pages\Page;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

/**
 * As consultas avulsas de `POST /v1/nfse/consultas/{tipo}`, sem nota deste
 * sistema por trás. Os campos aparecem conforme o tipo, e quem diz quais são é
 * o próprio `TipoDeConsultaNfse`.
 *
 * @property-read Schema $form
 */
class ConsultasNfse extends Page
{
    /**
     * Os campos que algum tipo aceita, com o rótulo de cada um. Quais aparecem
     * e quais são obrigatórios é o tipo quem decide.
     */
    private const CAMPOS = [
        'numero' => 'Número',
        'numero_final' => 'Até o número',
        'serie' => 'Série do RPS',
        'tipo' => 'Tipo do RPS',
        'codigo_verificacao' => 'Código de verificação',
        'protocolo' => 'Protocolo',
        'numero_lote' => 'Número do lote',
        'pagina' => 'Página',
    ];

    protected string $view = 'filament.pages.consulta-avulsa';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMagnifyingGlass;

    protected static ?int $navigationSort = 30;

    /** @var array<string, mixed> */
    public ?array $data = [];

    /** @var array{codigo: int, texto: string, rota: string}|null */
    public ?array $retorno = null;

    public static function getNavigationGroup(): GrupoDoMenu
    {
        return GrupoDoMenu::Nfse;
    }

    public static function getNavigationLabel(): string
    {
        return __('Consultas no provedor');
    }

    public function getTitle(): string
    {
        return __('Consultas no provedor da NFS-e');
    }

    public function getSubheading(): string
    {
        return __('Pergunta direto ao provedor do município, com o certificado do emitente. Serve também para notas emitidas fora deste sistema.');
    }

    public function mount(): void
    {
        $this->form->fill(['consulta' => TipoDeConsultaNfse::Numero->value, 'pagina' => 1]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->statePath('data')
            ->components([
                SeletorDeEmitente::campo(),
                // `consulta`, e não `tipo`: `tipo` é o tipo do RPS, campo da própria consulta.
                Radio::make('consulta')
                    ->label(__('Consulta'))
                    ->options(TipoDeConsultaNfse::class)
                    ->required()
                    ->live(),
                ...array_map(self::campo(...), array_keys(self::CAMPOS)),
            ]);
    }

    public function consultarAction(): Action
    {
        return Action::make('consultar')
            ->label(__('Consultar'))
            ->icon(Heroicon::OutlinedMagnifyingGlass)
            ->action(function (ConsultarNfsesDoEmitente $consultar, EmpresasEmitentes $empresas): void {
                $dados = $this->form->getState();

                $tipo = self::tipoEscolhido($dados['consulta']) ?? TipoDeConsultaNfse::Numero;
                $resposta = OperacaoFiscal::obter(fn (): RespostaCrua => $consultar->executar(
                    $empresas->exigir($dados['empresa_id']),
                    ConsultaDeNfse::doTipo($tipo, $dados),
                ));

                $this->retorno = $resposta === null ? null : [
                    'codigo' => $resposta->codigo,
                    'texto' => $resposta->resposta,
                    'rota' => "POST /v1/nfse/consultas/{$tipo->value}",
                ];
            });
    }

    private static function campo(string $nome): TextInput
    {
        $tipo = static fn (Get $get): ?TipoDeConsultaNfse => self::tipoEscolhido($get('consulta'));

        return TextInput::make($nome)
            ->label(__(self::CAMPOS[$nome]))
            ->numeric($nome === 'pagina')
            ->minValue($nome === 'pagina' ? 1 : null)
            ->visible(fn (Get $get): bool => in_array($nome, $tipo($get)?->camposAceitos() ?? [], true))
            ->required(fn (Get $get): bool => in_array($nome, $tipo($get)?->camposExigidos() ?? [], true));
    }

    /**
     * O rádio de enum guarda o caso depois da escolha e o valor antes dela.
     */
    private static function tipoEscolhido(mixed $estado): ?TipoDeConsultaNfse
    {
        return $estado instanceof TipoDeConsultaNfse ? $estado : TipoDeConsultaNfse::tryFrom((string) $estado);
    }
}
