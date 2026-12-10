<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Enums\TipoDeConsultaNfse;
use App\Filament\Pages\ConsultasNfse;
use App\Filament\Pages\FilaDfeNfse;
use App\Fiscal\Contracts\GatewayFiscal;
use App\Fiscal\Pedidos\ConsultaDeNfse;
use App\Fiscal\Respostas\DocumentoDistribuido;
use App\Models\Empresa;
use App\Models\User;
use Filament\Notifications\Notification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Livewire\Livewire;
use Tests\Apoio\GatewayFiscalFalso;
use Tests\TestCase;

/**
 * O que a API oferece para a NFS-e além do ciclo de uma nota deste sistema:
 * as consultas avulsas por número, faixa, RPS, situação e lote, e a leitura da
 * fila DF-e do emitente.
 */
class ConsultasAvulsasDaNfseTest extends TestCase
{
    use RefreshDatabase;

    private GatewayFiscalFalso $gateway;

    protected function setUp(): void
    {
        parent::setUp();

        $this->gateway = new GatewayFiscalFalso;
        $this->app->instance(GatewayFiscal::class, $this->gateway);
        $this->actingAs(User::factory()->create());
    }

    public function test_cada_tipo_leva_so_os_campos_que_aceita(): void
    {
        $consulta = ConsultaDeNfse::doTipo(TipoDeConsultaNfse::Faixa, [
            'numero' => '10', 'numero_final' => '20', 'pagina' => '2', 'protocolo' => 'nao-e-desta-consulta',
        ]);

        $this->assertSame(['numero' => '10', 'numero_final' => '20', 'pagina' => 2], $consulta->paraApi());
    }

    public function test_campo_exigido_vazio_recusa_antes_de_sair(): void
    {
        $this->expectException(InvalidArgumentException::class);

        ConsultaDeNfse::doTipo(TipoDeConsultaNfse::Situacao, ['numero_lote' => '7']);
    }

    public function test_a_tela_mostra_o_retorno_da_consulta_escolhida(): void
    {
        $empresa = Empresa::factory()->comCertificado()->create();

        Livewire::test(ConsultasNfse::class)
            ->fillForm(['empresa_id' => $empresa->getKey(), 'consulta' => 'numero', 'numero' => '18'])
            ->callAction('consultar')
            ->assertSee('POST /v1/nfse/consultas/numero')
            ->assertSee('Tipo=numero');

        $this->assertSame(['numero' => '18', 'pagina' => 1], $this->gateway->consultasAvulsas[0]->paraApi());
    }

    /** O tipo do RPS é campo da consulta, e não se confunde com a consulta escolhida. */
    public function test_a_consulta_por_rps_leva_o_tipo_do_rps(): void
    {
        $empresa = Empresa::factory()->comCertificado()->create();

        Livewire::test(ConsultasNfse::class)
            ->fillForm(['empresa_id' => $empresa->getKey(), 'consulta' => 'rps', 'numero' => '18', 'serie' => 'A', 'tipo' => '1'])
            ->assertSet('data.consulta', 'rps')
            ->callAction('consultar')
            ->assertSee('POST /v1/nfse/consultas/rps');

        $this->assertSame(['numero' => '18', 'serie' => 'A', 'tipo' => '1'], array_intersect_key($this->gateway->consultasAvulsas[0]->paraApi(), ['numero' => 0, 'serie' => 0, 'tipo' => 0]));
    }

    public function test_sem_certificado_a_consulta_avisa_e_nao_sai(): void
    {
        $empresa = Empresa::factory()->create();

        Livewire::test(ConsultasNfse::class)
            ->fillForm(['empresa_id' => $empresa->getKey(), 'consulta' => 'numero', 'numero' => '18'])
            ->callAction('consultar')
            ->assertSet('retorno', null);

        $this->assertSame([], $this->gateway->consultasAvulsas);
        Notification::assertNotified('A chamada não passou');
    }

    public function test_a_fila_le_uma_pagina_e_anda_pelo_cursor(): void
    {
        $empresa = Empresa::factory()->comCertificado()->create();
        $this->gateway->encherAFilaDfeCom([
            new DocumentoDistribuido(1, str_repeat('1', 50), 'NFSE', '<NFSe n="1"/>'),
            new DocumentoDistribuido(2, str_repeat('2', 50), 'EVENTO', '<evento/>'),
            new DocumentoDistribuido(3, str_repeat('3', 50), 'NFSE', '<NFSe n="3"/>'),
        ]);

        Livewire::test(FilaDfeNfse::class)
            ->fillForm(['empresa_id' => $empresa->getKey(), 'nsu' => 0])
            ->callAction('ler')
            ->assertSet('proximoNsu', 2)
            ->assertCanSeeTableRecords([1, 2])
            ->callAction('proximaPagina')
            ->assertCanSeeTableRecords([3])
            ->assertCanNotSeeTableRecords([1]);

        $this->assertSame([0, 2], $this->gateway->nsuPedidos);
    }

    public function test_baixar_busca_o_xml_de_novo_pelo_nsu(): void
    {
        $empresa = Empresa::factory()->comCertificado()->create();
        $this->gateway->encherAFilaDfeCom([new DocumentoDistribuido(5, str_repeat('5', 50), 'NFSE', '<NFSe n="5"/>')]);

        Livewire::test(FilaDfeNfse::class)
            ->fillForm(['empresa_id' => $empresa->getKey(), 'nsu' => 0])
            ->callAction('ler')
            ->callTableAction('baixarDocumento', 5)
            ->assertFileDownloaded('dfe-5.xml', '<NFSe n="5"/>');

        $this->assertSame([0, 4], $this->gateway->nsuPedidos);
    }
}
