<?php

declare(strict_types=1);

namespace App\Actions\Nfe;

use App\Domain\Enums\StatusNfe;
use App\Fiscal\Respostas\DesfechoDaNfe;
use App\Fiscal\Respostas\SituacaoNaSefaz;
use App\Models\Nfe;

/**
 * Grava na NF-e o que a SEFAZ respondeu, venha da transmissão ou da consulta.
 * É um lugar só, porque as duas falam a mesma língua (`DesfechoNFe`).
 */
final readonly class RegistrarDesfechoDaNfe
{
    public function executar(Nfe $nfe, DesfechoDaNfe $desfecho, bool $acabouDeTransmitir): Nfe
    {
        $nfe->forceFill([
            'status' => $this->status($nfe->status, $desfecho->situacao, $acabouDeTransmitir),
            'cstat' => $desfecho->cstat ?: $nfe->cstat,
            'protocolo' => $desfecho->protocolo ?: $nfe->protocolo,
            'xml_autorizado' => $desfecho->xmlEmBase64 ?: $nfe->xml_autorizado,
            'xml_pendente' => $desfecho->xmlPendente,
            'mensagens' => $desfecho->mensagens() ?: null,
            ...($acabouDeTransmitir ? ['transmitida_em' => now()] : []),
        ])->save();

        return $nfe;
    }

    /**
     * `inexistente` depois de uma dúvida é a resposta que libera reenviar: a
     * SEFAZ não tem a nota, e ela volta a ter só o XML gerado. `erro` não diz
     * nada sobre a nota: logo depois de transmitir é dúvida, numa consulta
     * deixa o estado como estava.
     */
    private function status(StatusNfe $atual, SituacaoNaSefaz $situacao, bool $acabouDeTransmitir): StatusNfe
    {
        return match ($situacao) {
            SituacaoNaSefaz::Autorizado => StatusNfe::Autorizada,
            SituacaoNaSefaz::Denegado => StatusNfe::Denegada,
            SituacaoNaSefaz::Rejeitado => StatusNfe::Rejeitada,
            SituacaoNaSefaz::Processando => StatusNfe::Processando,
            SituacaoNaSefaz::Cancelado => StatusNfe::Cancelada,
            SituacaoNaSefaz::Inexistente => $atual->pedeConsulta() ? StatusNfe::XmlGerado : $atual,
            SituacaoNaSefaz::Erro => $acabouDeTransmitir ? StatusNfe::Indeterminada : $atual,
        };
    }
}
