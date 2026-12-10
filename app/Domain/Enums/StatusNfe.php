<?php

declare(strict_types=1);

namespace App\Domain\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

/**
 * O ciclo da NF-e neste sistema, no vocabulário que a API devolve.
 *
 * Rejeitada não consumiu o número: a nota se corrige e sai de novo com a
 * mesma série e número. Denegada consumiu, e o nfeProc dela se guarda.
 * Processando e Indeterminada são a mesma cautela da NFS-e: a SEFAZ pode ter
 * a nota, e a pergunta é a consulta pelo XML gerado, nunca o reenvio.
 */
enum StatusNfe: string implements HasColor, HasIcon, HasLabel
{
    case Rascunho = 'rascunho';
    case XmlGerado = 'xml_gerado';
    case Processando = 'processando';
    case Autorizada = 'autorizada';
    case Denegada = 'denegada';
    case Rejeitada = 'rejeitada';
    case Indeterminada = 'indeterminada';
    case Cancelada = 'cancelada';

    public function getLabel(): string
    {
        return match ($this) {
            self::Rascunho => __('Rascunho'),
            self::XmlGerado => __('XML gerado'),
            self::Processando => __('Em processamento'),
            self::Autorizada => __('Autorizada'),
            self::Denegada => __('Denegada'),
            self::Rejeitada => __('Rejeitada'),
            self::Indeterminada => __('Desfecho indeterminado'),
            self::Cancelada => __('Cancelada'),
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Rascunho => 'gray',
            self::XmlGerado, self::Processando => 'info',
            self::Autorizada => 'success',
            self::Denegada, self::Rejeitada, self::Cancelada => 'danger',
            self::Indeterminada => 'warning',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Rascunho => Heroicon::OutlinedPencilSquare,
            self::XmlGerado => Heroicon::OutlinedDocumentText,
            self::Processando => Heroicon::OutlinedClock,
            self::Autorizada => Heroicon::OutlinedCheckBadge,
            self::Denegada => Heroicon::OutlinedNoSymbol,
            self::Rejeitada => Heroicon::OutlinedXCircle,
            self::Indeterminada => Heroicon::OutlinedQuestionMarkCircle,
            self::Cancelada => Heroicon::OutlinedArchiveBoxXMark,
        };
    }

    /**
     * O que fazer agora, a frase em destaque na nota.
     */
    public function proximoPasso(): string
    {
        return match ($this) {
            self::Rascunho => __('Gere o XML para conferir antes de transmitir, ou emita direto, que faz os dois passos.'),
            self::XmlGerado => __('O XML e a chave estão guardados e nada saiu. Transmita para a SEFAZ.'),
            self::Processando => __('A SEFAZ recebeu e ainda não decidiu. Consulte pelo XML para saber o desfecho.'),
            self::Autorizada => __('Autorizada. Guarde o XML: não há segunda via dele.'),
            self::Denegada => __('A SEFAZ denegou: o número foi consumido e o XML se guarda. Não há como reaproveitar a nota.'),
            self::Rejeitada => __('A SEFAZ recusou. Use "Corrigir": a nota continua a mesma, com a mesma série e número, e o XML é gerado de novo.'),
            self::Indeterminada => __('Não reenvie: a nota pode já existir na SEFAZ. Use "Consultar na SEFAZ" para descobrir.'),
            self::Cancelada => __('Cancelada. Para refazer a venda, abra uma nova NF-e.'),
        };
    }

    /**
     * A chamada da API que tira a nota deste estado. Null nos estados finais.
     */
    public function chamadaQueAvanca(): ?string
    {
        return match ($this) {
            self::Rascunho, self::Rejeitada => 'POST /v1/nfe/xml',
            self::XmlGerado => 'POST /v1/nfe/transmissao',
            self::Processando, self::Indeterminada => 'POST /v1/nfe/consulta',
            self::Autorizada => 'POST /v1/nfe/eventos/cancelamento',
            self::Denegada, self::Cancelada => null,
        };
    }

    /** Enquanto nada saiu com sucesso, a nota se edita. */
    public function permiteEditar(): bool
    {
        return in_array($this, [self::Rascunho, self::XmlGerado, self::Rejeitada], true);
    }

    public function permiteTransmitir(): bool
    {
        return $this->permiteEditar();
    }

    /** A SEFAZ recusou: o XML guardado descreve a nota errada. */
    public function pedeCorrecao(): bool
    {
        return $this === self::Rejeitada;
    }

    /** Pode existir na SEFAZ sem que se saiba: a resposta é consultar. */
    public function pedeConsulta(): bool
    {
        return in_array($this, [self::Processando, self::Indeterminada], true);
    }

    public function permiteEventos(): bool
    {
        return $this === self::Autorizada;
    }

    /** Houve protocolo da SEFAZ, e com ele um nfeProc a guardar. */
    public function temProtocolo(): bool
    {
        return in_array($this, [self::Autorizada, self::Denegada, self::Cancelada], true);
    }
}
