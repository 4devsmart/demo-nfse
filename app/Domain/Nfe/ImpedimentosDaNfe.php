<?php

declare(strict_types=1);

namespace App\Domain\Nfe;

use App\Models\ItemDaNfe;
use App\Models\Nfe;

/**
 * O que impede cada operação da NF-e, em uma frase, ou `null` quando nada
 * impede. É o par de `ImpedimentosDaNota`: a mesma frase desabilita o botão na
 * tela e recusa o caso de uso fora dela.
 *
 * O `(string)` sobre o `__()` tem o mesmo motivo de lá: a união com `null`
 * desfaz a tolerância do Larastan ao tipo da tradução.
 */
final readonly class ImpedimentosDaNfe
{
    private const LIMITE_DE_CARTAS = 20;

    public function __construct(private Nfe $nfe) {}

    /**
     * Gerar não assina nem fala com a SEFAZ. O que impede é o estado, o que
     * o leiaute não deixa faltar (item, IE do emitente, a nota citada fora
     * da finalidade normal) e o regime: o optante do Simples tributa pelo
     * CSOSN, o regime normal pelo CST, e o item segue o emitente.
     */
    public function paraGerarXml(): ?string
    {
        return match (true) {
            ! $this->nfe->status->permiteTransmitir() => (string) __('Uma NF-e :situacao não é montada de novo.', ['situacao' => $this->nfe->status->getLabel()]),
            $this->nfe->itens->isEmpty() => (string) __('A NF-e precisa de ao menos um item.'),
            blank($this->nfe->empresa->inscricao_estadual) => (string) __('O emitente não tem inscrição estadual. Na NF-e ela é obrigatória: informe-a, ou ISENTO, no cadastro da empresa.'),
            $this->nfe->finalidade->exigeReferencia() && blank($this->nfe->notas_referenciadas) => (string) __('Uma NF-e de :finalidade cita a nota que a origina: informe a chave dela.', ['finalidade' => mb_strtolower($this->nfe->finalidade->getLabel())]),
            default => $this->itemForaDoRegime(),
        };
    }

    /** O primeiro item cuja regra é do outro regime, dito pelo nome. */
    private function itemForaDoRegime(): ?string
    {
        $simples = $this->nfe->empresa->optaPeloSimplesNacional();
        $item = $this->nfe->itens->first(fn (ItemDaNfe $item): bool => $item->tributacao()->doSimplesNacional() !== $simples);

        if ($item === null) {
            return null;
        }

        return $simples
            ? (string) __('O item :item tributa pelo CST do regime normal, e o emitente é do Simples: troque a regra tributária do produto por uma com CSOSN.', ['item' => $item->descricao])
            : (string) __('O item :item tributa pelo CSOSN do Simples, e o emitente é do regime normal: troque a regra tributária do produto por uma com CST.', ['item' => $item->descricao]);
    }

    /** Emitir é gerar e transmitir em sequência. */
    public function paraEmitir(): ?string
    {
        return $this->paraGerarXml() ?? $this->paraFalarComASefaz();
    }

    public function paraTransmitir(): ?string
    {
        return match (true) {
            $this->paraEmitir() !== null => $this->paraEmitir(),
            $this->nfe->temXmlGerado() => null,
            default => (string) __('Gere o XML primeiro: é ele que vai à SEFAZ.'),
        };
    }

    /** Toda chamada à SEFAZ é assinada, até a consulta. */
    public function paraFalarComASefaz(): ?string
    {
        return $this->nfe->empresa->impedimentoParaAssinar();
    }

    /**
     * A consulta pelo XML da geração é a que recupera o nfeProc; pela chave,
     * só diz a situação. Sem nenhum dos dois não há o que perguntar.
     */
    public function paraConsultar(): ?string
    {
        return match (true) {
            $this->paraFalarComASefaz() !== null => $this->paraFalarComASefaz(),
            $this->nfe->temXmlGerado() || filled($this->nfe->chave) => null,
            default => (string) __('A consulta precisa da chave ou do XML, que nascem ao gerar a NF-e.'),
        };
    }

    /**
     * Só a autorizada se cancela, e com o protocolo da autorização: é ele
     * que o evento cita. O prazo é da SEFAZ, que diz o dela na recusa.
     */
    public function paraCancelar(): ?string
    {
        return $this->paraEvento();
    }

    /** Até 20 cartas por nota; cada uma substitui a anterior. */
    public function paraCorrigir(): ?string
    {
        return match (true) {
            $this->paraEvento() !== null => $this->paraEvento(),
            $this->nfe->proximaSequenciaDaCarta() > self::LIMITE_DE_CARTAS => (string) __('A NF-e já tem :limite cartas de correção, o máximo do leiaute.', ['limite' => self::LIMITE_DE_CARTAS]),
            default => null,
        };
    }

    private function paraEvento(): ?string
    {
        return match (true) {
            ! $this->nfe->status->permiteEventos() => (string) __('Eventos só valem para a NF-e autorizada; esta está :situacao.', ['situacao' => mb_strtolower($this->nfe->status->getLabel())]),
            blank($this->nfe->protocolo) => (string) __('A NF-e não tem o protocolo da autorização. Consulte-a na SEFAZ para recuperá-lo.'),
            default => $this->paraFalarComASefaz(),
        };
    }

    /**
     * Devolver ou complementar parte de uma venda autorizada: é a chave dela
     * que a nova cita. Nota que já é devolução ou complemento não gera outra.
     */
    public function paraDerivar(): ?string
    {
        return match (true) {
            ! $this->nfe->status->permiteEventos() => (string) __('Só a NF-e autorizada se devolve ou complementa; esta está :situacao.', ['situacao' => mb_strtolower($this->nfe->status->getLabel())]),
            blank($this->nfe->chave) => (string) __('A NF-e não tem chave: consulte-a na SEFAZ para recuperá-la.'),
            $this->nfe->finalidade->exigeReferencia() => (string) __('Esta NF-e já é de :finalidade: a nota derivada parte da venda original.', ['finalidade' => mb_strtolower($this->nfe->finalidade->getLabel())]),
            default => null,
        };
    }

    public function paraAlterar(): ?string
    {
        return match (true) {
            $this->nfe->status->permiteEditar() => null,
            default => (string) __('Uma NF-e :situacao não pode ser alterada.', ['situacao' => $this->nfe->status->getLabel()]),
        };
    }

    /**
     * O DANFE é render local. Do nfeProc ele sai valendo; do XML da geração,
     * só para conferência.
     */
    public function paraImprimir(): ?string
    {
        return match (true) {
            $this->nfe->temXmlAutorizado() || $this->nfe->temXmlGerado() => null,
            default => (string) __('O DANFE é desenhado a partir do XML: gere a NF-e primeiro.'),
        };
    }
}
