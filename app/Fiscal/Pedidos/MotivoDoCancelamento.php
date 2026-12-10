<?php

declare(strict_types=1);

namespace App\Fiscal\Pedidos;

use App\Domain\ValueObjects\TextoDoEvento;

/**
 * `evento` do POST /v1/nfse/eventos/cancelamento. No Padrao Nacional o codigo
 * default e 1 (erro na emissao).
 */
final readonly class MotivoDoCancelamento
{
    private function __construct(
        public string $codigo,
        public string $descricao,
    ) {}

    /** O mínimo de caracteres é o de todo evento fiscal: ver `TextoDoEvento`. */
    public static function descrito(string $descricao, string $codigo = '1'): self
    {
        return new self($codigo, TextoDoEvento::de($descricao)->texto);
    }

    /**
     * @return array<string, string>
     */
    public function paraApi(): array
    {
        return [
            'codigo' => $this->codigo,
            'motivo' => $this->descricao,
        ];
    }
}
