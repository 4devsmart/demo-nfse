<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Domain\Enums\Ambiente;
use App\Domain\Enums\Csosn;
use App\Domain\Enums\CstIcms;
use App\Domain\Enums\CstIpi;
use App\Domain\Enums\FinalidadeDaNfe;
use App\Domain\Enums\IndicadorDeIe;
use App\Domain\Enums\MeioDePagamento;
use App\Domain\Enums\ModalidadeDeFrete;
use App\Domain\Enums\OrigemDaMercadoria;
use App\Domain\Enums\PresencaDoComprador;
use App\Domain\Enums\SituacaoTributariaPisCofins;
use App\Domain\Enums\TipoDeOperacaoNfe;
use App\Domain\Nfe\Tributacao;
use App\Domain\ValueObjects\CodigoIbge;
use App\Domain\ValueObjects\Dinheiro;
use App\Domain\ValueObjects\DocumentoFederal;
use App\Fiscal\Dps\Endereco;
use App\Fiscal\Nfe\ConstrutorNfe;
use App\Fiscal\Nfe\ItemVendido;
use App\Fiscal\Nfe\Participante;
use LogicException;
use Tests\TestCase;

/**
 * A NF-e do Simples como a API a pede. A referência é o exemplo do Simples da
 * própria wrapper-api (`internal/nfe/testdata/pedidos/simples.json`): o que o
 * construtor deriva tem que bater com o que ali foi escrito à mão.
 */
class ConstrutorNfeTest extends TestCase
{
    public function test_a_nfe_do_simples_sai_como_o_exemplo_da_api(): void
    {
        $nfe = $this->construtor()->montar()->paraApi();
        $inf = $nfe['infNFe'];

        $this->assertSame('producao', $nfe['ambiente']);
        $this->assertSame(['natOp' => 'VENDA DE MERCADORIA', 'serie' => 1, 'nNF' => 1, 'tpNF' => 1, 'idDest' => 1, 'finNFe' => 1, 'indFinal' => 1, 'indPres' => 1, 'indIntermed' => 0], $inf['ide']);
        $this->assertSame(['CNPJ' => '11222333000181', 'xNome' => 'EMPRESA DE TESTE LTDA', 'enderEmit' => [
            'xLgr' => 'RUA DAS FLORES', 'nro' => '100', 'xBairro' => 'CENTRO', 'cMun' => '3550308', 'xMun' => 'SAO PAULO', 'UF' => 'SP', 'CEP' => '01001000', 'fone' => '1133334444',
        ], 'IE' => '111222333444', 'CRT' => 1], $inf['emit']);
        $this->assertSame(9, $inf['dest']['indIEDest']);
        $this->assertArrayNotHasKey('IE', $inf['dest'], 'não contribuinte não declara IE');
        $this->assertSame(['ICMSSN102' => ['orig' => 0, 'CSOSN' => '102']], $inf['det'][0]['imposto']['ICMS']);
        $this->assertSame(['PISOutr' => ['CST' => '49', 'vBC' => 0, 'pPIS' => 0.0, 'vPIS' => 0.0]], $inf['det'][0]['imposto']['PIS']);
        $this->assertSame('SEM GTIN', $inf['det'][0]['prod']['cEAN']);
        $this->assertSame(7.5, $inf['total']['ICMSTot']['vProd']);
        $this->assertSame(7.5, $inf['total']['ICMSTot']['vNF']);
        $this->assertSame(['detPag' => [['indPag' => 0, 'tPag' => '17', 'vPag' => 7.5]]], $inf['pag']);
        $this->assertSame(['modFrete' => 9], $inf['transp']);
    }

    public function test_em_homologacao_o_destinatario_leva_o_nome_que_a_sefaz_exige(): void
    {
        $nfe = $this->construtor()->noAmbiente(Ambiente::Homologacao)->montar()->paraApi();

        $this->assertSame(ConstrutorNfe::NOME_EM_HOMOLOGACAO, $nfe['infNFe']['dest']['xNome']);
    }

    public function test_venda_para_fora_do_estado_troca_o_cfop_e_o_destino(): void
    {
        $inf = $this->construtor(interestadual: true)->montar()->paraApi()['infNFe'];

        $this->assertSame(2, $inf['ide']['idDest']);
        $this->assertSame('6102', $inf['det'][0]['prod']['CFOP']);
    }

