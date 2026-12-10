<?php

declare(strict_types=1);

namespace App\Filament\Schemas;

use App\Consultas\EmpresasEmitentes;
use Filament\Forms\Components\Select;

/**
 * O emitente escolhido numa tela: quem assina e em nome de quem se fala com o
 * fisco. É o mesmo campo na nota de serviço, na fila DF-e e nas consultas avulsas,
 * e cada tela acrescenta só o que é dela (rótulo, reação à troca).
 */
final class SeletorDeEmitente
{
    public static function campo(string $nome = 'empresa_id', ?string $rotulo = null): Select
    {
        $empresas = app(EmpresasEmitentes::class);

        return Select::make($nome)
            ->label($rotulo ?? __('Emitente'))
            ->placeholder(__('Selecione a empresa'))
            ->options(fn (): array => $empresas->paraSelecao())
            ->default(fn (): ?int => $empresas->padrao()?->getKey())
            ->searchable()
            ->native(false)
            ->required();
    }
}
