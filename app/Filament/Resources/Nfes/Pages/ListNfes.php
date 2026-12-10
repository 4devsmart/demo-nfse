<?php

declare(strict_types=1);

namespace App\Filament\Resources\Nfes\Pages;

use App\Consultas\ResumoDeNfes;
use App\Domain\Enums\StatusNfe;
use App\Filament\Resources\Nfes\NfeResource;
use App\Filament\Suporte\AbasPorSituacao;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListNfes extends ListRecords
{
    protected static string $resource = NfeResource::class;

    public function getSubheading(): string
    {
        return __('NF-e modelo 55 do Simples Nacional. A API não guarda nada: a chave, o XML e o protocolo ficam aqui.');
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label(__('Nova NF-e'))->icon(Heroicon::Plus),
        ];
    }

    public function getTabs(): array
    {
        $resumo = app(ResumoDeNfes::class);

        return AbasPorSituacao::montar(StatusNfe::cases(), $resumo->total(), $resumo->quantidadePor(...));
    }
}
