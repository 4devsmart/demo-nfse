<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * As naturezas de operação da NF-e: o texto do natOp, a finalidade, se é
 * entrada ou saída e o CFOP que vale para todos os itens. Sem CFOP, cada item
 * usa o do produto.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('naturezas_de_operacao', function (Blueprint $tabela): void {
            $tabela->id();
            $tabela->string('descricao', 60)->unique();
            $tabela->unsignedTinyInteger('finalidade');
            $tabela->unsignedTinyInteger('tipo');
            $tabela->string('cfop', 4)->nullable();
            $tabela->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('naturezas_de_operacao');
    }
};
