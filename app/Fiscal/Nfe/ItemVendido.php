<?php

declare(strict_types=1);

namespace App\Fiscal\Nfe;

use App\Domain\Enums\OrigemDaMercadoria;
use App\Domain\Nfe\Cfop;
use App\Domain\Nfe\Tributacao;
use App\Domain\ValueObjects\Dinheiro;
use App\Fiscal\Nfe\Impostos\CalculoDeImpostos;
use App\Fiscal\Nfe\Impostos\CenarioDaVenda;
use App\Fiscal\Nfe\Impostos\TotaisDeImpostos;

/**
 * Um item da NF-e (det). O imposto vem dos parâmetros que o item copiou da
 * regra tributária, calculado sobre o valor da operação do item.
 *
 * Frete e desconto chegam rateados pelo construtor: o total da nota tem que
 * ser a soma dos itens, e a SEFAZ confere.
 */
final readonly class ItemVendido
{
    private const SEM_GTIN = 'SEM GTIN';

    public function __construct(
        public string $codigo,
        public string $descricao,
        public string $ncm,
        public string $unidade,
        public string $cfop,
        public Tributacao $tributacao,
        public OrigemDaMercadoria $origem,
        public float $quantidade,
        public float $valorUnitario,
        public string $gtin = '',
        public string $cest = '',
    ) {}

    /** O vProd: quantidade vezes preço, arredondado a centavos. */
    public function valor(): Dinheiro
    {
        return Dinheiro::daQuantidade($this->quantidade, $this->valorUnitario);
    }

    /**
     * O det e o que ele soma aos totais.
     *
     * @return array{det: array<string, mixed>, totais: TotaisDeImpostos}
     */
    public function detalhar(CenarioDaVenda $cenario, Dinheiro $frete, Dinheiro $desconto): array
    {
        $gtin = $this->gtin !== '' ? $this->gtin : self::SEM_GTIN;
        $impostos = CalculoDeImpostos::doItem($this->tributacao, $this->origem, $this->valor()->somar($frete)->subtrair($desconto), $cenario);

        return [
            'det' => [
                'prod' => [
                    'cProd' => $this->codigo,
                    'cEAN' => $gtin,
                    'xProd' => $this->descricao,
                    'NCM' => $this->ncm,
                    'CEST' => $this->cest,
                    'CFOP' => Cfop::daOperacao($this->cfop, $cenario->interestadual),
                    'uCom' => $this->unidade,
                    'qCom' => $this->quantidade,
                    'vUnCom' => $this->valorUnitario,
                    'vProd' => $this->valor()->emReais(),
                    'cEANTrib' => $gtin,
                    'uTrib' => $this->unidade,
                    'qTrib' => $this->quantidade,
                    'vUnTrib' => $this->valorUnitario,
                    'vFrete' => $frete->ehZero() ? null : $frete->emReais(),
                    'vDesc' => $desconto->ehZero() ? null : $desconto->emReais(),
                    'indTot' => 1,
                ],
                'imposto' => $impostos->imposto,
                'impostoDevol' => $impostos->impostoDevolvido,
            ],
            'totais' => $impostos->totais,
        ];
    }
}
