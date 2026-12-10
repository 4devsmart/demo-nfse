<?php

declare(strict_types=1);

namespace App\Fiscal\Nfe\Impostos;

use App\Domain\Enums\OrigemDaMercadoria;
use App\Domain\Nfe\Tributacao;
use App\Domain\ValueObjects\Aliquota;
use App\Domain\ValueObjects\Dinheiro;

/**
 * O imposto de um item, a partir dos parâmetros da regra e do valor da
 * operação (produto, mais frete, menos desconto). A API não calcula: monta o
 * XML com o que recebe, e a SEFAZ confere as contas.
 *
 * As bases seguem o caso comum de cada imposto:
 * - IPI sobre o valor da operação;
 * - ICMS próprio sobre o valor da operação, mais o IPI na venda a consumidor
 *   final (LC 87/96, art. 13, § 2º), menos a redução de base;
 * - ICMS-ST pela MVA (modBCST 4) sobre a operação com o IPI, deduzido o ICMS
 *   próprio; no Simples, o próprio que se deduz é o calculado pela alíquota
 *   da regra, mesmo sem destaque;
 * - DIFAL sobre a mesma base do ICMS próprio, só no regime normal: o Simples
 *   está dispensado (STF, ADI 5464);
 * - PIS e COFINS sobre o valor da operação, com o arredondamento bancário.
 *
 * Cada valor é arredondado a centavo no item, e o total é a soma dos itens.
 */
final class CalculoDeImpostos
{
    /** Valor da operação (modBC 3). */
    private const BASE_PELO_VALOR_DA_OPERACAO = 3;

    /** Margem de valor agregado (modBCST 4). */
    private const BASE_ST_PELA_MVA = 4;

    /** Desde 2019, a partilha do DIFAL é toda do destino. */
    private const PARTILHA_DO_DESTINO = 100;

