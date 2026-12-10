<?php

declare(strict_types=1);

namespace App\Consultas;

use App\Domain\Enums\StatusNfe;
use App\Models\Nfe;

/**
 * As contagens da lista de NF-e e do selo do menu.
 */
final readonly class ResumoDeNfes
{
    public function quantidadePor(StatusNfe $status): int
    {
        return Nfe::query()->where('status', $status)->count();
    }

    public function total(): int
    {
        return Nfe::query()->count();
    }

    /** As que dependem de alguém agir: recusa, dúvida ou SEFAZ ainda decidindo. */
    public function precisamDeAtencao(): int
    {
        return Nfe::query()
            ->whereIn('status', [StatusNfe::Rejeitada, StatusNfe::Indeterminada, StatusNfe::Processando])
            ->count();
    }
}
