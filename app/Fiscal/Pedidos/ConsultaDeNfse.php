<?php

declare(strict_types=1);

namespace App\Fiscal\Pedidos;

use App\Domain\Enums\TipoDeConsultaNfse;
use InvalidArgumentException;

/**
 * Uma consulta avulsa ao provedor. O tipo decide a rota e os campos: o que ele
 * não aceita é descartado, e o que ele exige e veio vazio é recusado antes de
 * a chamada sair.
 */
final readonly class ConsultaDeNfse
{
    /**
     * @param  array<string, string>  $campos
     */
    private function __construct(
        public TipoDeConsultaNfse $tipo,
        public array $campos,
    ) {}

    /**
     * @param  array<string, mixed>  $campos
     */
    public static function doTipo(TipoDeConsultaNfse $tipo, array $campos): self
    {
        $aceitos = [];

        foreach ($tipo->camposAceitos() as $campo) {
            $valor = trim((string) ($campos[$campo] ?? ''));

            if ($valor !== '') {
                $aceitos[$campo] = $valor;
            }
        }

        $faltando = array_diff($tipo->camposExigidos(), array_keys($aceitos));

        if ($faltando !== []) {
            throw new InvalidArgumentException(__('A consulta :tipo exige: :campos.', [
                'tipo' => mb_strtolower($tipo->getLabel()),
                'campos' => implode(', ', $faltando),
            ]));
        }

        return new self($tipo, $aceitos);
    }

    public static function doRps(ConsultaPorRps $rps): self
    {
        return self::doTipo(TipoDeConsultaNfse::Rps, $rps->paraApi());
    }

    /**
     * A página é o único campo numérico do contrato; os demais são texto,
     * inclusive o número da nota, que pode ter zeros à esquerda.
     *
     * @return array<string, int|string>
     */
    public function paraApi(): array
    {
        $corpo = $this->campos;

        if (isset($corpo['pagina'])) {
            $corpo['pagina'] = max(1, (int) $corpo['pagina']);
        }

        return $corpo;
    }
}
