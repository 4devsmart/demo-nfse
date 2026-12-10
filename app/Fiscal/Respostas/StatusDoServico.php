<?php

declare(strict_types=1);

namespace App\Fiscal\Respostas;

/**
 * O webservice de autorização da UF está no ar? (`POST /v1/nfe/status`)
 */
final readonly class StatusDoServico
{
    public function __construct(
        public string $uf,
        public bool $emOperacao,
        public int $cstat,
        public string $motivo,
        public int $tempoMedioEmSegundos,
        public string $previsaoDeRetorno,
        public string $observacao,
    ) {}

    /**
     * @param  array<string, mixed>  $corpo
     */
    public static function doCorpoDaResposta(array $corpo): self
    {
        $resposta = new LeitorDaResposta($corpo);

        return new self(
            uf: $resposta->texto('uf'),
            emOperacao: $resposta->logico('em_operacao'),
            cstat: $resposta->inteiro('cstat', 0),
            motivo: $resposta->texto('motivo'),
            tempoMedioEmSegundos: $resposta->inteiro('tempo_medio_s', 0),
            previsaoDeRetorno: $resposta->texto('data_retorno'),
            observacao: $resposta->texto('observacao'),
        );
    }
}
