<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Enums\Csosn;
use App\Domain\Enums\CstIcms;
use App\Domain\Enums\CstIpi;
use App\Domain\Enums\SituacaoTributariaPisCofins;
use App\Domain\Nfe\Tributacao;
use App\Models\RegraTributaria;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RegraTributaria>
 */
class RegraTributariaFactory extends Factory
{
    protected $model = RegraTributaria::class;

    /**
     * A venda do Simples sem crédito nem ST: CSOSN 102.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'nome' => fake()->unique()->bothify('Regra ####'),
            'parametros' => Tributacao::doSimples(Csosn::TributadaSemCredito)->paraArray(),
        ];
    }

    /**
     * Regime normal como no exemplo da API: ICMS 18% (12% interestadual),
     * DIFAL de 20% com FCP de 2% no destino, IPI 5%, PIS e COFINS cumulativos.
     */
    public function regimeNormal(): static
    {
        return $this->state(fn (): array => ['parametros' => (new Tributacao(
            cstIcms: CstIcms::Tributada,
            aliquotaIcms: 18,
            aliquotaIcmsInterestadual: 12,
            aliquotaIcmsDestino: 20,
            aliquotaFcpDestino: 2,
            cstIpi: CstIpi::SaidaTributada,
            aliquotaIpi: 5,
            cstPis: SituacaoTributariaPisCofins::TributavelAliquotaBasica,
            aliquotaPis: 1.65,
            cstCofins: SituacaoTributariaPisCofins::TributavelAliquotaBasica,
            aliquotaCofins: 7.6,
        ))->paraArray()]);
    }
}
