@props([
    'title',
    'description' => null,
])

<div {{ $attributes->merge(['class' => 'flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4']) }}>
    <div class="min-w-0">
        @isset($breadcrumb)
            <div class="mb-2">{{ $breadcrumb }}</div>
        @endisset
        <h1 class="text-2xl lg:text-3xl font-extrabold text-slate-900 tracking-tight">{{ $title }}</h1>
        @if ($description)
            <p class="text-slate-500 text-xs sm:text-sm font-medium mt-0.5">{{ $description }}</p>
        @endif
    </div>

    @isset($actions)
        <div class="flex flex-wrap items-center gap-2.5 shrink-0">
            {{ $actions }}
        </div>
    @endisset
</div>