    /**
     * O total da nota é a soma dos itens, e a SEFAZ confere: frete e desconto
     * se dividem pelos itens até o último centavo.
     */
    public function test_frete_e_desconto_se_rateiam_pelos_itens(): void
    {
        $inf = $this->construtor()
            ->comItens([$this->caneta(quantidade: 1, preco: 10), $this->caneta(quantidade: 2, preco: 10)])
            ->transportada(ModalidadeDeFrete::PorContaDoEmitente, Dinheiro::deReais(10))
            ->comDesconto(Dinheiro::deReais(1))
            ->montar()->paraApi()['infNFe'];

        $this->assertSame([3.33, 6.67], array_map(static fn (array $det): float => $det['prod']['vFrete'], $inf['det']));
        $this->assertSame([0.33, 0.67], array_map(static fn (array $det): float => $det['prod']['vDesc'], $inf['det']));
        $this->assertSame(39.0, $inf['total']['ICMSTot']['vNF']);
        $this->assertSame(39.0, $inf['pag']['detPag'][0]['vPag']);
    }

    public function test_sem_pagamento_declara_valor_zero(): void
    {
        $pag = $this->construtor()->pagaCom(MeioDePagamento::SemPagamento)->montar()->paraApi()['infNFe']['pag'];

        $this->assertSame(0, $pag['detPag'][0]['vPag']);
    }

    public function test_presenca_fora_do_estabelecimento_nao_leva_intermediador(): void
    {
        $ide = $this->construtor()->naOperacao('VENDA', PresencaDoComprador::PresencialForaDoEstabelecimento)->montar()->paraApi()['infNFe']['ide'];

        $this->assertArrayNotHasKey('indIntermed', $ide);
    }

    public function test_nfe_sem_item_e_recusada_antes_de_sair(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('itens');

        $this->construtor()->comItens([])->montar();
    }

    public function test_desconto_maior_que_a_nota_e_recusado(): void
    {
        $this->expectException(LogicException::class);

        $this->construtor()->comDesconto(Dinheiro::deReais(100))->montar();
    }

    /**
     * O exemplo do regime normal da API (`normal_difal.json`): liquidificador
     * de R$ 200 para consumidor de outra UF, com IPI de 5%, ICMS de 12% sobre
     * a base com o IPI, DIFAL de 20% e FCP de 2% no destino, PIS e COFINS.
     */
    public function test_o_regime_normal_com_difal_bate_com_o_exemplo_da_api(): void
    {
        $regra = new Tributacao(
            cstIcms: CstIcms::Tributada, aliquotaIcms: 18, aliquotaIcmsInterestadual: 12,
            aliquotaIcmsDestino: 20, aliquotaFcpDestino: 2,
            cstIpi: CstIpi::SaidaTributada, aliquotaIpi: 5,
            cstPis: SituacaoTributariaPisCofins::TributavelAliquotaBasica, aliquotaPis: 1.65,
            cstCofins: SituacaoTributariaPisCofins::TributavelAliquotaBasica, aliquotaCofins: 7.6,
        );

        $inf = $this->construtor(interestadual: true)
            ->comItens([new ItemVendido('002', 'LIQUIDIFICADOR 110V', '85094050', 'UN', '5108', $regra, OrigemDaMercadoria::Nacional, 1, 200)])
            ->montar()->paraApi()['infNFe'];
        $imposto = $inf['det'][0]['imposto'];

        $this->assertSame('6108', $inf['det'][0]['prod']['CFOP']);
        $this->assertSame(['orig' => 0, 'CST' => '00', 'modBC' => 3, 'vBC' => 210.0, 'pICMS' => 12.0, 'vICMS' => 25.2], $imposto['ICMS']['ICMS00']);
        $this->assertSame(['cEnq' => '999', 'IPITrib' => ['CST' => '50', 'vBC' => 200.0, 'pIPI' => 5.0, 'vIPI' => 10.0]], $imposto['IPI']);
        $this->assertSame(['PISAliq' => ['CST' => '01', 'vBC' => 200.0, 'pPIS' => 1.65, 'vPIS' => 3.3]], $imposto['PIS']);
        $this->assertSame(['COFINSAliq' => ['CST' => '01', 'vBC' => 200.0, 'pCOFINS' => 7.6, 'vCOFINS' => 15.2]], $imposto['COFINS']);
        $this->assertSame([
            'vBCUFDest' => 210.0, 'vBCFCPUFDest' => 210.0, 'pFCPUFDest' => 2.0, 'pICMSUFDest' => 20.0, 'pICMSInter' => 12.0,
            'pICMSInterPart' => 100, 'vFCPUFDest' => 4.2, 'vICMSUFDest' => 16.8, 'vICMSUFRemet' => 0,
        ], $imposto['ICMSUFDest']);

        $total = $inf['total']['ICMSTot'];
        $this->assertSame([210.0, 25.2, 4.2, 16.8, 10.0, 3.3, 15.2, 210.0], [
            $total['vBC'], $total['vICMS'], $total['vFCPUFDest'], $total['vICMSUFDest'], $total['vIPI'], $total['vPIS'], $total['vCOFINS'], $total['vNF'],
        ]);
    }

