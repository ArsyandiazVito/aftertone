# AFTERTONE lewat Cloudflare Quick Tunnel (Windows)

Double-click **`START-AFTERTONE.bat`**, tunggu sebentar, dan kamu dapat link seperti
`https://kata-kata-acak.trycloudflare.com`. Link itu otomatis tersalin ke clipboard, tinggal kirim
ke teman. Komputer kamu tetap jadi servernya. Cloudflare cuma meneruskan koneksi lewat HTTPS,
jadi tidak perlu buka port router dan tidak perlu domain.

---

## 1. Persiapan (sekali saja)

1. **AFTERTONE sudah jalan secara lokal**: `composer install`, `.env`, database `aftertone`,
   `php artisan migrate --seed`, lagu sudah di-scan (lihat README.md).
2. **MySQL nyala**: buka Laragon → **Start All**.
3. **Install cloudflared**. Pilih salah satu:
   - Biarkan launcher yang menawarkan instalasi lewat `winget` saat pertama dijalankan, atau
   - Buka Command Prompt: `winget install --id Cloudflare.cloudflared`, atau
   - Download `cloudflared-windows-amd64.exe` dari halaman rilis resmi Cloudflare di GitHub, ganti
     namanya jadi `cloudflared.exe`, lalu taruh di folder `tools\` project ini.
4. Disarankan: **matikan sleep** selama dipakai teman (Settings → System → Power → Sleep: Never).
   Kalau PC tidur, link mati.

Node.js/npm **tidak dibutuhkan**. CSS/JS AFTERTONE sudah jadi, jadi tidak ada proses build.
Launcher tetap mendeteksi dan melaporkannya.

---

## 2. Cara pakai

| Mau apa | Jalankan |
|---|---|
| Online untuk siapa saja yang punya link | `START-AFTERTONE.bat` |
| Private beta (hanya email tertentu) | `START-AFTERTONE-PRIVATE.bat` |
| Matikan | Tekan **Q** di jendela launcher, atau `STOP-AFTERTONE.bat` |

Urutan kerja launcher. **Tunnel baru dibuka setelah semua pemeriksaan lolos.**

1. Mencari folder project dari lokasi `.bat` (tidak ada path yang di-hardcode).
2. Mencari PHP 8.2+ (PATH atau Laragon), Composer, Node/npm (opsional), dan cloudflared.
3. Menjalankan `composer install` kalau folder `vendor` belum ada. Build frontend dijalankan
   hanya kalau ada `package.json` dengan script build (di AFTERTONE tidak ada).
4. Server diset dengan `APP_ENV=production`, `APP_DEBUG=false`, dan
   `AFTERTONE_FIRST_USER_ADMIN=false`. File `.env` kamu **tidak diubah**. Pengecualian: kalau ternyata
   debug tetap aktif, `.env` disesuaikan sementara dan cadangannya dipulihkan oleh STOP.
5. `config:clear`, `route:clear`, `view:clear`.
6. `php artisan aftertone:doctor --public` memeriksa versi PHP dan ekstensi, APP_KEY, debug mati,
   koneksi database, migrasi, akun admin, folder writable, tidak ada `.env`/file PHP liar di
   `public/`, dan folder musik tidak berada di `public/`. Migrasi yang tertunda dijalankan otomatis.
   Kalau belum ada admin, launcher memintamu membuatnya dulu supaya orang asing tidak bisa
   mengklaim akun pertama.
7. Menjalankan server PHP di **127.0.0.1** saja, pada port kosong pertama antara 8000 dan 8099. Server ini tidak
   bisa diakses dari jaringan lain kecuali lewat tunnel.
8. Menunggu `/aftertone/ready` membalas (debug OFF + database OK), lalu memastikan `/.env`,
   `/composer.json`, `/artisan`, log, `vendor/`, dan file launcher membalas **404**, dan `/admin`
   menolak pengunjung tanpa login.
9. Menjalankan `cloudflared tunnel --url http://127.0.0.1:PORT` dan membaca URL `trycloudflare.com`.
10. Menjalankan ulang server dengan `APP_URL` = URL publik, mengecek URL publik dari luar, lalu
    menampilkan link besar-besar, menyalinnya ke clipboard, dan menawarkan membuka browser.
11. Tetap jalan dan mengawasi: server PHP yang mati dijalankan ulang otomatis, sedangkan tunnel
    yang putus dilaporkan.

Kalau jendela launcher ditutup, AFTERTONE **tetap online** sampai kamu menjalankan
`STOP-AFTERTONE.bat`.

### STOP-AFTERTONE.bat

Launcher mencatat PID prosesnya di `storage\framework\aftertone-launcher.json`. STOP hanya
menghentikan proses yang **namanya dan command line-nya cocok**:
- `php.exe` yang menjalankan `tools\aftertone-router.php` project ini, dan
- `cloudflared.exe` yang menunjuk ke port AFTERTONE.

PHP lain (Laragon, Apache), MySQL, dan cloudflared lain milikmu tidak disentuh. Kalau PID sudah
dipakai program lain, proses itu dilewati. STOP juga mengembalikan `.env` kalau launcher sempat
mengubahnya.

---

## 3. Private beta: login email Cloudflare

Cloudflare menyediakan **`--allowed-mail`** untuk Quick Tunnel (butuh cloudflared **2026.9.3 atau
lebih baru**). Pengunjung memasukkan email, menerima PIN sekali pakai dari Cloudflare, lalu baru
bisa membuka AFTERTONE. Mereka tidak perlu akun Cloudflare.

