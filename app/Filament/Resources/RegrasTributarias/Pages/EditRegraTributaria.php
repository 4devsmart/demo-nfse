<?php

declare(strict_types=1);

namespace App\Filament\Resources\RegrasTributarias\Pages;

use App\Filament\Resources\RegrasTributarias\RegraTributariaResource;
use App\Models\RegraTributaria;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditRegraTributaria extends EditRecord
{
    protected static string $resource = RegraTributariaResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->outlined()
                ->disabled(fn (RegraTributaria $record): bool => $record->impedimentoParaApagar() !== null)
                ->tooltip(fn (RegraTributaria $record): ?string => $record->impedimentoParaApagar()),
        ];
    }
}
