<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Os eventos enviados para uma NF-e: cancelamento e cartas de correção. Toda
 * tentativa fica, também a recusada e a sem resposta: é o histórico que diz
 * qual sequência de carta vem a seguir e o que a SEFAZ respondeu.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('eventos_da_nfe', function (Blueprint $tabela): void {
            $tabela->id();
            $tabela->foreignId('nfe_id')->constrained('nfes')->cascadeOnDelete();
            $tabela->string('tipo', 6);
            $tabela->unsignedTinyInteger('sequencia');
            $tabela->text('texto');
            $tabela->string('desfecho', 20);
            $tabela->unsignedSmallInteger('cstat')->nullable();
            $tabela->string('motivo')->nullable();
            $tabela->string('protocolo', 20)->nullable();
            $tabela->string('registrado_em', 40)->nullable();
            $tabela->mediumText('xml')->nullable();
            $tabela->timestamps();

            $tabela->index(['nfe_id', 'tipo']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('eventos_da_nfe');
    }
};
