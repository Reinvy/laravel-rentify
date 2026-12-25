@extends('rental.base')
@section('content')
<section class="hero"><p class="kicker">Direktori rental</p><h1>Pilih tempat sewa.</h1><p>Gadget, kamera, elektronik dan kendaraan.</p></section>
<div class="grid">@foreach($tenants as $t)
<a class="card" href="/t/{{ $t->slug }}"><strong>{{ $t->name }} →</strong>Lihat ketersediaan</a>
@endforeach</div>
<p class="line"><a href="/transactions">Cek transaksi lama</a></p>
@endsection
