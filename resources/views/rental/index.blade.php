@extends('rental.base')
@section('content')
<h1>Studio rental</h1><p>Pilih cabang yang ingin dikelola.</p>
<div class="grid">
@forelse($branches as $b)
<a class="card" href="/studio/{{ $b->id }}"><span class="kicker">{{ $b->tenant }}</span><strong>{{ $b->name }} →</strong>{{ $b->role }}</a>
@empty<p>Belum terhubung ke cabang. Hubungi pemilik usaha.</p>@endforelse
</div>
@endsection
