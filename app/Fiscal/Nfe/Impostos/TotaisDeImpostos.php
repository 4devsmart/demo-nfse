<?php

declare(strict_types=1);

namespace App\Fiscal\Nfe\Impostos;

use App\Domain\ValueObjects\Dinheiro;

/**
 * Os valores de imposto que o ICMSTot soma. Cada item traz os dele, e a nota
 * soma os dos itens: a SEFAZ confere total contra soma, centavo por centavo.
 */
final readonly class TotaisDeImpostos
{
    public function __construct(
        public Dinheiro $baseIcms,
        public Dinheiro $icms,
        public Dinheiro $fcp,
        public Dinheiro $baseSt,
        public Dinheiro $st,
        public Dinheiro $fcpSt,
        public Dinheiro $ipi,
        public Dinheiro $ipiDevolvido,
        public Dinheiro $pis,
        public Dinheiro $cofins,
        public Dinheiro $fcpUfDestino,
        public Dinheiro $icmsUfDestino,
    ) {}

    public static function zero(): self
    {
        $zero = Dinheiro::zero();

        return new self($zero, $zero, $zero, $zero, $zero, $zero, $zero, $zero, $zero, $zero, $zero, $zero);
    }

    public function somar(self $outro): self
    {
        $soma = [];

        foreach (get_object_vars($this) as $campo => $valor) {
            $soma[$campo] = $valor->somar($outro->{$campo});
        }

        return new self(...$soma);
    }

    /** O que o imposto acrescenta ao vNF: ST, FCP-ST e IPI, inclusive o devolvido. */
    public function acrescimoAoTotal(): Dinheiro
    {
        return $this->st->somar($this->fcpSt)->somar($this->ipi)->somar($this->ipiDevolvido);
    }

    /**
     * A parte de imposto do ICMSTot. O DIFAL do remetente sai zerado: desde
     * 2019 a partilha é toda do destino.
     *
     * @return array<string, float>
     */
    public function paraApi(): array
    {
        return [
            'vBC' => $this->baseIcms->emReais(),
            'vICMS' => $this->icms->emReais(),
            'vICMSDeson' => 0.0,
            'vFCPUFDest' => $this->fcpUfDestino->emReais(),
            'vICMSUFDest' => $this->icmsUfDestino->emReais(),
            'vICMSUFRemet' => 0.0,
            'vFCP' => $this->fcp->emReais(),
            'vBCST' => $this->baseSt->emReais(),
            'vST' => $this->st->emReais(),
            'vFCPST' => $this->fcpSt->emReais(),
            'vFCPSTRet' => 0.0,
            'vII' => 0.0,
            'vIPI' => $this->ipi->emReais(),
            'vIPIDevol' => $this->ipiDevolvido->emReais(),
            'vPIS' => $this->pis->emReais(),
            'vCOFINS' => $this->cofins->emReais(),
        ];
    }
}
