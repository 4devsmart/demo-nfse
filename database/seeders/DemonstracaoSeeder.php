<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Enums\Ambiente;
use App\Domain\Enums\Csosn;
use App\Domain\Enums\CstIcms;
use App\Domain\Enums\CstIpi;
use App\Domain\Enums\OrigemDaMercadoria;
use App\Domain\Enums\RegimeDeApuracaoDoSimples;
use App\Domain\Enums\RegimeEspecialTributacao;
use App\Domain\Enums\RegimeSimplesNacional;
use App\Domain\Enums\SituacaoTributariaPisCofins;
use App\Domain\Enums\TipoPessoa;
use App\Domain\Nfe\Tributacao;
use App\Models\Cidade;
use App\Models\Cliente;
use App\Models\Empresa;
use App\Models\Produto;
use App\Models\RegraTributaria;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * O minimo para abrir o painel e emitir: um usuario, um emitente e um tomador.
 * Rio de Janeiro por ser Padrao Nacional, o layout que a API monta por inteiro.
 */
class DemonstracaoSeeder extends Seeder
{
    private const MUNICIPIO_DA_DEMONSTRACAO = '3304557';

    public function run(): void
    {
        User::query()->firstOrCreate(
            ['email' => 'admin@nfse.test'],
            ['name' => 'Administrador', 'password' => Hash::make('senha-demo')],
        );

        $cidade = Cidade::query()->where('codigo_ibge', self::MUNICIPIO_DA_DEMONSTRACAO)->first();

        if (! $cidade instanceof Cidade) {
            $this->command?->warn('Rode o CidadeSeeder antes: a demonstração precisa do município.');

            return;
        }

        $this->criarEmitente($cidade);
        $this->criarComercio($cidade);
        $this->criarDistribuidora($cidade);
        $this->criarTomador($cidade);
        $this->criarProdutos();

        $this->command?->info('Acesso: admin@nfse.test / senha-demo');
    }

    private function criarEmitente(Cidade $cidade): void
    {
        Empresa::query()->firstOrCreate(['cnpj' => '19131243000197'], [
            'razao_social' => 'Estúdio de Software Demonstração LTDA',
            'nome_fantasia' => 'Demo Software',
            'inscricao_municipal' => '1234567',
            'cidade_id' => $cidade->getKey(),
            'cep' => '20040020',
            'logradouro' => 'Rua da Assembleia',
            'numero' => '10',
            'bairro' => 'Centro',
            'telefone' => '2133334444',
            'email' => 'fiscal@demo.test',
            'regime_simples_nacional' => RegimeSimplesNacional::NaoOptante,
            'regime_especial' => RegimeEspecialTributacao::Nenhum,
            'ambiente' => Ambiente::Homologacao,
            'serie_dps' => '1',
            'proximo_numero_dps' => 1,
            'codigo_servico_padrao' => '010701',
            'item_lista_servico_padrao' => '01.07',
            'cnae_padrao' => '6201501',
            'aliquota_iss_padrao' => 5,

            // Regime normal: valem os percentuais da IN RFB 459/2004, que
            // somados sao a CSRF de 4,65%, e o IRRF de 1,5% do art. 714 do
            // RIR/2018. A previdenciaria fica zerada porque desenvolvimento de
            // software nao e cessao de mao de obra.
            //
            // Aliquota preenchida nao e retencao: quem diz o que o tomador
            // retem e cada nota, na pergunta "ha retencao de tributos federais".
            'cst_pis_cofins_padrao' => SituacaoTributariaPisCofins::TributavelAliquotaBasica,
            'aliquota_pis_padrao' => 0.65,
            'aliquota_cofins_padrao' => 3,
            'aliquota_csll_padrao' => 1,
            'aliquota_irrf_padrao' => 1.5,
            'aliquota_previdenciaria_padrao' => 0,

            // Reforma Tributaria: tributacao integral, e o servico se considera
            // ocorrido no domicilio do adquirente.
            'cst_ibs_cbs_padrao' => '000',
            'classificacao_tributaria_padrao' => '000001',
            'indicador_de_operacao_padrao' => '100301',
        ]);
    }

    /**
     * O emitente da NF-e do Simples: um comércio optante, com inscrição
     * estadual. O do regime normal é a distribuidora.
     */
    private function criarComercio(Cidade $cidade): void
    {
        Empresa::query()->firstOrCreate(['cnpj' => '11222333000181'], [
            'razao_social' => 'Papelaria Demonstração ME',
            'nome_fantasia' => 'Demo Papelaria',
            'inscricao_estadual' => '12345674',
            'cidade_id' => $cidade->getKey(),
            'cep' => '20040020',
            'logradouro' => 'Rua da Assembleia',
            'numero' => '20',
            'bairro' => 'Centro',
            'telefone' => '2133335555',
            'email' => 'vendas@demo.test',
            'regime_simples_nacional' => RegimeSimplesNacional::OptanteMicroEmpresa,
            'regime_apuracao_simples' => RegimeDeApuracaoDoSimples::FederaisEMunicipalPeloSimples,
            'regime_especial' => RegimeEspecialTributacao::Nenhum,
            'ambiente' => Ambiente::Homologacao,
            'serie_nfe' => '1',
            'proximo_numero_nfe' => 1,
        ]);
    }

