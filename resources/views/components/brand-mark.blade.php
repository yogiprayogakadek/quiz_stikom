@props([
    'settings' => null,
    'size' => 'md',
    'alt' => '',
    'class' => '',
])

@php
    $resolved = $settings ?? ($appSettings ?? null);
    $hasLogo = $resolved && method_exists($resolved, 'hasCustomLogo') && $resolved->hasCustomLogo();
    $dimensions = match ($size) {
        'sm' => ['box' => 'h-7 w-7 rounded-lg', 'px' => 28, 'svg' => 'h-4 w-4'],
        'lg' => ['box' => 'h-10 w-10 rounded-xl', 'px' => 40, 'svg' => 'h-5 w-5'],
        'xl' => ['box' => 'h-11 w-11 rounded-xl', 'px' => 44, 'svg' => 'h-6 w-6'],
        default => ['box' => 'h-8 w-8 rounded-lg', 'px' => 32, 'svg' => 'h-4.5 w-4.5'],
    };
@endphp

@if ($hasLogo)
    <img
        src="{{ $resolved->logoUrl() }}"
        alt="{{ $alt }}"
        width="{{ $dimensions['px'] }}"
        height="{{ $dimensions['px'] }}"
        fetchpriority="high"
        {{ $attributes->merge(['class' => trim($dimensions['box'].' shrink-0 object-contain '.$class)]) }}
    >
@else
    <span
        @if ($alt === '') aria-hidden="true" @else role="img" aria-label="{{ $alt }}" @endif
        {{ $attributes->merge(['class' => trim($dimensions['box'].' inline-flex shrink-0 items-center justify-center bg-brand text-white shadow-xs '.$class)]) }}
    >
        <svg viewBox="0 0 24 24" fill="none" class="{{ $dimensions['svg'] }}" aria-hidden="true">
            <path d="M12 4.25L20 8.75L12 13.25L4 8.75L12 4.25Z" fill="currentColor" />
            <path d="M4 13L12 17.5L20 13" stroke="currentColor" stroke-opacity="0.82" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
            <path d="M4 16.75L12 21.25L20 16.75" stroke="currentColor" stroke-opacity="0.58" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
        </svg>
    </span>
@endif
