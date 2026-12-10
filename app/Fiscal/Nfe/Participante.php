<?php

declare(strict_types=1);

namespace App\Fiscal\Nfe;

use App\Domain\Enums\IndicadorDeIe;
use App\Domain\ValueObjects\DocumentoFederal;
use App\Fiscal\Dps\Endereco;

/**
 * O emitente ou o destinatário da NF-e. Os dois dividem documento, nome e
 * endereço; o resto é de um ou de outro, e por isso cada um tem o seu
 * construtor nomeado.
 */
final readonly class Participante
{
    /**
     * @param  array<string, int|string>  $proprios  os campos que só este papel tem
     */
    private function __construct(
        private DocumentoFederal $documento,
        public string $nome,
        private Endereco $endereco,
        private string $grupoDoEndereco,
        private array $proprios,
    ) {}

    public static function emitente(
        DocumentoFederal $documento,
        string $nome,
        Endereco $endereco,
        string $inscricaoEstadual,
        int $crt,
        string $telefone = '',
        string $nomeFantasia = '',
    ): self {
        return new self($documento, $nome, $endereco->comTelefone($telefone), 'enderEmit', [
            'xFant' => $nomeFantasia,
            'IE' => self::soDigitosOuIsento($inscricaoEstadual),
            'CRT' => $crt,
        ]);
    }

    /**
     * Quem não contribui não declara IE, mesmo que o cadastro guarde uma: IE
     * com indIEDest 9 é rejeição.
     */
    public static function destinatario(
        DocumentoFederal $documento,
        string $nome,
        Endereco $endereco,
        IndicadorDeIe $indicador,
        string $inscricaoEstadual = '',
        string $email = '',
    ): self {
        return new self($documento, $nome, $endereco, 'enderDest', [
            'indIEDest' => $indicador->value,
            'IE' => $indicador->exigeInscricaoEstadual() ? self::soDigitosOuIsento($inscricaoEstadual) : '',
            'email' => $email,
        ]);
    }

    /** Destinatário sem IE (indIEDest 9): na venda interestadual a consumidor final, é o caso do DIFAL. */
    public function naoContribuinte(): bool
    {
        return ($this->proprios['indIEDest'] ?? null) === IndicadorDeIe::NaoContribuinte->value;
    }

    /**
     * Em homologação a SEFAZ exige o nome do destinatário trocado por esta
     * frase (rejeição 598).
     */
    public function comNome(string $nome): self
    {
        return new self($this->documento, $nome, $this->endereco, $this->grupoDoEndereco, $this->proprios);
    }

    /**
     * @return array<string, mixed>
     */
    public function paraApi(): array
    {
        return [
            $this->documento->ehCnpj() ? 'CNPJ' : 'CPF' => $this->documento->digitos,
            'xNome' => $this->nome,
            $this->grupoDoEndereco => $this->endereco->paraNfe(),
            ...$this->proprios,
        ];
    }

    private static function soDigitosOuIsento(string $inscricao): string
    {
        $limpa = strtoupper(trim($inscricao));

        return $limpa === 'ISENTO' ? $limpa : (preg_replace('/\D/', '', $limpa) ?? '');
    }
}
