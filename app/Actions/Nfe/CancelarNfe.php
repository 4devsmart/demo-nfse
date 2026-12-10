<?php

declare(strict_types=1);

namespace App\Actions\Nfe;

use App\Domain\Enums\TipoDeEventoNfe;
use App\Domain\Recusa;
use App\Domain\ValueObjects\TextoDoEvento;
use App\Fiscal\Contracts\GatewayFiscal;
use App\Fiscal\Pedidos\ContextoDaSefaz;
use App\Fiscal\Respostas\RespostaDaSefaz;
use App\Models\EventoDaNfe;
use App\Models\Nfe;

/**
 * `POST /v1/nfe/eventos/cancelamento`. Registrado, a nota fica cancelada e o
 * procEventoNFe se guarda junto do nfeProc.
 */
final readonly class CancelarNfe
{
    public function __construct(
        private GatewayFiscal $gateway,
        private RegistrarEventoDaNfe $registrar,
    ) {}

    public function executar(Nfe $nfe, string $justificativa): EventoDaNfe
    {
        Recusa::se($nfe->impedimentos()->paraCancelar());

        $tipo = TipoDeEventoNfe::Cancelamento;
        $texto = TextoDoEvento::de($justificativa, $tipo->tamanhoMaximoDoTexto());

        return $this->registrar->executar($nfe, $tipo, 1, $texto, fn (ContextoDaSefaz $contexto): RespostaDaSefaz => $this->gateway->cancelarNfe(
            $contexto,
            (string) $nfe->chave,
            (string) $nfe->protocolo,
            $texto,
        ));
    }
}
