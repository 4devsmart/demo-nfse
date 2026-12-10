<?php

declare(strict_types=1);

namespace App\Fiscal\Nfe;

use App\Domain\Enums\Ambiente;
use App\Domain\Enums\FinalidadeDaNfe;
use App\Domain\Enums\MeioDePagamento;
use App\Domain\Enums\ModalidadeDeFrete;
use App\Domain\Enums\PresencaDoComprador;
use App\Domain\Enums\TipoDeOperacaoNfe;
use App\Domain\ValueObjects\Dinheiro;
use App\Fiscal\CorpoDoPedido;
use App\Fiscal\Nfe\Impostos\CenarioDaVenda;
use App\Fiscal\Nfe\Impostos\TotaisDeImpostos;
use App\Fiscal\Pedidos\PayloadNfe;
use LogicException;

/**
 * Monta o corpo de `POST /v1/nfe/xml`, como o `ConstrutorDps` monta o da DPS:
 * cada passo devolve uma instância nova, e `montar()` recusa a NF-e
 * incompleta ou incoerente antes de a chamada sair.
 *
 * O que o leiaute deriva, o construtor deriva: idDest da UF das partes,
 * indFinal do indicador de IE do destinatário, CFOP interestadual, o rateio de
 * frete e desconto pelos itens, o imposto de cada item e os totais. dhEmi não
 * vai: omitido, a API usa o agora, no fuso do emitente.
 */
