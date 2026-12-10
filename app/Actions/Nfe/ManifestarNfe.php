<?php

declare(strict_types=1);

namespace App\Actions\Nfe;

use App\Domain\Enums\TipoDeManifestacao;
use App\Domain\ValueObjects\TextoDoEvento;
use App\Fiscal\Contracts\GatewayFiscal;
use App\Fiscal\Respostas\RespostaDaSefaz;
use App\Fiscal\Traducao\ContextoDaEmpresa;
use App\Models\Empresa;
use App\Models\Manifestacao;
use InvalidArgumentException;

/**
 * `POST /v1/nfe/eventos/manifestacao`: o emitente, como destinatário, diz o
 * que sabe de uma NF-e de terceiro. Sem resposta, repetir é seguro: a já
 * registrada volta como duplicidade.
 */
final readonly class ManifestarNfe
{
    public function __construct(
        private GatewayFiscal $gateway,
        private ContextoDaEmpresa $contextoDaEmpresa,
    ) {}

    public function executar(Empresa $empresa, string $chave, TipoDeManifestacao $tipo, ?string $justificativa = null): Manifestacao
    {
        $chave = (string) preg_replace('/\D/', '', $chave);

        if (strlen($chave) !== 44) {
            throw new InvalidArgumentException(__('A chave de acesso tem 44 dígitos.'));
        }

        $texto = $tipo->exigeJustificativa() ? TextoDoEvento::de((string) $justificativa) : null;
        $contexto = $this->contextoDaEmpresa->paraSefaz($empresa);

        $resposta = RespostaDaSefaz::aoPedir(fn (): RespostaDaSefaz => $this->gateway->manifestarNfe(
            $contexto,
            $chave,
            $empresa->documentoFederal(),
            $tipo,
            $texto,
        ));

        return $empresa->manifestacoes()->create([
            ...$resposta->paraGravar(),
            'chave' => $chave,
            'tipo' => $tipo,
            'justificativa' => $texto?->texto,
        ]);
    }
}
