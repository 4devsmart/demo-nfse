<?php

declare(strict_types=1);

namespace App\Filament\Suporte;

use Filament\Support\Contracts\Collapsible;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

/**
 * Os grupos do menu, declarados uma vez. O painel monta os grupos a partir
 * daqui, e cada página ou recurso aponta para o caso, nunca para o rótulo: um
 * texto repetido em dez classes divergia na primeira tradução.
 *
 * A ordem dos casos é a ordem no menu.
 */
enum GrupoDoMenu implements Collapsible, HasIcon, HasLabel
{
    case Nfse;
    case Nfe;
    case Cadastros;
    case ApiFiscal;

    public function getLabel(): string
    {
        return match ($this) {
            self::Nfse => __('NFS-e'),
            self::Nfe => __('NF-e'),
            self::Cadastros => __('Cadastros'),
            self::ApiFiscal => __('API fiscal'),
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Nfse => Heroicon::OutlinedDocumentCheck,
            self::Nfe => Heroicon::OutlinedShoppingBag,
            self::Cadastros => Heroicon::OutlinedRectangleStack,
            self::ApiFiscal => Heroicon::OutlinedSignal,
        };
    }

    /** Os grupos de emissão ficam abertos: é onde se trabalha. */
    public function isCollapsed(): bool
    {
        return in_array($this, [self::Cadastros, self::ApiFiscal], true);
    }

    public function isCollapsible(): bool
    {
        return true;
    }
}
