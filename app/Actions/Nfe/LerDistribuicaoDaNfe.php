<?php

declare(strict_types=1);

namespace App\Actions\Nfe;

use App\Domain\Recusa;
use App\Fiscal\Contracts\GatewayFiscal;
use App\Fiscal\Pedidos\PerguntaADistribuicao;
use App\Fiscal\Respostas\LoteDeDocumentos;
use App\Fiscal\Traducao\ContextoDaEmpresa;
use App\Models\Empresa;

/**
 * `POST /v1/nfe/distribuicao`: as NF-e emitidas contra o emitente, como
 * destinatário, e os eventos delas. O cursor é de quem chama, e a SEFAZ
 * limita a frequência: com nada novo, uma hora de espera.
 */
final readonly class LerDistribuicaoDaNfe
{
    public function __construct(
        private GatewayFiscal $gateway,
        private ContextoDaEmpresa $contextoDaEmpresa,
    ) {}

    public function executar(Empresa $empresa, PerguntaADistribuicao $pergunta): LoteDeDocumentos
    {
        Recusa::se($empresa->impedimentoParaAssinar());

        return $this->gateway->distribuirNfe(
            $this->contextoDaEmpresa->paraSefaz($empresa),
            $empresa->cidade->uf,
            $empresa->documentoFederal(),
            $pergunta,
        );
    }
}
