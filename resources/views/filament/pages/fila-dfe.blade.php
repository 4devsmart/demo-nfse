{{-- A leitura da fila DF-e: o pedido em cima, a página lida embaixo. Serve à NFS-e e à NF-e. --}}
<x-filament-panels::page>
    <x-filament::section>
        <form wire:submit="mountAction('ler')">
            {{ $this->form }}

            <div class="nfse-acoes">
                {{ $this->lerAction }}
                {{ $this->proximaPaginaAction }}
            </div>
        </form>
    </x-filament::section>

    {{ $this->table }}
</x-filament-panels::page>
