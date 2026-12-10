<?php

declare(strict_types=1);

namespace App\Filament\Resources\NaturezasDeOperacao\Pages;

use App\Filament\Resources\NaturezasDeOperacao\NaturezaDeOperacaoResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Filament\Support\Icons\Heroicon;

class ManageNaturezasDeOperacao extends ManageRecords
{
    protected static string $resource = NaturezaDeOperacaoResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label(__('Nova natureza'))->icon(Heroicon::Plus),
        ];
    }
}
