<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Enums\Ambiente;
use App\Domain\Enums\DesfechoNaSefaz;
use App\Domain\Enums\FinalidadeDaNfe;
use App\Domain\Enums\MeioDePagamento;
use App\Domain\Enums\ModalidadeDeFrete;
use App\Domain\Enums\PresencaDoComprador;
use App\Domain\Enums\StatusNfe;
use App\Domain\Enums\TipoDeEventoNfe;
use App\Domain\Enums\TipoDeOperacaoNfe;
use App\Domain\Nfe\ImpedimentosDaNfe;
use App\Domain\ValueObjects\Dinheiro;
use App\Fiscal\Respostas\Mensagens;
use Database\Factories\NfeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A NF-e modelo 55 deste sistema. Como na NFS-e, quem guarda é a aplicação: a
 * chave e o XML da geração (que recuperam uma transmissão perdida) e o nfeProc
 * que a SEFAZ devolveu, que não tem segunda via.
 *
 * @property int $id
 * @property int $empresa_id
 * @property int $cliente_id
 * @property string $referencia
 * @property string $serie
 * @property int $numero
 * @property Ambiente $ambiente
 * @property StatusNfe $status
 * @property string $natureza_operacao o natOp, copiado da natureza
 * @property int|null $natureza_de_operacao_id
 * @property FinalidadeDaNfe $finalidade
 * @property TipoDeOperacaoNfe $tipo_operacao
 * @property list<string>|null $notas_referenciadas chaves das NF-e que esta cita
 * @property PresencaDoComprador $presenca
 * @property ModalidadeDeFrete $modalidade_frete
 * @property MeioDePagamento $meio_pagamento
 * @property string $valor_frete
 * @property string $valor_desconto
 * @property string|null $informacoes_complementares
 * @property array<string, float|int>|null $totais o ICMSTot da última montagem
 * @property string|null $chave 44 dígitos, nasce na geração
 * @property string|null $xml_gerado a NF-e da geração, em base64, sem assinatura
 * @property int|null $cstat
 * @property string|null $protocolo
 * @property string|null $xml_autorizado o nfeProc, em base64
 * @property bool $xml_pendente há protocolo e o nfeProc não veio
 * @property list<array{codigo: string, descricao: string}>|null $mensagens
 * @property Carbon|null $transmitida_em
 * @property-read Collection<int, EventoDaNfe> $eventos
 * @property-read Empresa $empresa
 * @property-read Cliente $cliente
 * @property-read NaturezaDeOperacao|null $naturezaDeOperacao
 * @property-read Collection<int, ItemDaNfe> $itens
 */
#[Fillable([
    'empresa_id', 'cliente_id', 'referencia', 'serie', 'numero', 'ambiente', 'status',
    'natureza_operacao', 'natureza_de_operacao_id', 'finalidade', 'tipo_operacao', 'notas_referenciadas', 'presenca', 'modalidade_frete', 'meio_pagamento',
    'valor_frete', 'valor_desconto', 'informacoes_complementares',
])]
class Nfe extends Model
{
    /** @use HasFactory<NfeFactory> */
    use HasFactory;

    protected $table = 'nfes';

    /** Os padrões da coluna, já no objeto: a nota recém-criada é uma venda. */
    protected $attributes = [
        'finalidade' => 1,
        'tipo_operacao' => 1,
    ];

    protected function casts(): array
    {
        return [
            'ambiente' => Ambiente::class,
            'status' => StatusNfe::class,
            'finalidade' => FinalidadeDaNfe::class,
            'tipo_operacao' => TipoDeOperacaoNfe::class,
            'notas_referenciadas' => 'array',
            'totais' => 'array',
            'presenca' => PresencaDoComprador::class,
            'modalidade_frete' => ModalidadeDeFrete::class,
            'meio_pagamento' => MeioDePagamento::class,
            'valor_frete' => 'decimal:2',
            'valor_desconto' => 'decimal:2',
            'xml_pendente' => 'boolean',
            'mensagens' => 'array',
            'transmitida_em' => 'datetime',
        ];
    }