final readonly class ConstrutorNfe
{
    /** Exigido pela SEFAZ no nome do destinatário em homologação (rejeição 598). */
    public const NOME_EM_HOMOLOGACAO = 'NF-E EMITIDA EM AMBIENTE DE HOMOLOGACAO - SEM VALOR FISCAL';

    /** Presenças em que o leiaute não aceita o indIntermed (rejeição 435). */
    private const PRESENCAS_SEM_INTERMEDIADOR = [PresencaDoComprador::NaoSeAplica, PresencaDoComprador::PresencialForaDoEstabelecimento];

    /**
     * @param  list<ItemVendido>  $itens
     * @param  list<string>  $referenciadas  chaves das NF-e que esta cita
     * @param  array<string, string>  $responsavelTecnico
     */
    private function __construct(
        private ?Ambiente $ambiente = null,
        private string $referencia = '',
        private string $serie = '',
        private int $numero = 0,
        private string $naturezaOperacao = '',
        private PresencaDoComprador $presenca = PresencaDoComprador::Presencial,
        private FinalidadeDaNfe $finalidade = FinalidadeDaNfe::Normal,
        private TipoDeOperacaoNfe $tipo = TipoDeOperacaoNfe::Saida,
        private array $referenciadas = [],
        private ?Participante $emitente = null,
        private ?Participante $destinatario = null,
        private bool $consumidorFinal = false,
        private bool $interestadual = false,
        private array $itens = [],
        private ?Dinheiro $frete = null,
        private ?Dinheiro $desconto = null,
        private ModalidadeDeFrete $modalidadeFrete = ModalidadeDeFrete::SemFrete,
        private MeioDePagamento $meioPagamento = MeioDePagamento::Dinheiro,
        private string $informacoes = '',
        private array $responsavelTecnico = [],
    ) {}

    public static function novo(): self
    {
        return new self;
    }

    public function noAmbiente(Ambiente $ambiente): self
    {
        return $this->com(['ambiente' => $ambiente]);
    }

    public function identificadaPor(string $referencia): self
    {
        return $this->com(['referencia' => $referencia]);
    }

    public function numerada(string $serie, int $numero): self
    {
        return $this->com(['serie' => $serie, 'numero' => $numero]);
    }

    public function naOperacao(string $naturezaOperacao, PresencaDoComprador $presenca): self
    {
        return $this->com(['naturezaOperacao' => $naturezaOperacao, 'presenca' => $presenca]);
    }

    /**
     * Fora da finalidade normal, a nota cita as que a originam.
     *
     * @param  list<string>  $referenciadas  chaves de acesso
     */
    public function comFinalidade(FinalidadeDaNfe $finalidade, TipoDeOperacaoNfe $tipo, array $referenciadas = []): self
    {
        return $this->com(['finalidade' => $finalidade, 'tipo' => $tipo, 'referenciadas' => array_values($referenciadas)]);
    }

    public function emitidaPor(Participante $emitente): self
    {
        return $this->com(['emitente' => $emitente]);
    }

    /**
     * @param  bool  $interestadual  a UF do destinatário é outra que a do emitente
     */
    public function para(Participante $destinatario, bool $consumidorFinal, bool $interestadual): self
    {
        return $this->com(['destinatario' => $destinatario, 'consumidorFinal' => $consumidorFinal, 'interestadual' => $interestadual]);
    }

    /**
     * @param  list<ItemVendido>  $itens  na ordem do XML: a posição é o nItem
     */
    public function comItens(array $itens): self
    {
        return $this->com(['itens' => $itens]);
    }

    public function transportada(ModalidadeDeFrete $modalidade, Dinheiro $frete): self
    {
        return $this->com(['modalidadeFrete' => $modalidade, 'frete' => $frete]);
    }

    public function comDesconto(Dinheiro $desconto): self
    {
        return $this->com(['desconto' => $desconto]);
    }

    public function pagaCom(MeioDePagamento $meio): self
    {
        return $this->com(['meioPagamento' => $meio]);
    }

    public function comInformacoes(string $informacoes): self
    {
        return $this->com(['informacoes' => trim($informacoes)]);
    }

    /**
     * O infRespTec, que várias UFs exigem. Vazio, o grupo não sai.
     *
     * @param  array{CNPJ?: string, xContato?: string, email?: string, fone?: string}  $responsavel
     */
    public function comResponsavelTecnico(array $responsavel): self
    {
        return $this->com(['responsavelTecnico' => $responsavel]);
    }

    public function montar(): PayloadNfe
    {
        $this->exigirPreenchimento();

        assert($this->ambiente !== null && $this->emitente !== null && $this->destinatario !== null);

        $frete = $this->frete ?? Dinheiro::zero();
        $desconto = $this->desconto ?? Dinheiro::zero();
        $produtos = $this->valorDosProdutos();
        ['detalhes' => $detalhes, 'impostos' => $impostos] = $this->detalhes($frete, $desconto);
        $total = $produtos->somar($frete)->subtrair($desconto)->somar($impostos->acrescimoAoTotal());
        $semPagamento = $this->finalidade->semPagamento();

        if ($total->centavos < 0) {
            throw new LogicException(__('O desconto passa do valor dos produtos com o frete: a NF-e ficaria negativa.'));
        }

        return new PayloadNfe(CorpoDoPedido::semVazios([
            'ambiente' => $this->ambiente->value,
            'referencia' => $this->referencia,
            'infNFe' => [
                'ide' => $this->identificacao(),
                'emit' => $this->emitente->paraApi(),
                'dest' => ($this->ambiente === Ambiente::Homologacao
                    ? $this->destinatario->comNome(self::NOME_EM_HOMOLOGACAO)
                    : $this->destinatario)->paraApi(),
                'det' => $detalhes,
                'total' => ['ICMSTot' => $this->totais($produtos, $frete, $desconto, $impostos, $total)],
                'transp' => ['modFrete' => $this->modalidadeFrete->value],
                'pag' => ['detPag' => [$semPagamento
                    ? ['tPag' => MeioDePagamento::SemPagamento->value, 'vPag' => 0]
                    : [
                        'indPag' => 0,
                        'tPag' => $this->meioPagamento->value,
                        'vPag' => $this->meioPagamento->recebeValor() ? $total->emReais() : 0,
                    ]]],
                'infAdic' => ['infCpl' => $this->informacoes],
                'infRespTec' => $this->responsavelTecnico,
            ],
        ]));
    }

    /**
     * @return array<string, mixed>
     */
    private function identificacao(): array
    {
        return [
            'natOp' => $this->naturezaOperacao,
            'serie' => (int) $this->serie,
            'nNF' => $this->numero,
            'tpNF' => $this->tipo->value,
            'idDest' => $this->interestadual ? 2 : 1,
            'finNFe' => $this->finalidade->value,
            'indFinal' => $this->consumidorFinal ? 1 : 0,
            'indPres' => $this->presenca->value,
            'indIntermed' => in_array($this->presenca, self::PRESENCAS_SEM_INTERMEDIADOR, true) ? '' : 0,
            'NFref' => array_map(static fn (string $chave): array => ['refNFe' => $chave], $this->referenciadas),
        ];
    }

    /**
     * Os det, na ordem dos itens, e a soma dos impostos deles.
     *
     * @return array{detalhes: list<array<string, mixed>>, impostos: TotaisDeImpostos}
     */
    private function detalhes(Dinheiro $frete, Dinheiro $desconto): array
    {
        $valores = array_map(static fn (ItemVendido $item): Dinheiro => $item->valor(), $this->itens);
        $fretes = $frete->ratearPor($valores);
        $descontos = $desconto->ratearPor($valores);
        $cenario = new CenarioDaVenda(
            interestadual: $this->interestadual,
            consumidorFinal: $this->consumidorFinal,
            naoContribuinte: $this->destinatario?->naoContribuinte() ?? false,
            devolucao: $this->finalidade === FinalidadeDaNfe::Devolucao,
        );

        $detalhes = [];
        $impostos = TotaisDeImpostos::zero();

        foreach ($this->itens as $indice => $item) {
            ['det' => $det, 'totais' => $totais] = $item->detalhar($cenario, $fretes[$indice], $descontos[$indice]);
            $detalhes[] = $det;
            $impostos = $impostos->somar($totais);
        }

        return ['detalhes' => $detalhes, 'impostos' => $impostos];
    }

    /**
     * O ICMSTot: a soma dos impostos dos itens, mais produtos, frete e
     * desconto. O vNF já chega com ST e IPI somados.
     *
     * @return array<string, float|int>
     */
    private function totais(Dinheiro $produtos, Dinheiro $frete, Dinheiro $desconto, TotaisDeImpostos $impostos, Dinheiro $total): array
    {
        return [
            ...$impostos->paraApi(),
            'vProd' => $produtos->emReais(),
            'vFrete' => $frete->emReais(),
            'vSeg' => 0,
            'vDesc' => $desconto->emReais(),
            'vOutro' => 0,
            'vNF' => $total->emReais(),
        ];
    }

    private function valorDosProdutos(): Dinheiro
    {
        return array_reduce(
            $this->itens,
            static fn (Dinheiro $soma, ItemVendido $item): Dinheiro => $soma->somar($item->valor()),
            Dinheiro::zero(),
        );
    }

    /**
     * Um só lugar reconstrói o construtor: cada passo passa só o que muda.
     *
     * @param  array<string, mixed>  $mudancas
     */
    private function com(array $mudancas): self
    {
        return new self(...[...get_object_vars($this), ...$mudancas]);
    }

    private function exigirPreenchimento(): void
    {
        $faltando = array_keys(array_filter([
            __('ambiente') => $this->ambiente === null,
            __('emitente') => $this->emitente === null,
            __('destinatário') => $this->destinatario === null,
            __('número') => $this->numero < 1,
            __('natureza da operação') => $this->naturezaOperacao === '',
            __('itens') => $this->itens === [],
            __('nota referenciada') => $this->finalidade->exigeReferencia() && $this->referenciadas === [],
        ]));

        if ($faltando !== []) {
            throw new LogicException(__('NF-e incompleta, falta: :campos.', ['campos' => implode(', ', $faltando)]));
        }
    }
}
