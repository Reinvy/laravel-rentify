# Rentify · Pilot SaaS rental harian

Laravel 12, Blade, Filament 3 untuk administrasi lama, dan Studio untuk operasional multiusaha. Kategori awal mencakup gadget, kamera, elektronik, mobil dan motor. [Rencana awal](docs/Rentify-Plan.md) dan [status pekerjaan](docs/Rentify-Backlog.csv) memisahkan target produk dari cakupan pilot.

## Coba di lingkungan lokal

Gunakan PHP 8.4.1 atau lebih baru dalam seri 8.4, Composer 2, Node 22, npm, ekstensi SQLite, intl, mbstring, XML, curl, fileinfo dan zip. Untuk instalasi baru dengan SQLite, jalankan dari direktori proyek.

```sh
cp .env.example .env
touch database/database.sqlite
composer install
php artisan key:generate
php artisan migrate
php artisan storage:link
npm ci
npm run build
php artisan db:seed --class=RentalDemoSeeder
php artisan serve
```

Seeder hanya untuk lingkungan local atau testing tanpa tenant. Ia membuat lima unit dan menampilkan kata sandi acak untuk pemilik demo satu kali di terminal. Simpan kata sandi tersebut secara privat. Buka **/t/demo** untuk memesan dan **/studio** untuk masuk sebagai pemilik. Gunakan sesi terpisah untuk tamu dan staf. Jalankan `php artisan schedule:work` di terminal lain selama uji waktu kedaluwarsa.

1. Pilih cabang, periode dan unit. Satu pesanan dapat memuat satu paket tetap dan unit tambahan, maksimal 20 unit. Kendaraan dipesan sendiri untuk diambil di cabang. Setelah menyetujui harga, simpan tautan pribadi dari halaman pesanan.
2. Coba pesan unit yang sama di sesi lain. Harga berlaku 15 menit, stok ditahan 15 menit sejak konfirmasi. Unggah bukti untuk memulai jendela tinjauan dua jam. Transfer lewat waktu perlu dicocokkan manual. Semua angka memakai rupiah utuh. Penyewaan dihitung per tanggal lokal dengan akhir eksklusif dan jeda cabang.
3. Di Studio klik nama pelanggan, cocokkan nominal dan masukkan referensi unik. Pembayaran dan refund dicatat manual sesudah dana benar-benar berpindah. Untuk demo gunakan referensi simulasi. Sistem tidak memindahkan uang.
4. Pada tanggal mulai, cocokkan kode fisik, catat kondisi dan checklist tiap unit. Kendaraan memerlukan kelas dan masa berlaku SIM, kilometer serta persentase energi. Verifikasi SIM dilakukan staf. Foto JPG atau PNG opsional disimpan privat. Sesuaikan batas unggah PHP dengan jumlah foto, maksimum 4 MB per foto.
5. Kembalikan satu per satu. Kosongkan kelulusan pemeriksaan untuk karantina. Jarak berlebih dihitung otomatis, biaya lain dicatat sekali dengan alasan dan persetujuan. Pemilik mencatat pengembalian deposit atau sisa tagihan sebelum menutup pesanan. Laporan kas harian CSV termasuk deposit, sehingga tidak bisa langsung dipakai sebagai laporan laba.
6. Buka menu inventaris untuk mengelola tarif, spesifikasi, masa dokumen, paket, karantina dan servis. Perubahan jadwal sebelum serah terima mempertahankan durasi. Perpanjangan berbayar memakai tarif pesanan dan membutuhkan semua unit masih tersedia. Pesanan yang sudah kembali sebagian belum mendukung perpanjangan.

## Menyiapkan usaha tanpa data demo

```sh
php artisan rentify:create lensa pemilik@example.test --name="Lensa Rental" --branch="Jakarta"
php artisan rentify:staff staf@example.test "Petugas Jakarta"
```

Pembuatan akun baru meminta kata sandi interaktif. Jika email pemilik sudah terdaftar, perintah pertama mengaitkan akun tersebut dengan usaha baru. Verifikasi penerima sebelum menjalankan. Pemilik menugaskan staf lewat Studio. Kasir memproses pembayaran, gudang mengurus barang. Satu staf memegang satu penugasan cabang per usaha. Pemilik menjangkau semua cabang usahanya. Etalase tersedia pada /t/lensa dan direktori publik pada / menampilkan semua nama usaha.

