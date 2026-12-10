<?php

declare(strict_types=1);

namespace App\Filament\Resources\RegrasTributarias\Pages;

use App\Filament\Resources\RegrasTributarias\RegraTributariaResource;
use Filament\Resources\Pages\CreateRecord;

class CreateRegraTributaria extends CreateRecord
{
    protected static string $resource = RegraTributariaResource::class;

    public function getTitle(): string
    {
        return __('Nova regra tributária');
    }
}
