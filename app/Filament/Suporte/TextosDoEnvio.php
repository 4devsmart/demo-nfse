<?php

declare(strict_types=1);

namespace App\Filament\Suporte;

/**
 * Os textos do botão que envia o XML montado, na NFS-e e na NF-e. Na recusa,
 * o XML guardado é o que foi recusado: mandá-lo de novo só adianta se a
 * recusa foi passageira, e cada texto precisa dizer isso para o "Corrigir"
 * ficar com o destaque.
 */
enum TextosDoEnvio
{
    case Dps;
    case Nfe;

    /**
     * @return array{rotulo: string, titulo: string, descricao: string, botao: string, cor: string}
     */
    public function quando(bool $foiRecusado): array
    {
        [$documento, $aQuem, $quem] = match ($this) {
            self::Dps => [__('a DPS'), __('ao provedor do município'), __('o provedor')],
            self::Nfe => [__('a NF-e'), __('à SEFAZ do estado'), __('a SEFAZ')],
        };

        if ($foiRecusado) {
            return [
                'rotulo' => __('Reenviar sem alterar'),
                'titulo' => __('Reenviar :documento recusada', ['documento' => $documento]),
                'descricao' => __('Envia de novo exatamente o XML que :quem recusou. Só adianta se a recusa foi passageira; para corrigir dados, use "Corrigir".', ['quem' => $quem]),
                'botao' => __('Reenviar'),
                'cor' => 'gray',
            ];
        }

        return [
            'rotulo' => __('Transmitir'),
            'titulo' => __('Transmitir :documento', ['documento' => $documento]),
            'descricao' => __('Assina :documento já montada e envia :aQuem. Documento fiscal não se desfaz.', ['documento' => $documento, 'aQuem' => $aQuem]),
            'botao' => __('Transmitir'),
            'cor' => 'primary',
        ];
    }
}
