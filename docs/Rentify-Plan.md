> Dokumen perencanaan awal. Untuk status implementasi, lihat [panduan pilot](../README.md) dan [daftar pekerjaan](Rentify-Backlog.csv).

# Rentify • Rencana pengembangan SaaS rental gadget, kamera, elektronik dan kendaraan

**Keputusan produk** — Banyak usaha rental memakai aplikasi yang sama. Mulai dengan satu usaha percontohan dan aktifkan usaha kedua setelah isolasi data dan operasional terbukti. Setiap usaha punya etalase sendiri. Pelanggan memesan dari satu usaha dan satu cabang per pesanan.

**Hasil rilis percontohan** — Pemilik dapat memasukkan stok, menerima pesanan daring dan langsung di kasir, memverifikasi pembayaran, menyerahkan barang, menerima pengembalian sebagian, serta menutup deposit dan merekap kas. Semua langkah berlangsung tanpa mengubah database secara manual.

**Status** — Dokumen perencanaan. Angka biaya, durasi, kebijakan dan sasaran di bawah merupakan usulan untuk diuji bersama operator. Belum ada perubahan aplikasi atau pengujian runtime. Kode acuan di [main • 286b271](https://github.com/Reinvy/laravel-rentify/tree/286b271a334f351afce96b5ae02f2a205e4e977c). Saat diperiksa, development tertinggal satu commit dan tidak punya perubahan tambahan terhadap main.

## 1. Yang perlu dipertahankan dan diperbaiki

| Bukti dari kode di main | Dampak dan keputusan |
|---|---|
| [Dependensi](https://github.com/Reinvy/laravel-rentify/blob/main/composer.json) mencantumkan PHP ^8.2, Laravel ^11.9, Filament ^3.2. Halaman pelanggan memakai Blade. | Pertahankan arsitektur Laravel modular, Blade dan Filament. Periksa versi terkunci, dukungan keamanan dan kompatibilitas plugin. Pisahkan pembaruan versi dari perubahan bisnis dan selesaikan sebelum produksi. |
| [FrontController](https://github.com/Reinvy/laravel-rentify/blob/main/app/Http/Controllers/Web/FrontController.php) menampung katalog sampai checkout. Pilihan kategori dan barang bergantung pada session. | Gunakan URL yang bisa dibagikan dan keranjang tersimpan dengan pemilik serta masa berlaku. Dua tab tidak boleh saling mengganti produk. |
| [Transaction](https://github.com/Reinvy/laravel-rentify/blob/main/app/Models/Transaction.php) menyimpan satu product_id dan is_paid. [Panel transaksi](https://github.com/Reinvy/laravel-rentify/blob/main/app/Filament/Resources/TransactionResource.php) dapat mengubah status lewat toggle. | Pesanan perlu banyak baris, riwayat pembayaran, status sewa dan pengembalian yang terpisah. Semua tindakan panel dan kasir harus lewat aturan bisnis yang sama. |
| Checkout mengalikan PPN dengan subtotal, detail memakai harga satu hari terkini. Tarif 11% dan asuransi Rp900.000 tertulis di controller. [MoneyCast](https://github.com/Reinvy/laravel-rentify/blob/main/app/Casts/MoneyCast.php) mengalikan nilai dengan 100 saat simpan. | Gunakan satu kalkulator dan simpan rincian harga saat konfirmasi. Pertahankan nilai historis. Uji konversi sebelum migrasi agar tidak terjadi kesalahan 100 kali lipat. |
| Alur booking yang diperiksa mengambil semua toko dan belum mengalokasikan stok untuk rentang tanggal. [Validasi](https://github.com/Reinvy/laravel-rentify/blob/main/app/Http/Requests/StoreBookingRequest.php) mewajibkan alamat juga saat ambil sendiri. | Validasi tenant, cabang, jam buka, cara pemenuhan, kuantitas dan ketersediaan di server. Alamat hanya wajib untuk pengiriman. |
| Controller menyimpan bukti di disk public. [Rute sukses](https://github.com/Reinvy/laravel-rentify/blob/main/routes/web.php) memakai parameter transaksi. [Beranda](https://github.com/Reinvy/laravel-rentify/blob/main/resources/views/index.blade.php) menampilkan rating statis. | Pindahkan bukti ke penyimpanan privat, batasi akses tiap pesanan dan hapus rating contoh. Tambahkan uji akses selain [uji beranda](https://github.com/Reinvy/laravel-rentify/blob/main/tests/Feature/ExampleTest.php). |

## 2. Empat kategori untuk usaha percontohan

**Prinsip inventaris** — Produk adalah model yang dilihat pelanggan. Unit adalah barang fisik yang keluar dari cabang. Dua kamera dengan model identik memiliki riwayat servis, kondisi, nilai jaminan dan kalender berbeda. Kuantitas tanpa nomor seri dibatasi untuk aksesori yang bisa saling menggantikan. Satu cabang boleh mengaktifkan sebagian kategori.

| Kategori | Filter dan informasi publik | Data internal dan pemeriksaan sebelum keluar serta saat kembali |
|---|---|---|
| Gadget | Ponsel, tablet, laptop, kapasitas, RAM, kompatibilitas pengisi daya, konektivitas | Nomor seri dan IMEI bila ada, kesehatan baterai, layar, port, kamera, segel, kondisi fisik, charger, akun tertaut. Setelah kembali, pastikan akun terlepas, data penyewa dibersihkan dan perangkat diuji sebelum tersedia lagi. |
| Kamera | Bodi, lensa, mount, sensor, resolusi video, stabilisasi, pilihan kit | Seri tiap bodi dan lensa, jumlah shutter bila tersedia, sensor, jamur, fokus, goresan, tutup lensa, baterai, kartu memori. Periksa kecocokan mount serta adaptor. Kosongkan media sesuai persetujuan setelah pengembalian. |
| Elektronik | Proyektor, audio, konsol, layar, daya, jenis konektor, ruang penggunaan | Seri, kondisi kabel, remote, adaptor, port, jam lampu proyektor bila ada, uji gambar dan suara. Unit dengan masalah daya atau keselamatan masuk karantina teknisi. |
| Kendaraan | Mobil dan motor, transmisi, kursi, jenis energi, batas jarak, opsi lepas kunci | Pelat, identitas kendaraan internal, masa berlaku dokumen dan servis, kelayakan pengemudi, SIM sesuai jenis, odometer, bahan bakar atau daya baterai, ban, kunci, foto sisi kendaraan dan kerusakan awal. |

**Batas awal kendaraan** — Usulan pilot berupa sewa harian lepas kunci, kembali ke cabang asal, satu pengemudi terverifikasi per kendaraan. Kendaraan memakai pesanan terpisah karena kontrak, verifikasi dan penalti berbeda. Pengemudi tambahan, sewa dengan sopir, pengembalian beda cabang serta telematika masuk tahap lanjutan. Pemilik menetapkan syarat usia, SIM, perlindungan asuransi, area penggunaan dan prosedur kecelakaan yang sesuai sebelum kategori diaktifkan.

### Dua simulasi penerimaan rilis

**A. Produksi video** — Cabang A memiliki dua kamera K01 dan K02. K02 sedang diservis. Satu paket kreator memuat K01, lensa L01 dan dua baterai dari stok enam. Pelanggan menambahkan tablet G01 dan proyektor E01 selama tiga hari, 10 Juli pukul 10.00 sampai 13 Juli pukul 10.00.

1. Ketika pelanggan menahan keranjang, kasir melihat nol kamera, empat baterai dan tidak ada L01 yang bebas untuk periode itu. Paket kedua dan sewa L01 satuan pada periode yang sama ditolak. Jika satu komponen gagal, seluruh penahanan dibatalkan.
2. Kasir memeriksa pembayaran, petugas memindai empat unit, menghitung dua baterai, mencatat kondisi bersama penyewa dan menyerahkan tanda terima. Seri lengkap hanya tersedia bagi petugas berwenang dan pada dokumen yang membutuhkannya.
3. Kamera, lensa, dua baterai dan tablet kembali lebih dulu. Selisih goresan lensa masuk pemeriksaan dengan foto pembanding. Tablet belum bisa disewakan sebelum pembersihan data selesai. Proyektor tetap tercatat di luar hingga pengembalian terakhir.
4. Setelah semua pemeriksaan selesai, biaya tambahan yang disetujui mengurangi deposit. Sengketa menahan penyelesaian nominal yang disengketakan. Lensa yang rusak tetap diblokir meski pesanan sudah ditutup.

**Hitungan uji A** — Paket Rp300.000, tablet Rp100.000 dan proyektor Rp150.000 per hari menghasilkan Rp1.650.000 untuk tiga hari. Ongkir Rp50.000, pajak dan diskon nol pada contoh, deposit Rp500.000. Total diterima Rp2.200.000. Jika biaya tambahan disepakati Rp75.000, deposit kembali Rp425.000. Kas bersih Rp1.775.000, saldo deposit nol. Komponen paket mengurangi stok tanpa tagihan kedua.

**B. Mobil lepas kunci** — Penyewa memesan dua hari dengan batas 200 km per hari. SIM yang habis sebelum akhir masa sewa harus menahan persetujuan. Saat serah terima, petugas mencatat 12.000 km, bahan bakar 75%, foto dan goresan lama. Saat kembali odometer 12.470 km dan bahan bakar 50%. Kelebihan 70 km pada Rp2.000/km menghasilkan Rp140.000. Selisih bahan bakar dihitung terpisah sesuai bukti dan aturan kontrak. Goresan lama tidak boleh ditagih. Jika angka akhir lebih kecil, minta koreksi atau pemeriksaan manajer. Unit yang mencapai ambang servis tidak otomatis tersedia.

## 3. Pengguna dan halaman

| Peran | Kebutuhan utama | Batas akses |
|---|---|---|
| Pengunjung dan penyewa | Etalase, filter tanggal dan jumlah, keranjang, checkout tamu, status, kuitansi, perpanjangan dan komplain | Pesanan sendiri melalui sesi terverifikasi atau tautan sementara. Verifikasi ulang untuk tindakan sensitif. |
| Kasir | Pesanan langsung, kalender, menerima pembayaran, cetak nota, tutup kas | Cabang yang ditugaskan. Tidak mengubah harga historis atau menyetujui refund miliknya sendiri. |
| Gudang dan teknisi | Daftar persiapan, pindai QR, hitung, foto serah terima, inspeksi, servis | Hanya data pelanggan yang diperlukan untuk pekerjaan. Tidak melihat bukti transfer. |
| Manajer | Persetujuan diskon, pembatalan, biaya kerusakan, penyesuaian stok dan laporan | Terbatas pada cabang yang dikelola. Semua pengecualian wajib beralasan. |
| Pemilik usaha | Cabang, tim, kebijakan, laporan gabungan, ekspor, langganan | Hanya usaha sendiri. Untuk usaha satu orang, gunakan konfirmasi ulang dan catatan pengecualian saat menyetujui refund sendiri. |
| Operator platform | Pendaftaran usaha, paket SaaS, kesehatan layanan dan dukungan | Akses isi tenant secara bawaan ditolak. Bantuan khusus berbatas waktu, disetujui dan diaudit. |

### Pengalaman pelanggan

- **Etalase** di /t/{slug}. Pilihan kategori, cabang, waktu mulai dan kembali tetap terlihat saat mencari. Filter kategori, harga, kapasitas dan stok. Kartu menunjukkan foto, harga per periode dan jumlah tersedia. Jika kosong, tampilkan jadwal terdekat atau alternatif.
- **Detail** memuat spesifikasi sesuai kategori, daftar komponen, panduan penggunaan aman, deposit, tarif penggantian, kalender dan kebijakan pembatalan. Contoh atribut meliputi mount lensa, kapasitas penyimpanan, daya proyektor dan transmisi kendaraan.
- **Keranjang** menampilkan jumlah, masa sewa, paket, pilihan pengiriman, perkiraan biaya dan perubahan ketersediaan. Beri peringatan sebelum mengganti cabang atau periode seluruh keranjang.
- **Checkout** berisi kontak, ringkasan harga final, syarat versi saat pemesanan, waktu tersisa dan instruksi bayar. Setelah mengirim bukti, tampilkan “Menunggu verifikasi” beserta langkah selanjutnya. Cegah pengiriman ulang saat koneksi terputus.
- **Pesanan saya** menampilkan linimasa, peta cabang atau detail pengiriman, barang yang belum kembali, saldo, kuitansi dan kontak bantuan. Pembatalan, perpanjangan serta keberatan biaya menampilkan dampak rupiah sebelum konfirmasi.
- **Standar antarmuka** menggunakan bahasa Indonesia, format rupiah, zona waktu cabang, ukuran seluler mulai 360 px, navigasi keyboard, teks kesalahan di dekat input dan status yang dapat dipahami tanpa warna. Uji keadaan kosong, memuat, gagal, koneksi lambat dan sesi habis.

### Panel operasional

Halaman “Hari ini” mengurutkan tugas mendesak berdasarkan waktu ambil, bukti menunggu verifikasi, pengiriman, jatuh tempo, keterlambatan dan stok bermasalah. Setiap angka membuka daftar terfilter. Kalender per cabang menampilkan pesanan, masa pembersihan dan pemeliharaan. Detail pesanan menyatukan kontak, rincian harga, unit yang diserahkan, pembayaran, deposit, dokumen dan riwayat tindakan. Tombol hanya muncul saat status dan izin sesuai, serta diperiksa kembali di server.

## 4. Aturan bisnis yang harus konsisten

### Stok dan waktu

- **Unit individual** memiliki kode aset unik per usaha, nomor seri, cabang, kondisi, biaya perolehan dan jadwal servis. Saat reservasi, alokasikan unit yang bebas sepanjang periode. Penggantian unit harus lolos uji ketersediaan ulang.
- **Aksesori kuantitas** memakai saldo per produk per cabang dan jurnal mutasi. Simpan jumlah awal, tambahan, hilang, rusak, dipindah dan hasil hitung fisik. Hindari menghitung pengeluaran barang dua kali sebagai pengurangan saldo dan reservasi.
- **Paket** memakai komposisi berversi. Uraikan ke komponen, gabungkan dengan produk satuan, lalu periksa semuanya dalam satu transaksi. Kapasitas paket adalah nilai terkecil dari hasil pembagian bulat stok bebas setiap komponen dengan jumlah yang dibutuhkan.
- **Periode** memakai awal inklusif dan akhir eksklusif, diperpanjang dengan waktu persiapan dan pembersihan. Hari sewa dihitung menurut tanggal lokal cabang dengan durasi minimum satu hari dan jam pengembalian eksplisit. Simpan waktu dalam UTC. Uji awal tepat di batas akhir, cabang tutup, libur dan pergantian zona waktu.
- **Kapasitas** dihitung pada setiap titik perubahan sepanjang interval. Ambil stok terendah setelah memotong alokasi aktif dan blokir yang relevan. Dua pesanan yang tidak bersamaan tidak boleh dijumlahkan sebagai satu beban puncak.
- **Pemesanan bersamaan** mengunci baris persediaan per usaha, cabang dan produk dalam urutan tetap. Hitung ulang di database utama, buat alokasi lengkap atau batalkan semuanya. Kasir dan web memanggil layanan yang sama. Gunakan kunci idempotensi per permintaan dan uji dengan dua koneksi database nyata.
- **Terlambat** memblokir penyerahan fisik unit sampai barang kembali. Tandai pesanan berikut yang berisiko, tawarkan unit pengganti, penjadwalan ulang atau refund. Perpanjangan hanya berlaku untuk barang tersisa setelah kapasitas dan biaya baru disetujui.

### Siklus penyewaan

| Tahap | Tindakan dan konsekuensi |
|---|---|
| Draf → ditahan | Ketersediaan dicek ulang saat checkout. Tahan stok 15 menit sebagai nilai awal yang bisa diatur. Draf belum memblokir stok. |
| Ditahan → menunggu verifikasi | Bukti masuk sebelum batas waktu. Berikan jendela pemeriksaan terpisah dan pengingat ke kasir. Unggah ulang tidak memperpanjang tanpa batas. |
| Kedaluwarsa atau ditolak | Lepaskan alokasi tepat satu kali. Bukti terlambat masuk antrean pengecualian untuk dicek ulang atau dikembalikan. Pembayaran yang belum jelas tetap muncul di rekonsiliasi. |
| Terkonfirmasi → siap | Syarat pembayaran dan deposit terpenuhi. Petugas menyiapkan komponen, memeriksa kondisi dan menandai siap. |
| Siap → disewa | Cocokkan penerima, dokumen, unit dan jumlah. Simpan foto serta tanda terima. Catat waktu aktual. Pesanan tidak diambil mengikuti kebijakan no-show yang disetujui. |
| Disewa → kembali sebagian → diperiksa | Catat jumlah per baris, nomor seri dan kondisi. Cegah pengembalian lebih dari yang keluar. Hanya barang lolos pemeriksaan yang bebas disewakan lagi. |
| Diperiksa → selesai | Semua unit dipertanggungjawabkan, kehilangan diselesaikan, saldo tagihan dan deposit nol serta tidak ada sengketa aktif. Servis dapat dilanjutkan pada tiket aset terpisah. |
| Pembatalan | Sebelum serah terima, hitung penalti dan pengembalian, simpan persetujuan dan lepas stok. Setelah serah terima, gunakan pengembalian lebih awal. |

**Pisahkan tiga catatan** — Status sewa mengatur alokasi. Status pembayaran berasal dari tagihan, pembayaran, koreksi dan refund. Saldo deposit berasal dari penerimaan, pemotongan dan pengembalian. Keterlambatan dihitung dari tenggat dan sisa barang. Setiap perubahan menyimpan pelaku, waktu, alasan dan referensi unik.

### Kelayakan unit dan perlindungan penyewa

1. Setiap kategori memiliki formulir inspeksi berversi. Tandai setiap item sesuai, bermasalah atau tidak berlaku beserta alasan. Kondisi awal disetujui saat serah terima. Bandingkan foto awal dan akhir sebelum mengajukan biaya. Simpan persetujuan, tanggal, versi kontrak dan bukti keberatan.
2. Unit dengan servis, dokumen wajib tidak berlaku selama periode sewa, pemeriksaan keselamatan gagal, akun lama tertaut atau data belum dibersihkan dikeluarkan dari kandidat. Blokir juga perpanjangan yang melewati masa berlaku dokumen. Kelayakan diperiksa kembali sesaat sebelum serah terima.
3. Tampilkan instruksi pencadangan sebelum pengembalian gadget dan media. Petugas tidak meminta kata sandi, tidak menyalin isi pribadi dan cukup mencatat hasil pemeriksaan serta pembersihan. Pisahkan data perangkat milik usaha dan data penyewa.
4. Untuk kendaraan, verifikasi manual oleh staf berwenang. Simpan status, kelas izin, masa berlaku dan referensi tersamarkan secara minimal. Jika dokumen harus disimpan, batasi tujuan, retensi, akses dan penghapusan. Identitas, IMEI dan nomor rangka tidak tampil di katalog, QR publik atau log.
5. Catat kecelakaan, kehilangan, tilang, biaya tol atau kerusakan sebagai kasus terpisah dengan kronologi, bukti, penanggung jawab, batas respons dan hasil. Nominal pascasewa memerlukan dasar kontrak dan peninjauan. Cegah tagihan ganda dan jangan mendebit pelanggan otomatis.

### Harga dan keuangan

- Rilis awal memakai tarif harian, ongkir per zona, diskon berizin, deposit dan kebijakan pajak yang disetujui usaha. Asuransi opsional hanya jika produk dan ketentuannya tersedia. Pastikan dasar pajak, pembulatan dan komponen kena pajak diperiksa sebelum aktivasi.
- Kalkulator tunggal membuat penawaran bertenggat. Simpan versi tarif, jumlah, periode, setiap baris biaya, diskon, pajak, deposit dan total. Perubahan harga setelah penawaran habis membutuhkan persetujuan ulang. Tagihan lama tidak mengikuti perubahan katalog.
- Simpan uang baru dalam rupiah bulat, hitung persentase dengan aritmetika presisi tetap. Dokumentasikan aturan pembulatan. Deposit dipisah dari pendapatan, uang muka mengurangi piutang. Denda dan kerusakan menghasilkan baris penyesuaian dengan bukti. Jika melebihi deposit, tampilkan sisa tagihan.
- Pembayaran awal melalui kas atau transfer yang diverifikasi. Referensi harus unik dalam lingkup usaha dan kanal. Koreksi memakai entri pembalik. Persetujuan refund berbeda dari pencairan aktual. Tutup kas mencocokkan saldo awal, penerimaan, pembayaran keluar, saldo fisik dan alasan selisih.
- Integrasi lanjutan memakai akun penyedia pembayaran tiap usaha. Verifikasi tanda tangan webhook, cocokkan usaha, pesanan, jumlah dan mata uang, simpan ID kejadian unik dan tangani urutan terbalik. Pisahkan penagihan langganan Rentify dari uang penyewa.

## 5. Arsitektur dan perpindahan data

**Rancangan teknis** — Satu aplikasi Laravel dengan modul terpisah. Controller Blade dan tindakan Filament memanggil layanan aplikasi yang sama. Gunakan database relasional yang mendukung penguncian baris, dengan MySQL/InnoDB sebagai usulan untuk produksi dan uji konkurensi. Catat mesin aktual sebelum migrasi karena .env.example memakai SQLite dan README menyebut MySQL. Antrean menangani dokumen, notifikasi dan laporan setelah transaksi berhasil. Jadwal berkala memantau tenggat, tetapi validitas penahanan juga diperiksa saat membaca dan menulis stok.

| Modul | Entitas utama dan aturan |
|---|---|
| Akun usaha | tenants, stores, users, memberships, branch_assignments, roles. Keanggotaan mengikat pengguna ke usaha dan cabang. |
| Katalog | categories, brands, products, product_photos, attributes, bundles, bundle_components, rate_plans. Simpan tipe pelacakan dan versi komposisi. |
| Persediaan | stock_pools, asset_units, inventory_movements, blocks, maintenance_tickets, device_specs, vehicle_profiles, meter_readings. Indeks untuk cabang, produk, unit dan rentang waktu. |
| Pemesanan | carts, quotes, orders, order_lines, allocations, order_events. Nomor publik acak unik per usaha, pengenal internal terpisah, simpan legacy_transaction_id unik saat migrasi. |
| Operasi | handovers, handover_lines, returns, return_lines, inspections, driver_checks, rental_agreements, incidents, deliveries, attachments. Foto privat dan riwayat kondisi. |
| Keuangan | invoices, invoice_lines, payments, deposit_entries, refunds, cash_sessions. Referensi unik dan jejak pembalik untuk setiap koreksi. |
| Platform | plans, subscriptions, entitlements, usage_counters, audit_logs, notification_outbox, webhook_events. Satu efek per kejadian meski pekerjaan diulang. |

**Isolasi sejak awal** — Semua data usaha membawa tenant_id dan relasi lintas tabel harus menjaga tenant yang sama, menggunakan kunci komposit bila relevan. Tentukan tenant dari rute terverifikasi dan keanggotaan untuk staf. Abaikan tenant kiriman formulir sebagai sumber otorisasi. Periksa policy untuk daftar, detail, pencarian, aksi massal, ekspor dan unduhan. Pisahkan cache, media, notifikasi serta konteks antrean per usaha. Uji dua tenant sintetis sebelum ada pelanggan nyata kedua.

**Perlindungan data** — MFA untuk akses istimewa, pembatasan percobaan login dan pencarian pesanan, validasi format serta ukuran unggahan, penyimpanan privat, tautan unduh singkat dan penyamaran kontak di log. Hindari pengumpulan identitas berlebihan. Tentukan periode retensi per jenis dokumen, prosedur permintaan data dan penghapusan sesuai kewajiban usaha. Rahasia layanan berada di konfigurasi terlindungi.

### Urutan migrasi dan pemulihan

1. Inventarisasi skema, file publik, transaksi lama, referensi yang hilang dan data soft-delete. Cadangkan database serta file, lalu pulihkan salinan terisolasi. Gunakan data disamarkan untuk pengujian.
2. Tambahkan tabel baru tanpa membuang data lama. Petakan toko sebagai cabang usaha awal setelah pemilik mengonfirmasi kepemilikannya. Verifikasi stok melalui hitung fisik dan pendaftaran nomor aset. Jangan mengarang nomor seri atau data kendaraan dari katalog lama. Produk tanpa stok terverifikasi belum boleh dijual.
3. Migrasikan setiap transaksi menjadi pesanan satu baris. Pertahankan nomor lama sebagai referensi, nominal mentah dan total yang tercatat. Uji konversi MoneyCast dengan sampel. Jika rincian historis tidak tersedia, beri label “rincian lama tidak tersedia”. Status lunas lama tidak membuktikan barang sudah kembali.
4. Salin bukti ke lokasi privat dan verifikasi isi serta akses. Cabut akses publik lama setelah validasi. Tandai file hilang dan pesanan aktif ambigu untuk ditinjau operator sebelum membuka jadwal.
5. Latih perpindahan dua kali. Bandingkan jumlah baris, total nominal per cabang, transaksi aktif, file dan kesalahan. Saat perpindahan, hentikan penulisan lama sebentar, sinkronkan selisih dan aktifkan versi baru hanya untuk usaha percontohan.
6. Jika hasil tidak cocok, batalkan perpindahan sebelum membuka transaksi. Jika sudah ada transaksi baru, hentikan penulisan, pertahankan jurnal baru dan lakukan rekonsiliasi sebelum memulihkan layanan. Jangan menimpa transaksi baru dengan cadangan lama.

## 6. Urutan implementasi dan kriteria penerimaan

Setiap baris bisa dijadikan satu pekerjaan atau dipecah menjadi beberapa PR kecil. Kolom prasyarat menunjukkan dependensi teknis minimum. Tahap A–E diperlukan untuk pilot empat kategori. F membuka akses usaha berikutnya. G merupakan pilihan setelah hasil pilot tersedia. Untuk memulai implementasi, kerjakan A01, A02 dan A03 dahulu.

### A. Pulihkan aplikasi dan lindungi transaksi lama

| ID | Pekerjaan | Prasyarat | Bukti selesai |
|---|---|---|---|
| A01 | Reproduksi main, inventaris versi, migrasi, seed, aset, CI | — | Lingkungan baru bisa dibangun dari lockfile, halaman inti dan panel dapat dibuka memakai data fiktif. Kegagalan awal terdokumentasi. |
| A02 | Uji karakterisasi transaksi lama | A01 | Uji sewa satu dan tiga hari, bukti, detail, dua tab, sesi habis, toko tutup dan arsip menghasilkan nilai pembanding. |
| A03 | Lindungi bukti dan pelacakan pesanan | A01 | Unduhan memerlukan izin, file lama tervalidasi privat, tautan kedaluwarsa ditolak, unggahan dibatasi, percobaan pencarian dibatasi. |
| A04 | Satukan kalkulasi dan perbaiki checkout | A02 | Rincian PPN multi-hari sama di checkout dan detail. Harga berubah tidak mengubah transaksi terdahulu. Tidak ada biaya statis yang aktif tanpa kebijakan. |
| A05 | Perbarui dependensi secara bertahap | A02 | Versi runtime dan framework yang didukung teruji, audit dependensi ditinjau, panel, build dan regresi checkout lulus. |

### B. Usaha, cabang dan katalog aset

| ID | Pekerjaan | Prasyarat | Bukti selesai |
|---|---|---|---|
| B01 | Tenant, izin staf dan audit | A03, A05 | Dua usaha uji dengan slug produk sama tidak saling melihat data, file atau hasil ekspor. Staf cabang lain ditolak. |
| B02 | Pengaturan cabang dan kebijakan | B01 | Zona waktu, jam buka, hari libur, durasi minimum, buffer, biaya dan kontrak berversi dapat disetel. |
| B03 | Model produk, varian dan etalase empat kategori | B01 | Filter setiap kategori sesuai spesifikasi, tautan langsung berfungsi, rating contoh hilang, tanpa data sensitif. |
| B04 | Impor aset, kode QR dan mutasi | B02, B03 | Pratinjau CSV menunjukkan baris salah dan duplikat. Impor ulang tidak menggandakan unit. Mutasi terlacak dan unit teralokasi tidak bisa dipindah sembarangan. |
| B05 | Aksesori, kit dan kompatibilitas | B04 | Lensa tidak cocok ditandai. Aksesori wajib dan opsional terlihat. Komponen bisa disewakan terpisah hanya bila bebas. |
| B06 | Perawatan dan blokir | B04 | Servis berbasis tanggal, kilometer atau jam pakai memblokir unit terkait. Teknisi harus menutup tiket dan meluluskan inspeksi sebelum pelepasan. |

### C. Kalender, penawaran dan pesanan

| ID | Pekerjaan | Prasyarat | Bukti selesai |
|---|---|---|---|
| C01 | Kalender stok untuk unit, aksesori dan kit | B05, B06 | Hasil benar pada jadwal bersinggungan, buffer, stok cabang berbeda, benturan parsial dan jadwal servis. |
| C02 | Harga dan penawaran berversi | A04, B02, B05 | Simulasi A tepat sampai rupiah terakhir. Perubahan jumlah menghitung ulang. Penawaran kedaluwarsa meminta persetujuan baru. |
| C03 | Keranjang, pencarian tanggal dan checkout seluler | C01, C02 | Satu keranjang menggabungkan kamera, gadget dan elektronik. Kendaraan diarahkan ke kontrak terpisah. Alamat hanya wajib untuk pengiriman. |
| C04 | Penahanan atomik dan kedaluwarsa | C01, C02 | Dua pemesan berebut satu unit menghasilkan satu keberhasilan. Kit gagal tidak menyisakan blokir. Ulang kirim menghasilkan satu pesanan. |
| C05 | Kalender kasir dan pesanan langsung | C04 | Pesanan kasir mengurangi ketersediaan web seketika. Penyesuaian manual memerlukan kewenangan dan alasan. |
| C06 | Portal tamu, pembatalan, penjadwalan ulang dan perpanjangan | C03, C04 | Perubahan gagal mempertahankan slot lama. Pembatalan melepas stok sekali. Tanggal baru memeriksa kelayakan dan konflik ulang. |
| C07 | Migrasi pesanan lama dan audit hasil | A04, B04, C04 | Dua simulasi berulang menghasilkan jumlah dan nominal identik. Seluruh transaksi aktif punya alokasi terkonfirmasi atau ditandai untuk pemeriksaan. |

### D. Pembayaran, kontrak dan operasi empat kategori

| ID | Pekerjaan | Prasyarat | Bukti selesai |
|---|---|---|---|
| D01 | Kas, transfer, uang muka, sisa pembayaran dan nota | C03, C05 | Kasir dapat menolak bukti dengan alasan. Verifikasi ganda tidak menambah penerimaan. Transfer terlambat tidak merebut stok baru. |
| D02 | Deposit, koreksi, pengembalian dana dan sengketa | D01 | Pengembalian sebagian, kerusakan melebihi deposit dan penolakan refund teruji. Tidak ada saldo deposit negatif. |
| D03 | Kontrak digital dan serah terima | D01, B06 | Versi syarat, identitas penerima minimum, waktu, tanda persetujuan dan kondisi tercatat. Unit yang tidak sesuai pesanan ditolak. |
| D04 | Inspeksi gadget dan pembersihan data | D03 | Perangkat dengan akun tertaut atau pembersihan belum selesai tertahan. Petugas dapat mencatat kelulusan tanpa menyimpan isi perangkat. |
| D05 | Inspeksi bodi kamera, lensa dan kit | D03 | Seri tertukar, tutup lensa hilang dan media belum dibersihkan terlihat sebelum pesanan ditutup. |
| D06 | Inspeksi elektronik | D03 | Uji daya, gambar, audio dan kelengkapan disesuaikan tipe produk. Kerusakan keselamatan memicu karantina. |
| D07 | Kontrak kendaraan dan verifikasi pengemudi | D03, C06 | SIM tidak sesuai kelas atau kedaluwarsa sebelum akhir sewa serta dokumen unit tidak valid memblokir serah terima dan perpanjangan. |
| D08 | Odometer, BBM, daya baterai dan kondisi kendaraan | D07, D02 | Simulasi B menghasilkan kelebihan 70 km. Kilometer mundur memerlukan tinjauan. Goresan lama tidak ditagih. |
| D09 | Pengembalian sebagian, keterlambatan dan kehilangan | D02, D03, C06 | Jumlah kembali tidak melebihi jumlah keluar. Denda mengikuti masa toleransi dan plafon. Pesanan berikut yang terdampak memiliki tugas penyelesaian. |
| D10 | Pengiriman dan pengambilan cabang | D03, C03 | Zona, biaya, jadwal, penerima dan bukti serah terima tercatat. Gagal antar tidak otomatis menandai barang diterima. |

### E. Kesiapan usaha percontohan

| ID | Pekerjaan | Prasyarat | Bukti selesai |
|---|---|---|---|
| E01 | Panel harian, tutup kas dan laporan | D01, D02, D09 | Pemilik bisa menelusuri pendapatan sewa, piutang, deposit, keterlambatan, biaya servis dan utilisasi hingga pesanan atau unit. |
| E02 | Pengingat dan notifikasi | D09, D10 | Konfirmasi, jatuh tempo, bukti ditolak dan refund tersedia di portal serta antrean petugas. Gangguan kanal tidak membatalkan transaksi atau mengirim pesan ganda. |
| E03 | Uji alur empat kategori | C07, D04, D05, D06, D08, D09, D10 | Simulasi A dan B lulus dari layar pelanggan hingga laporan kasir. Uji kendaraan mencakup motor dan mobil, termasuk kendaraan listrik bila tersedia. |
| E04 | Keandalan, keamanan, aksesibilitas dan pemulihan | E01, E02, E03 | Uji izin lintas tenant, konkurensi, cadangan, pemulihan, jam cabang dan perangkat seluler lulus. Alarm kegagalan antrean dan selisih saldo diuji. |
| E05 | Peluncuran terbatas dan pelatihan | E04 | Pemilik menyetujui aturan tiap kategori, staf mampu menjalankan skenario normal dan pengecualian, ada prosedur kembali ke layanan aman. |

### F. SaaS untuk usaha berikutnya

| ID | Pekerjaan | Prasyarat | Bukti selesai |
|---|---|---|---|
| F01 | Pendaftaran usaha mandiri dan undangan | E05 | Usaha kedua dapat mengisi profil, merek, cabang, aturan, stok dan staf tanpa campur tangan database. |
| F02 | Paket langganan, kuota dan masa tenggang | F01 | Batas cabang, unit dan staf berlaku konsisten. Langganan lewat waktu tetap mengizinkan pengembalian barang, refund dan ekspor. |
| F03 | Penagihan platform | F02 | Invoice SaaS, upgrade, downgrade dan pembatalan dapat direkonsiliasi terpisah dari pembayaran penyewa. |
| F04 | Dukungan, ekspor dan penutupan tenant | F01 | Akses bantuan terbatas waktu dan tercatat. Ekspor lengkap hanya memuat tenant yang benar. Penutupan mempertimbangkan sewa aktif, retensi dan deposit. |
| F05 | Aktivasi usaha kedua | F03, F04 | Uji beban, isolasi pencarian, laporan, cache, job, file dan notifikasi dua usaha lulus di lingkungan uji sebelum aktivasi nyata. |

### G. Pengembangan setelah pilot

| ID | Pekerjaan | Prasyarat | Bukti selesai |
|---|---|---|---|
| G01 | Pembayaran daring dan QRIS melalui penyedia pilihan | E05 | Sandbox menguji kejadian ganda, jumlah salah, pembayaran setelah kedaluwarsa, refund gagal dan rekonsiliasi. |
| G02 | WhatsApp dan email transaksional | E02 | Persetujuan kanal, templat, opsi berhenti dan status pengiriman tercatat tanpa mengirim dokumen sensitif. |
| G03 | Tarif per jam, mingguan, akhir pekan dan korporat | E05 | Tarif bertumpuk memiliki prioritas eksplisit dan simulasi perbandingan sebelum publikasi. |
| G04 | Kendaraan dengan sopir dan pengembalian lintas cabang | E05 | Jadwal sopir serta unit dikunci bersamaan, biaya perjalanan dan perpindahan unit dapat ditelusuri. |
| G05 | Daftar tunggu, voucher dan ulasan terverifikasi | E05 | Hanya pesanan selesai bisa memberi ulasan. Voucher memiliki batas pemakaian. Daftar tunggu tidak menjanjikan stok tanpa alokasi. |
| G06 | Analisis investasi aset dan rekomendasi pembelian | E01 | Laporan membandingkan utilisasi, permintaan ditolak, margin setelah servis dan hari tidak tersedia per model. |

## 7. Penilaian pilot dan keputusan rilis

**Sebelum membuka pemesanan** — Validasi jam operasional, daftar harga, pajak, ongkir, ketentuan pembatalan, masa tunggu, denda, batas kilometer, kebijakan data dan dokumen asuransi per kategori. Jika satu kategori belum memenuhi syarat, nonaktifkan kategori itu dan catat syarat yang belum terpenuhi. Pilot empat kategori baru dinyatakan lengkap setelah semua skenario lulus.

**Usulan periode pengamatan** — Dua minggu dan minimal satu siklus sewa lengkap per kategori, diperpanjang jika cakupan kurang. Tinjau setiap hari bersama pemilik. Hentikan alur terdampak apabila terjadi akses lintas usaha, benturan alokasi terkonfirmasi atau selisih kas yang belum dapat dijelaskan.

| Indikator | Cara menghitung dan keputusan |
|---|---|
| Integritas stok | Nol alokasi aktif melebihi kapasitas. Pisahkan keterlambatan fisik dari kesalahan reservasi. Semua konflik fisik harus ditangani sebelum serah terima berikut. |
| Integritas uang | Selisih kas yang belum dijelaskan dan deposit tanpa jejak harus nol sebelum membuka usaha kedua. |
| Utilisasi | Jam unit disewa dibagi jam unit layak sewa dalam periode. Laporkan jam servis terpisah agar waktu rusak tetap terlihat. |
| Pengalaman penyewa | Hitung rasio checkout berhasil dari checkout dimulai, waktu tunggu verifikasi dan alasan batal per kategori. Gunakan hasil pilot sebagai patokan awal. |
| Operasi | Pantau lama persiapan, pengembalian tepat waktu, waktu inspeksi, sengketa dan jumlah intervensi manual. Target penutupan tanpa edit database adalah 100%. |

**Definisi selesai tiap perubahan** — Kode ditinjau, migrasi dan pemulihan diuji bila perlu, aturan utama memiliki uji otomatis positif dan negatif, izin dicek di server, perubahan antarmuka dicoba pada ponsel dan desktop, log tidak memuat data pribadi serta panduan operator diperbarui. Durasi dan biaya implementasi ditaksir setelah A01–A02 mengungkap kondisi aplikasi serta data aktual.
