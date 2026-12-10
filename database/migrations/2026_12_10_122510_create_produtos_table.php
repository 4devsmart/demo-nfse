<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A mercadoria vendida na NF-e. O item da nota copia estes campos no momento
 * da venda: mudar o cadastro depois não reescreve nota que já existe.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('produtos', function (Blueprint $tabela): void {
            $tabela->id();
            $tabela->string('codigo', 60)->unique();
            $tabela->string('descricao', 120);
            $tabela->string('ncm', 8);
            $tabela->string('cest', 7)->nullable();
            $tabela->string('gtin', 14)->nullable();
            $tabela->string('unidade', 6);
            $tabela->decimal('preco', 15, 4);
            $tabela->unsignedTinyInteger('origem')->default(0);
            $tabela->string('cfop', 4)->default('5102');
            $tabela->string('csosn', 3)->default('102');
            $tabela->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('produtos');
    }
};
