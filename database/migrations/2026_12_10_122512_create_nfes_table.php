<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A NF-e modelo 55. O ciclo é o da NFS-e (gerar, transmitir, guardar o que a
 * SEFAZ devolveu), com o vocabulário da SEFAZ: a chave nasce na geração, o
 * cStat diz o desfecho e o nfeProc é o documento a guardar.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('nfes', function (Blueprint $tabela): void {
            $tabela->id();
            $tabela->foreignId('empresa_id')->constrained('empresas');
            $tabela->foreignId('cliente_id')->constrained('clientes');

            $tabela->string('referencia')->unique();
            $tabela->string('serie', 3);
            $tabela->unsignedBigInteger('numero');
            $tabela->string('ambiente', 20);
            $tabela->string('status', 20);

            $tabela->string('natureza_operacao', 60);
            $tabela->unsignedTinyInteger('presenca');
            $tabela->unsignedTinyInteger('modalidade_frete');
            $tabela->string('meio_pagamento', 2);
            $tabela->decimal('valor_frete', 15, 2)->default(0);
            $tabela->decimal('valor_desconto', 15, 2)->default(0);
            $tabela->text('informacoes_complementares')->nullable();

            // A geração: a chave e o XML que a recuperam se a transmissão se perder.
            $tabela->string('chave', 44)->nullable();
            $tabela->mediumText('xml_gerado')->nullable();

            // O desfecho na SEFAZ. O nfeProc não tem segunda via.
            $tabela->unsignedSmallInteger('cstat')->nullable();
            $tabela->string('protocolo')->nullable();
            $tabela->mediumText('xml_autorizado')->nullable();
            $tabela->boolean('xml_pendente')->default(false);

            $tabela->json('mensagens')->nullable();
            $tabela->timestamp('transmitida_em')->nullable();
            $tabela->timestamps();

            $tabela->unique(['empresa_id', 'serie', 'numero']);
            $tabela->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nfes');
    }
};
