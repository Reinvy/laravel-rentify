@php
$quote=json_decode($selected->quote,true);
$url='/studio/'.$branch->id.'/'.$selected->reference;
$state=$selected->status;
@endphp
<section class="panel" id="detail">
<div class="split"><h2>{{ $selected->customer }}</h2><span class="tag">{{ __('rental.'.$state) }}</span></div>
<p>{{ $selected->reference }} · {{ $selected->start }} — {{ $selected->end }}</p>
<p>{{ $selected->address??'Ambil di cabang' }} @if($role!=='warehouse') · {{ $selected->phone }} @endif</p>
@if($role!=='warehouse')
@include('rental.amounts')
@if($selected->proof)<p><a href="{{ $url }}/proof">Unduh bukti pembayaran</a></p>@endif
@endif
@foreach($items as $item)
<div class="line"><b>{{ $item->code }} · {{ $item->name }}</b> {{ $item->returned_at?'Sudah kembali':'' }}
@foreach(['outgoing'=>'Keluar','incoming'=>'Kembali'] as $field=>$label)
@if($item->$field)
@php($report=json_decode($item->$field,true))
<p>{{ $label }} · {{ $report['condition'] }} @isset($report['photo'])<a href="{{ $url }}/evidence/{{ $item->id }}/{{ $field }}">Foto kondisi</a>@endisset @isset($report['km']) · {{ $report['km'] }} km · {{ $report['energy'] }}% @endisset</p>
@endif
@endforeach
</div>
@endforeach
@if($selected->expires && $selected->expires<=now()->toDateTimeString())
<p class="error">Kedaluwarsa. Cocokkan transfer sebelum membuat pesanan pengganti.</p>
@elseif(in_array($state,['held','review']) && $role!=='warehouse')
<form method="post" enctype="multipart/form-data" action="{{ $url }}">@csrf
<label>Referensi kas atau mutasi bank<input name="payment_ref" required></label>
<button name="action" value="pay">Konfirmasi pembayaran penuh</button>
</form>
<form method="post" enctype="multipart/form-data" action="{{ $url }}">@csrf
<label>Alasan pembatalan<input name="note" required></label>
<button class="warn" name="action" value="{{ $state==='review'?'reject':'cancel' }}">Batalkan pesanan</button>
</form>
@elseif($state==='confirmed' && $role!=='cashier')
<form method="post" enctype="multipart/form-data" action="{{ $url }}">@csrf
@foreach($items as $item)
@include('rental.inspect')
@endforeach
@if($quote['vehicle'])
<div class="fields">
<label>Kelas SIM terverifikasi<input name="licence_class" required></label>
<label>Masa berlaku SIM<input type="date" name="licence_until" min="{{ $selected->end }}" required></label>
</div>
@endif
<p><label><input type="checkbox" name="agreed" required> Penerima menyetujui syarat dan kondisi awal unit.</label></p>
<button name="action" value="dispatch">Serahkan seluruh unit</button>
</form>
@if($role==='owner')
<details><summary>Refund sebelum serah terima</summary>
<form method="post" enctype="multipart/form-data" action="{{ $url }}">@csrf
<label>Alasan<input name="note" required></label>
<label>Referensi refund<input name="payment_ref" required></label>
<button class="warn" name="action" value="refund">Catat refund penuh dan batalkan</button>
</form></details>
@endif
@elseif($state==='out' && $role!=='cashier')
@foreach($items->whereNull('returned_at') as $item)
<form method="post" enctype="multipart/form-data" action="{{ $url }}">@csrf
@include('rental.inspect')
<input type="hidden" name="item" value="{{ $item->id }}">
<p><label><input type="checkbox" name="passed"> Lulus inspeksi. Kosongkan untuk karantina.</label></p>
<button name="action" value="return">Terima kembali {{ $item->code }}</button>
</form>
@endforeach
@elseif($state==='inspection' && $role==='owner')
@if(!isset($quote['fee']))
<details><summary>Tambah biaya kerusakan, keterlambatan atau energi</summary>
<form method="post" enctype="multipart/form-data" action="{{ $url }}">@csrf
<label>Total tambahan selain jarak (Rp)<input type="number" name="fee" required></label>
<label>Rincian dan referensi bukti<input name="note" required></label>
<p><label><input type="checkbox" name="agreed" required> Biaya disetujui pelanggan</label></p>
<button name="action" value="charge">Catat satu kali</button>
</form></details>
@endif
@php($balance=$ops->balance($selected))
<form method="post" enctype="multipart/form-data" action="{{ $url }}">@csrf
<h3>{{ $balance>0?'Tagih kekurangan':'Kembalikan deposit' }} · {{ \App\Rental\Price::rupiah(abs($balance)) }}</h3>
<input type="hidden" name="balance" value="{{ $balance }}">
<label>Referensi penyelesaian<input name="payment_ref" required></label>
<p><label><input type="checkbox" name="agreed" required> Dana sudah diselesaikan dan tidak ada sengketa.</label></p>
<button name="action" value="settle">Tutup pesanan</button>
</form>
@endif
@if($role==='owner' && in_array($state,['confirmed','out']))
<details><summary>Ubah jadwal atau perpanjang</summary>
@if($state==='confirmed')
<form method="post" enctype="multipart/form-data" action="{{ $url }}">@csrf
<label>Tanggal mulai baru, durasi sama<input type="date" name="date" required></label>
<p><label><input type="checkbox" name="agreed" required> Jadwal baru disetujui</label></p>
<button name="action" value="shift">Pindah jadwal</button>
</form><hr>
@endif
<form method="post" enctype="multipart/form-data" action="{{ $url }}">@csrf
<p>Per hari {{ \App\Rental\Price::rupiah($quote['daily']) }} ditambah pajak {{ $quote['tax_bps']/100 }}%.</p>
<div class="fields">
<label>Tanggal kembali baru<input type="date" name="date" required></label>
<label>Nominal dibayar<input name="paid" type="number" required></label>
<label>Referensi pembayaran<input name="payment_ref" required></label>
</div>
<p><label><input type="checkbox" name="agreed" required> Penyewa setuju dan pembayaran diterima</label></p>
<button name="action" value="extend">Perpanjang</button>
</form></details>
@endif
</section>
