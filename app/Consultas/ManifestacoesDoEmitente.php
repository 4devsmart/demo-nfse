<?php

declare(strict_types=1);

namespace App\Consultas;

use App\Domain\Enums\DesfechoNaSefaz;
use App\Domain\Enums\TipoDeManifestacao;
use App\Models\Manifestacao;

/**
 * O que o emitente já manifestou sobre as notas que a fila mostra.
 */
final readonly class ManifestacoesDoEmitente
{
    /**
     * A última manifestação registrada de cada chave.
     *
     * @param  list<string>  $chaves
     * @return array<string, TipoDeManifestacao>
     */
    public function registradasPorChave(int|string|null $empresaId, array $chaves): array
    {
        if ($empresaId === null || $chaves === []) {
            return [];
        }

        return Manifestacao::query()
            ->where('empresa_id', $empresaId)
            ->whereIn('chave', $chaves)
            ->where('desfecho', DesfechoNaSefaz::Registrado)
            ->orderBy('id')
            ->get()
            ->mapWithKeys(fn (Manifestacao $manifestacao): array => [$manifestacao->chave => $manifestacao->tipo])
            ->all();
    }
}
