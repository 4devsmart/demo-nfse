<?php

declare(strict_types=1);

namespace App\Fiscal\Respostas;

use App\Domain\Enums\DesfechoNaSefaz;
use App\Fiscal\Excecoes\DesfechoIndeterminado;
use Closure;

/**
 * O que um evento ou uma inutilização da NF-e devolve: registrado ou não, o
 * cStat, o protocolo e o XML que prova. A duplicidade é lida como registro:
 * pedir de novo o que já está na SEFAZ não registra outra vez, e ela responde
 * com o código de "já existe" em vez do protocolo.
 */
final readonly class RespostaDaSefaz
{
    /**
     * cStats que dizem "isto já estava registrado": 573 no evento (duplicidade
     * do cancelamento ou da sequência da carta). A faixa já inutilizada (563)
     * a API já devolve como inutilizada.
     */
    private const JA_REGISTRADO = [573];

    public function __construct(
        public DesfechoNaSefaz $desfecho,
        public int $cstat,
        public string $motivo,
        public string $protocolo = '',
        public string $registradoEm = '',
        public string $xmlEmBase64 = '',
    ) {}

    /**
     * @param  array<string, mixed>  $corpo
     */
    public static function doCorpoDaResposta(array $corpo): self
    {
        $resposta = new LeitorDaResposta($corpo);
        $cstat = $resposta->inteiro('cstat', 0);
        $registrado = in_array($resposta->texto('status'), ['registrado', 'inutilizado'], true)
            || in_array($cstat, self::JA_REGISTRADO, true);

        return new self(
            desfecho: $registrado ? DesfechoNaSefaz::Registrado : DesfechoNaSefaz::Rejeitado,
            cstat: $cstat,
            motivo: $resposta->texto('motivo'),
            protocolo: $resposta->texto('protocolo'),
            registradoEm: $resposta->texto('data_registro') ?: $resposta->texto('data_recebimento'),
            xmlEmBase64: $resposta->texto('xml_b64'),
        );
    }

    /**
     * Faz o pedido e traduz a falta de resposta em desfecho, em vez de erro.
     * Vale para os pedidos em que repetir é seguro (eventos, manifestação,
     * inutilização): o que já foi registrado volta como duplicidade. A
     * transmissão da nota não passa por aqui.
     *
     * @param  Closure(): self  $pedido
     */
    public static function aoPedir(Closure $pedido): self
    {
        try {
            return $pedido();
        } catch (DesfechoIndeterminado $falha) {
            return new self(DesfechoNaSefaz::Indeterminado, 0, $falha->resumo());
        }
    }

    /**
     * Os campos que o evento e a inutilização guardam, com os mesmos nomes.
     *
     * @return array{desfecho: DesfechoNaSefaz, cstat: int|null, motivo: string, protocolo: string|null, xml: string|null}
     */
    public function paraGravar(): array
    {
        return [
            'desfecho' => $this->desfecho,
            'cstat' => $this->cstat ?: null,
            'motivo' => $this->motivo,
            'protocolo' => $this->protocolo ?: null,
            'xml' => $this->xmlEmBase64 ?: null,
        ];
    }
}
