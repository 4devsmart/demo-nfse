<?php

declare(strict_types=1);

namespace App\Actions\Nfe;

use App\Domain\Recusa;
use App\Fiscal\Contracts\GatewayFiscal;
use App\Fiscal\Respostas\DesfechoDaNfe;
use App\Fiscal\Traducao\ContextoDaEmpresa;
use App\Models\Nfe;

/**
 * `POST /v1/nfe/consulta`, pelo XML da geração quando há: é a pergunta que
 * devolve o nfeProc da nota autorizada e resolve a dúvida de uma transmissão
 * sem resposta. O que a SEFAZ diz é gravado na nota.
 */
final readonly class ConsultarNfeNaSefaz
{
    public function __construct(
        private GatewayFiscal $gateway,
        private ContextoDaEmpresa $contextoDaEmpresa,
        private RegistrarDesfechoDaNfe $registrar,
    ) {}

    public function executar(Nfe $nfe): DesfechoDaNfe
    {
        Recusa::se($nfe->impedimentos()->paraConsultar());

        $desfecho = $this->gateway->consultarNfe(
            $this->contextoDaEmpresa->paraSefaz($nfe->empresa, $nfe->ambiente),
            (string) $nfe->chave,
            (string) $nfe->xml_gerado,
        );

        $this->registrar->executar($nfe, $desfecho, acabouDeTransmitir: false);

        return $desfecho;
    }
}
