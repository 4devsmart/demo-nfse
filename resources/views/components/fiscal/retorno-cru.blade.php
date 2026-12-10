{{--
    O retorno da biblioteca fiscal como veio. O formato varia por provedor e
    por SEFAZ: mostrar cru é honesto, inventar estrutura não seria. Serve às
    consultas da NFS-e e da NF-e, e diz qual rota da API respondeu.
--}}
@props(['codigo', 'texto', 'rota' => null, 'titulo' => null])

<div @class(['nfse-resultado', 'nfse-resultado--suportado' => $codigo === 0, 'nfse-resultado--ausente' => $codigo !== 0])>
    @if ($rota)
        <p class="nfse-resultado__codigo">{{ $rota }}</p>
    @endif
    <p class="nfse-resultado__titulo">
        {{ $titulo ?? __('Retorno do provedor (código :codigo)', ['codigo' => $codigo]) }}
    </p>
    <pre class="nfse-resultado__texto">{{ $texto !== '' ? $texto : __('O provedor não devolveu texto.') }}</pre>
</div>
