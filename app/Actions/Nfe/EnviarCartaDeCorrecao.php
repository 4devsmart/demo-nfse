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
 * `POST /v1/nfe/eventos/carta-correcao`. A sequência é a da última carta
 * registrada mais um, e o texto é o da correção inteira: a carta nova
 * substitui as anteriores.
 */
final readonly class EnviarCartaDeCorrecao
{
    public function __construct(
        private GatewayFiscal $gateway,
        private RegistrarEventoDaNfe $registrar,
    ) {}

    public function executar(Nfe $nfe, string $correcao): EventoDaNfe
    {
        Recusa::se($nfe->impedimentos()->paraCorrigir());

        $tipo = TipoDeEventoNfe::CartaDeCorrecao;
        $texto = TextoDoEvento::de($correcao, $tipo->tamanhoMaximoDoTexto());
        $sequencia = $nfe->proximaSequenciaDaCarta();
        $emDuvida = $nfe->cartaEmDuvida();

        Recusa::se($emDuvida !== null && $emDuvida->texto !== $texto->texto
            ? (string) __('A carta nº :sequencia ficou sem resposta. Reenvie o mesmo texto para saber se ela chegou; a correção nova vai na carta seguinte.', ['sequencia' => $sequencia])
            : null);

        return $this->registrar->executar($nfe, $tipo, $sequencia, $texto, fn (ContextoDaSefaz $contexto): RespostaDaSefaz => $this->gateway->corrigirNfe(
            $contexto,
            (string) $nfe->chave,
            $texto,
            $sequencia,
        ));
    }
}
