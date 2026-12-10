<?php

declare(strict_types=1);

namespace App\Actions\Nfe;

use App\Domain\Enums\StatusNfe;
use App\Domain\Recusa;
use App\Fiscal\Contracts\GatewayFiscal;
use App\Fiscal\Excecoes\DesfechoIndeterminado;
use App\Fiscal\Traducao\ContextoDaEmpresa;
use App\Models\Nfe;

/**
 * `POST /v1/nfe/transmissao`: assina o XML gerado e envia à SEFAZ. Sem
 * resposta, a nota fica indeterminada, e o caminho é consultar pelo XML,
 * nunca reenviar.
 */
final readonly class TransmitirNfe
{
    public function __construct(
        private GatewayFiscal $gateway,
        private ContextoDaEmpresa $contextoDaEmpresa,
        private RegistrarDesfechoDaNfe $registrar,
    ) {}

    public function executar(Nfe $nfe): Nfe
    {
        Recusa::se($nfe->impedimentos()->paraTransmitir());

        try {
            $desfecho = $this->gateway->transmitirNfe(
                $this->contextoDaEmpresa->paraSefaz($nfe->empresa, $nfe->ambiente),
                (string) $nfe->xml_gerado,
            );
        } catch (DesfechoIndeterminado $falha) {
            $nfe->forceFill([
                'status' => StatusNfe::Indeterminada,
                'mensagens' => [['codigo' => $falha->codigo, 'descricao' => $falha->getMessage()]],
                'transmitida_em' => now(),
            ])->save();

            throw $falha;
        }

        return $this->registrar->executar($nfe, $desfecho, acabouDeTransmitir: true);
    }
}
