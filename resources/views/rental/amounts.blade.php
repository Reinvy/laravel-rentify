@if($quote['kit'])
<div class="split line"><b>{{ $quote['kit']['name'] }}</b><span>{{ $quote['days'] }} hari × {{ \App\Rental\Price::rupiah($quote['kit']['daily']) }}</span></div>
@endif
@foreach($quote['items'] as $item)
<div class="split line"><b>{{ $item['name'] }}</b>@if($item['included']) Termasuk paket @else <span>{{ $quote['days'] }} hari × {{ \App\Rental\Price::rupiah($item['daily']) }}</span> @endif</div>
@if($quote['vehicle'])
<p>SIM {{ $item['rules']['licence'] }} · {{ $item['rules']['km_limit'] }} km/hari · selebihnya {{ \App\Rental\Price::rupiah($item['rules']['km_price']) }}/km</p>
@endif
@endforeach
@foreach(['subtotal'=>'Sewa','tax'=>'Pajak','delivery'=>'Pengiriman','deposit'=>'Deposit yang dapat dikembalikan','total'=>'Total awal','kmFee'=>'Tambahan jarak','fee'=>'Biaya tambahan'] as $key=>$label)
@if(isset($quote[$key]))<div class="split line">{{ $label }}<b>{{ \App\Rental\Price::rupiah($quote[$key]) }}</b></div>@endif
@endforeach
<p class="muted">{{ $quote['terms'] }}</p>
