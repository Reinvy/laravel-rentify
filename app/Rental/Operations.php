<?php

namespace App\Rental;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class Operations
{
    public function __construct(private Reservations $bookings) {}

    public function change(object $branch, string $reference, Request $request, string $role): void
    {
        DB::transaction(function () use ($branch, $reference, $request, $role) {
            $branch = DB::table('branches')->lockForUpdate()->find($branch->id);
            $order = DB::table('rentals')->where('branch_id', $branch->id)->where('reference', $reference)->lockForUpdate()->first();
            abort_unless($order, 404);
            $action = $request->string('action')->toString();
            $allowed = [
                'guest' => ['proof', 'cancel'],
                'cashier' => ['pay', 'cancel', 'reject'],
                'warehouse' => ['dispatch', 'return'],
                'owner' => ['pay', 'cancel', 'reject', 'dispatch', 'return', 'settle', 'refund', 'charge', 'shift', 'extend'],
            ];
            abort_unless(in_array($action, $allowed[$role] ?? [], true), 403);
            Reservations::check(! $order->expires || $order->expires > now()->toDateTimeString(), 'Reservasi kedaluwarsa. Hubungi kasir jika sudah mentransfer.');
            $quote = json_decode($order->quote, true);
            $items = $this->bookings->items($order->id);
            $state = $order->status;
            $changes = [];
            $amount = 0;
            $payment = null;
            $note = $request->validate(['note' => 'nullable|string|max:500'])['note'] ?? null;
            switch ($action) {
                case 'shift':
                case 'extend':
                    $extend = $action === 'extend';
                    Reservations::check($branch->open && ($state === 'confirmed' || ($extend && $state === 'out' && ! $items->whereNotNull('returned_at')->count())), 'Perubahan jadwal belum tersedia.');
                    $request->validate(['date' => 'required|date_format:Y-m-d', 'agreed' => 'accepted']);
                    $start = $extend ? $order->start : $request->date;
                    $end = $extend ? $request->date : CarbonImmutable::parse($start)->addDays($quote['days'])->toDateString();
                    $today = now($branch->timezone)->toDateString();
                    $newDays = (int) CarbonImmutable::parse($start)->diffInDays($end);
                    Reservations::check($newDays <= 365 && ($extend ? ($end > $order->end && $today <= $order->end) : $start >= $today), 'Tanggal baru tidak valid.');
                    $free = $this->bookings->available($branch, $start, $end, $order->id)->whereIn('id', $items->pluck('asset_id'))->count();
                    Reservations::check($free === $items->count(), 'Jadwal baru tidak tersedia. Jadwal lama tetap berlaku.');
                    $changes = ['start' => $start, 'end' => $end, 'blocked_until' => CarbonImmutable::parse($end)->addDays($branch->buffer_days)->toDateString()];
                    $note = $order->start.' / '.$order->end.' → '.$start.' / '.$end;
                    if ($extend) {
                        Reservations::check(! $order->licence_until || $order->licence_until >= $end, 'Masa berlaku SIM kurang.');
                        $payment = $request->validate(['payment_ref' => ['required', 'string', 'max:100', Rule::unique('rental_events', 'payment_ref')->where('tenant_id', $branch->tenant_id)]])['payment_ref'];
                        $extra = Price::total($quote['daily'] * ($newDays - $quote['days']), $quote['tax_bps']);
                        $amount = $extra['total'];
                        Reservations::check($request->input('paid') === (string) $amount, 'Nominal perpanjangan yang harus diterima '.Price::rupiah($amount));
                        foreach (['subtotal', 'tax', 'total'] as $key) {
                            $quote[$key] += $extra[$key];
                        }
                        $quote['days'] = $newDays;
                        $changes['quote'] = json_encode($quote);
                    }
                    break;
                case 'cancel':
                    Reservations::check($state === 'held', 'Pesanan dengan bukti atau pembayaran perlu ditinjau kasir.');
                    $changes = ['status' => 'cancelled', 'expires' => null];
                    break;
                case 'proof':
                    Reservations::check($state === 'held' && ! $order->proof, 'Bukti sudah diterima.');
                    $request->validate(['proof' => 'required|image|mimes:jpg,jpeg,png|max:4096']);
                    $path = $request->file('proof')->store('rental/'.$branch->tenant_id, 'private');
                    abort_unless($path, 500);
                    $changes = ['status' => 'review', 'proof' => $path, 'expires' => now()->addHours(2)];
                    break;
                case 'reject':
                    Reservations::check($state === 'review' && filled($note), 'Tulis alasan penolakan bukti.');
                    $changes = ['status' => 'cancelled', 'expires' => null];
                    break;
                case 'pay':
                case 'refund':
                case 'settle':
                    $payment = $request->validate(['payment_ref' => ['required', 'string', 'max:100', Rule::unique('rental_events', 'payment_ref')->where('tenant_id', $branch->tenant_id)]])['payment_ref'];
                    if ($action === 'pay') {
                        Reservations::check(in_array($state, ['held', 'review']), 'Pembayaran sudah diproses.');
                        $amount = $quote['total'];
                        $changes = ['status' => 'confirmed', 'expires' => null];
                    } elseif ($action === 'refund') {
                        Reservations::check($state === 'confirmed' && filled($note), 'Refund penuh hanya sebelum serah terima dan wajib beralasan.');
                        $amount = -$quote['total'];
                        $changes = ['status' => 'cancelled'];
                    } else {
                        Reservations::check($state === 'inspection', 'Masih ada unit yang belum kembali.');
                        $amount = $this->balance($order);
                        Reservations::check($request->boolean('agreed') && $request->input('balance') === (string) $amount, 'Konfirmasi nominal akhir dan penyelesaian dana dengan pelanggan.');
                        $changes = ['status' => 'closed'];
                    }
                    break;
                case 'charge':
                    Reservations::check($state === 'inspection' && filled($note), 'Tambahkan alasan setelah semua unit kembali.');
                    $value = $request->validate(['fee' => 'required|integer|min:1|max:100000000', 'agreed' => 'accepted'])['fee'];
                    Reservations::check(! DB::table('rental_events')->where('rental_id', $order->id)->where('action', 'charge')->exists(), 'Koreksi sudah tercatat.');
                    $changes = ['quote' => json_encode($quote + ['fee' => (int) $value])];
                    $note .= ' • '.Price::rupiah($value);
                    break;
                case 'dispatch':
                    Reservations::check($state === 'confirmed' && now($branch->timezone)->toDateString() === $order->start, 'Serahkan pada tanggal mulai setelah lunas.');
                    $request->validate(['agreed' => 'accepted']);
                    $free = $this->bookings->available($branch, $order->start, $order->end, $order->id)->whereIn('id', $items->pluck('asset_id'))->count();
                    Reservations::check($free === $items->count(), 'Unit terblokir, terlambat atau dalam servis.');
                    $changes = ['status' => 'out'];
                    foreach ($items as $item) {
                        Reservations::check(! DB::table('rental_items')->where('asset_id', $item->asset_id)->whereNotNull('outgoing')->whereNull('returned_at')->exists(), 'Unit belum kembali.');
                        $report = $this->inspect($request, $item, false);
                        if ($quote['vehicle']) {
                            $rules = $quote['items'][0]['rules'];
                            $changes += $request->validate(['licence_until' => 'required|date_format:Y-m-d|after_or_equal:'.$order->end, 'licence_class' => ['required', Rule::in([$rules['licence']])]]);
                        }
                        DB::table('rental_items')->where('id', $item->id)->update(['outgoing' => json_encode($report)]);
                    }
                    break;
                case 'return':
                    Reservations::check($state === 'out', 'Pesanan tidak sedang disewa.');
                    $item = $items->firstWhere('id', $request->integer('item'));
                    Reservations::check($item && ! $item->returned_at, 'Unit sudah kembali atau tidak sesuai.');
                    $report = $this->inspect($request, $item, true);
                    $ok = $request->boolean('passed');
                    if ($quote['vehicle']) {
                        $rules = $quote['items'][0]['rules'];
                        $distance = $report['km'] - json_decode($item->outgoing, true)['km'];
                        $quote['kmFee'] = max(0, $distance - $rules['km_limit'] * $quote['days']) * $rules['km_price'];
                        $changes['quote'] = json_encode($quote);
                        if (($rules['service_km'] ?? 0) && $report['km'] >= $rules['service_km']) {
                            $ok = false;
                        }
                    }
                    DB::table('rental_items')->where('id', $item->id)->update(['incoming' => json_encode($report), 'returned_at' => now()]);
                    if (! $ok) {
                        DB::table('assets')->where('id', $item->asset_id)->update(['state' => 'service', 'updated_at' => now()]);
                    }
                    if ($items->whereNull('returned_at')->count() === 1) {
                        $changes['status'] = 'inspection';
                    }
                    $note = $item->code.($ok ? ' • Lulus' : ' • Karantina');
                    break;
            }
            DB::table('rentals')->where('id', $order->id)->update($changes + ['updated_at' => now()]);
            $this->bookings->record($branch, $action, $order->id, $note, $amount, $payment);
        });
    }

