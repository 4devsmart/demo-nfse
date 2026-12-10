<?php

declare(strict_types=1);

namespace App\Fiscal\Traducao;

use App\Domain\Enums\Ambiente;
use App\Domain\Recusa;
use App\Fiscal\Certificado\CertificadoDigital;
use App\Fiscal\Pedidos\ContextoDaSefaz;
use App\Fiscal\Pedidos\ContextoDoProvedor;
use App\Models\Empresa;

/**
 * Monta o contexto que acompanha toda chamada assinada, da NFS-e e da NF-e, a
 * partir do cadastro da empresa. O certificado sai do banco cifrado e so aqui volta a ser certificado.
 *
 * Sem certificado nao ha contexto: a recusa sai com a mesma frase que a tela
 * mostra no botao desabilitado, e nenhum caso de uso precisa repetir a guarda.
 */
final readonly class ContextoDaEmpresa
{
    public function montar(Empresa $empresa, ?Ambiente $ambiente = null): ContextoDoProvedor
    {
        $contexto = ContextoDoProvedor::novo(
            municipio: $empresa->municipio(),
            ambiente: $ambiente ?? $empresa->ambiente,
            cnpjDoEmitente: $empresa->documentoFederal(),
            inscricaoMunicipal: (string) $empresa->inscricao_municipal,
            razaoSocial: $empresa->razao_social,
            certificado: $this->certificadoDe($empresa),
        );

        $credenciais = $empresa->credenciaisDaPrefeitura();

        return $credenciais === null ? $contexto : $contexto->com($credenciais);
    }

    /**
     * O contexto da NF-e: só ambiente e certificado.
     */
    public function paraSefaz(Empresa $empresa, ?Ambiente $ambiente = null): ContextoDaSefaz
    {
        return new ContextoDaSefaz($ambiente ?? $empresa->ambiente, $this->certificadoDe($empresa));
    }

    private function certificadoDe(Empresa $empresa): CertificadoDigital
    {
        Recusa::se($empresa->impedimentoParaAssinar());

        return $empresa->certificado();
    }
}
