<?php

declare(strict_types=1);

namespace App\Actions\Nfe;

use App\Domain\Enums\DesfechoNaSefaz;
use App\Domain\Enums\StatusNfe;
use App\Domain\Enums\TipoDeEventoNfe;
use App\Domain\ValueObjects\TextoDoEvento;
use App\Fiscal\Pedidos\ContextoDaSefaz;
use App\Fiscal\Respostas\RespostaDaSefaz;
use App\Fiscal\Traducao\ContextoDaEmpresa;
use App\Models\EventoDaNfe;
use App\Models\Nfe;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * O caminho comum dos eventos da NF-e: enviar, gravar a tentativa com o que
 * a SEFAZ disse, e mudar a nota quando o evento muda a nota. Sem resposta, a
 * tentativa fica como "sem resposta" em vez de virar erro de tela: nos
 * eventos repetir é seguro, porque o já registrado volta como duplicidade.
 */
final readonly class RegistrarEventoDaNfe
{
    public function __construct(private ContextoDaEmpresa $contextoDaEmpresa) {}

    /**
     * @param  Closure(ContextoDaSefaz): RespostaDaSefaz  $envio
     */
    public function executar(Nfe $nfe, TipoDeEventoNfe $tipo, int $sequencia, TextoDoEvento $texto, Closure $envio): EventoDaNfe
    {
        $contexto = $this->contextoDaEmpresa->paraSefaz($nfe->empresa, $nfe->ambiente);

        $resposta = RespostaDaSefaz::aoPedir(fn (): RespostaDaSefaz => $envio($contexto));

        return DB::transaction(function () use ($nfe, $tipo, $sequencia, $texto, $resposta): EventoDaNfe {
            $evento = $nfe->eventos()->create([
                ...$resposta->paraGravar(),
                'tipo' => $tipo,
                'sequencia' => $sequencia,
                'texto' => $texto->texto,
                'registrado_em' => $resposta->registradoEm ?: null,
            ]);

            if ($tipo === TipoDeEventoNfe::Cancelamento && $resposta->desfecho === DesfechoNaSefaz::Registrado) {
                $nfe->forceFill(['status' => StatusNfe::Cancelada])->save();
            }

            $nfe->unsetRelation('eventos');

            return $evento;
        });
    }
}
