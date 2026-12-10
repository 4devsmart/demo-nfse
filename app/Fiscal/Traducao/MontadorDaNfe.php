<?php

declare(strict_types=1);

namespace App\Fiscal\Traducao;

use App\Domain\ValueObjects\Dinheiro;
use App\Fiscal\Nfe\ConstrutorNfe;
use App\Fiscal\Nfe\ItemVendido;
use App\Fiscal\Nfe\Participante;
use App\Fiscal\Pedidos\PayloadNfe;
use App\Models\Cliente;
use App\Models\Empresa;
use App\Models\ItemDaNfe;
use App\Models\Nfe;

/**
 * A NF-e do banco como a API a quer. Só traduz: o que o leiaute deriva (idDest,
 * CFOP interestadual, rateio, impostos, totais) quem deriva é o `ConstrutorNfe`.
 */
final readonly class MontadorDaNfe
{
    /** Texto que a LC 123 manda o optante estampar no documento. */
    private const AVISO_DO_SIMPLES = 'DOCUMENTO EMITIDO POR ME OU EPP OPTANTE PELO SIMPLES NACIONAL.';

    public function montar(Nfe $nfe): PayloadNfe
    {
        $destinatario = $nfe->cliente;

        return ConstrutorNfe::novo()
            ->noAmbiente($nfe->ambiente)
            ->identificadaPor($nfe->referencia)
            ->numerada($nfe->serie, $nfe->numero)
            ->naOperacao($nfe->natureza_operacao, $nfe->presenca)
            ->comFinalidade($nfe->finalidade, $nfe->tipo_operacao, $nfe->notas_referenciadas ?? [])
            ->emitidaPor($this->emitente($nfe->empresa))
            ->para($this->destinatario($destinatario), $destinatario->indicador_ie->ehConsumidorFinal(), $nfe->ehInterestadual())
            ->comItens(array_values($nfe->itens->map(self::item(...))->all()))
            ->transportada($nfe->modalidade_frete, Dinheiro::deTexto($nfe->valor_frete))
            ->comDesconto(Dinheiro::deTexto($nfe->valor_desconto))
            ->pagaCom($nfe->meio_pagamento)
            ->comInformacoes($this->informacoes($nfe))
            ->comResponsavelTecnico($this->responsavelTecnico())
            ->montar();
    }

    /**
     * O infRespTec da configuração. Sem CNPJ, que o grupo exige, ele não sai:
     * contato e e-mail sozinhos fariam toda NF-e ser recusada.
     *
     * @return array<string, string>
     */
    private function responsavelTecnico(): array
    {
        $responsavel = array_filter((array) config('fiscal.responsavel_tecnico'), filled(...));

        return filled($responsavel['CNPJ'] ?? null) ? $responsavel : [];
    }

    private function emitente(Empresa $empresa): Participante
    {
        return Participante::emitente(
            documento: $empresa->documentoFederal(),
            nome: $empresa->razao_social,
            endereco: $empresa->endereco(),
            inscricaoEstadual: (string) $empresa->inscricao_estadual,
            crt: $empresa->crt(),
            telefone: (string) $empresa->telefone,
            nomeFantasia: (string) $empresa->nome_fantasia,
        );
    }

    private function destinatario(Cliente $cliente): Participante
    {
        return Participante::destinatario(
            documento: $cliente->documentoFederal(),
            nome: $cliente->razao_social,
            endereco: $cliente->endereco(),
            indicador: $cliente->indicador_ie,
            inscricaoEstadual: (string) $cliente->inscricao_estadual,
            email: (string) $cliente->email,
        );
    }

    private static function item(ItemDaNfe $item): ItemVendido
    {
        return new ItemVendido(
            codigo: $item->codigo,
            descricao: $item->descricao,
            ncm: $item->ncm,
            unidade: $item->unidade,
            cfop: $item->cfop,
            tributacao: $item->tributacao(),
            origem: $item->origem,
            quantidade: (float) $item->quantidade,
            valorUnitario: (float) $item->valor_unitario,
            gtin: (string) $item->gtin,
            cest: (string) $item->cest,
        );
    }

    private function informacoes(Nfe $nfe): string
    {
        $aviso = $nfe->empresa->optaPeloSimplesNacional() ? self::AVISO_DO_SIMPLES : '';

        return trim($aviso.' '.$nfe->informacoes_complementares);
    }
}
