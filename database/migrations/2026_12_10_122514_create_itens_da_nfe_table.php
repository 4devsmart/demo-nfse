<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Os itens da NF-e, na ordem em que vão ao XML: a posição é o nItem. Cada item
 * guarda a cópia do produto como foi vendido.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('itens_da_nfe', function (Blueprint $tabela): void {
            $tabela->id();
            $tabela->foreignId('nfe_id')->constrained('nfes')->cascadeOnDelete();
            $tabela->foreignId('produto_id')->nullable()->constrained('produtos')->nullOnDelete();
            $tabela->unsignedSmallInteger('ordem');

            $tabela->string('codigo', 60);
            $tabela->string('descricao', 120);
            $tabela->string('ncm', 8);
            $tabela->string('cest', 7)->nullable();
            $tabela->string('gtin', 14)->nullable();
            $tabela->string('unidade', 6);
            $tabela->unsignedTinyInteger('origem');
            $tabela->string('cfop', 4);
            $tabela->string('csosn', 3);

            $tabela->decimal('quantidade', 15, 4);
            $tabela->decimal('valor_unitario', 15, 4);

            $tabela->unique(['nfe_id', 'ordem']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('itens_da_nfe');
    }
};
