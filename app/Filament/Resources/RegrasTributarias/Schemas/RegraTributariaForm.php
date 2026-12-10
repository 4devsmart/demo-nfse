<?php

declare(strict_types=1);

namespace App\Filament\Resources\RegrasTributarias\Schemas;

use App\Domain\Enums\Csosn;
use App\Domain\Enums\CstIcms;
use App\Domain\Enums\CstIpi;
use App\Domain\Enums\SituacaoTributariaPisCofins;
use App\Domain\Nfe\Tributacao;
use App\Domain\ValueObjects\Dinheiro;
use App\Filament\Schemas\Campos;
use Closure;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use InvalidArgumentException;

/**
 * A regra tributária, uma seção por imposto. Cada campo aparece quando o
 * código escolhido o usa, e quem decide é a própria `Tributacao`: a tela
 * pergunta o que o cálculo vai ler, nem mais nem menos.
 */
class RegraTributariaForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                self::identificacao(),
                self::icms(),
                self::substituicao(),
                self::difal(),
                self::ipi(),
                self::pisCofins(),
            ]);
    }

    private static function identificacao(): Section
    {
        return Section::make(__('Regra'))
            ->icon(Heroicon::OutlinedScale)
            ->description(__('O produto aponta para uma regra; o item da NF-e copia os parâmetros dela na venda. Mudar a regra não reescreve nota já salva.'))
            ->aside()
            ->schema([
                TextInput::make('nome')
                    ->label(__('Nome'))
                    ->placeholder(__('Regime normal — ICMS 18%'))
                    ->required()
                    ->maxLength(80)
                    ->unique(),

                Radio::make('regime')
                    ->label(__('Regime do emitente'))
                    ->options(['simples' => __('Simples Nacional (CSOSN)'), 'normal' => __('Regime normal (CST)')])
                    ->default('simples')
                    ->inline()
                    ->dehydrated(false)
                    ->live()
                    ->afterStateHydrated(fn (Radio $component, Get $get) => $component->state(filled($get('parametros.cst_icms')) ? 'normal' : 'simples'))
                    ->afterStateUpdated(function (Set $set): void {
                        $set('parametros.csosn', null);
                        $set('parametros.cst_icms', null);
                    }),
            ]);
    }

    private static function icms(): Section
    {
        return Section::make(__('ICMS'))
            ->icon(Heroicon::OutlinedBuildingLibrary)
            ->description(__('A base é o valor da operação (produto, mais frete, menos desconto), com o IPI na venda a consumidor final. Com a outra parte em outro estado vale a alíquota interestadual, quando informada.'))
            ->aside()
            ->columns(12)
            ->schema([
                Select::make('parametros.csosn')
                    ->label(__('CSOSN'))
                    ->options(Csosn::class)
                    ->native(false)
                    ->live()
                    ->required(fn (Get $get): bool => $get('regime') !== 'normal')
                    ->visible(fn (Get $get): bool => $get('regime') !== 'normal')
                    ->columnSpan(12),

                Select::make('parametros.cst_icms')
                    ->label(__('CST do ICMS'))
                    ->options(CstIcms::class)
                    ->native(false)
                    ->live()
                    ->required(fn (Get $get): bool => $get('regime') === 'normal')
                    ->visible(fn (Get $get): bool => $get('regime') === 'normal')
                    ->columnSpan(12),

                Campos::percentual('parametros.aliquota_icms', __('Alíquota interna'))
                    ->helperText(fn (Get $get): ?string => self::regra($get)?->destacaIcms() === false ? (string) __('Só para deduzir do ST o ICMS próprio que se calcularia.') : null)
                    ->visible(self::quando(fn (Tributacao $regra): bool => $regra->pedeAliquotaIcms()))
                    ->columnSpan(4),

                Campos::percentual('parametros.aliquota_icms_interestadual', __('Alíquota interestadual'))
                    ->helperText(__('4, 7 ou 12. Em branco, vale a interna.'))
                    ->default(null)
                    ->dehydrateStateUsing(fn (mixed $state): ?float => blank($state) ? null : Dinheiro::numeroDoTexto((string) $state))
                    ->visible(self::quando(fn (Tributacao $regra): bool => $regra->pedeAliquotaIcms()))
                    ->columnSpan(4),

                Campos::percentual('parametros.aliquota_fcp', __('FCP'))
                    ->helperText(__('Fundo de Combate à Pobreza, sobre a mesma base.'))
                    ->visible(self::quando(fn (Tributacao $regra): bool => $regra->destacaIcms()))
                    ->columnSpan(4),

                Campos::percentual('parametros.reducao_bc', __('Redução da base'))
                    ->visible(self::quando(fn (Tributacao $regra): bool => $regra->reduzBase()))
                    ->columnSpan(4),

                Campos::percentual('parametros.diferimento', __('Diferimento'))
                    ->helperText(__('A parte do ICMS da operação que fica para a etapa seguinte.'))
                    ->visible(self::quando(fn (Tributacao $regra): bool => $regra->difere()))
                    ->columnSpan(4),

                Campos::percentual('parametros.aliquota_credito_sn', __('Crédito do Simples (pCredSN)'))
                    ->helperText(__('A alíquota da faixa do Simples que o comprador pode aproveitar.'))
                    ->visible(self::quando(fn (Tributacao $regra): bool => $regra->temCredito()))
                    ->columnSpan(4),
            ]);
    }

    private static function substituicao(): Section
    {
        return Section::make(__('ICMS-ST'))
            ->icon(Heroicon::OutlinedArrowsRightLeft)
            ->description(__('Pela margem de valor agregado: a base é a operação com o IPI, mais a MVA, menos a redução; do ICMS dela sai o ICMS próprio.'))
            ->aside()
            ->columns(12)
            ->visible(self::quando(fn (Tributacao $regra): bool => $regra->temSubstituicao()))
            ->schema([
                Campos::percentual('parametros.mva_st', __('MVA'), ateCem: false)->columnSpan(3),
                Campos::percentual('parametros.reducao_bc_st', __('Redução da base ST'))->columnSpan(3),
                Campos::percentual('parametros.aliquota_icms_st', __('Alíquota do ICMS-ST'))->columnSpan(3),
                Campos::percentual('parametros.aliquota_fcp_st', __('FCP-ST'))->columnSpan(3),
            ]);
    }

    private static function difal(): Section
    {
        return Section::make(__('DIFAL'))
            ->icon(Heroicon::OutlinedMapPin)
            ->description(__('Na venda a consumidor final não contribuinte de outro estado, a diferença entre a alíquota interna do destino e a interestadual vai para o destino (EC 87/2015). O Simples está dispensado.'))
            ->aside()
            ->columns(12)
            ->visible(self::quando(fn (Tributacao $regra): bool => $regra->admiteDifal()))
            ->schema([
                Campos::percentual('parametros.aliquota_icms_destino', __('Alíquota interna do destino'))->columnSpan(6),
                Campos::percentual('parametros.aliquota_fcp_destino', __('FCP do destino'))->columnSpan(6),
            ]);
    }

    private static function ipi(): Section
    {
        return Section::make(__('IPI'))
            ->icon(Heroicon::OutlinedCog6Tooth)
            ->description(__('Para quem industrializa ou importa. Sem CST, o grupo do IPI não vai ao XML. Na devolução, o IPI da nota vai como IPI devolvido.'))
            ->aside()
            ->columns(12)
            ->schema([
                Select::make('parametros.cst_ipi')
                    ->label(__('CST do IPI'))
                    ->options(CstIpi::class)
                    ->placeholder(__('Sem IPI'))
                    ->native(false)
                    ->live()
                    ->columnSpan(6),

                TextInput::make('parametros.enquadramento_ipi')
                    ->label(__('Enquadramento'))
                    ->default(Tributacao::ENQUADRAMENTO_GENERICO)
                    ->regex('/^\d{3}$/')
                    ->visible(fn (Get $get): bool => filled($get('parametros.cst_ipi')))
                    ->columnSpan(2),

                Campos::percentual('parametros.aliquota_ipi', __('Alíquota'))
                    ->visible(fn (Get $get): bool => CstIpi::tryFrom((string) $get('parametros.cst_ipi'))?->tributa() === true)
                    ->columnSpan(4),
            ]);
    }

    private static function pisCofins(): Section
    {
        $tributada = static fn (string $campo): Closure => static fn (Get $get): bool => (SituacaoTributariaPisCofins::tryFrom((string) $get($campo)) ?? SituacaoTributariaPisCofins::OutrasOperacoesDeSaida)->grupoNaNfe() !== 'NT';

        return Section::make(__('PIS e COFINS'))
            ->icon(Heroicon::OutlinedBanknotes)
            ->description(__('Sobre o valor da operação. O optante do Simples recolhe os dois na guia única e declara o 49 sem alíquota.'))
            ->aside()
            ->columns(12)
            ->schema([
                Select::make('parametros.cst_pis')
                    ->label(__('CST do PIS'))
                    ->options(SituacaoTributariaPisCofins::daNfe())
                    ->default(SituacaoTributariaPisCofins::OutrasOperacoesDeSaida->value)
                    ->selectablePlaceholder(false)
                    ->native(false)
                    ->required()
                    ->live()
                    ->columnSpan(8),

                Campos::percentual('parametros.aliquota_pis', __('Alíquota do PIS'))
                    ->visible($tributada('parametros.cst_pis'))
                    ->columnSpan(4),

                Select::make('parametros.cst_cofins')
                    ->label(__('CST da COFINS'))
                    ->options(SituacaoTributariaPisCofins::daNfe())
                    ->default(SituacaoTributariaPisCofins::OutrasOperacoesDeSaida->value)
                    ->selectablePlaceholder(false)
                    ->native(false)
                    ->required()
                    ->live()
                    ->columnSpan(8),

                Campos::percentual('parametros.aliquota_cofins', __('Alíquota da COFINS'))
                    ->visible($tributada('parametros.cst_cofins'))
                    ->columnSpan(4),
            ]);
    }

    /**
     * A regra como o formulário está agora, ou `null` antes de escolher o
     * código do ICMS.
     */
    private static function regra(Get $get): ?Tributacao
    {
        $parametros = $get('parametros');

        try {
            return Tributacao::doArray(is_array($parametros) ? $parametros : []);
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    /**
     * @param  Closure(Tributacao): bool  $pergunta
     * @return Closure(Get): bool
     */
    private static function quando(Closure $pergunta): Closure
    {
        return static fn (Get $get): bool => ($regra = self::regra($get)) !== null && $pergunta($regra);
    }
}
