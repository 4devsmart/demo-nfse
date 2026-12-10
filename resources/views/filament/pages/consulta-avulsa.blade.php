{{--
    Uma pergunta avulsa à API: o formulário, o botão e o que voltou. Serve às
    consultas da NFS-e e ao status da SEFAZ; a página diz qual rota respondeu.
--}}
<x-filament-panels::page>
    <x-filament::section>
        <form wire:submit="mountAction('consultar')">
            {{ $this->form }}

            <div class="nfse-acoes">
                {{ $this->consultarAction }}
            </div>
        </form>
    </x-filament::section>

    @if ($retorno !== null)
        <x-fiscal.retorno-cru
            :codigo="$retorno['codigo']"
            :texto="$retorno['texto']"
            :rota="$retorno['rota']"
            :titulo="$retorno['titulo'] ?? null"
        />
    @endif
</x-filament-panels::page>
