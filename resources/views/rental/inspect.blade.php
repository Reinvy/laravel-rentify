<details open><summary>Inspeksi {{ $item->name }} · {{ $item->code }}</summary>
@foreach(\App\Rental\Reservations::CHECKS[$item->category] as $key=>$check)
<p><label><input type="checkbox" name="checks[{{ $item->id }}][ok][{{ $key }}]"> {{ $check }}</label></p>
@endforeach
<div class="fields">
<label>Konfirmasi kode unit<input name="checks[{{ $item->id }}][code]" required></label>
@if($item->category==='Kendaraan')
<label>Odometer (km)<input type="number" name="checks[{{ $item->id }}][km]" required></label>
<label>BBM atau baterai (%)<input type="number" name="checks[{{ $item->id }}][energy]" required></label>
@endif
</div>
<label>Kondisi dan kelengkapan<textarea name="checks[{{ $item->id }}][condition]" required></textarea></label>
<label>Foto kondisi opsional (JPG atau PNG, maks. 4 MB)<input type="file" name="evidence[{{ $item->id }}]" accept="image/png,image/jpeg"></label>
</details>
