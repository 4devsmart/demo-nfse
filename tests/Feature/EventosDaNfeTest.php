<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Nfe\CancelarNfe;
use App\Actions\Nfe\EnviarCartaDeCorrecao;
use App\Actions\Nfe\InutilizarNumeracao;
use App\Domain\Enums\DesfechoNaSefaz;
use App\Domain\Enums\StatusNfe;
use App\Fiscal\Contracts\GatewayFiscal;
use App\Fiscal\Excecoes\FalhaFiscal;
use App\Fiscal\Respostas\RespostaDaSefaz;
use App\Models\Empresa;
use App\Models\Nfe;
use Database\Factories\NfeFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use LogicException;
use Tests\Apoio\GatewayFiscalFalso;
use Tests\TestCase;

/**
 * Cancelamento, carta de correção e inutilização. Toda tentativa fica
 * registrada; o que muda a nota é só o evento que a SEFAZ registrou.
 */
class EventosDaNfeTest extends TestCase
{
    use RefreshDatabase;

    private GatewayFiscalFalso $gateway;

    protected function setUp(): void
    {
        parent::setUp();

        $this->gateway = new GatewayFiscalFalso;
        $this->app->instance(GatewayFiscal::class, $this->gateway);
    }

    public function test_cancelada_a_nota_guarda_o_evento_com_o_xml(): void
    {
        $nfe = $this->autorizada();

        $evento = app(CancelarNfe::class)->executar($nfe, 'Venda desfeita a pedido do cliente');

        $this->assertSame(StatusNfe::Cancelada, $nfe->refresh()->status);
        $this->assertSame([DesfechoNaSefaz::Registrado, 1], [$evento->desfecho, $evento->sequencia]);
        $this->assertTrue($evento->temXml());
        $this->assertSame('133260000000001', $this->gateway->pedidosASefaz[0]['pedido']['protocolo']);
    }

    public function test_cancelamento_recusado_deixa_a_nota_autorizada(): void
    {
        $this->gateway->responderSefazCom(new RespostaDaSefaz(DesfechoNaSefaz::Rejeitado, 501, 'Prazo de cancelamento superior ao previsto'));
        $nfe = $this->autorizada();

        $evento = app(CancelarNfe::class)->executar($nfe, 'Venda desfeita a pedido do cliente');

        $this->assertSame(StatusNfe::Autorizada, $nfe->refresh()->status);
        $this->assertSame([DesfechoNaSefaz::Rejeitado, 501], [$evento->desfecho, $evento->cstat]);
    }

    public function test_sem_resposta_o_evento_fica_em_duvida_e_pode_repetir(): void
    {
        $this->gateway->falharNaSefazCom(FalhaFiscal::semRespostaDepoisDeEnviar('timeout'));
        $nfe = $this->autorizada();

        $evento = app(CancelarNfe::class)->executar($nfe, 'Venda desfeita a pedido do cliente');

        $this->assertSame(DesfechoNaSefaz::Indeterminado, $evento->desfecho);
        $this->assertSame(StatusNfe::Autorizada, $nfe->refresh()->status);
        $this->assertNull($nfe->impedimentos()->paraCancelar());
    }

    public function test_justificativa_curta_nao_chega_a_sefaz(): void
    {
        $this->expectException(InvalidArgumentException::class);

        try {
            app(CancelarNfe::class)->executar($this->autorizada(), 'curta');
        } finally {
            $this->assertSame([], $this->gateway->pedidosASefaz);
        }
    }

    public function test_so_a_autorizada_recebe_evento(): void
    {
        $this->expectException(LogicException::class);

        app(EnviarCartaDeCorrecao::class)->executar($this->nfe(Nfe::factory()->comXmlGerado()), 'Corrige o endereço de entrega');
    }

