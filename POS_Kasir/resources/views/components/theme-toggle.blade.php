{{-- Light / dark switch. State and behaviour live in layouts/app.blade.php (toggleTheme). --}}
<button type="button" {{ $attributes->merge(['class' => 'btn btn-outline btn-sm theme-toggle']) }}
        onclick="toggleTheme()" aria-label="Ganti tema terang / gelap" title="Ganti tema terang / gelap">
    <x-icon name="moon" class="theme-icon-dark" />
    <x-icon name="sun" class="theme-icon-light" />
</button>
