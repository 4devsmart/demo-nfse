<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * As manifestações do emitente como destinatário de NF-e de terceiros. A nota
 * não é deste sistema: o que liga a manifestação a ela é a chave.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('manifestacoes', function (Blueprint $tabela): void {
            $tabela->id();
            $tabela->foreignId('empresa_id')->constrained('empresas');
            $tabela->string('chave', 44)->index();
            $tabela->string('tipo', 20);
            $tabela->string('justificativa')->nullable();
            $tabela->string('desfecho', 20);
            $tabela->unsignedSmallInteger('cstat')->nullable();
            $tabela->string('motivo')->nullable();
            $tabela->string('protocolo', 20)->nullable();
            $tabela->mediumText('xml')->nullable();
            $tabela->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('manifestacoes');
    }
};
