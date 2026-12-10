<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Enums\StatusNota;
use App\Filament\Resources\Notas\Pages\EditNota;
use App\Filament\Resources\Notas\Pages\ViewNota;
use App\Fiscal\Contracts\GatewayFiscal;
use App\Models\Empresa;
use App\Models\Nota;
use App\Models\User;
use Filament\Notifications\Notification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Apoio\GatewayFiscalFalso;
use Tests\TestCase;

/**
 * A nota recusada se corrige nela mesma. A DPS recusada descreve a nota
 * errada: o caminho é ajustar os dados e montar a DPS de novo, com a mesma
 * série e o mesmo número, e não abrir outra nota nem reenviar o mesmo XML.
 */
class CorrecaoDaNotaRejeitadaTest extends TestCase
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

    public function test_na_rejeitada_o_passo_em_destaque_e_corrigir(): void
    {
        $nota = $this->notaRejeitada();

        Livewire::test(ViewNota::class, ['record' => $nota->getKey()])
            ->assertActionVisible('corrigir')
            ->assertActionHasUrl('corrigir', EditNota::getUrl(['record' => $nota]))
            ->assertActionHidden('edit')
            ->assertActionHasLabel('transmitir', 'Reenviar sem alterar')
            ->assertActionHasColor('transmitir', 'gray');
    }

    public function test_fora_da_rejeicao_nao_ha_corrigir_e_transmitir_segue_em_destaque(): void
    {
        $nota = Nota::factory()->comDpsGerada()->create(['empresa_id' => Empresa::factory()->comCertificado()]);

        Livewire::test(ViewNota::class, ['record' => $nota->getKey()])
            ->assertActionHidden('corrigir')
            ->assertActionHasLabel('transmitir', 'Transmitir')
            ->assertActionHasColor('transmitir', 'primary');
    }

    public function test_a_edicao_da_rejeitada_mostra_o_que_o_provedor_apontou(): void
    {
        $nota = $this->notaRejeitada();

        Livewire::test(EditNota::class, ['record' => $nota->getKey()])
            ->assertSee('O provedor recusou')
            ->assertSee('E0625');
    }

    public function test_salvar_e_gerar_monta_a_dps_de_novo_na_mesma_nota(): void
    {
        $nota = $this->notaRejeitada();
        $notasAntes = Nota::query()->count();

        Livewire::test(EditNota::class, ['record' => $nota->getKey()])
            ->callAction('salvarEGerarDps')
            ->assertHasNoActionErrors()
            ->assertRedirect(ViewNota::getUrl(['record' => $nota]));

        $nota->refresh();

        $this->assertSame($notasAntes, Nota::query()->count(), 'corrigir não abre outra nota');
        $this->assertSame(StatusNota::DpsGerada, $nota->status);
        $this->assertSame(['serie' => 'A1', 'numero' => 42], ['serie' => $nota->serie, 'numero' => $nota->numero]);
        $this->assertNotSame(base64_encode('<DPS recusada/>'), $nota->xml_dps, 'a DPS recusada foi trocada');
        $this->assertNull($nota->mensagens);
        Notification::assertNotified('DPS montada');
    }

    private function notaRejeitada(): Nota
    {
        return Nota::factory()->comDpsGerada()->create([
            'empresa_id' => Empresa::factory()->comCertificado(),
            'status' => StatusNota::Rejeitada,
            'serie' => 'A1',
            'numero' => 42,
            'xml_dps' => base64_encode('<DPS recusada/>'),
            'mensagens' => [['codigo' => 'E0625', 'descricao' => 'Alíquota informada para optante do Simples']],
        ]);
    }
}
