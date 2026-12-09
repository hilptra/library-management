@props([
    'title',
    'description' => null,
])

<div {{ $attributes->merge(['class' => 'bg-white rounded-2xl p-8 sm:p-12 text-center border border-slate-100/90 shadow-xs max-w-lg mx-auto my-6']) }}>
    @isset($icon)
        <div class="w-14 h-14 bg-emerald-50 text-[#1b5e37] rounded-2xl mx-auto flex items-center justify-center mb-4">
            {{ $icon }}
        </div>
    @endisset

    <h2 class="text-base sm:text-lg font-bold text-slate-900 mb-1.5">{{ $title }}</h2>

    @if ($description)
        <p class="text-xs sm:text-sm text-slate-500 leading-relaxed mb-5">{{ $description }}</p>
    @endif

    @isset($action)
        <div>{{ $action }}</div>
    @endisset
</div>
