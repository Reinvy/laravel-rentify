@extends('rental.base')
@section('content')
<div class="narrow">
<p class="kicker">{{ $tenant->name }} · {{ $branch->name }}</p>
<h1>{{ __('rental.'.$order->status) }}</h1>
<p>{{ $order->reference }} · {{ $order->start }} — {{ $order->end }}</p>
<p>Simpan nomor reservasi ini. <a href="{{ URL::temporarySignedRoute('rentals.restore',now()->addDays(7),['reference'=>$order->reference]) }}">Simpan tautan pribadi</a> untuk membuka pesanan selama tujuh hari. Jangan bagikan tautan ini.</p>
@if($order->expires && $order->expires<=now()->toDateTimeString())
<div class="error">Waktu habis. Hubungi kasir jika sudah membayar.</div>
@elseif($order->status==='held')
<form class="panel" enctype="multipart/form-data" method="post">@csrf
<h2>Bayar {{ \App\Rental\Price::rupiah($quote['total']) }}</h2>
<p>{{ $branch->payment_info ?: 'Konfirmasikan pembayaran kepada kasir cabang.' }}</p>
<p>Batas pembayaran {{ \Carbon\Carbon::parse($order->expires)->timezone($branch->timezone)->format('d M H:i') }} {{ $branch->timezone }}</p>
<label>Bukti transfer JPG atau PNG, maksimal 4 MB<input name="proof" type="file" accept="image/jpeg,image/png" required></label>
<button name="action" value="proof">Kirim bukti</button>
<button class="warn" formnovalidate name="action" value="cancel">Batalkan reservasi</button></form>
@endif
<div class="panel">@include('rental.amounts')
@foreach($timeline as $e)
<p>{{ $e->created_at }} UTC · {{ trans()->has('rental.'.$e->action)?__('rental.'.$e->action):$e->action }} {{ $e->amount?\App\Rental\Price::rupiah($e->amount):'' }}</p>
@if(in_array($e->action,['charge','reject']))<p>{{ $e->note }}</p>@endif
@endforeach
<button onclick="window.print()">Cetak ringkasan</button></div></div>
@endsection