    /**
     * A sequência sobe só com carta registrada. A recusada e a sem resposta
     * não ocupam número: a sem resposta é repetida com o mesmo, e a SEFAZ diz
     * se ela chegou.
     */
    public function test_a_sequencia_da_carta_sobe_so_com_registro(): void
    {
        $nfe = $this->autorizada();
        $carta = app(EnviarCartaDeCorrecao::class);

        $carta->executar($nfe, 'Corrige o endereço de entrega');
        $this->gateway->falharNaSefazCom(FalhaFiscal::semRespostaDepoisDeEnviar('timeout'));
        $carta->executar($nfe, 'Corrige o endereço e o telefone');

        $this->assertSame([1, 2], array_column(array_column($this->gateway->pedidosASefaz, 'pedido'), 'sequencia'));
        $this->assertSame(2, $nfe->proximaSequenciaDaCarta());
        $this->assertSame('Corrige o endereço de entrega', $nfe->cartaVigente()?->texto);
        $this->assertSame(StatusNfe::Autorizada, $nfe->refresh()->status);
    }

    /**
     * A carta sem resposta pode ter chegado. Outro texto com o mesmo número
     * voltaria 573 e seria gravado como vigente sem a SEFAZ o ter.
     */
    public function test_carta_em_duvida_so_se_repete_com_o_mesmo_texto(): void
    {
        $nfe = $this->autorizada();
        $carta = app(EnviarCartaDeCorrecao::class);
        $this->gateway->falharNaSefazCom(FalhaFiscal::semRespostaDepoisDeEnviar('timeout'));
        $carta->executar($nfe, 'Corrige o endereço de entrega');

        try {
            $carta->executar($nfe->refresh(), 'Outra correção qualquer aqui');
            $this->fail('Outro texto no número em dúvida deveria ser recusado.');
        } catch (LogicException $recusa) {
            $this->assertStringContainsString('Reenvie o mesmo texto', $recusa->getMessage());
        }

        $this->assertSame('Corrige o endereço de entrega', $nfe->cartaEmDuvida()?->texto);
        $this->assertCount(1, $this->gateway->pedidosASefaz);
    }

    public function test_a_inutilizacao_a_frente_do_contador_nao_o_move(): void
    {
        $empresa = $this->empresa(['proximo_numero_nfe' => 5, 'serie_nfe' => '1']);

        app(InutilizarNumeracao::class)->executar($empresa, '1', 10, 12, 'Numeração pulada por falha no sistema');

        $this->assertSame(5, $empresa->refresh()->proximo_numero_nfe);
    }

    public function test_a_inutilizacao_passa_o_contador_por_cima_da_faixa(): void
    {
        $empresa = $this->empresa(['proximo_numero_nfe' => 11, 'serie_nfe' => '1']);

        $inutilizacao = app(InutilizarNumeracao::class)->executar($empresa, '1', 11, 15, 'Numeração pulada por falha no sistema');

        $this->assertSame(DesfechoNaSefaz::Registrado, $inutilizacao->desfecho);
        $this->assertSame(16, $empresa->refresh()->proximo_numero_nfe);
        $this->assertSame('1/11–15', $inutilizacao->faixa());
    }

    public function test_numero_que_ja_foi_a_sefaz_nao_se_inutiliza(): void
    {
        $empresa = $this->empresa();
        Nfe::factory()->autorizada()->create(['empresa_id' => $empresa->getKey(), 'serie' => '1', 'numero' => 12]);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('NF-e 1/12');

        app(InutilizarNumeracao::class)->executar($empresa, '1', 10, 15, 'Numeração pulada por falha no sistema');
    }

    public function test_rejeitada_pode_ter_o_numero_inutilizado(): void
    {
        $empresa = $this->empresa();
        Nfe::factory()->comXmlGerado()->create(['empresa_id' => $empresa->getKey(), 'serie' => '1', 'numero' => 12, 'status' => StatusNfe::Rejeitada]);

        $this->assertNull(app(InutilizarNumeracao::class)->impedimento($empresa, '1', 12, 12));
    }

    private function autorizada(): Nfe
    {
        return $this->nfe(Nfe::factory()->autorizada());
    }

    private function nfe(NfeFactory $fabrica): Nfe
    {
        $nfe = $fabrica->create(['empresa_id' => $this->empresa()]);
        assert($nfe instanceof Nfe);

        return $nfe;
    }

    /**
     * @param  array<string, mixed>  $atributos
     */
    private function empresa(array $atributos = []): Empresa
    {
        return Empresa::factory()->optanteDoSimples()->comCertificado()->create($atributos);
    }
}
