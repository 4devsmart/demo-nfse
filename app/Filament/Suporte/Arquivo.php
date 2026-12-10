<?php

declare(strict_types=1);

namespace App\Filament\Suporte;

use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * O download que as ações devolvem ao Livewire: XML guardado, PDF desenhado
 * pela API. O banco guarda XML em base64, como a API o entrega.
 */
final class Arquivo
{
    public static function baixar(string $conteudo, string $nome): StreamedResponse
    {
        $tipo = str_ends_with($nome, '.pdf') ? 'application/pdf' : 'application/xml';

        return response()->streamDownload(static function () use ($conteudo): void {
            echo $conteudo;
        }, $nome, ['Content-Type' => $tipo]);
    }

    public static function doBase64(?string $base64, string $nome): StreamedResponse
    {
        return self::baixar(base64_decode((string) $base64, true) ?: '', $nome);
    }
}
