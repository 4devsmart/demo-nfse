<?php

declare(strict_types=1);

namespace App\Fiscal\Dps;

use App\Domain\ValueObjects\CodigoIbge;

/**
 * Endereco nacional. Quando ha `cMun`, a API preenche o pais (1058) sozinha.
 */
final readonly class Endereco
{
    public function __construct(
        public CodigoIbge $municipio,
        public string $uf,
        public string $cep,
        public string $logradouro,
        public string $numero,
        public string $bairro,
        public string $complemento = '',
        public string $nomeDoMunicipio = '',
        public string $telefone = '',
    ) {}

    /** No leiaute da NF-e o telefone mora dentro do endereço. */
    public function comTelefone(string $telefone): self
    {
        return new self(
            $this->municipio, $this->uf, $this->cep, $this->logradouro, $this->numero,
            $this->bairro, $this->complemento, $this->nomeDoMunicipio, $telefone,
        );
    }

    /**
     * @return array<string, string>
     */
    public function paraApi(): array
    {
        return [
            'cMun' => (string) $this->municipio,
            'UF' => strtoupper($this->uf),
            'CEP' => preg_replace('/\D/', '', $this->cep) ?? '',
            'logradouro' => $this->logradouro,
            'numero' => $this->numero,
            'complemento' => $this->complemento,
            'bairro' => $this->bairro,
        ];
    }

    /**
     * O mesmo endereço com os nomes do leiaute da NF-e (enderEmit, enderDest),
     * que pedem também o nome do município.
     *
     * @return array<string, string>
     */
    public function paraNfe(): array
    {
        return array_filter([
            'xLgr' => $this->logradouro,
            'nro' => $this->numero,
            'xCpl' => $this->complemento,
            'xBairro' => $this->bairro,
            'cMun' => (string) $this->municipio,
            'xMun' => $this->nomeDoMunicipio,
            'UF' => strtoupper($this->uf),
            'CEP' => preg_replace('/\D/', '', $this->cep) ?? '',
            'fone' => preg_replace('/\D/', '', $this->telefone) ?? '',
        ], static fn (string $valor): bool => $valor !== '');
    }
}
