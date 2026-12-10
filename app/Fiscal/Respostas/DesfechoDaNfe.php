<?php

declare(strict_types=1);

namespace App\Fiscal\Respostas;

/**
 * A situação da NF-e na SEFAZ, como a transmissão e a consulta a devolvem. O
 * nfeProc vem em `xmlEmBase64` na autorizada e na denegada; com protocolo e
 * sem ele, `xmlPendente` manda recuperá-lo pela consulta com o XML da geração.
 */
final readonly class DesfechoDaNfe
{
    public function __construct(
        public SituacaoNaSefaz $situacao,
        public int $cstat,
        public string $motivo,
        public string $chave = '',
        public string $protocolo = '',
        public string $xmlEmBase64 = '',
        public bool $xmlPendente = false,
    ) {}

    /**
     * @param  array<string, mixed>  $corpo
     */
    public static function doCorpoDaResposta(array $corpo): self
    {
        $resposta = new LeitorDaResposta($corpo);

        return new self(
            situacao: SituacaoNaSefaz::tryFrom($resposta->texto('status')) ?? SituacaoNaSefaz::Erro,
            cstat: $resposta->inteiro('cstat', 0),
            motivo: $resposta->texto('motivo'),
            chave: $resposta->texto('chave'),
            protocolo: $resposta->texto('protocolo'),
            xmlEmBase64: $resposta->texto('xml_b64'),
            xmlPendente: $resposta->logico('xml_pendente'),
        );
    }

    /**
     * O retorno da SEFAZ no formato em que a nota guarda mensagens.
     *
     * @return list<array{codigo: string, descricao: string}>
     */
    public function mensagens(): array
    {
        return $this->motivo === '' ? [] : [['codigo' => (string) $this->cstat, 'descricao' => $this->motivo]];
    }
}
