{{-- Foto dalla libreria, con le varianti per schermi diversi; senza foto un segnaposto evidente. --}}
@if ($image)
    <img
        @if (! empty($class)) class="{{ $class }}" @endif
        src="{{ $image->url($width ?? 960) }}"
        srcset="{{ $image->srcset($minWidth ?? 0) }}"
        sizes="{{ $sizes ?? '100vw' }}"
        alt="{{ ($decorative ?? false) ? '' : $image->alt }}"
        width="{{ $image->width }}"
        height="{{ $image->height }}"
        @if ($eager ?? false) fetchpriority="high" @else loading="lazy" @if ($lowPriority ?? false) fetchpriority="low" @endif @endif
        decoding="async"
    >
@elseif ($placeholder ?? true)
    <div class="photo-placeholder">{{ is_string($placeholder ?? null) ? $placeholder : '[Foto da aggiungere]' }}</div>
@endif
