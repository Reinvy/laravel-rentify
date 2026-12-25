<?php

use App\Models\User;
use App\Rental\Subscription;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote')->hourly();

Artisan::command('rentify:create {slug} {email} {--name=} {--branch=Pusat}', function () {
    $slug = $this->argument('slug');
    $email = $this->argument('email');
    validator(compact('email', 'slug'), ['slug' => 'required|alpha_dash:ascii|max:60|unique:tenants', 'email' => 'required|email'])->validate();
    $name = $this->option('name') ?: ucfirst($slug);
    $owner = User::where('email', $email)->first();
    if (! $owner) {
        $password = $this->secret('Kata sandi pemilik (12 karakter atau lebih)');
        validator(compact('password'), ['password' => 'required|string|min:12'])->validate();
        $owner = User::create(compact('name', 'email', 'password'));
    }
    DB::transaction(function () use ($slug, $name, $owner) {
        $id = DB::table('tenants')->insertGetId(compact('slug', 'name') + ['created_at' => now(), 'updated_at' => now()]);
        DB::table('branches')->insert(['tenant_id' => $id, 'name' => $this->option('branch')]);
        DB::table('memberships')->insert(['tenant_id' => $id, 'user_id' => $owner->id, 'role' => 'owner']);
    });
    $this->info("Etalase /t/$slug • Kelola di /studio");
});

Artisan::command('rentify:expire', function () {
    $this->info(DB::table('rentals')->whereIn('status', ['held', 'review'])->where('expires', '<=', now())->update(['status' => 'expired', 'updated_at' => now()]).' reservasi kedaluwarsa');
})->everyMinute();

Artisan::command('rentify:staff {email} {name}', function () {
    $email = $this->argument('email');
    $name = $this->argument('name');
    $password = $this->secret('Kata sandi staf (12 karakter atau lebih)');
    validator(compact('name', 'email', 'password'), ['name' => 'required|string|max:100', 'email' => 'required|email|unique:users', 'password' => 'required|string|min:12'])->validate();
    User::create(compact('name', 'email', 'password'));
    $this->info('Akun dibuat. Pemilik dapat menetapkan cabang melalui Studio.');
});

Artisan::command('rentify:private-proofs {--apply}', function () {
    $source = Storage::disk('public');
    $target = Storage::disk('private');
    $count = 0;
    $missing = 0;
    foreach (DB::table('transactions')->distinct()->select('proof')->cursor() as $row) {
        $path = $row->proof;
        if (! preg_match('~^proofs/[a-zA-Z0-9._-]+$~D', $path)) {
            $missing++;

            continue;
        }
        if (! $source->exists($path)) {
            if (! $target->exists($path)) {
                $missing++;
            }

            continue;
        }
        $count++;
        if (! $this->option('apply')) {
            continue;
        }
        $bytes = $source->get($path);
        if (! is_string($bytes) || $bytes === '') {
            throw new RuntimeException('Bukti tidak terbaca');
        }
        if (! $target->exists($path)) {
            $target->put($path, $bytes);
        }
        if ($target->get($path) !== $bytes) {
            throw new RuntimeException('Isi bukti berbeda. Periksa penyimpanan.');
        }
        if (! $source->delete($path)) {
            throw new RuntimeException('Gagal mencabut salinan publik');
        }
    }
    $this->info("Bukti publik ditemukan: $count. Perlu ditinjau: $missing.");

    return $missing ? 1 : 0;
});

Artisan::command('rentify:invoice {slug} {plan} {due} {total}', function (Subscription $billing) {
    $this->info($billing->issue($this->argument('slug'), $this->argument('plan'), $this->argument('due'), (int) $this->argument('total')));
});

Artisan::command('rentify:paid {number} {reference}', function (Subscription $billing) {
    $billing->paid($this->argument('number'), $this->argument('reference'));
    $this->info('Pembayaran dicatat.');
});
