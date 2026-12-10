<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Actions\Notas\LerFilaDfeDoEmitente;
use App\Filament\Suporte\GrupoDoMenu;
use App\Filament\Suporte\PaginaDaFilaDfe;
use App\Fiscal\Respostas\LoteDeDocumentos;
use App\Models\Empresa;
use BackedEnum;
use Filament\Support\Icons\Heroicon;

/**
 * A fila DF-e de NFS-e do emitente no ADN (`POST /v1/nfse/distribuicao`). Ali
 * estão as notas e os eventos em que o CNPJ aparece, como emitente ou como
 * tomador.
 */
class FilaDfeNfse extends PaginaDaFilaDfe
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInboxStack;

    protected static ?int $navigationSort = 40;

    public static function getNavigationGroup(): GrupoDoMenu
    {
        return GrupoDoMenu::Nfse;
    }

    public function getTitle(): string
    {
        return __('Fila DF-e da NFS-e');
    }

    public function getSubheading(): string
    {
        return __('As NFS-e e os eventos do emitente no Ambiente Nacional, a partir de um NSU. A API não guarda onde se parou: o cursor é desta tela.');
    }

    protected function lerAPartirDe(Empresa $empresa, int $nsu): LoteDeDocumentos
    {
        return app(LerFilaDfeDoEmitente::class)->executar($empresa, $nsu);
    }
}
