<?php

declare(strict_types=1);

namespace App\Domain\Nfe;

use App\Domain\Enums\Csosn;
use App\Domain\Enums\CstIcms;
use App\Domain\Enums\CstIpi;
use App\Domain\Enums\SituacaoTributariaPisCofins;
use InvalidArgumentException;

/**
 * Os parâmetros fiscais de um item: o que a regra tributária cadastrou e o
 * item copiou na venda. Percentuais vão como na tela (12 é 12%). Só um dos
 * dois códigos do ICMS existe: o CSOSN no Simples, o CST no regime normal.
 *
 * O formato do array é o da coluna `parametros`, da regra e do item.
 *
 * @phpstan-type Parametros array{
 *     csosn?: string|null, cst_icms?: string|null,
 *     aliquota_icms?: float|int|string|null, aliquota_icms_interestadual?: float|int|string|null,
 *     reducao_bc?: float|int|string|null, aliquota_fcp?: float|int|string|null, diferimento?: float|int|string|null,
 *     mva_st?: float|int|string|null, reducao_bc_st?: float|int|string|null, aliquota_icms_st?: float|int|string|null, aliquota_fcp_st?: float|int|string|null,
 *     aliquota_credito_sn?: float|int|string|null, aliquota_icms_destino?: float|int|string|null, aliquota_fcp_destino?: float|int|string|null,
 *     cst_ipi?: string|null, enquadramento_ipi?: string|null, aliquota_ipi?: float|int|string|null,
 *     cst_pis?: string|null, aliquota_pis?: float|int|string|null, cst_cofins?: string|null, aliquota_cofins?: float|int|string|null,
 * }
 */
