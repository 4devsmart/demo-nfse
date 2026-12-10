<?php

declare(strict_types=1);

namespace App\Fiscal\Respostas;

/**
 * O desfecho da NF-e no vocabulário da API (`DesfechoNFe.status`).
 */
enum SituacaoNaSefaz: string
{
    case Autorizado = 'autorizado';
    case Denegado = 'denegado';
    case Rejeitado = 'rejeitado';
    case Processando = 'processando';
    case Cancelado = 'cancelado';
    case Inexistente = 'inexistente';
    case Erro = 'erro';
}