1. Salin `cloudflare-allowed-emails.example.txt` menjadi **`cloudflare-allowed-emails.txt`**.
2. Tulis satu email per baris, atau `*@domain.com` untuk satu domain.
3. Jalankan **`START-AFTERTONE-PRIVATE.bat`**.

Launcher memeriksa versi cloudflared, lalu mengecek dari luar bahwa URL publik **tidak** bisa dibuka
tanpa login. Kalau ternyata bisa, tunnel langsung dimatikan.

Daftar email hanya berlaku untuk tunnel yang sedang jalan. Kalau daftarnya diubah, jalankan ulang
launcher (link juga ikut berubah). Teman tetap harus daftar/login AFTERTONE setelah lolos login
Cloudflare.

---

## 4. Sifat link sementara

- Link **berubah setiap kali** launcher dijalankan ulang. Link lama langsung mati.
- Link mati kalau PC dimatikan, tidur, kehilangan internet, atau tunnel di-stop.
- Quick Tunnel **tanpa jaminan uptime** dan dibatasi **200 request bersamaan** (selebihnya
  dapat HTTP 429). Cocok untuk demo dan uji coba bareng teman, bukan untuk layanan permanen.
- Mau link tetap (domain sendiri, `cloudflared` sebagai service)? Pakai *named tunnel* di akun
  Cloudflare. Itu di luar cakupan launcher ini.

---

## 5. Apa yang dijaga dan batasannya

**Sudah ditangani di aplikasi/launcher:**
- **HTTPS di belakang tunnel:** proxy lokal (127.0.0.1) dipercaya, jadi Laravel tahu
  request-nya HTTPS. URL yang dihasilkan pakai `https://` dengan host publik, dan IP pengunjung asli
  dipakai untuk rate-limit login.
- **Cookie session** otomatis `Secure` saat diakses lewat HTTPS. Akses `http://localhost` lokal
  tetap jalan.
- **CSRF** aktif di semua form dan request API. Login, register, dan lupa password lewat URL publik
  memakai mekanisme yang sama.
- **Audio streaming** lewat HTTP Range (206). Respons dikirim per potongan maksimal 2 MB supaya
  server PHP tidak tersumbat, dan browser otomatis meminta potongan berikutnya, termasuk saat
  seek. Audio hanya untuk user yang login.
- **Video background** disajikan sebagai file statis dari `public/videos`.
- **File sensitif:** server memakai router khusus (`tools\aftertone-router.php`) yang hanya
  menyajikan aset statis (css, js, gambar, video) dari `public/`. Dotfile, file PHP lain, dan
  apa pun di luar `public/` ditolak (404).
- **Database** tidak pernah ikut di-tunnel. Hanya port HTTP aplikasi yang diteruskan, dan MySQL
  tetap lokal.
- **Debug** mati dan tidak ada tool development (Telescope/Debugbar/Ignition) yang terpasang.
- **Admin** hanya untuk role admin. Mode "user pertama jadi admin" dimatikan saat online.
- **File musik asli** hanya dibaca, tidak pernah diubah atau dihapus.

**Batasan yang perlu kamu tahu:**
- **Mode publik:** siapa pun yang punya link bisa membuka halaman login dan **mendaftar**.
  Kalau tidak mau, matikan registrasi di Admin → Site settings dan buatkan akun untuk teman,
  atau pakai mode private.
- **Kapasitas:** server PHP bawaan di Windows melayani **satu request dalam satu waktu**. Cocok
  untuk beberapa teman sekaligus. Kalau ramai, halaman bisa terasa lambat.
- **Upload kamu jadi batasnya:** semua lagu dikirim dari internet rumahmu. FLAC (~1 Mbps per
  pendengar) jauh lebih berat daripada MP3.
- **Hak cipta:** membagikan lagu ke orang lain adalah tanggung jawabmu. Bagikan hanya musik yang
  boleh kamu bagikan.
- **Email lupa password:** tanpa SMTP, email hanya masuk ke `storage\logs\laravel.log` (teman
  tidak menerimanya).

---

## 6. Troubleshooting

| Pesan | Solusi |
|---|---|
| `PHP ... terlalu lama` | Laragon: klik kanan → PHP → Version → 8.2+ |
| `Database unreachable` / `MySQL is not running` | Laragon → **Start All** |
| `Database does not exist` | `mysql -u root -e "CREATE DATABASE aftertone"` |
| `cloudflared tidak ditemukan` | `winget install --id Cloudflare.cloudflared`, lalu tutup dan buka lagi jendelanya |
| `Quick Tunnel tidak jalan kalau ada ...config.yml` | Ganti nama `%USERPROFILE%\.cloudflared\config.yml` sementara |
| `Cloudflare tidak memberikan URL tunnel` | Cek internet/firewall/antivirus yang memblokir cloudflared. Detail ada di `storage\logs\cloudflared.log` |
| Link belum bisa dibuka dari PC sendiri | DNS link baru kadang butuh semenit. Coba dari HP pakai data seluler |
| Teman dapat **429** | Batas 200 request bersamaan Quick Tunnel tercapai. Tunggu sebentar |
| Halaman lambat saat banyak yang streaming | Batas server PHP bawaan. Kurangi pendengar bersamaan atau pakai MP3 |
| Mode private: `butuh cloudflared 2026.9.3` | `winget upgrade --id Cloudflare.cloudflared` |
| Windows SmartScreen memblokir `.bat` | Klik "More info" → "Run anyway" (file ini teks biasa, bisa dibuka di Notepad) |
| Mau lihat log | `storage\logs\aftertone-server.log`, `storage\logs\cloudflared.log`, `storage\logs\laravel.log` |

Cek kesiapan kapan saja tanpa membuka tunnel:

```bash
php artisan aftertone:doctor --public
```