    /**
     * O emitente do regime normal: com ele a NF-e destaca ICMS, IPI, PIS e
     * COFINS, e a venda a consumidor de outra UF leva o DIFAL.
     */
    private function criarDistribuidora(Cidade $cidade): void
    {
        Empresa::query()->firstOrCreate(['cnpj' => '11444777000161'], [
            'razao_social' => 'Distribuidora Demonstração LTDA',
            'nome_fantasia' => 'Demo Distribuidora',
            'inscricao_estadual' => '87654320',
            'cidade_id' => $cidade->getKey(),
            'cep' => '20040020',
            'logradouro' => 'Rua da Assembleia',
            'numero' => '30',
            'bairro' => 'Centro',
            'telefone' => '2133336666',
            'email' => 'faturamento@demo.test',
            'regime_simples_nacional' => RegimeSimplesNacional::NaoOptante,
            'regime_especial' => RegimeEspecialTributacao::Nenhum,
            'ambiente' => Ambiente::Homologacao,
            'serie_nfe' => '1',
            'proximo_numero_nfe' => 1,
        ]);
    }

    /**
     * Uma regra de cada regime, e uma com ST, para o catálogo mostrar o
     * cálculo de cada caso. Os produtos da papelaria usam a do Simples; o
     * liquidificador e a lâmpada, as do regime normal.
     */
    private function criarProdutos(): void
    {
        $simples = $this->regra('Simples Nacional — CSOSN 102', Tributacao::doSimples(Csosn::TributadaSemCredito));
        $normal = $this->regra('Regime normal — ICMS 18%, IPI 5%', new Tributacao(
            cstIcms: CstIcms::Tributada, aliquotaIcms: 18, aliquotaIcmsInterestadual: 12, aliquotaIcmsDestino: 20, aliquotaFcpDestino: 2,
            cstIpi: CstIpi::SaidaTributada, aliquotaIpi: 5,
            cstPis: SituacaoTributariaPisCofins::TributavelAliquotaBasica, aliquotaPis: 1.65,
            cstCofins: SituacaoTributariaPisCofins::TributavelAliquotaBasica, aliquotaCofins: 7.6,
        ));
        $comSt = $this->regra('Regime normal — ICMS 18% com ST (MVA 40%)', new Tributacao(
            cstIcms: CstIcms::TributadaComSubstituicao, aliquotaIcms: 18, aliquotaIcmsInterestadual: 12, mvaSt: 40, aliquotaIcmsSt: 18, aliquotaFcpSt: 2,
            cstPis: SituacaoTributariaPisCofins::TributavelAliquotaBasica, aliquotaPis: 1.65,
            cstCofins: SituacaoTributariaPisCofins::TributavelAliquotaBasica, aliquotaCofins: 7.6,
        ));

        $produtos = [
            ['codigo' => 'CAN-AZ', 'descricao' => 'Caneta esferográfica azul', 'ncm' => '96081000', 'unidade' => 'UN', 'preco' => 2.5, 'regra' => $simples],
            ['codigo' => 'CAD-96', 'descricao' => 'Caderno universitário 96 folhas', 'ncm' => '48202000', 'unidade' => 'UN', 'preco' => 18.9, 'regra' => $simples],
            ['codigo' => 'PAP-A4', 'descricao' => 'Papel sulfite A4 resma 500 folhas', 'ncm' => '48025610', 'unidade' => 'PCT', 'preco' => 32, 'regra' => $simples],
            ['codigo' => 'LIQ-110', 'descricao' => 'Liquidificador 110V', 'ncm' => '85094050', 'unidade' => 'UN', 'preco' => 200, 'regra' => $normal],
            ['codigo' => 'LAM-LED', 'descricao' => 'Lâmpada LED 9W', 'ncm' => '85395200', 'cest' => '0911100', 'unidade' => 'UN', 'preco' => 12, 'regra' => $comSt],
        ];

        foreach ($produtos as $produto) {
            $regra = $produto['regra'];
            unset($produto['regra']);

            Produto::query()->firstOrCreate(['codigo' => $produto['codigo']], [
                ...$produto,
                'origem' => OrigemDaMercadoria::Nacional,
                'cfop' => '5102',
                'regra_tributaria_id' => $regra->getKey(),
            ]);
        }
    }

    private function regra(string $nome, Tributacao $tributacao): RegraTributaria
    {
        return RegraTributaria::query()->firstOrCreate(['nome' => $nome], ['parametros' => $tributacao->paraArray()]);
    }

    private function criarTomador(Cidade $cidade): void
    {
        Cliente::query()->firstOrCreate(['cpf_cnpj' => '45543915000181'], [
            'tipo_pessoa' => TipoPessoa::Juridica,
            'razao_social' => 'Comércio Exemplo S.A.',
            'inscricao_municipal' => '7654321',
            'cidade_id' => $cidade->getKey(),
            'cep' => '20031170',
            'logradouro' => 'Avenida Rio Branco',
            'numero' => '100',
            'bairro' => 'Centro',
            'telefone' => '2144445555',
            'email' => 'contas@exemplo.test',
        ]);
    }
}
