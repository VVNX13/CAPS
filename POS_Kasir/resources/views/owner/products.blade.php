@extends('layouts.app')

@section('title', ($isAdmin ? 'Kelola Menu' : 'Kelola Menu ' . $scopeLabel) . ' - ' . config('app.name'))

@section('content')
    @include('owner.partials.navbar', [
        'current' => 'products',
        'title'   => $isAdmin ? 'Kelola Menu' : ('Menu ' . $scopeLabel),
    ])

    <main class="container">
        @include('owner.partials.menu-crud', [
            'user'            => $user ?? auth()->user(),
            'isAdmin'         => $isAdmin ?? (auth()->user()?->isAdmin() ?? false),
            'ownerType'       => $ownerType ?? (auth()->user()?->ownerType ?? 'makanan'),
            'scopeLabel'      => $scopeLabel,
            'categories'      => $categories ?? collect(),
            'showHeader'      => true,
            'embedded'        => false,
            'sectionTitle'    => $isAdmin ? 'Monitoring & Kelola Menu' : ('Kelola Menu ' . $scopeLabel),
            'sectionSubtitle' => $isAdmin
                ? 'Pantau seluruh menu makanan & minuman. Penambahan menu utama berada di dashboard masing-masing Owner.'
                : ('Tambah, edit, aktif/nonaktifkan, dan hapus menu ' . strtolower($scopeLabel) . ' Anda secara mandiri — langsung aktif tanpa approval admin.'),
        ])
    </main>
@endsection