    public static function doItem(Tributacao $regra, OrigemDaMercadoria $origem, Dinheiro $valorDaOperacao, CenarioDaVenda $cenario): ImpostosDoItem
    {
        $zero = Dinheiro::zero();

        $ipi = $regra->cstIpi?->tributa() === true ? self::aplicar($valorDaOperacao, $regra->aliquotaIpi) : $zero;
        $aliquotaIcms = $regra->aliquotaIcmsDaOperacao($cenario->interestadual);

        $baseIcms = self::reduzir($valorDaOperacao->somar($cenario->consumidorFinal ? $ipi : $zero), $regra->reducaoBc);
        $icmsDaOperacao = self::aplicar($baseIcms, $aliquotaIcms);
        $icmsDiferido = $regra->cstIcms?->difere() === true ? self::aplicar($icmsDaOperacao, $regra->diferimento) : $zero;
        $icms = $regra->destacaIcms() ? $icmsDaOperacao->subtrair($icmsDiferido) : $zero;
        $fcp = $regra->destacaIcms() ? self::aplicar($baseIcms, $regra->aliquotaFcp) : $zero;

        $baseSt = $regra->temSubstituicao() ? self::reduzir(self::aplicarMargem($valorDaOperacao->somar($ipi), $regra->mvaSt), $regra->reducaoBcSt) : $zero;
        $icmsProprioDeduzido = $regra->doSimplesNacional() ? self::aplicar($valorDaOperacao, $aliquotaIcms) : $icms;
        $st = $regra->temSubstituicao() ? self::naoNegativo(self::aplicar($baseSt, $regra->aliquotaIcmsSt)->subtrair($icmsProprioDeduzido)) : $zero;
        $fcpSt = $regra->temSubstituicao() ? self::aplicar($baseSt, $regra->aliquotaFcpSt) : $zero;

        $difal = $cenario->temDifal() && ! $regra->doSimplesNacional() && $regra->destacaIcms();
        $fcpUfDestino = $difal ? self::aplicar($baseIcms, $regra->aliquotaFcpDestino) : $zero;
        $icmsUfDestino = $difal ? self::naoNegativo(self::aplicar($baseIcms, $regra->aliquotaIcmsDestino)->subtrair(self::aplicar($baseIcms, $aliquotaIcms))) : $zero;

        $pis = self::contribuicao($valorDaOperacao, $regra->cstPis->grupoNaNfe(), $regra->aliquotaPis);
        $cofins = self::contribuicao($valorDaOperacao, $regra->cstCofins->grupoNaNfe(), $regra->aliquotaCofins);

        $icmsGrupo = [
            'orig' => $origem->value,
            'CST' => $regra->cstIcms?->value,
            'CSOSN' => $regra->csosn?->value,
            ...($regra->csosn?->temCredito() === true ? [
                'pCredSN' => $regra->aliquotaCreditoSn,
                'vCredICMSSN' => self::aplicar($valorDaOperacao, $regra->aliquotaCreditoSn)->emReais(),
            ] : []),
            ...($regra->destacaIcms() ? [
                'modBC' => self::BASE_PELO_VALOR_DA_OPERACAO,
                'pRedBC' => $regra->reducaoBc > 0 ? $regra->reducaoBc : null,
                'vBC' => $baseIcms->emReais(),
                'pICMS' => $aliquotaIcms,
                'vICMSOp' => $regra->cstIcms?->difere() === true ? $icmsDaOperacao->emReais() : null,
                'pDif' => $regra->cstIcms?->difere() === true ? $regra->diferimento : null,
                'vICMSDif' => $regra->cstIcms?->difere() === true ? $icmsDiferido->emReais() : null,
                'vICMS' => $icms->emReais(),
                ...($regra->aliquotaFcp > 0 ? [
                    'vBCFCP' => $regra->cstIcms?->grupo() === 'ICMS00' ? null : $baseIcms->emReais(),
                    'pFCP' => $regra->aliquotaFcp,
                    'vFCP' => $fcp->emReais(),
                ] : []),
            ] : []),
            ...($regra->temSubstituicao() ? [
                'modBCST' => self::BASE_ST_PELA_MVA,
                'pMVAST' => $regra->mvaSt,
                'pRedBCST' => $regra->reducaoBcSt > 0 ? $regra->reducaoBcSt : null,
                'vBCST' => $baseSt->emReais(),
                'pICMSST' => $regra->aliquotaIcmsSt,
                'vICMSST' => $st->emReais(),
                ...($regra->aliquotaFcpSt > 0 ? [
                    'vBCFCPST' => $baseSt->emReais(),
                    'pFCPST' => $regra->aliquotaFcpSt,
                    'vFCPST' => $fcpSt->emReais(),
                ] : []),
            ] : []),
        ];

        $ipiDevolvido = $cenario->devolucao ? $ipi : $zero;

        return new ImpostosDoItem(
            imposto: [
                'ICMS' => [($regra->cstIcms?->grupo() ?? $regra->csosn?->grupo()) => $icmsGrupo],
                'IPI' => $regra->cstIpi === null || $cenario->devolucao ? null : [
                    'cEnq' => $regra->enquadramentoIpi,
                    ...($regra->cstIpi->tributa()
                        ? ['IPITrib' => ['CST' => $regra->cstIpi->value, 'vBC' => $valorDaOperacao->emReais(), 'pIPI' => $regra->aliquotaIpi, 'vIPI' => $ipi->emReais()]]
                        : ['IPINT' => ['CST' => $regra->cstIpi->value]]),
                ],
                'PIS' => self::grupoDaContribuicao('PIS', $regra->cstPis->value, $regra->cstPis->grupoNaNfe(), $valorDaOperacao, $regra->aliquotaPis, $pis),
                'COFINS' => self::grupoDaContribuicao('COFINS', $regra->cstCofins->value, $regra->cstCofins->grupoNaNfe(), $valorDaOperacao, $regra->aliquotaCofins, $cofins),
                'ICMSUFDest' => $difal ? [
                    'vBCUFDest' => $baseIcms->emReais(),
                    'vBCFCPUFDest' => $baseIcms->emReais(),
                    'pFCPUFDest' => $regra->aliquotaFcpDestino,
                    'pICMSUFDest' => $regra->aliquotaIcmsDestino,
                    'pICMSInter' => $aliquotaIcms,
                    'pICMSInterPart' => self::PARTILHA_DO_DESTINO,
                    'vFCPUFDest' => $fcpUfDestino->emReais(),
                    'vICMSUFDest' => $icmsUfDestino->emReais(),
                    'vICMSUFRemet' => 0,
                ] : null,
            ],
            impostoDevolvido: $ipiDevolvido->ehZero() ? null : ['pDevol' => 100, 'IPI' => ['vIPIDevol' => $ipiDevolvido->emReais()]],
            totais: new TotaisDeImpostos(
                baseIcms: $regra->destacaIcms() ? $baseIcms : $zero,
                icms: $icms,
                fcp: $fcp,
                baseSt: $baseSt,
                st: $st,
                fcpSt: $fcpSt,
                ipi: $cenario->devolucao ? $zero : $ipi,
                ipiDevolvido: $ipiDevolvido,
                pis: $pis,
                cofins: $cofins,
                fcpUfDestino: $fcpUfDestino,
                icmsUfDestino: $icmsUfDestino,
            ),
        );
    }

    /**
     * PIS ou COFINS: Aliq e Outr com base e valor, NT só com o código. O
     * Outr sem alíquota sai zerado, como o Simples declara.
     *
     * @return array<string, array<string, float|string>>
     */
    private static function grupoDaContribuicao(string $tributo, string $cst, string $grupo, Dinheiro $base, float $aliquota, Dinheiro $valor): array
    {
        if ($grupo === 'NT') {
            return [$tributo.'NT' => ['CST' => $cst]];
        }

        return [$tributo.$grupo => [
            'CST' => $cst,
            'vBC' => $aliquota > 0 || $grupo === 'Aliq' ? $base->emReais() : 0,
            'p'.$tributo => $aliquota,
            'v'.$tributo => $valor->emReais(),
        ]];
    }

    private static function contribuicao(Dinheiro $base, string $grupo, float $aliquota): Dinheiro
    {
        return $grupo === 'NT' ? Dinheiro::zero() : $base->multiplicarComArredondamentoBancario(Aliquota::deQuatroCasas($aliquota));
    }

    private static function aplicar(Dinheiro $base, float $percentual): Dinheiro
    {
        return $base->multiplicarPor(Aliquota::deQuatroCasas($percentual));
    }

    private static function reduzir(Dinheiro $base, float $percentual): Dinheiro
    {
        return $base->subtrair(self::aplicar($base, $percentual));
    }

    private static function aplicarMargem(Dinheiro $base, float $percentual): Dinheiro
    {
        return $base->somar(self::aplicar($base, $percentual));
    }

    private static function naoNegativo(Dinheiro $valor): Dinheiro
    {
        return $valor->centavos < 0 ? Dinheiro::zero() : $valor;
    }
}
