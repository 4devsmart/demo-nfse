<?php

declare(strict_types=1);

namespace App\Fiscal\Excecoes;

/**
 * Os codigos que a API fiscal usa no envelope de erro. O contrato dela manda
 * tratar por codigo, nunca pela mensagem, entao eles viram tipo aqui, e nao
 * string espalhada por ifs.
 *
 * `ApiInacessivel` e o unico que nao vem da API: e o nosso, para quando a
 * chamada nem chegou a sair.
 */
enum CodigoDeFalha: string
{
    case NaoAutorizado = 'nao_autorizado';
    case JsonInvalido = 'json_invalido';
    case CampoObrigatorio = 'campo_obrigatorio';
    case CertificadoInvalido = 'certificado_invalido';
    case RegrasDeNegocio = 'regras_de_negocio';
    case ProvedorNaoSuportado = 'provedor_nao_suportado';
    case OperacaoNaoSuportada = 'operacao_nao_suportada';
    case DistribuicaoRejeitada = 'distribuicao_rejeitada';
    case GrupoIncompativel = 'grupo_incompativel';
    case LimiteDeRequisicoes = 'limite_de_requisicoes';
    case DesfechoIndeterminado = 'desfecho_indeterminado';
    case LibIndisponivel = 'lib_indisponivel';
    case FalhaNaLib = 'falha_na_lib';
    case AmbienteInvalido = 'ambiente_invalido';
    case AmbienteDivergente = 'ambiente_divergente';
    case LayoutDivergente = 'layout_divergente';
    case XmlInvalido = 'xml_invalido';
    case XmlNaoMontado = 'xml_nao_montado';
    case XmlDivergente = 'xml_divergente';
    case PedidoInvalido = 'pedido_invalido';
    case SchemaInvalido = 'schema_invalido';
    case ChaveInvalida = 'chave_invalida';
    case ModeloNaoSuportado = 'modelo_nao_suportado';
    case ApiInacessivel = 'api_inacessivel';

    public function significado(): string
    {
        return match ($this) {
            self::NaoAutorizado => __('O Bearer não confere. A chamada foi recusada na autenticação, sem chegar ao motor fiscal.'),
            self::JsonInvalido => __('Corpo malformado, ou um campo com nome que a API não conhece.'),
            self::CampoObrigatorio => __('Faltou um campo que o documento exige.'),
            self::CertificadoInvalido => __('O A1 não abriu: senha errada, arquivo corrompido ou vencido.'),
            self::RegrasDeNegocio => __('A biblioteca fiscal reprovou o documento. Nada foi transmitido.'),
            self::ProvedorNaoSuportado => __('O município não tem provedor de NFS-e conhecido.'),
            self::OperacaoNaoSuportada => __('O provedor do município não implementa esta operação.'),
            // Desde a v1.8.0. Antes, a mesma rejeicao chegava como 200 e lote
            // vazio, e o passeio pela fila respondia "nao achei".
            self::DistribuicaoRejeitada => __('O ADN rejeitou a consulta à fila DF-e sem dizer o motivo.'),
            self::GrupoIncompativel => __('Um grupo que não existe neste tipo de documento foi enviado.'),
            self::LimiteDeRequisicoes => __('Passou do teto de chamadas por minuto.'),
            self::DesfechoIndeterminado => __('A transmissão pode ter chegado ao provedor. Não se sabe.'),
            self::LibIndisponivel => __('O motor fiscal não respondeu. A chamada não saiu.'),
            self::FalhaNaLib => __('A biblioteca fiscal falhou no meio da operação.'),
            self::AmbienteInvalido => __('O ambiente pedido não é homologação nem produção.'),
            self::AmbienteDivergente => __('O ambiente pedido contradiz o tpAmb gravado no XML.'),
            self::LayoutDivergente => __('A biblioteca montou um XML de leiaute diferente do esperado. Nada foi transmitido.'),
            self::XmlInvalido => __('O XML enviado não é base64 válido, está vazio ou traz DOCTYPE/ENTITY.'),
            self::XmlNaoMontado => __('A biblioteca não conseguiu montar o XML com os dados enviados.'),
            self::XmlDivergente => __('O XML montado não confere com o pedido. Nada foi transmitido.'),
            self::PedidoInvalido => __('O pedido traz escolhas que o leiaute não admite, como dois grupos que se excluem.'),
            self::SchemaInvalido => __('O XML assinado não passou no XSD da SEFAZ. Nada foi enviado.'),
            self::ChaveInvalida => __('A chave de acesso não tem 44 dígitos ou o dígito verificador não confere.'),
            self::ModeloNaoSuportado => __('A chave ou o XML é de outro modelo de documento, não da NF-e 55.'),
            // Token errado nao cai aqui: nesse caso a API responde 401 com
            // `nao_autorizado`. Este codigo e para quando nao veio resposta.
            self::ApiInacessivel => __('A própria API não respondeu: rede fora do ar ou container parado.'),
        };
    }

    public function oQueFazer(): string
    {
        return match ($this) {
            self::NaoAutorizado => __('Confira o FISCAL_API_TOKEN: ele tem que ser o mesmo nesta aplicação e no container da API.'),
            self::JsonInvalido,
            self::CampoObrigatorio,
            self::GrupoIncompativel,
            self::PedidoInvalido,
            self::XmlNaoMontado,
            self::SchemaInvalido,
            self::ChaveInvalida,
            self::ModeloNaoSuportado => __('Corrija o cadastro ou a nota e tente de novo.'),
            self::AmbienteInvalido,
            self::AmbienteDivergente => __('Confira o ambiente do emitente: o da nota tem que ser o mesmo em que o XML foi gerado. Gere o XML de novo.'),
            self::XmlInvalido => __('Gere o XML de novo por este sistema, em vez de reaproveitar um arquivo de fora.'),
            self::LayoutDivergente,
            self::XmlDivergente => __('Gere o XML de novo; se repetir, é defeito na API e vale abrir um chamado.'),
            self::CertificadoInvalido => __('Envie o certificado outra vez, conferindo a senha.'),
            self::RegrasDeNegocio => __('Leia as rejeições, ajuste a nota e gere o XML de novo.'),
            self::ProvedorNaoSuportado,
            self::OperacaoNaoSuportada => __('Não há o que tentar: o município ou o provedor não atende.'),
            self::DistribuicaoRejeitada => __('Confira se o CNPJ da empresa é o do certificado. A consulta não grava nada, mas repetir sem mudar o cadastro volta a mesma rejeição.'),
            self::LimiteDeRequisicoes => __('Espere os segundos indicados em Retry-After e repita.'),
            self::DesfechoIndeterminado => __('NÃO reenvie. Consulte o documento ("Consultar DPS" na NFS-e, "Consultar na SEFAZ" na NF-e): repetir duplicaria.'),
            self::LibIndisponivel,
            self::ApiInacessivel => __('Repetir é seguro: nada saiu.'),
            self::FalhaNaLib => __('Avalie o retorno antes de repetir.'),
        };
    }

    /**
     * Repetir a mesma chamada e seguro? So quando se sabe que nada saiu.
     *
     * Seguro nao e o mesmo que util: `nao_autorizado` e `limite_de_requisicoes`
     * entram aqui porque a chamada foi recusada antes de executar qualquer
     * coisa, nao porque repetir sem mudar nada va dar outro resultado. O que
     * fazer de fato esta em `oQueFazer()`.
     */
    public function podeRepetir(): bool
    {
        return match ($this) {
            self::LibIndisponivel,
            self::LimiteDeRequisicoes,
            self::NaoAutorizado,
            self::ApiInacessivel => true,
            default => false,
        };
    }
}