Tarif harian dan deposit diatur per unit. Atur zona waktu, jeda hari, ongkir, pajak dalam basis poin, instruksi pembayaran dan syarat sebelum mengaktifkan unit. Kebijakan SIM, pertanggungan, denda, retensi bukti dan perpajakan harus divalidasi oleh masing-masing usaha.

## Penagihan platform

Admin platform dapat menerbitkan tagihan manual. Gunakan tanggal jatuh tempo YYYY-MM-DD hari ini atau berikutnya serta nominal rupiah dan nomor referensi pembayaran sebenarnya. Perintah kedua mengaktifkan paket setelah dana diterima.

```sh
php artisan rentify:invoice lensa pro YYYY-MM-DD 250000
php artisan rentify:paid INV-NOMOR REFERENSI-BANK
```

Kuota pilot, pro dan masa tenggang 7 hari adalah nilai awal di config/rental.php. Setelah masa tenggang, pesanan baru dan penambahan sumber daya dibatasi. Pengembalian, refund dan laporan tetap tersedia. Tagihan platform tidak masuk jurnal kas rental. Belum ada penagihan otomatis berulang.

## Upgrade instalasi lama

- Cadangkan database dan storage lalu uji pemulihan pada salinan terisolasi. Pertahankan APP_KEY lama. Siapkan PHP sesuai lockfile. Gunakan Composer dengan scripts aktif agar aset Filament ikut diperbarui. Tinjau migrasi sebelum menjalankannya. Jangan melakukan rollback tabel baru sesudah menerima transaksi tanpa rekonsiliasi data.
- Daftarkan email admin lama yang berwenang pada RENTIFY_LEGACY_ADMINS, dipisah koma tanpa spasi. Daftar kosong menutup akses panel /admin. Studio memiliki kontrol keanggotaan sendiri. Nilai awal pajak dan asuransi checkout lama kini nol. Tetapkan RENTIFY_TAX_BPS dan RENTIFY_INSURANCE sebelum membuka checkout lama.
- Jalankan `php artisan rentify:private-proofs` untuk memeriksa bukti publik lama. Setelah mencadangkan dan memeriksa daftar, gunakan opsi `--apply` untuk menyalin berkas proofs ke disk privat, membandingkan isi dan mencabut salinan publik yang cocok. Tinjau berkas yang dilaporkan hilang, jalur lain serta cache publik secara manual.
- /transactions tetap membaca transaksi lama. Arsip dan aset lama belum dipetakan otomatis ke cabang baru. Rekonsiliasi fisik setiap unit dan sewa aktif sebelum mengaktifkannya di Studio. Jangan izinkan pemesanan barang fisik yang sama di kedua alur. Batasi rute checkout lama di server pada saat perpindahan.
- Produksi memerlukan HTTPS, APP_DEBUG=false, APP_URL sesuai domain, waktu aplikasi UTC, cookie aman, root web di public, serta penjadwal `php artisan schedule:run` setiap menit. Jangan publikasikan storage/app/private. Lindungi URL pribadi, berkas, backup dan log.

## Pemeriksaan

```sh
php artisan test
php tests/concurrent.php
npm run build
```

Suite Laravel menggunakan SQLite di memori. Uji konkurensi menjalankan dua proses PHP pada satu berkas SQLite sementara dengan penguncian IMMEDIATE. Sebelum produksi ulangi uji pada mesin database tujuan, termasuk kegagalan jaringan, beban bersamaan, pemulihan backup serta validasi bersama operator.

## Batas pilot

Belum mencakup migrasi penuh data aktif, stok aksesori curah, pemindaian QR, impor stok CSV, otorisasi MFA, proses sengketa lengkap, uang muka, kalender visual, pengiriman terintegrasi, laporan laba, notifikasi eksternal, registrasi usaha mandiri, integrasi QRIS, tarif per jam atau sewa kendaraan dengan sopir. Foto dan checklist mendukung pemeriksaan manusia. Aplikasi tidak menghapus data perangkat secara otomatis. Uji lokal belum menggantikan penilaian privasi, keamanan dan kelayakan produksi.
