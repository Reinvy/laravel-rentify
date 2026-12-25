@extends('rental.base')
@section('content')
<div class="narrow">
<p class="kicker">{{ $tenant->name }} · {{ $branch->name }}</p>
<h1>Tinjau pesanan</h1>
<p>{{ $data['start'] }} — {{ $data['end'] }} · {{ $data['method']==='pickup'?'Ambil di cabang':$data['address'] }}</p>
<div class="panel">@include('rental.amounts')</div>
<form method="post" class="panel" action="/t/{{ $tenant->slug }}/book/{{ $reference }}">@csrf
<label>Nama penyewa<input name="customer" required maxlength="100"></label>
<label>Telepon<input type="tel" name="phone" required minlength="8" maxlength="22"></label>
<p><label><input type="checkbox" required name="agree"> Saya menyetujui rincian dan syarat sewa di atas.</label></p>
<p>Harga berlaku 15 menit. Unit ditahan setelah reservasi berhasil.</p>
<button>Buat reservasi</button>
</form></div>
@endsection
