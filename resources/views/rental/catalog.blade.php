@extends('rental.base')
@section('content')
<div class="hero"><p class="kicker">Sewa harian · {{ $branch->timezone }}</p>
<h1>{{ $tenant->name }}</h1><p>Temukan unit yang tersedia pada tanggal pilihanmu.</p></div>
<form action="/t/{{ $tenant->slug }}" class="panel fields">
<label>Cabang<select name="branch">@foreach($branches as $b)<option value="{{ $b->id }}" @selected($branch->id===$b->id)>{{ $b->name }}</option>@endforeach</select></label>
<label>Mulai<input type="date" name="start" value="{{ $start }}" required min="{{ now($branch->timezone)->toDateString() }}"></label>
<label>Kembali<input type="date" name="end" value="{{ $end }}" required></label>
<label>Kategori<select name="category"><option value="">Semua kategori</option>
@foreach(array_keys(\App\Rental\Reservations::CHECKS) as $category)
<option @selected(request('category')===$category)>{{ $category }}</option>
@endforeach</select></label>
<label>Cari<input name="q" value="{{ request('q') }}" placeholder="Model, spesifikasi"></label>
<button>Cari unit</button>
</form>
<h2>{{ count($assets) }} unit tersedia · {{ $branch->name }}</h2>
<p class="muted">{{ $start }} — {{ $end }} · Tekan Cari unit setelah mengubah filter. Pesan kendaraan secara terpisah.</p>
<form method="post" action="/t/{{ $tenant->slug }}/quote">@csrf
<input type="hidden" name="start" value="{{ $start }}"><input type="hidden" name="end" value="{{ $end }}"><input type="hidden" name="branch" value="{{ $branch->id }}">
@if($kits->isNotEmpty())
<div class="panel">
<label>Paket opsional<select name="kit"><option value="">Tanpa paket</option>
@foreach($kits as $kit)
<option value="{{ $kit->id }}">{{ $kit->name }} • {{ \App\Rental\Price::rupiah($kit->daily) }}/hari • {{ $assets->whereIn('id',json_decode($kit->components,true))->pluck('name')->join(', ') }}</option>
@endforeach</select></label>
<small>Pilih unit tambahan di bawah. Komponen dalam paket sudah termasuk.</small>
</div>
@endif
<div class="grid">
@forelse($assets as $a)
<label class="card">
<span class="media">
@if($a->image)<img src="{{ Storage::disk('public')->url($a->image) }}" alt="{{ $a->name }}">
@else
<svg viewBox="0 0 100 68" stroke="currentColor" stroke-width="3" fill="none" stroke-linejoin="round" aria-hidden="true">
@switch($a->category)
@case('Gadget') <rect x="32" y="4" width="36" height="60" rx="7"/><path d="M43 10h14M46 58h8"/> @break
@case('Kamera') <path d="M13 19h21l6-9h20l6 9h21v40H13z"/><circle cx="50" cy="38" r="15"/><circle cx="50" cy="38" r="10"/><path d="M72 26h8"/> @break
@case('Kendaraan') <path d="M18 49H8V34l14-5 10-15h32l13 15 15 5v15H82M38 49h24M22 29h55M49 14v15"/><circle cx="28" cy="49" r="10"/><circle cx="72" cy="49" r="10"/> @break
@default <rect x="10" y="8" width="80" height="42" rx="5"/><path d="M50 50v10M30 60h40M12 41h76"/>
@endswitch
</svg>
@endif
</span>
<span class="split"><span class="kicker">{{ $a->category }}</span><input type="checkbox" name="units[]" value="{{ $a->id }}"></span>
<span>{{ $a->name }}</span><small>{{ $a->spec }}</small>
<strong>{{ \App\Rental\Price::rupiah($a->daily) }} / hari</strong>
<small>Deposit {{ \App\Rental\Price::rupiah($a->deposit) }}</small>
</label>
@empty<div class="panel">Coba cabang, kategori atau tanggal lain.</div>@endforelse
</div>
@if(count($assets))
<div class="panel fields sticky">
<label>Metode<select name="method"><option value="pickup">Ambil di cabang</option><option value="delivery">Diantar • {{ \App\Rental\Price::rupiah($branch->delivery_fee) }}</option></select></label>
<label>Alamat jika diantar<input name="address" maxlength="240"></label>
<button>Tinjau pesanan →</button>
</div>
@endif
</form>
@endsection
