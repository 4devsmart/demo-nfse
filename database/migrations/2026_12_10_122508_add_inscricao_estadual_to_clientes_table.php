<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * O destinatário da NF-e declara a relação dele com o ICMS: contribuinte (com
 * IE), isento ou não contribuinte. É o indIEDest, e dele sai o consumidor final.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clientes', function (Blueprint $tabela): void {
            $tabela->string('inscricao_estadual', 20)->nullable()->after('inscricao_municipal');
            $tabela->unsignedTinyInteger('indicador_ie')->default(9)->after('inscricao_estadual');
        });
    }

    public function down(): void
    {
        Schema::table('clientes', function (Blueprint $tabela): void {
            $tabela->dropColumn(['inscricao_estadual', 'indicador_ie']);
        });
    }
};
