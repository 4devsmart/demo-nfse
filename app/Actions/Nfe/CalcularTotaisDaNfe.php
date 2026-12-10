<?php

declare(strict_types=1);

namespace App\Actions\Nfe;

use App\Fiscal\Traducao\MontadorDaNfe;
use App\Models\Nfe;
use InvalidArgumentException;
use LogicException;

/**
 * Guarda na nota o ICMSTot que a montagem do XML calcularia agora. É a mesma
 * conta da geração, feita ao salvar, para a lista e a tela mostrarem o total
 * com ST e IPI sem montar a nota de novo.
 *
 * Nota incompleta (sem item, sem referência) não tem total: fica `null`, e o
 * que impede aparece ao gerar.
 */
final readonly class CalcularTotaisDaNfe
{
    public function __construct(private MontadorDaNfe $montador) {}

    public function executar(Nfe $nfe): void
    {
        $nfe->unsetRelation('itens');

        try {
            $totais = $this->montador->montar($nfe)->paraApi()['infNFe']['total']['ICMSTot'] ?? null;
        } catch (LogicException|InvalidArgumentException) {
            $totais = null;
        }

        $nfe->forceFill(['totais' => $totais])->save();
    }
}
