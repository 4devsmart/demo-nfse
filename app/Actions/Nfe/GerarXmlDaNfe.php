<?php

declare(strict_types=1);

namespace App\Actions\Nfe;

use App\Domain\Enums\StatusNfe;
use App\Domain\Recusa;
use App\Fiscal\Contracts\GatewayFiscal;
use App\Fiscal\Traducao\MontadorDaNfe;
use App\Models\Nfe;

/**
 * `POST /v1/nfe/xml`: monta a NF-e, sem assinar e sem falar com a SEFAZ. A
 * chave e o XML ficam guardados antes de qualquer transmissão, porque é com
 * eles que se recupera um envio cujo desfecho se perdeu. O que as regras da
 * biblioteca reprovaram vira mensagem na nota; transmitir assim é escolha.
 */
final readonly class GerarXmlDaNfe
{
    public function __construct(
        private GatewayFiscal $gateway,
        private MontadorDaNfe $montador,
    ) {}

    public function executar(Nfe $nfe): Nfe
    {
        Recusa::se($nfe->impedimentos()->paraGerarXml());

        $gerada = $this->gateway->gerarNfe($this->montador->montar($nfe));

        $nfe->forceFill([
            'status' => StatusNfe::XmlGerado,
            'chave' => $gerada->chave,
            'xml_gerado' => $gerada->xmlEmBase64,
            'cstat' => null,
            'mensagens' => $gerada->mensagens() ?: null,
        ])->save();

        return $nfe;
    }
}
