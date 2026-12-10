<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * As regras tributárias da NF-e: CSOSN ou CST do ICMS, alíquotas, ST, DIFAL,
 * IPI e PIS/COFINS. O produto aponta para uma; o item da nota copia os
 * parâmetros na venda, e mudar a regra depois não reescreve nota emitida.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('regras_tributarias', function (Blueprint $tabela): void {
            $tabela->id();
            $tabela->string('nome', 80)->unique();
            $tabela->json('parametros');
            $tabela->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('regras_tributarias');
    }
};
