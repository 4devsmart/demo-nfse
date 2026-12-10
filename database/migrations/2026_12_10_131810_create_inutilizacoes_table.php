<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * As faixas de numeração da NF-e declaradas à SEFAZ como não usadas. O
 * procInutNFe é a prova, e como o XML da nota, não tem segunda via.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inutilizacoes', function (Blueprint $tabela): void {
            $tabela->id();
            $tabela->foreignId('empresa_id')->constrained('empresas');
            $tabela->string('ambiente', 20);
            $tabela->string('serie', 3);
            $tabela->unsignedBigInteger('numero_inicial');
            $tabela->unsignedBigInteger('numero_final');
            $tabela->unsignedSmallInteger('ano')->nullable();
            $tabela->string('justificativa');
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
        Schema::dropIfExists('inutilizacoes');
    }
};
