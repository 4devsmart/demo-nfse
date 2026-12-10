<?php

declare(strict_types=1);

namespace App\Fiscal\Respostas;

/**
 * O retorno de `POST /v1/nfe/xml`: a chave e o XML, antes de qualquer
 * transmissão, e o que as regras da biblioteca acharam dele. Validação que
 * reprova não impede gerar: transmitir assim é decisão de quem emite.
 */
final readonly class NfeGerada
{
    /**
     * @param  list<string>  $rejeicoes
     */
    public function __construct(
        public string $chave,
        public string $xmlEmBase64,
        public bool $passouNasRegras,
        public array $rejeicoes,
    ) {}

    /**
     * @param  array<string, mixed>  $corpo
     */
    public static function doCorpoDaResposta(array $corpo): self
    {
        $resposta = new LeitorDaResposta($corpo);
        $validacao = $resposta->dentroDe('validacao');

        return new self(
            chave: $resposta->texto('chave'),
            xmlEmBase64: $resposta->texto('xml_b64'),
            passouNasRegras: $validacao->logico('ok', true),
            rejeicoes: array_values(array_map(strval(...), array_filter($validacao->lista('mensagens'), is_scalar(...)))),
        );
    }

    /**
     * As rejeições no formato em que a nota guarda mensagens.
     *
     * @return list<array{codigo: string, descricao: string}>
     */
    public function mensagens(): array
    {
        return array_map(static fn (string $rejeicao): array => ['codigo' => 'validacao', 'descricao' => $rejeicao], $this->rejeicoes);
    }
}
