{{-- Foto dalla libreria, con le varianti per schermi diversi; senza foto un segnaposto evidente. --}}
@if ($image)
    <img
        src="{{ $image->url($width ?? 960) }}"
        srcset="{{ $image->srcset() }}"
        sizes="{{ $sizes ?? '100vw' }}"
        alt="{{ $image->alt }}"
        width="{{ $image->width }}"
        height="{{ $image->height }}"
        @if ($eager ?? false) fetchpriority="high" @else loading="lazy" @endif
        decoding="async"
    >
@elseif ($placeholder ?? true)
    <div class="photo-placeholder">{{ is_string($placeholder ?? null) ? $placeholder : '[Foto da aggiungere]' }}</div>
@endif