final readonly class Tributacao
{
    /** O enquadramento genérico do IPI, quando a operação não tem um próprio. */
    public const ENQUADRAMENTO_GENERICO = '999';

    public function __construct(
        public ?Csosn $csosn = null,
        public ?CstIcms $cstIcms = null,
        public float $aliquotaIcms = 0,
        public ?float $aliquotaIcmsInterestadual = null,
        public float $reducaoBc = 0,
        public float $aliquotaFcp = 0,
        public float $diferimento = 0,
        public float $mvaSt = 0,
        public float $reducaoBcSt = 0,
        public float $aliquotaIcmsSt = 0,
        public float $aliquotaFcpSt = 0,
        public float $aliquotaCreditoSn = 0,
        public float $aliquotaIcmsDestino = 0,
        public float $aliquotaFcpDestino = 0,
        public ?CstIpi $cstIpi = null,
        public string $enquadramentoIpi = self::ENQUADRAMENTO_GENERICO,
        public float $aliquotaIpi = 0,
        public SituacaoTributariaPisCofins $cstPis = SituacaoTributariaPisCofins::OutrasOperacoesDeSaida,
        public float $aliquotaPis = 0,
        public SituacaoTributariaPisCofins $cstCofins = SituacaoTributariaPisCofins::OutrasOperacoesDeSaida,
        public float $aliquotaCofins = 0,
    ) {
        if (($csosn === null) === ($cstIcms === null)) {
            throw new InvalidArgumentException(__('A tributação do ICMS tem um código: o CSOSN no Simples ou o CST no regime normal.'));
        }
    }

    /** A venda do Simples sem crédito nem ST, a mais comum: CSOSN 102, PIS e COFINS no 49. */
    public static function doSimples(Csosn $csosn = Csosn::TributadaSemCredito): self
    {
        return new self(csosn: $csosn);
    }

    /**
     * @param  Parametros|array<string, mixed>  $parametros
     */
    public static function doArray(array $parametros): self
    {
        $numero = static fn (string $chave): float => (float) ($parametros[$chave] ?? 0);
        $texto = static fn (string $chave): ?string => filled($parametros[$chave] ?? null) ? (string) $parametros[$chave] : null;

        return new self(
            csosn: Csosn::tryFrom((string) $texto('csosn')),
            cstIcms: CstIcms::tryFrom((string) $texto('cst_icms')),
            aliquotaIcms: $numero('aliquota_icms'),
            aliquotaIcmsInterestadual: $texto('aliquota_icms_interestadual') === null ? null : $numero('aliquota_icms_interestadual'),
            reducaoBc: $numero('reducao_bc'),
            aliquotaFcp: $numero('aliquota_fcp'),
            diferimento: $numero('diferimento'),
            mvaSt: $numero('mva_st'),
            reducaoBcSt: $numero('reducao_bc_st'),
            aliquotaIcmsSt: $numero('aliquota_icms_st'),
            aliquotaFcpSt: $numero('aliquota_fcp_st'),
            aliquotaCreditoSn: $numero('aliquota_credito_sn'),
            aliquotaIcmsDestino: $numero('aliquota_icms_destino'),
            aliquotaFcpDestino: $numero('aliquota_fcp_destino'),
            cstIpi: CstIpi::tryFrom((string) $texto('cst_ipi')),
            enquadramentoIpi: $texto('enquadramento_ipi') ?? self::ENQUADRAMENTO_GENERICO,
            aliquotaIpi: $numero('aliquota_ipi'),
            cstPis: SituacaoTributariaPisCofins::tryFrom((string) $texto('cst_pis')) ?? SituacaoTributariaPisCofins::OutrasOperacoesDeSaida,
            aliquotaPis: $numero('aliquota_pis'),
            cstCofins: SituacaoTributariaPisCofins::tryFrom((string) $texto('cst_cofins')) ?? SituacaoTributariaPisCofins::OutrasOperacoesDeSaida,
            aliquotaCofins: $numero('aliquota_cofins'),
        );
    }

    /**
     * @return array<string, float|string|null>
     */
    public function paraArray(): array
    {
        return [
            'csosn' => $this->csosn?->value,
            'cst_icms' => $this->cstIcms?->value,
            'aliquota_icms' => $this->aliquotaIcms,
            'aliquota_icms_interestadual' => $this->aliquotaIcmsInterestadual,
            'reducao_bc' => $this->reducaoBc,
            'aliquota_fcp' => $this->aliquotaFcp,
            'diferimento' => $this->diferimento,
            'mva_st' => $this->mvaSt,
            'reducao_bc_st' => $this->reducaoBcSt,
            'aliquota_icms_st' => $this->aliquotaIcmsSt,
            'aliquota_fcp_st' => $this->aliquotaFcpSt,
            'aliquota_credito_sn' => $this->aliquotaCreditoSn,
            'aliquota_icms_destino' => $this->aliquotaIcmsDestino,
            'aliquota_fcp_destino' => $this->aliquotaFcpDestino,
            'cst_ipi' => $this->cstIpi?->value,
            'enquadramento_ipi' => $this->enquadramentoIpi,
            'aliquota_ipi' => $this->aliquotaIpi,
            'cst_pis' => $this->cstPis->value,
            'aliquota_pis' => $this->aliquotaPis,
            'cst_cofins' => $this->cstCofins->value,
            'aliquota_cofins' => $this->aliquotaCofins,
        ];
    }

    public function doSimplesNacional(): bool
    {
        return $this->csosn !== null;
    }

    public function destacaIcms(): bool
    {
        return (bool) ($this->cstIcms?->destacaIcms() ?? $this->csosn?->destacaIcms());
    }

    public function temSubstituicao(): bool
    {
        return (bool) ($this->cstIcms?->temSubstituicao() ?? $this->csosn?->temSubstituicao());
    }

    public function reduzBase(): bool
    {
        return (bool) ($this->cstIcms?->reduzBase() ?? $this->csosn === Csosn::Outros);
    }

    public function difere(): bool
    {
        return $this->cstIcms?->difere() === true;
    }

    public function temCredito(): bool
    {
        return $this->csosn?->temCredito() === true;
    }

    /**
     * Pede a alíquota do ICMS próprio: para destacar, ou, no Simples com ST,
     * para deduzir do ST o próprio que se calcularia.
     */
    public function pedeAliquotaIcms(): bool
    {
        return $this->destacaIcms() || ($this->doSimplesNacional() && $this->temSubstituicao());
    }

    /** DIFAL só no regime normal com ICMS destacado. */
    public function admiteDifal(): bool
    {
        return ! $this->doSimplesNacional() && $this->destacaIcms();
    }

    /** O ICMS da operação própria: o interestadual, quando há um e a venda sai do estado. */
    public function aliquotaIcmsDaOperacao(bool $interestadual): float
    {
        return $interestadual && $this->aliquotaIcmsInterestadual !== null ? $this->aliquotaIcmsInterestadual : $this->aliquotaIcms;
    }

    /** O código do ICMS como a tela o mostra: CSOSN 102, CST 00. */
    public function rotulo(): string
    {
        return $this->csosn !== null ? 'CSOSN '.$this->csosn->value : 'CST '.$this->cstIcms?->value;
    }
}