    /** @return BelongsTo<Empresa, $this> */
    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class);
    }

    /** @return BelongsTo<Cliente, $this> */
    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }

    /** @return BelongsTo<NaturezaDeOperacao, $this> */
    public function naturezaDeOperacao(): BelongsTo
    {
        return $this->belongsTo(NaturezaDeOperacao::class);
    }

    /** @return HasMany<ItemDaNfe, $this> */
    public function itens(): HasMany
    {
        return $this->hasMany(ItemDaNfe::class)->orderBy('ordem');
    }

    /** @return HasMany<EventoDaNfe, $this> */
    public function eventos(): HasMany
    {
        return $this->hasMany(EventoDaNfe::class)->latest('id');
    }

    /**
     * A próxima carta de correção é a última registrada mais um. A tentativa
     * sem resposta não conta: repetida com o mesmo número, a SEFAZ diz se ela
     * chegou.
     */
    public function proximaSequenciaDaCarta(): int
    {
        return $this->eventosRegistrados(TipoDeEventoNfe::CartaDeCorrecao)->max('sequencia') + 1;
    }

    /**
     * A carta que ficou sem resposta no número que vem agora. Até a SEFAZ
     * dizer se ela chegou, só o mesmo texto pode ir com esse número: outro
     * texto voltaria 573 e seria gravado como uma carta que a SEFAZ não tem.
     */
    public function cartaEmDuvida(): ?EventoDaNfe
    {
        return $this->eventos
            ->where('tipo', TipoDeEventoNfe::CartaDeCorrecao)
            ->where('desfecho', DesfechoNaSefaz::Indeterminado)
            ->where('sequencia', $this->proximaSequenciaDaCarta())
            ->first();
    }

    /** A carta que vale: cada uma substitui a anterior. */
    public function cartaVigente(): ?EventoDaNfe
    {
        return $this->eventosRegistrados(TipoDeEventoNfe::CartaDeCorrecao)->sortByDesc('sequencia')->first();
    }

    /**
     * @return Collection<int, EventoDaNfe>
     */
    public function eventosRegistrados(TipoDeEventoNfe $tipo): Collection
    {
        return $this->eventos->where('tipo', $tipo)->where('desfecho', DesfechoNaSefaz::Registrado)->values();
    }

    public function impedimentos(): ImpedimentosDaNfe
    {
        return new ImpedimentosDaNfe($this);
    }

    public function mensagensDaSefaz(): Mensagens
    {
        return Mensagens::daLista($this->mensagens ?? []);
    }

    public function identificacao(): string
    {
        return "NF-e {$this->serie}/{$this->numero}";
    }

    /** O vProd: a soma dos itens. */
    public function valorDosProdutos(): Dinheiro
    {
        return $this->itens->reduce(
            static fn (Dinheiro $soma, ItemDaNfe $item): Dinheiro => $soma->somar($item->valorTotal()),
            Dinheiro::zero(),
        );
    }

    /**
     * O vNF da última montagem, com ST e IPI. Sem ela (nota incompleta),
     * produtos, mais frete, menos desconto.
     */
    public function valorTotal(): Dinheiro
    {
        if (isset($this->totais['vNF'])) {
            return Dinheiro::deReais($this->totais['vNF']);
        }

        return $this->valorDosProdutos()
            ->somar(Dinheiro::deTexto($this->valor_frete))
            ->subtrair(Dinheiro::deTexto($this->valor_desconto));
    }

    /** Um valor do ICMSTot da última montagem, zero se não houver. */
    public function totalDe(string $campo): Dinheiro
    {
        return Dinheiro::deReais($this->totais[$campo] ?? 0);
    }

    /** A venda sai do estado do emitente? Decide o idDest e o CFOP. */
    public function ehInterestadual(): bool
    {
        return strtoupper($this->empresa->cidade->uf) !== strtoupper($this->cliente->cidade->uf);
    }

    public function temXmlGerado(): bool
    {
        return filled($this->xml_gerado);
    }

    public function temXmlAutorizado(): bool
    {
        return filled($this->xml_autorizado);
    }
}
