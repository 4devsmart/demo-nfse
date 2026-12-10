<?php

declare(strict_types=1);

namespace App\Filament\Resources\RegrasTributarias\Pages;

use App\Filament\Resources\RegrasTributarias\RegraTributariaResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListRegrasTributarias extends ListRecords
{
    protected static string $resource = RegraTributariaResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label(__('Nova regra'))->icon(Heroicon::Plus),
        ];
    }
}
