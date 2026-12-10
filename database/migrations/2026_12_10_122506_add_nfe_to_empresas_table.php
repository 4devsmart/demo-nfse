<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * O que a NF-e pede do emitente e a NFS-e não: a inscrição estadual e a
 * numeração própria do modelo 55, separada da DPS. O CRT não vira coluna: ele
 * sai do regime do Simples que o cadastro já tem.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('empresas', function (Blueprint $tabela): void {
            $tabela->string('inscricao_estadual', 20)->nullable()->after('inscricao_municipal');
            $tabela->string('serie_nfe', 3)->default('1')->after('proximo_numero_dps');
            $tabela->unsignedBigInteger('proximo_numero_nfe')->default(1)->after('serie_nfe');
        });
    }

    public function down(): void
    {
        Schema::table('empresas', function (Blueprint $tabela): void {
            $tabela->dropColumn(['inscricao_estadual', 'serie_nfe', 'proximo_numero_nfe']);
        });
    }
};
