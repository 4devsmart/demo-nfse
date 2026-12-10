<?php

declare(strict_types=1);

namespace App\Fiscal\Pedidos;

/**
 * Um corpo de geração pronto para a API: a DPS da NFS-e ou a NF-e. Nasce de
 * um construtor, nunca de array montado a mão por quem chama, e sabe se
 * mostrar como JSON para a tela de conferência.
 */
abstract readonly class CorpoMontado
{
    /**
     * @param  array<string, mixed>  $conteudo
     */
    public function __construct(private array $conteudo) {}

    /**
     * @return array<string, mixed>
     */
    public function paraApi(): array
    {
        return $this->conteudo;
    }

    public function emJson(): string
    {
        return json_encode($this->conteudo, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
    }
}
