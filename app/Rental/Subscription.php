<?php

namespace App\Rental;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class Subscription
{
    // Pilot defaults, independently configurable from customer prices.
    public static function restricted(int $tenant): bool
    {
        return DB::table('subscription_invoices')->where('tenant_id', $tenant)
            ->whereNull('paid_at')->where('due', '<', today()->subDays(config('rental.grace_days'))->toDateString())->exists();
    }

    public static function checkLimit(object $tenant, string $table): void
    {
        Reservations::check(! self::restricted($tenant->id), 'Tagihan layanan melewati masa tenggang.');
        $limit = config("rental.plans.$tenant->plan.$table");
        Reservations::check(DB::table($table)->where('tenant_id', $tenant->id)->count() < $limit, 'Kuota paket tercapai. Hubungi pengelola platform.');
    }

    public function issue(string $slug, string $plan, string $due, int $total): string
    {
        validator(compact('plan', 'due', 'total'), ['plan' => Rule::in(array_keys(config('rental.plans'))), 'due' => 'required|date_format:Y-m-d|after_or_equal:today', 'total' => 'integer|min:1|max:1000000000'])->validate();

        return DB::transaction(function () use ($slug, $plan, $due, $total) {
            $tenant = DB::table('tenants')->where('slug', $slug)->lockForUpdate()->firstOrFail();
            Reservations::check(! DB::table('subscription_invoices')->where('tenant_id', $tenant->id)->whereNull('paid_at')->exists(), 'Selesaikan tagihan aktif terlebih dahulu.');
            $number = 'INV-'.Str::upper(Str::random(12));
            DB::table('subscription_invoices')->insert(compact('number', 'plan', 'due', 'total') + ['tenant_id' => $tenant->id, 'created_at' => now(), 'updated_at' => now()]);

            return $number;
        });
    }

    public function paid(string $number, string $reference): void
    {
        DB::transaction(function () use ($number, $reference) {
            $invoice = DB::table('subscription_invoices')->where('number', $number)->lockForUpdate()->firstOrFail();
            Reservations::check(! $invoice->paid_at && filled($reference), 'Referensi wajib dan invoice harus belum lunas.');
            DB::table('subscription_invoices')->where('id', $invoice->id)->update(['payment_ref' => $reference, 'paid_at' => now(), 'updated_at' => now()]);
            DB::table('tenants')->where('id', $invoice->tenant_id)->update(['plan' => $invoice->plan, 'updated_at' => now()]);
        });
    }
}
