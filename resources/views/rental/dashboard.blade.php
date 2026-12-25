@extends('rental.base')
@section('content')
<section class="hero">
<p class="kicker">{{ $tenant->name }} · {{ $role }}</p>
<h1>{{ $branch->name }}</h1>
<p>{{ $day }} · {{ $branch->timezone }} · {{ $branch->open?'Buka':'Tutup' }}</p>
<div class="row"><a href="#orders">Pesanan</a><a href="#inventory">Inventaris</a><a href="/t/{{ $tenant->slug }}?branch={{ $branch->id }}">Buat pesanan →</a></div>
</section>
<div class="grid">
<div class="card">Unit terdaftar<strong>{{ $assets->count() }}</strong></div>
<div class="card">Verifikasi bukti<strong>{{ $schedule->where('status','review')->count() }}</strong></div>
<div class="card">Jatuh tempo atau terlambat<strong>{{ $schedule->where('status','out')->where('end','<=',$day)->count() }}</strong></div>
@if($role!=='warehouse')<div class="card">Kas bersih termasuk deposit<strong>{{ \App\Rental\Price::rupiah($cash) }}</strong></div>@endif
</div>
@if($selected)
@include('rental.detail')
@endif
<details open>
<summary>Agenda cabang</summary>
@forelse($schedule as $o)
<div class="line split">
<a href="?order={{ $o->reference }}#detail">{{ $o->customer }}</a>
<span>{{ $o->start }} — {{ $o->end }}</span><span class="tag">{{ __('rental.'.$o->status) }}</span>
@if($o->status==='out' && $o->end<$day)<b>Terlambat</b>@endif
</div>
@empty<p>Belum ada agenda.</p>@endforelse
</details>
<section id="orders" class="panel">
<h2>Pesanan terbaru</h2>
@forelse($orders as $o)
<div class="split line"><a href="?order={{ $o->reference }}#detail">{{ $o->customer }} · {{ substr($o->reference,0,8) }}</a>
<span>{{ $o->start }} — {{ $o->end }}</span>
<span class="tag">{{ __('rental.'.$o->status) }}</span>
</div>
@empty<p>Belum ada pesanan.</p>@endforelse
<div class="split">@if($orders->previousPageUrl())<a href="{{ $orders->previousPageUrl() }}">Sebelumnya</a>@endif
@if($orders->nextPageUrl())<a href="{{ $orders->nextPageUrl() }}">Berikutnya</a>@endif</div>
</section>
<section id="inventory" class="panel">
<h2>Inventaris</h2>
@forelse($assets as $a)
<div class="line">
<div class="split"><b>{{ $a->code }} · {{ $a->name }}</b>{{ $a->category }}<span>{{ $a->state==='service'?'Karantina':'Aktif' }}</span></div>
<small>{{ $a->spec }} · Servis {{ $a->service_on??'belum dijadwalkan' }} · Dokumen {{ $a->valid_until??'—' }}</small>
@if($role==='owner')
<details><summary>Harga dan detail • {{ \App\Rental\Price::rupiah($a->daily) }}/hari</summary>
<form method="post" action="/studio/{{ $branch->id }}" class="fields">@csrf
<input type="hidden" name="asset" value="{{ $a->id }}">
<label>Tarif harian<input name="daily" required type="number" value="{{ $a->daily }}"></label>
<label>Deposit<input name="deposit" required type="number" value="{{ $a->deposit }}"></label>
<label>Spesifikasi<input name="spec" value="{{ $a->spec }}"></label>
@if($a->category==='Kendaraan')<label>Dokumen berlaku sampai<input name="valid_until" type="date" required value="{{ $a->valid_until }}"></label>@endif
<button name="action" value="pricing">Simpan</button></form>
</details>
@endif
@if($role!=='cashier')
<form method="post" class="fields" action="/studio/{{ $branch->id }}">@csrf
<input type="hidden" name="asset" value="{{ $a->id }}">
<label>Catatan pemeriksaan<input name="note" required></label>
@if($a->state==='service')<label>Servis berikutnya<input name="service_on" type="date"></label>@endif
<button class="alt" name="action" value="{{ $a->state==='service'?'ready':'service' }}">{{ $a->state==='service'?'Lulus pemeriksaan':'Karantina' }}</button>
</form>
@endif
</div>
@empty<p>Daftarkan unit fisik pertama untuk membuka pemesanan.</p>@endforelse
</section>
@if($role==='owner')
<details @if(!$assets->count()) open @endif>
<summary>Tambah unit</summary>
<form action="/studio/{{ $branch->id }}" method="post" enctype="multipart/form-data">@csrf
<div class="fields">
<label>Kategori<select name="category" id="category">@foreach(array_keys(\App\Rental\Reservations::CHECKS) as $c)<option>{{ $c }}</option>@endforeach</select></label>
<label>Nama model<input name="name" required></label>
<label>Kode aset<input name="code" required></label>
<label>Seri, IMEI atau pelat<input name="identifier" required></label>
</div>
<label>Spesifikasi publik<input name="spec" placeholder="RAM, mount lensa, daya atau transmisi"></label>
<div class="fields">
<label>Tarif harian (Rp)<input name="daily" type="number" min="1" required></label>
<label>Deposit (Rp)<input name="deposit" type="number" min="0" value="0" required></label>
<label>Servis berikutnya<input name="service_on" type="date"></label>
</div>
<label>Foto katalog<input name="photo" type="file" accept="image/png,image/jpeg,image/webp"></label>
<fieldset id="car"><legend>Khusus kendaraan</legend>
<div class="fields">
<label>Dokumen berlaku sampai<input type="date" name="valid_until"></label>
<label>SIM<select name="licence">@foreach(['A','C','C1','C2','B1','B2'] as $s)<option>{{ $s }}</option>@endforeach</select></label>
<label>Batas km/hari<input type="number" name="km_limit" value="200"></label>
<label>Biaya/km lebih<input type="number" name="km_price" value="2000"></label>
<label>Servis di km<input type="number" name="service_km"></label>
</div></fieldset>
<script>
const type = document.getElementById('category'), car = document.getElementById('car');
function toggleVehicle(){car.hidden=car.disabled=type.value!=='Kendaraan'}
type.onchange=toggleVehicle;toggleVehicle();
</script>
<button name="action" value="asset">Simpan unit</button>
</form>
</details>
<form class="panel fields" method="get" action="/studio/{{ $branch->id }}/report">
<label>Tanggal laporan kas<input type="date" required name="day" value="{{ $day }}"></label>
<button>Unduh mutasi kas CSV</button></form>
<details><summary>Paket unit</summary>
@foreach($kits as $kit)
<form method="post" class="line split" action="/studio/{{ $branch->id }}">@csrf
<input type="hidden" name="kit" value="{{ $kit->id }}">{{ $kit->name }} • {{ $assets->whereIn('id',json_decode($kit->components,true))->pluck('code')->join(', ') }}
<button name="action" class="warn" value="retire">Nonaktifkan</button>
</form>
@endforeach
<form method="post" action="/studio/{{ $branch->id }}">@csrf
<label>Nama paket<input name="name" required></label>
<label>Harga per hari (Rp)<input type="number" required name="daily"></label>
<p>Pilih 2–20 komponen yang kompatibel. Deposit dihitung per unit.</p>
@foreach($assets->where('category','!=','Kendaraan') as $a)
<p><label><input type="checkbox" name="components[]" value="{{ $a->id }}"> {{ $a->code }} · {{ $a->name }}</label></p>
@endforeach
<button name="action" value="kit">Buat paket</button>
</form></details>
<details><summary>Pengaturan cabang dan tim</summary>
<form method="post" action="/studio/{{ $branch->id }}">@csrf
<label><input type="checkbox" name="open" @checked($branch->open)> Buka cabang</label>
<div class="fields">
<label>Zona waktu<select name="timezone">@foreach(['Asia/Jakarta','Asia/Makassar','Asia/Jayapura'] as $tz)<option @selected($branch->timezone===$tz)>{{ $tz }}</option>@endforeach</select></label>
<label>Ongkir (Rp)<input type="number" name="delivery_fee" value="{{ $branch->delivery_fee }}" required></label>
<label>Jeda (hari)<input type="number" name="buffer_days" value="{{ $branch->buffer_days }}" required></label>
<label>Pajak (100 = 1%)<input type="number" name="tax_bps" value="{{ $branch->tax_bps }}" required></label>
</div>
<label>Petunjuk pembayaran<textarea name="payment_info">{{ $branch->payment_info }}</textarea></label>
<label>Syarat sewa<textarea name="terms">{{ $branch->terms }}</textarea></label>
<button name="action" value="settings">Simpan pengaturan</button>
</form>
<hr>
<form method="post" action="/studio/{{ $branch->id }}" class="fields">@csrf
<label>Email pengguna terdaftar<input type="email" name="email" required></label>
<label>Peran usaha<select name="role"><option value="cashier">Kasir</option><option value="warehouse">Gudang</option><option value="revoke">Cabut akses</option></select></label>
<button name="action" value="staff">Perbarui penugasan</button>
</form>
<small>Penugasan baru menggantikan cabang lama pengguna dalam usaha ini.</small>
<form method="post" action="/studio/{{ $branch->id }}" class="fields">@csrf
<label>Nama cabang berikutnya<input name="name" required></label><button name="action" value="branch">Tambah cabang</button>
</form>
</details>
<details><summary>Langganan Rentify · {{ $tenant->plan }}</summary>
@php($limit=config('rental.plans.'.$tenant->plan))
<p>{{ $limit['branches'] }} cabang • {{ $limit['assets'] }} unit • {{ $limit['memberships'] }} anggota per usaha</p>
@if(\App\Rental\Subscription::restricted($tenant->id))<p class="error">Masa tenggang berakhir. Pesanan aktif dan pengembalian tetap dapat diproses.</p>@endif
@forelse($invoices as $bill)
<div class="line split">{{ $bill->number }} · {{ $bill->plan }} · {{ \App\Rental\Price::rupiah($bill->total) }} · {{ $bill->paid_at?'Lunas':'Jatuh tempo '.$bill->due }}</div>
@empty<p>Belum ada tagihan.</p>@endforelse
</details>
<details><summary>Riwayat aktivitas terbaru</summary>
@foreach($history as $h)<p class="line">{{ $h->created_at }} UTC · {{ $h->action }} · {{ $h->user_id??'Tamu' }} · {{ $h->note }} {{ $h->payment_ref }} {{ \App\Rental\Price::rupiah($h->amount) }}</p>@endforeach
</details>
@endif
@endsection
