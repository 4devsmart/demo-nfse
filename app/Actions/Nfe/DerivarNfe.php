<?php

declare(strict_types=1);

namespace App\Actions\Nfe;

use App\Domain\Recusa;
use App\Models\NaturezaDeOperacao;
use App\Models\Nfe;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Abre, a partir de uma NF-e autorizada, a nota que existe por causa dela: a
 * devolução, o complemento, o ajuste. O rascunho nasce com o mesmo emitente e
 * destinatário, cita a chave da original e copia os itens como foram
 * vendidos, com a tributação de então. O CFOP é o da natureza, quando ela tem.
 *
 * É rascunho: quantidade e preço se ajustam na edição antes de gerar.
 */
final readonly class DerivarNfe
{
    public function __construct(
        private AbrirNfe $abrir,
        private CalcularTotaisDaNfe $calcularTotais,
    ) {}

    public function executar(Nfe $origem, NaturezaDeOperacao $natureza): Nfe
    {
        Recusa::se($origem->impedimentos()->paraDerivar());

        if (! $natureza->finalidade->exigeReferencia()) {
            throw new InvalidArgumentException(__('A nota derivada é de devolução, complemento ou ajuste; a venda se abre como NF-e nova.'));
        }

        return DB::transaction(function () use ($origem, $natureza): Nfe {
            $nfe = $this->abrir->executar([
                'empresa_id' => $origem->empresa_id,
                'cliente_id' => $origem->cliente_id,
                'natureza_de_operacao_id' => $natureza->getKey(),
                'notas_referenciadas' => [(string) $origem->chave],
                'presenca' => $origem->presenca,
                'modalidade_frete' => $origem->modalidade_frete,
                'meio_pagamento' => $origem->meio_pagamento,
                'itens' => [],
            ]);

            foreach ($origem->itens as $item) {
                $copia = $item->replicate(['nfe_id']);
                $copia->nfe_id = $nfe->id;
                $copia->cfop = $natureza->cfop ?? $item->cfop;
                $copia->save();
            }

            $this->calcularTotais->executar($nfe);

            return $nfe;
        });
    }
}
