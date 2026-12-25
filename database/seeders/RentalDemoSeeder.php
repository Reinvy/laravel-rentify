<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class RentalDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local', 'testing') || DB::table('tenants')->exists()) {
            throw new \LogicException('Demo hanya untuk database lokal tanpa usaha.');
        }
        $password = Str::password(18);
        DB::transaction(function () use ($password) {
            $email = 'owner@demo.test';
            User::create(['name' => 'Pemilik demo', 'email' => $email, 'password' => $password]);
            Artisan::call('rentify:create', ['email' => $email, 'slug' => 'demo', '--name' => 'Lensa & Roda', '--branch' => 'Jakarta Selatan']);
            $branch = DB::table('branches')->first();
            DB::table('branches')->where('id', $branch->id)->update(['terms' => 'Simulasi sewa harian. Periksa kondisi saat serah terima dan kembalikan sebelum pukul 17.00.', 'payment_info' => 'Demo lokal. Jangan mengirim uang. Gunakan simulasi kas melalui Studio.', 'delivery_fee' => 50000]);
            foreach ([
                ['Gadget', 'iPhone 15 Pro', '256 GB • Titanium • USB-C', 180000, 500000],
                ['Kamera', 'Sony α7 IV', 'Full-frame • 33 MP • E-mount', 300000, 750000],
                ['Elektronik', 'Epson EB-X06', '3.600 lumen • HDMI • XGA', 150000, 300000],
                ['Kendaraan', 'Toyota Avanza', 'Otomatis • 7 kursi • Bensin', 400000, 1000000],
                ['Kendaraan', 'Honda Vario 160', 'Otomatis • 2 kursi • Bensin', 100000, 300000],
            ] as $i => [$category,$name,$spec,$daily,$deposit]) {
                DB::table('assets')->insert(compact('category', 'name', 'spec', 'daily', 'deposit') + [
                    'tenant_id' => $branch->tenant_id, 'branch_id' => $branch->id, 'code' => 'DEMO-'.$i, 'identifier' => 'DEMO-'.$i,
                    'valid_until' => now()->addYear()->toDateString(),
                    'details' => json_encode($i < 3 ? [] : ['licence' => $i === 3 ? 'A' : 'C', 'km_limit' => 200, 'km_price' => 2000, 'service_km' => 50000]),
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        });
        $this->command->info('Demo lokal /t/demo • /studio • owner@demo.test • '.$password);
    }
}