    /** ST pela MVA: a base leva a margem, e o ICMS próprio se deduz do ST. */
    public function test_a_substituicao_deduz_o_icms_proprio_e_soma_ao_total(): void
    {
        $regra = new Tributacao(cstIcms: CstIcms::TributadaComSubstituicao, aliquotaIcms: 18, mvaSt: 40, aliquotaIcmsSt: 18, aliquotaFcpSt: 2);

        $inf = $this->construtor()->comItens([$this->caneta(quantidade: 1, preco: 100, tributacao: $regra)])->montar()->paraApi()['infNFe'];
        $icms = $inf['det'][0]['imposto']['ICMS']['ICMS10'];

        // Base ST 140; ST 140 × 18% − 18 de próprio = 7,20; FCP-ST 2,80.
        $this->assertSame([100.0, 18.0, 4, 40.0, 140.0, 7.2, 2.8], [$icms['vBC'], $icms['vICMS'], $icms['modBCST'], $icms['pMVAST'], $icms['vBCST'], $icms['vICMSST'], $icms['vFCPST']]);
        $this->assertSame(110.0, $inf['total']['ICMSTot']['vNF']);
        $this->assertSame([140.0, 7.2, 2.8], [$inf['total']['ICMSTot']['vBCST'], $inf['total']['ICMSTot']['vST'], $inf['total']['ICMSTot']['vFCPST']]);
    }

    public function test_reducao_de_base_e_diferimento(): void
    {
        $reduzida = $this->construtor()->comItens([$this->caneta(quantidade: 1, preco: 100, tributacao: new Tributacao(cstIcms: CstIcms::ComReducaoDeBase, aliquotaIcms: 18, reducaoBc: 33.33))])
            ->montar()->paraApi()['infNFe']['det'][0]['imposto']['ICMS']['ICMS20'];
        $diferida = $this->construtor()->comItens([$this->caneta(quantidade: 1, preco: 100, tributacao: new Tributacao(cstIcms: CstIcms::Diferimento, aliquotaIcms: 18, diferimento: 100))])
            ->montar()->paraApi()['infNFe']['det'][0]['imposto']['ICMS']['ICMS51'];

        $this->assertSame([33.33, 66.67, 12.0], [$reduzida['pRedBC'], $reduzida['vBC'], $reduzida['vICMS']]);
        $this->assertSame([18.0, 100.0, 18.0, 0.0], [$diferida['vICMSOp'], $diferida['pDif'], $diferida['vICMSDif'], $diferida['vICMS']]);
    }

    /** No Simples o ST deduz o ICMS próprio calculado, mesmo sem destaque, e o crédito vai ao comprador. */
    public function test_simples_com_credito_e_substituicao(): void
    {
        $regra = new Tributacao(csosn: Csosn::ComCreditoESubstituicao, aliquotaIcms: 18, mvaSt: 40, aliquotaIcmsSt: 18, aliquotaCreditoSn: 2.56);

        $inf = $this->construtor()->comItens([$this->caneta(quantidade: 1, preco: 100, tributacao: $regra)])->montar()->paraApi()['infNFe'];
        $icms = $inf['det'][0]['imposto']['ICMS']['ICMSSN201'];

        $this->assertSame([2.56, 2.56, 140.0, 7.2], [$icms['pCredSN'], $icms['vCredICMSSN'], $icms['vBCST'], $icms['vICMSST']]);
        $this->assertArrayNotHasKey('vICMS', $icms);
        $this->assertSame(0.0, $inf['total']['ICMSTot']['vICMS']);
        $this->assertSame(107.2, $inf['total']['ICMSTot']['vNF']);
    }

