<?php

declare(strict_types=1);

namespace App\Fiscal\Respostas;

/**
 * Uma NFS-e envolvida num evento, como a API a identifica desde a v1.4.0: os
 * mesmos campos em qualquer provedor. Vem em `nfse`, a nota que o evento
 * atingiu, e em `substituta`, a que nasceu da substituicao.
 *
 * Campo que a API nao mandou fica vazio. Grupo que nao veio, ou veio sem nada,
 * e `null`: API anterior a v1.4.0 nao manda nenhum dos dois.
 */
final readonly class NotaDoEvento
{
    public function __construct(
        public string $chave = '',
        public string $numero = '',
        public string $codigoDeVerificacao = '',
        public string $idDps = '',
        public string $numeroDoRps = '',
        public string $serieDoRps = '',
    ) {}

    public static function doGrupo(LeitorDaResposta $grupo): ?self
    {
        $nota = new self(
            chave: $grupo->texto('chave'),
            numero: $grupo->texto('numero'),
            codigoDeVerificacao: $grupo->texto('codigo_verificacao'),
            idDps: $grupo->texto('id_dps'),
            numeroDoRps: $grupo->texto('numero_rps'),
            serieDoRps: $grupo->texto('serie_rps'),
        );

        return $nota == new self ? null : $nota;
    }

    /**
     * Uma linha para quem opera: "NFS-e 17645 · chave 5300...", com o que houver.
     */
    public function emLinha(): string
    {
        return implode(' · ', array_filter([
            $this->numero !== '' ? (string) __('NFS-e :numero', ['numero' => $this->numero]) : null,
            $this->chave !== '' ? (string) __('chave :chave', ['chave' => $this->chave]) : null,
        ]));
    }
}
