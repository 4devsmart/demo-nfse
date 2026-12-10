<?php

declare(strict_types=1);

namespace App\Filament\Schemas;

use App\Consultas\NumeracaoDaEmpresa;
use App\Domain\Enums\Numeracao;
use App\Models\Empresa;
use Closure;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;

/**
 * Série e próximo número de uma numeração do emitente, a da DPS ou a da NF-e.
 * A numeração é deste sistema, não da API, e o contador não volta: o número
 * repetido só bateria no índice único na hora de emitir, longe da causa.
 */
final class CamposDeNumeracao
{
    /**
     * @return array{TextInput, TextInput}
     */
    public static function campos(Numeracao $numeracao): array
    {
        $serie = $numeracao->colunaDaSerie();

        return [
            TextInput::make($serie)
                ->label(__('Série da :documento', ['documento' => $numeracao->documento()]))
                ->default('1')
                ->required()
                ->maxLength($numeracao->tamanhoDaSerie())
                ->regex($numeracao->serieSoComDigitos() ? '/^\d+$/' : null)
                ->validationMessages(['regex' => __('A série da NF-e é um número de 0 a 999.')])
                ->live(onBlur: true)
                ->columnSpan(4),

            TextInput::make($numeracao->coluna())
                ->label(__('Próximo número'))
                ->numeric()
                ->minValue(1)
                ->default(1)
                ->required()
                ->columnSpan(4)
                ->rule(static fn (Get $get, ?Empresa $record): Closure => static function (string $atributo, mixed $valor, Closure $falhar) use ($get, $record, $serie, $numeracao): void {
                    $ultimo = self::ultimoUsado($record, $get($serie), $numeracao);

                    if ($ultimo !== null && (int) $valor <= $ultimo) {
                        $falhar(__('A série já chegou ao número :ultimo. Voltar o contador repetiria documento fiscal.', ['ultimo' => $ultimo]));
                    }
                })
                ->helperText(static function (Get $get, ?Empresa $record) use ($serie, $numeracao): ?string {
                    $ultimo = self::ultimoUsado($record, $get($serie), $numeracao);

                    return $ultimo === null ? null : (string) __('A série :serie já chegou ao nº :ultimo.', ['serie' => $get($serie), 'ultimo' => $ultimo]);
                }),
        ];
    }

    private static function ultimoUsado(?Empresa $empresa, mixed $serie, Numeracao $numeracao): ?int
    {
        return app(NumeracaoDaEmpresa::class)->ultimoNumeroUsado($empresa?->getKey(), is_scalar($serie) ? (string) $serie : null, $numeracao);
    }
}
