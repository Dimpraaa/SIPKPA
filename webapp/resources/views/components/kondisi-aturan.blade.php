@props(['kondisi', 'label' => null])
@php($struktur = \App\Services\ForwardChainingEngine::strukturKondisi($kondisi ?? []))
@if ($struktur['pengantar'] === null)
    <span {{ $attributes->merge(['class' => 'kondisi-aturan']) }}>@if ($label)<span class="font-medium">{{ $label }}</span> @endif{{ $struktur['syarat'][0] ?? '—' }}</span>
@else
    <div {{ $attributes->merge(['class' => 'kondisi-aturan']) }}>
        <p class="kondisi-pengantar">{{ $struktur['pengantar'] }}</p>
        <ul class="kondisi-syarat">
            @foreach ($struktur['syarat'] as $syarat)<li>{{ $syarat }}</li>@endforeach
        </ul>
    </div>
@endif
