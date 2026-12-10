<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * O CSOSN sai do produto e do item. O produto passa a apontar para uma regra
 * tributária; o item guarda a cópia dos parâmetros dela. A nota ganha a
 * natureza da operação, a finalidade, o tipo, as chaves que cita e os totais.
 *
 * O que já existe é convertido: cada CSOSN em uso vira uma regra do Simples,
 * e cada item guarda o seu CSOSN como parâmetro.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('produtos', function (Blueprint $tabela): void {
            $tabela->foreignId('regra_tributaria_id')->nullable()->after('cfop')->constrained('regras_tributarias');
        });

        Schema::table('itens_da_nfe', function (Blueprint $tabela): void {
            $tabela->json('parametros')->nullable()->after('cfop');
        });

        Schema::table('nfes', function (Blueprint $tabela): void {
            $tabela->foreignId('natureza_de_operacao_id')->nullable()->after('natureza_operacao')->constrained('naturezas_de_operacao');
            $tabela->unsignedTinyInteger('finalidade')->default(1)->after('natureza_de_operacao_id');
            $tabela->unsignedTinyInteger('tipo_operacao')->default(1)->after('finalidade');
            $tabela->json('notas_referenciadas')->nullable()->after('tipo_operacao');
            // O ICMSTot da última montagem: a lista mostra o vNF sem refazer a conta.
            $tabela->json('totais')->nullable()->after('valor_desconto');
        });

        $this->converterOCsosn();

        Schema::table('produtos', fn (Blueprint $tabela) => $tabela->dropColumn('csosn'));
        Schema::table('itens_da_nfe', fn (Blueprint $tabela) => $tabela->dropColumn('csosn'));
    }

    public function down(): void
    {
        Schema::table('produtos', function (Blueprint $tabela): void {
            $tabela->string('csosn', 3)->default('102');
            $tabela->dropConstrainedForeignId('regra_tributaria_id');
        });

        Schema::table('itens_da_nfe', function (Blueprint $tabela): void {
            $tabela->string('csosn', 3)->default('102');
            $tabela->dropColumn('parametros');
        });

        Schema::table('nfes', function (Blueprint $tabela): void {
            $tabela->dropConstrainedForeignId('natureza_de_operacao_id');
            $tabela->dropColumn(['finalidade', 'tipo_operacao', 'notas_referenciadas', 'totais']);
        });
    }

    private function converterOCsosn(): void
    {
        $agora = now();

        foreach (DB::table('produtos')->distinct()->pluck('csosn') as $csosn) {
            $regra = DB::table('regras_tributarias')->insertGetId([
                'nome' => "Simples Nacional — CSOSN {$csosn}",
                'parametros' => json_encode(['csosn' => $csosn, 'cst_pis' => '49', 'cst_cofins' => '49']),
                'created_at' => $agora,
                'updated_at' => $agora,
            ]);

            DB::table('produtos')->where('csosn', $csosn)->update(['regra_tributaria_id' => $regra]);
        }

        foreach (DB::table('itens_da_nfe')->distinct()->pluck('csosn') as $csosn) {
            DB::table('itens_da_nfe')->where('csosn', $csosn)->update([
                'parametros' => json_encode(['csosn' => $csosn, 'cst_pis' => '49', 'cst_cofins' => '49']),
            ]);
        }
    }
};
