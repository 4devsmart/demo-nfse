<?php

declare(strict_types=1);

namespace App\Actions\Nfe;

use App\Domain\Enums\StatusNfe;
use App\Domain\Recusa;
use App\Models\NaturezaDeOperacao;
use App\Models\Nfe;
use Illuminate\Support\Facades\DB;

/**
 * Altera a NF-e que ainda não saiu com sucesso. A chave e o XML gerados
 * descrevem a nota anterior e são descartados; a série e o número ficam.
 */
final readonly class AlterarNfe
{
    public function __construct(
        private GravarItensDaNfe $gravarItens,
        private CalcularTotaisDaNfe $calcularTotais,
    ) {}

    /**
     * @param  array<string, mixed>  $dados
     */
    public function executar(Nfe $nfe, array $dados): Nfe
    {
        Recusa::se($nfe->impedimentos()->paraAlterar());

        return DB::transaction(function () use ($nfe, $dados): Nfe {
            $nfe->fill([
                ...collect($dados)->except(['empresa_id', 'itens'])->all(),
                ...NaturezaDeOperacao::camposDaEscolhida($dados['natureza_de_operacao_id'] ?? null),
            ]);

            if ($nfe->status !== StatusNfe::Rascunho) {
                $nfe->forceFill([
                    'status' => StatusNfe::Rascunho,
                    'chave' => null,
                    'xml_gerado' => null,
                    'cstat' => null,
                    'mensagens' => null,
                ]);
            }

            $nfe->save();

            if (array_key_exists('itens', $dados)) {
                $this->gravarItens->executar($nfe, $dados['itens']);
            }

            $this->calcularTotais->executar($nfe);

            return $nfe;
        });
    }
}
