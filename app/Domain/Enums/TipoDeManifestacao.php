<?php

declare(strict_types=1);

namespace App\Domain\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * O que o destinatário diz de uma NF-e emitida contra ele. A ciência e a
 * confirmação liberam o XML completo na distribuição, onde antes só vinha o
 * resumo; desconhecer e "operação não realizada" protegem contra nota fria.
 */
enum TipoDeManifestacao: string implements HasColor, HasLabel
{
    case Ciencia = 'ciencia';
    case Confirmacao = 'confirmacao';
    case Desconhecimento = 'desconhecimento';
    case NaoRealizada = 'nao_realizada';

    public function getLabel(): string
    {
        return match ($this) {
            self::Ciencia => __('Ciência da operação'),
            self::Confirmacao => __('Confirmação da operação'),
            self::Desconhecimento => __('Desconhecimento da operação'),
            self::NaoRealizada => __('Operação não realizada'),
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Ciencia => 'info',
            self::Confirmacao => 'success',
            self::Desconhecimento, self::NaoRealizada => 'danger',
        };
    }

    /** Só "não realizada" explica por quê, e nela é obrigatório. */
    public function exigeJustificativa(): bool
    {
        return $this === self::NaoRealizada;
    }

    /** Depois de ciência ou confirmação, a distribuição entrega o procNFe. */
    public function liberaOXml(): bool
    {
        return in_array($this, [self::Ciencia, self::Confirmacao], true);
    }
}