    public function balance(object $order): int
    {
        $q = json_decode($order->quote, true);

        return ($q['fee'] ?? 0) + ($q['kmFee'] ?? 0) - $q['deposit'];
    }

    private function inspect(Request $request, object $item, bool $return): array
    {
        $fields = ['condition' => 'required|string|max:500', 'code' => ['required', Rule::in([$item->code])]];
        if ($item->category === 'Kendaraan') {
            $min = $return ? json_decode($item->outgoing, true)['km'] : 0;
            $fields += ['km' => 'required|integer|max:9999999|min:'.$min, 'energy' => 'required|integer|between:0,100'];
        }
        $report = validator($request->input('checks.'.$item->id, []), $fields)->validate();
        $report['passed'] = ! $return || $request->boolean('passed');
        if ($report['passed']) {
            foreach (Reservations::CHECKS[$item->category] as $key => $label) {
                Reservations::check($request->boolean("checks.$item->id.ok.$key"), 'Periksa '.$label.' atau karantina unit.');
            }
            $report['verified'] = Reservations::CHECKS[$item->category];
        }
        $request->validate(['evidence.'.$item->id => 'nullable|image|mimes:jpeg,jpg,png|max:4096']);
        if ($photo = $request->file('evidence.'.$item->id)) {
            $report['photo'] = $photo->store('inspections/'.$item->branch_id,'private');
        }
        $report['time'] = now()->toIso8601String();

        return $report;
    }
}
