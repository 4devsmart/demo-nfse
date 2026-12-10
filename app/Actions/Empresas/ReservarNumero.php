<?php

declare(strict_types=1);

namespace App\Actions\Empresas;

use App\Domain\Enums\Numeracao;
use App\Models\Empresa;
use Illuminate\Support\Facades\DB;

/**
 * A API fiscal nao controla numeracao nem impede duplicidade, isso e do sistema
 * emissor, e esta e a unica porta por onde um numero de DPS ou de NF-e sai. Cada
 * documento tem o seu contador, e quem diz qual e a `Numeracao`.
 *
 * O incremento acontece no banco, em um comando so (`SET col = col + 1`), e nao
 * lendo para depois escrever. A diferenca importa: ler-e-depois-escrever deixa
 * duas requisicoes simultaneas lerem o mesmo valor, e `lockForUpdate()` nao
 * resolve isso no SQLite, que simplesmente ignora `SELECT ... FOR UPDATE`.
 *
 * O indice unico em (empresa_id, serie, numero) e a rede embaixo: se algo aqui
 * falhar, a duplicidade vira erro em vez de virar documento fiscal repetido.
 */
final readonly class ReservarNumero
{
    public function executar(Empresa $empresa, Numeracao $numeracao): int
    {
        return DB::transaction(function () use ($empresa, $numeracao): int {
            $consulta = Empresa::query()->whereKey($empresa->getKey());

            // O incremento toma a trava de escrita antes de qualquer leitura.
            $consulta->clone()->increment($numeracao->coluna());

            $proximo = (int) $consulta->clone()->value($numeracao->coluna());
            $empresa->setAttribute($numeracao->coluna(), $proximo);

            return $proximo - 1;
        });
    }
}
