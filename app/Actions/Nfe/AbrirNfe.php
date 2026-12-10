<?php

declare(strict_types=1);

namespace App\Actions\Nfe;

use App\Actions\Empresas\ReservarNumero;
use App\Domain\Enums\Numeracao;
use App\Domain\Enums\StatusNfe;
use App\Models\Empresa;
use App\Models\NaturezaDeOperacao;
use App\Models\Nfe;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Abre a NF-e como rascunho, com o número reservado na numeração própria da
 * NF-e. O número fica com ela até o fim: rejeição não o consome, e a nota se
 * corrige com ele.
 */
final readonly class AbrirNfe
{
    public function __construct(
        private ReservarNumero $reservarNumero,
        private GravarItensDaNfe $gravarItens,
        private CalcularTotaisDaNfe $calcularTotais,
    ) {}

    /**
     * @param  array<string, mixed>  $dados  os campos da nota, com `itens` do formulário
     */
    public function executar(array $dados): Nfe
    {
        return DB::transaction(function () use ($dados): Nfe {
            $empresa = Empresa::query()->findOrFail($dados['empresa_id']);
            assert($empresa instanceof Empresa);

            $nfe = Nfe::query()->forceCreate([
                ...collect($dados)->only((new Nfe)->getFillable())->all(),
                ...NaturezaDeOperacao::camposDaEscolhida($dados['natureza_de_operacao_id'] ?? null),
                'serie' => $empresa->serie_nfe,
                'numero' => $this->reservarNumero->executar($empresa, Numeracao::Nfe),
                'ambiente' => $empresa->ambiente,
                'status' => StatusNfe::Rascunho,
                'referencia' => (string) Str::ulid(),
            ]);

            $this->gravarItens->executar($nfe, $dados['itens'] ?? []);
            $this->calcularTotais->executar($nfe);

            return $nfe;
        });
    }
}
