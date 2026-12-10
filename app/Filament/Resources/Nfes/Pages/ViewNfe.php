<?php

declare(strict_types=1);

namespace App\Filament\Resources\Nfes\Pages;

use App\Filament\Resources\Nfes\Acoes\AcoesDaNfe;
use App\Filament\Resources\Nfes\Acoes\AcoesDeDerivacaoDaNfe;
use App\Filament\Resources\Nfes\Acoes\AcoesDeEventoDaNfe;
use App\Filament\Resources\Nfes\NfeResource;
use App\Models\Nfe;
use Filament\Actions\ActionGroup;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;

class ViewNfe extends ViewRecord
{
    protected static string $resource = NfeResource::class;

    public function getTitle(): string
    {
        return $this->obterNfe()->identificacao();
    }

    public function getSubheading(): string
    {
        $nfe = $this->obterNfe();

        return "{$nfe->empresa->razao_social} → {$nfe->cliente->razao_social}";
    }

    /**
     * Soltas, as que movem a nota; no menu, as de inspeção. Como na NFS-e.
     */
    protected function getHeaderActions(): array
    {
        return [
            AcoesDaNfe::corrigir(),
            AcoesDaNfe::emitir(),
            AcoesDaNfe::gerarXml(),
            AcoesDaNfe::transmitir(),
            AcoesDaNfe::consultar(),
            AcoesDaNfe::danfe(),

            ActionGroup::make([
                AcoesDeEventoDaNfe::cartaDeCorrecao(),
                AcoesDeEventoDaNfe::cancelar(),
                AcoesDeDerivacaoDaNfe::devolver(),
                AcoesDeDerivacaoDaNfe::complementar(),
                AcoesDaNfe::baixarXml(),
                AcoesDaNfe::verJson(),
                AcoesDaNfe::editar(),
            ])
                ->label(__('Mais'))
                ->icon(Heroicon::OutlinedEllipsisVertical)
                ->button()
                ->color('gray'),
        ];
    }

    private function obterNfe(): Nfe
    {
        $registro = $this->getRecord();
        assert($registro instanceof Nfe);

        return $registro;
    }
}
