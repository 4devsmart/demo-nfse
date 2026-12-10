<?php

declare(strict_types=1);

namespace App\Fiscal\Pedidos;

use App\Domain\ValueObjects\DocumentoFederal;
use App\Domain\ValueObjects\TextoDoEvento;
use InvalidArgumentException;

/**
 * Os números de uma série que a inutilização declara não usados. Faixa de um
 * número só é inicial igual ao final.
 */
final readonly class FaixaDeNumeracao
{
    public function __construct(
        public string $uf,
        public DocumentoFederal $emitente,
        public string $serie,
        public int $inicial,
        public int $final,
        public TextoDoEvento $justificativa,
        public ?int $ano = null,
    ) {
        if ($inicial < 1 || $final < $inicial) {
            throw new InvalidArgumentException(__('A faixa vai do menor número ao maior, a partir do 1.'));
        }
    }

    /**
     * @return array<string, int|string>
     */
    public function paraApi(): array
    {
        return array_filter([
            'uf' => $this->uf,
            'emitente' => $this->emitente->digitos,
            'serie' => (int) $this->serie,
            'numero_inicial' => $this->inicial,
            'numero_final' => $this->final,
            'ano' => $this->ano,
            'justificativa' => $this->justificativa->texto,
        ], static fn (mixed $valor): bool => $valor !== null);
    }
}
