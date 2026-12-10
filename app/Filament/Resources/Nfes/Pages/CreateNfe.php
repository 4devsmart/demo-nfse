<?php

declare(strict_types=1);

namespace App\Filament\Resources\Nfes\Pages;

use App\Actions\Nfe\AbrirNfe;
use App\Filament\Resources\Nfes\NfeResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateNfe extends CreateRecord
{
    protected static string $resource = NfeResource::class;

    public function getTitle(): string
    {
        return __('Nova NF-e');
    }

    public function getSubheading(): string
    {
        return __('Isto cria um rascunho com o número reservado. Nada vai à SEFAZ até você mandar.');
    }

    protected function getCreateFormAction(): Action
    {
        return parent::getCreateFormAction()->label(__('Criar rascunho'));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        return app(AbrirNfe::class)->executar($data);
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('view', ['record' => $this->getRecord()]);
    }
}
