<?php

declare(strict_types=1);

namespace App\Domain\Enums;

use Filament\Support\Contracts\HasDescription;
use Filament\Support\Contracts\HasLabel;

/**
 * As consultas avulsas de `POST /v1/nfse/consultas/{tipo}`. O valor é o
 * segmento da rota, e cada caso diz quais campos aceita e quais exige: a tela
 * mostra os campos a partir daqui, e o pedido recusa com a mesma lista.
 */
enum TipoDeConsultaNfse: string implements HasDescription, HasLabel
{
    case Numero = 'numero';
    case Faixa = 'faixa';
    case Rps = 'rps';
    case Situacao = 'situacao';
    case LoteRps = 'lote-rps';

    public function getLabel(): string
    {
        return match ($this) {
            self::Numero => __('Por número da NFS-e'),
            self::Faixa => __('Por faixa de números'),
            self::Rps => __('Por RPS'),
            self::Situacao => __('Situação do lote'),
            self::LoteRps => __('Lote de RPS'),
        };
    }

    public function getDescription(): string
    {
        return match ($this) {
            self::Numero => __('A nota que o provedor numerou, pelo número dela.'),
            self::Faixa => __('Todas as notas entre dois números, em páginas.'),
            self::Rps => __('Aquele RPS virou nota? Pelo par série e número.'),
            self::Situacao => __('O lote assíncrono já foi processado? Pelo protocolo.'),
            self::LoteRps => __('As notas que um lote assíncrono gerou, pelo protocolo.'),
        };
    }

    /**
     * @return list<string>
     */
    public function camposAceitos(): array
    {
        return match ($this) {
            self::Numero => ['numero', 'pagina'],
            self::Faixa => ['numero', 'numero_final', 'pagina'],
            self::Rps => ['numero', 'serie', 'tipo', 'codigo_verificacao'],
            self::Situacao, self::LoteRps => ['protocolo', 'numero_lote'],
        };
    }

    /**
     * @return list<string>
     */
    public function camposExigidos(): array
    {
        return match ($this) {
            self::Numero => ['numero'],
            self::Faixa => ['numero', 'numero_final'],
            self::Rps => ['numero', 'serie'],
            self::Situacao, self::LoteRps => ['protocolo'],
        };
    }
}
