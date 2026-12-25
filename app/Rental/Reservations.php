<?php

namespace App\Rental;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class Reservations
{
    public const CHECKS = [
        'Gadget' => ['Layar & port', 'Baterai & charger', 'Akun dilepas dan data dibersihkan'],
        'Kamera' => ['Sensor & fokus', 'Kondisi optik', 'Aksesori lengkap dan media bersih'],
        'Elektronik' => ['Kabel & keselamatan', 'Fungsi gambar / audio', 'Remote & adaptor'],
        'Kendaraan' => ['Dokumen & kunci', 'Ban, rem & lampu', 'Kondisi bodi dan kelayakan'],
    ];

    public static function check(bool $valid, string $message): void
    {
        if (! $valid) {
            throw ValidationException::withMessages(['rental' => $message]);
        }
    }

    public function record(object $branch, string $action, ?int $id = null, ?string $note = null, int $amount = 0, ?string $reference = null): void
    {
        DB::table('rental_events')->insert([
            'tenant_id' => $branch->tenant_id, 'branch_id' => $branch->id, 'user_id' => auth()->id(),
            'rental_id' => $id, 'action' => $action, 'note' => $note, 'amount' => $amount, 'payment_ref' => $reference, 'created_at' => now(),
        ]);
    }

    public function available(object $branch, string $start, string $end, ?int $except = null)
    {
        $until = CarbonImmutable::parse($end)->addDays($branch->buffer_days)->toDateString();
        $today = now($branch->timezone)->toDateString();

        return DB::table('assets')->where('branch_id', $branch->id)->where('state', 'ready')
            ->where(fn ($q) => $q->whereNull('service_on')->orWhere('service_on', '>=', $until))
            ->where(fn ($q) => $q->whereNull('valid_until')->orWhere('valid_until', '>=', $end))
            ->whereNotIn('id', function ($q) use ($branch, $start, $until, $today, $except) {
                $q->from('rental_items as i')->join('rentals as r', 'r.id', '=', 'i.rental_id')
                    ->select('i.asset_id')->where('r.branch_id', $branch->id)
                    ->when($except, fn ($q) => $q->where('r.id', '!=', $except))
                    ->whereNotIn('r.status', ['cancelled', 'expired'])
                    ->where(fn ($q) => $q->whereNull('r.expires')->orWhere('r.expires', '>', now()))
                    ->where(function ($q) use ($start, $until, $today) {
                        $q->where(fn ($q) => $q->where('r.start', '<', $until)->where('r.blocked_until', '>', $start))
                            ->orWhere(fn ($q) => $q->whereNotNull('i.outgoing')->whereNull('i.returned_at')->where('r.end', '<=', $today));
                    });
            });
    }

    public function quote(object $branch, array $data): array
    {
        self::check(! Subscription::restricted($branch->tenant_id), 'Pemesanan sementara ditutup. Hubungi cabang.');
        self::check($branch->open && $data['start'] >= now($branch->timezone)->toDateString(), 'Cabang tutup atau tanggal lewat.');
        $days = (int) CarbonImmutable::parse($data['start'])->diffInDays($data['end']);
        self::check($days >= 1 && $days <= 365, 'Pilih durasi 1 sampai 365 hari.');
        $kit = null;
        $components = [];
        if (! empty($data['kit'])) {
            $kit = DB::table('kits')->where('branch_id', $branch->id)->where('active', true)->where('id', $data['kit'])->first();
            self::check((bool) $kit, 'Paket tidak tersedia.');
            $components = json_decode($kit->components, true);
        }
        $data['units'] = array_merge($data['units'] ?? [], $components);
        self::check(count($data['units']) <= 20, 'Maksimal 20 unit. Jangan tambahkan komponen paket dua kali.');
        $assets = $this->available($branch, $data['start'], $data['end'])->whereIn('id', $data['units'])->orderBy('id')->get();
        self::check(count($data['units']) === $assets->count() && $assets->isNotEmpty(), 'Unit tidak tersedia. Ulangi pencarian.');
        $vehicle = $assets->contains('category', 'Kendaraan');
        self::check(! $vehicle || ($assets->count() === 1 && $data['method'] === 'pickup'), 'Kendaraan harus dipesan terpisah dan diambil di cabang.');
        $delivery = $data['method'] === 'delivery' ? $branch->delivery_fee : 0;
        $daily = $assets->whereNotIn('id', $components)->sum('daily') + ($kit->daily ?? 0);
        $price = Price::total($daily * $days, $branch->tax_bps, 0, $delivery, $assets->sum('deposit'));

        return $price + [
            'kit' => $kit ? ['name' => $kit->name, 'daily' => $kit->daily] : null, 'daily' => $daily, 'tax_bps' => $branch->tax_bps, 'days' => $days, 'terms' => $branch->terms, 'vehicle' => $vehicle,
            'items' => $assets->map(fn ($a) => [
                'id' => $a->id, 'name' => $a->name, 'daily' => $a->daily, 'included' => in_array($a->id, $components), 'category' => $a->category,
                'rules' => json_decode($a->details, true),
            ])->all(),
        ];
    }

    // All writers lock the same branch first, including staff bookings and returns.
    public function reserve(int $branchId, array $data, array $expected, string $reference): object
    {
        return DB::transaction(function () use ($branchId, $data, $expected, $reference) {
            $branch = DB::table('branches')->lockForUpdate()->find($branchId);
            $existing = DB::table('rentals')->where('branch_id', $branchId)->where('reference', $reference)->first();
            if ($existing) {
                return $existing;
            }
            $quote = $this->quote($branch, $data);
            self::check($quote === $expected, 'Harga atau syarat berubah. Tinjau ulang pesanan.');
            $id = DB::table('rentals')->insertGetId([
                'tenant_id' => $branch->tenant_id, 'branch_id' => $branchId, 'reference' => $reference,
                'customer' => $data['customer'], 'phone' => $data['phone'], 'address' => $data['method'] === 'delivery' ? $data['address'] : null,
                'start' => $data['start'], 'end' => $data['end'], 'quote' => json_encode($quote),
                'blocked_until' => CarbonImmutable::parse($data['end'])->addDays($branch->buffer_days)->toDateString(),
                'expires' => now()->addMinutes(15), 'status' => 'held', 'created_at' => now(), 'updated_at' => now(),
            ]);
            foreach ($quote['items'] as $item) {
                DB::table('rental_items')->insert(['rental_id' => $id, 'asset_id' => $item['id'], 'branch_id' => $branchId]);
            }
            $this->record($branch, 'Reservasi dan persetujuan syarat', $id);

            return DB::table('rentals')->find($id);
        }, 3);
    }

    public function items(int $rental)
    {
        return DB::table('rental_items as i')->join('assets as a','a.id','=','i.asset_id')
            ->where('rental_id',$rental)->select('i.*','a.code','a.name','a.category','a.state','a.details','a.valid_until','a.service_on')->get();
    }
}
