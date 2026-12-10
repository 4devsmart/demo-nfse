<?php

declare(strict_types=1);

namespace App\Fiscal\Pedidos;

/**
 * O que se pede à distribuição DF-e da NF-e: a página depois de um NSU, um
 * documento pelo NSU, ou os documentos de uma nota pela chave. A API aceita
 * no máximo um dos três.
 */
final readonly class PerguntaADistribuicao
{
    private function __construct(private string $campo, private string $valor) {}

    public static function depoisDoNsu(int $nsu): self
    {
        return new self('ult_nsu', (string) max(0, $nsu));
    }

    public static function doNsu(int $nsu): self
    {
        return new self('nsu', (string) $nsu);
    }

    public static function daChave(string $chave): self
    {
        return new self('chave', (string) preg_replace('/\D/', '', $chave));
    }

    /**
     * @return array<string, string>
     */
    public function paraApi(): array
    {
        return [$this->campo => $this->valor];
    }
}
