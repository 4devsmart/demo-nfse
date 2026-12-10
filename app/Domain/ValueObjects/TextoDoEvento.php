<?php

declare(strict_types=1);

namespace App\Domain\ValueObjects;

use InvalidArgumentException;
use Stringable;

/**
 * O texto livre que acompanha um evento fiscal: a justificativa de um
 * cancelamento ou inutilização, o texto de uma carta de correção. Todo leiaute
 * pede ao menos 15 caracteres; o máximo muda com o evento. Espaços repetidos e
 * quebras de linha viram um espaço, como a SEFAZ os gravaria.
 */
final readonly class TextoDoEvento implements Stringable
{
    public const TAMANHO_MINIMO = 15;

    private function __construct(public string $texto) {}

    public static function de(string $texto, int $tamanhoMaximo = 255): self
    {
        $limpo = trim((string) preg_replace('/\s+/u', ' ', $texto));
        $tamanho = mb_strlen($limpo);

        if ($tamanho < self::TAMANHO_MINIMO || $tamanho > $tamanhoMaximo) {
            throw new InvalidArgumentException(__('O texto precisa ter de :minimo a :maximo caracteres.', [
                'minimo' => self::TAMANHO_MINIMO,
                'maximo' => $tamanhoMaximo,
            ]));
        }

        return new self($limpo);
    }

    public function __toString(): string
    {
        return $this->texto;
    }
}
