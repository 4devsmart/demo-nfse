<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Enums\FinalidadeDaNfe;
use App\Domain\Enums\TipoDeOperacaoNfe;
use App\Models\NaturezaDeOperacao;
use Illuminate\Database\Seeder;

/**
 * As naturezas de operação que a NF-e oferece de saída: venda, as duas
 * devoluções, complementar e ajuste. São cadastro, e quem usa pode mudar o
 * texto ou o CFOP; o seeder só cria as que faltam.
 */
class NaturezaDeOperacaoSeeder extends Seeder
{
    public function run(): void
    {
        $naturezas = [
            ['descricao' => 'VENDA DE MERCADORIA', 'finalidade' => FinalidadeDaNfe::Normal, 'tipo' => TipoDeOperacaoNfe::Saida, 'cfop' => null],
            ['descricao' => 'DEVOLUCAO DE VENDA', 'finalidade' => FinalidadeDaNfe::Devolucao, 'tipo' => TipoDeOperacaoNfe::Entrada, 'cfop' => '1202'],
            ['descricao' => 'DEVOLUCAO DE COMPRA PARA COMERCIALIZACAO', 'finalidade' => FinalidadeDaNfe::Devolucao, 'tipo' => TipoDeOperacaoNfe::Saida, 'cfop' => '5202'],
            ['descricao' => 'COMPLEMENTO DE VALOR', 'finalidade' => FinalidadeDaNfe::Complementar, 'tipo' => TipoDeOperacaoNfe::Saida, 'cfop' => null],
            ['descricao' => 'AJUSTE', 'finalidade' => FinalidadeDaNfe::Ajuste, 'tipo' => TipoDeOperacaoNfe::Saida, 'cfop' => '5949'],
        ];

        foreach ($naturezas as $natureza) {
            NaturezaDeOperacao::query()->firstOrCreate(['descricao' => $natureza['descricao']], $natureza);
        }

        $this->command?->info(count($naturezas).' naturezas de operação da NF-e conferidas.');
    }
}
