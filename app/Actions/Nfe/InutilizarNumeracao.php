<?php

declare(strict_types=1);

namespace App\Actions\Nfe;

use App\Domain\Enums\DesfechoNaSefaz;
use App\Domain\Enums\StatusNfe;
use App\Domain\Recusa;
use App\Domain\ValueObjects\TextoDoEvento;
use App\Fiscal\Contracts\GatewayFiscal;
use App\Fiscal\Pedidos\FaixaDeNumeracao;
use App\Fiscal\Respostas\RespostaDaSefaz;
use App\Fiscal\Traducao\ContextoDaEmpresa;
use App\Models\Empresa;
use App\Models\Inutilizacao;
use App\Models\Nfe;
use Illuminate\Support\Facades\DB;

/**
 * `POST /v1/nfe/inutilizacao`: declara à SEFAZ que uma faixa da série não
 * foi nem será usada. Número que já saiu (autorizado, denegado, ou na dúvida
 * de ter saído) não se inutiliza. Inutilizada a faixa, o contador do emitente
 * passa por cima dela, para nenhuma nota nova nascer com número morto.
 */
final readonly class InutilizarNumeracao
{
    /** Situações em que o número pode já estar na SEFAZ. */
    private const NUMERO_JA_USADO = [
        StatusNfe::Processando, StatusNfe::Autorizada, StatusNfe::Denegada,
        StatusNfe::Indeterminada, StatusNfe::Cancelada,
    ];

    public function __construct(
        private GatewayFiscal $gateway,
        private ContextoDaEmpresa $contextoDaEmpresa,
    ) {}

    public function executar(Empresa $empresa, string $serie, int $inicial, int $final, string $justificativa, ?int $ano = null): Inutilizacao
    {
        Recusa::se($this->impedimento($empresa, $serie, $inicial, $final));

        $faixa = new FaixaDeNumeracao(
            uf: $empresa->cidade->uf,
            emitente: $empresa->documentoFederal(),
            serie: $serie,
            inicial: $inicial,
            final: $final,
            justificativa: TextoDoEvento::de($justificativa),
            ano: $ano,
        );

        $contexto = $this->contextoDaEmpresa->paraSefaz($empresa);
        $resposta = RespostaDaSefaz::aoPedir(fn (): RespostaDaSefaz => $this->gateway->inutilizarNumeracao($contexto, $faixa));

        return DB::transaction(function () use ($empresa, $faixa, $resposta): Inutilizacao {
            $inutilizacao = $empresa->inutilizacoes()->create([
                ...$resposta->paraGravar(),
                'ambiente' => $empresa->ambiente,
                'serie' => $faixa->serie,
                'numero_inicial' => $faixa->inicial,
                'numero_final' => $faixa->final,
                'ano' => $faixa->ano,
                'justificativa' => $faixa->justificativa->texto,
            ]);

            if ($resposta->desfecho === DesfechoNaSefaz::Registrado) {
                $this->pularAFaixa($empresa, $faixa);
            }

            return $inutilizacao;
        });
    }

    public function impedimento(Empresa $empresa, string $serie, int $inicial, int $final): ?string
    {
        $usado = Nfe::query()
            ->where('empresa_id', $empresa->getKey())
            ->where('serie', $serie)
            ->whereBetween('numero', [$inicial, $final])
            ->whereIn('status', self::NUMERO_JA_USADO)
            ->orderBy('numero')
            ->first();

        return $usado instanceof Nfe
            ? (string) __('A :nota já foi à SEFAZ (:situacao): número usado não se inutiliza.', ['nota' => $usado->identificacao(), 'situacao' => mb_strtolower($usado->status->getLabel())])
            : $empresa->impedimentoParaAssinar();
    }

    private function pularAFaixa(Empresa $empresa, FaixaDeNumeracao $faixa): void
    {
        $contador = $empresa->proximo_numero_nfe;

        // Só a faixa que contém o próximo número o empurra; uma faixa à frente
        // dele deixaria sem uso nem inutilização os números do meio.
        if ($empresa->serie_nfe === $faixa->serie && $faixa->inicial <= $contador && $contador <= $faixa->final) {
            $empresa->forceFill(['proximo_numero_nfe' => $faixa->final + 1])->save();
        }
    }
}