    /** A devolução cita a nota, não recebe pagamento e devolve o IPI no impostoDevol. */
    public function test_a_devolucao_referencia_a_nota_e_devolve_o_ipi(): void
    {
        $regra = new Tributacao(cstIcms: CstIcms::Tributada, aliquotaIcms: 18, cstIpi: CstIpi::EntradaComCredito, aliquotaIpi: 10);

        $inf = $this->construtor()
            ->comFinalidade(FinalidadeDaNfe::Devolucao, TipoDeOperacaoNfe::Entrada, ['35261211222333000181550010000000021000000020'])
            ->comItens([new ItemVendido('001', 'CANETA', '96081000', 'UN', '1202', $regra, OrigemDaMercadoria::Nacional, 1, 100)])
            ->montar()->paraApi()['infNFe'];

        $this->assertSame([0, 4, [['refNFe' => '35261211222333000181550010000000021000000020']]], [$inf['ide']['tpNF'], $inf['ide']['finNFe'], $inf['ide']['NFref']]);
        $this->assertArrayNotHasKey('IPI', $inf['det'][0]['imposto']);
        $this->assertSame(['pDevol' => 100, 'IPI' => ['vIPIDevol' => 10.0]], $inf['det'][0]['impostoDevol']);
        $this->assertSame([0.0, 10.0, 110.0], [$inf['total']['ICMSTot']['vIPI'], $inf['total']['ICMSTot']['vIPIDevol'], $inf['total']['ICMSTot']['vNF']]);
        $this->assertSame([['tPag' => '90', 'vPag' => 0]], $inf['pag']['detPag']);
    }

    public function test_finalidade_que_exige_referencia_sem_chave_e_recusada(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('nota referenciada');

        $this->construtor()->comFinalidade(FinalidadeDaNfe::Complementar, TipoDeOperacaoNfe::Saida)->montar();
    }

    public function test_pis_nao_tributado_sai_so_com_o_codigo(): void
    {
        $regra = new Tributacao(cstIcms: CstIcms::Isenta, cstPis: SituacaoTributariaPisCofins::IsentaDaContribuicao, cstCofins: SituacaoTributariaPisCofins::IsentaDaContribuicao);

        $imposto = $this->construtor()->comItens([$this->caneta(tributacao: $regra)])->montar()->paraApi()['infNFe']['det'][0]['imposto'];

        $this->assertSame(['ICMS40' => ['orig' => 0, 'CST' => '40']], $imposto['ICMS']);
        $this->assertSame(['PISNT' => ['CST' => '07']], $imposto['PIS']);
    }

    private function construtor(bool $interestadual = false): ConstrutorNfe
    {
        $saoPaulo = static fn (string $logradouro, string $numero, string $bairro, string $cep): Endereco => new Endereco(
            CodigoIbge::deSeteDigitos('3550308'), 'SP', $cep, $logradouro, $numero, $bairro, nomeDoMunicipio: 'SAO PAULO',
        );

        return ConstrutorNfe::novo()
            ->noAmbiente(Ambiente::Producao)
            ->identificadaPor('pedido-simples-1')
            ->numerada('1', 1)
            ->naOperacao('VENDA DE MERCADORIA', PresencaDoComprador::Presencial)
            ->emitidaPor(Participante::emitente(
                DocumentoFederal::deCpfOuCnpj('11222333000181'), 'EMPRESA DE TESTE LTDA',
                $saoPaulo('RUA DAS FLORES', '100', 'CENTRO', '01001000'), '111222333444', 1, '1133334444',
            ))
            ->para(Participante::destinatario(
                DocumentoFederal::deCpfOuCnpj('52998224725'), 'CONSUMIDOR',
                $saoPaulo('AVENIDA PAULISTA', '1000', 'BELA VISTA', '01310100'), IndicadorDeIe::NaoContribuinte, '123',
            ), consumidorFinal: true, interestadual: $interestadual)
            ->comItens([$this->caneta()])
            ->pagaCom(MeioDePagamento::Pix);
    }

    private function caneta(float $quantidade = 3, float $preco = 2.5, ?Tributacao $tributacao = null): ItemVendido
    {
        return new ItemVendido('001', 'CANETA ESFEROGRAFICA AZUL', '96081000', 'UN', '5102', $tributacao ?? Tributacao::doSimples(), OrigemDaMercadoria::Nacional, $quantidade, $preco);
    }
}
