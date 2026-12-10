# AFTERTONE

**Every Sound Leaves Something Behind.**

Web music player self-hosted: Laravel 12 + MySQL, tanpa build step Node. Player tetap jalan
saat pindah halaman, ada login/register/lupa password, playlist, lirik sinkron, statistik dengar,
dan panel admin buat import lagu.

---

## 1. Yang dibutuhkan

| | Versi |
|---|---|
| PHP | **8.2 atau lebih baru**. Extension: `pdo_mysql`, `mbstring`, `fileinfo`, `openssl`, `gd` (buat artwork), `zip`, `intl` (disarankan) |
| Composer | 2.x — <https://getcomposer.org/download/> |
| MySQL / MariaDB | MySQL 5.7+ / 8.x atau MariaDB 10.3+ |
| ffmpeg (opsional) | Cuma buat konversi format (`aftertone:transcode`) |

Node.js/npm **tidak** dibutuhkan. CSS & JS sudah jadi di `public/assets/`.

> Windows paling gampang pakai **Laragon** (sudah ada PHP, MySQL, Composer). XAMPP juga bisa,
> asal PHP-nya 8.2+.

---

## 2. Jalankan di komputer sendiri (lokal)

Buka terminal di folder `aftertone`:

```bash
# 1. install dependency PHP
composer install

# 2. bikin file konfigurasi
cp .env.example .env          # Windows CMD: copy .env.example .env
php artisan key:generate
```

**3. Bikin database** bernama `aftertone` (lewat phpMyAdmin / HeidiSQL / `mysql`), lalu cek
bagian ini di `.env`:

```env
DB_DATABASE=aftertone
DB_USERNAME=root
DB_PASSWORD=
```

```bash
# 4. bikin tabel
php artisan migrate --seed
```

**5. Masukin lagu kamu.** Extract `Ep_ArzV.rar` ke folder `storage/app/music/`, hasilnya:

```
storage/app/music/Ep_ArzV/Costume Pain.mpeg
storage/app/music/Ep_ArzV/Costume Pain.mpeg.flac
storage/app/music/Ep_ArzV/WhatsApp Image ... .jpeg   ← otomatis jadi cover album
...
```

```bash
# 6. scan & import (aman diulang, file asli tidak pernah diubah)
php artisan aftertone:scan

# 7. bikin akun admin
php artisan aftertone:make-admin

# 8. nyalakan server
php artisan serve
```

Buka **http://localhost:8000**, login pakai akun admin tadi. Selesai 🎧

> Cara lain buat admin: akun **pertama** yang daftar lewat halaman Register otomatis jadi admin
> (selama belum ada admin). Matikan dengan `AFTERTONE_FIRST_USER_ADMIN=false` setelah itu.

### Soal lagu di `Ep_ArzV.rar`

- Isinya tiap lagu ada 2 versi (`.mpeg`/`.mp3` **dan** `.flac`). Scanner mengenali itu sebagai
  lagu yang sama → **tiap lagu cuma muncul sekali**. Versi MP3 dipakai untuk streaming (lebih
  ringan), FLAC disimpan sebagai *alternate version* tersembunyi. Mau pakai FLAC? Admin → Tracks →
  filter "Alternate versions" → buka lagunya → **Make this the version listeners hear**.
- Artis dibaca dari tag file: **dansbhorland**. Judul juga dari tag, jadi file `Costume Pain`
  tampil sebagai **"MOTHERFUCKERS2 (Cover)"** karena itu isi tag-nya. Ganti di Admin → Tracks kalau mau.
- File tidak punya tag album, jadi nama album diambil dari nama folder: **"Ep ArzV"** (ditandai
  *needs review*). Cover-nya bertuliskan AFTERMATH — kalau mau, ganti nama album di Admin → Albums.

---

## 2b. Bagikan ke teman dalam 1 klik (Cloudflare Tunnel)

Mau teman langsung coba tanpa sewa hosting? Double-click **`START-AFTERTONE.bat`**. Launcher
memeriksa keamanan, menyalakan server, membuka Cloudflare Quick Tunnel, lalu menyalin link
`https://….trycloudflare.com` ke clipboard. **`START-AFTERTONE-PRIVATE.bat`** membatasi akses ke
email tertentu (login PIN dari Cloudflare). **`STOP-AFTERTONE.bat`** mematikannya.
Panduan lengkap & batasannya: **[CLOUDFLARE-SETUP.md](CLOUDFLARE-SETUP.md)**.

---

## 3. Upload ke hosting (cPanel / shared hosting)

1. **Di komputer kamu**, siapkan versi produksi:
   ```bash
   composer install --no-dev --optimize-autoloader
   ```
2. Zip seluruh folder `aftertone` (termasuk `vendor/`), upload & extract di hosting.
   - **Cara terbaik:** taruh di luar `public_html` (mis. `/home/user/aftertone`) lalu arahkan
     *Document Root* domain/subdomain ke `/home/user/aftertone/public` (cPanel → Domains).
   - **Kalau document root tidak bisa diubah:** extract langsung ke `public_html`. File
     `.htaccess` di root project otomatis meneruskan request ke `public/` dan memblokir
     `.env`, `storage`, `vendor`, dll.
3. Buat database MySQL + user di cPanel → MySQL Databases.
4. Edit `.env` di hosting:
   ```env
   APP_ENV=production
   APP_DEBUG=false
   APP_URL=https://domainkamu.com
   DB_DATABASE=namadb
   DB_USERNAME=userdb
   DB_PASSWORD=passworddb
   SESSION_SECURE_COOKIE=true
   ```
5. Buka **Terminal** di cPanel (atau SSH), masuk ke folder project:
   ```bash
   php artisan key:generate      # kalau APP_KEY masih kosong
   php artisan migrate --force --seed
   php artisan aftertone:make-admin
   php artisan config:cache
   php artisan route:cache
   php artisan view:cache
   ```
6. Permission: folder `storage/` dan `bootstrap/cache/` harus bisa ditulis (`chmod -R 775`).
7. Masukin lagu: upload via **Admin → Import & upload** (drag & drop), atau upload pakai
   FTP/File Manager ke `storage/app/music/` lalu klik **Scan now**.

**Batas upload.** Kalau upload file besar gagal, naikkan di cPanel → *Select PHP Version →
Options* (atau `php.ini`): `upload_max_filesize = 256M`, `post_max_size = 256M`,
`max_execution_time = 300`. Untuk FLAC besar, cara FTP + Scan paling aman.

**Setelah update kode / ubah `.env`:** jalankan `php artisan optimize:clear` lalu cache lagi.

### Email (lupa password & verifikasi)

Default `MAIL_MAILER=log` → email ditulis ke `storage/logs/laravel.log` (cocok buat lokal).
Untuk produksi isi SMTP dari hosting/Gmail/Brevo, contoh:

```env
MAIL_MAILER=smtp
MAIL_HOST=mail.domainkamu.com
MAIL_PORT=465
MAIL_SCHEME=smtps
MAIL_USERNAME=no-reply@domainkamu.com
MAIL_PASSWORD=passwordemail
MAIL_FROM_ADDRESS=no-reply@domainkamu.com
```

Wajib verifikasi email saat daftar? Set `AFTERTONE_REQUIRE_EMAIL_VERIFICATION=true` (SMTP harus jalan).

### YouTube (opsional)

Di halaman **Search** ada tab **YouTube**:
- **Tempel link YouTube** (youtube.com / youtu.be / music.youtube.com) → langsung bisa diputar. Tidak
  perlu API key.
- **Cari judul/artis** → butuh **YouTube Data API v3 key** (gratis): Google Cloud Console → buat
  project → *Enable APIs* → **YouTube Data API v3** → *Credentials* → **Create API key**. Isi di
  **Admin → Site settings → YouTube**, atau di `.env`: `YOUTUBE_API_KEY=...`.
  Satu pencarian memakai 100 dari 10.000 unit kuota gratis per hari, dan hasilnya di-cache 24 jam.
  Di tab YouTube, pencarian baru dikirim saat kamu tekan **Enter** supaya kuota tidak habis.

Video YouTube yang diputar, di-like, atau dimasukkan ke playlist otomatis jadi lagu biasa di
AFTERTONE: Liked Songs, playlist, queue, Recently Played, statistik, dan Library semuanya jalan.
Video diputar lewat **player resmi YouTube** yang tampil di pojok kanan bawah, atau di atas cover
saat Now Playing dibuka. Aturan YouTube mewajibkan player terlihat (minimal 200×200 px), jadi tombol
✕ di player itu menjeda lalu menyembunyikannya. Iklan YouTube bisa muncul. Di HP, video biasanya
berhenti kalau layar dikunci. Audio YouTube **tidak** pernah diunduh ke server.

> Kalau video YouTube menampilkan **Error 153**, berarti ada yang menghapus header Referer. AFTERTONE
> mengirim `Referrer-Policy: strict-origin-when-cross-origin` sesuai syarat YouTube. Jangan diganti
> jadi `no-referrer`/`same-origin` di server/proxy.

### Queue (opsional)

Scan biasa jalan langsung. Untuk library ribuan lagu centang "Run in the background" dan jalankan
worker (pakai tabel `jobs` di MySQL, tanpa Redis):

```bash
php artisan queue:work --stop-when-empty      # bisa dipasang di cron tiap menit
```

---

## 4. Fitur

- **Player persisten** — `<audio>` tunggal di shell aplikasi; link & form dimuat tanpa reload
  halaman, jadi musik tidak putus. Queue, play next, hapus & urutkan queue (drag), shuffle, repeat
  off/all/one, seek (klik/drag), volume/mute, like, Media Session (tombol media keyboard/HP),
  restore lagu + posisi + queue + volume setelah refresh (tanpa autoplay).
- **Streaming** dengan HTTP Range (206 Partial Content), file audio cuma bisa diakses user yang login.
- **Now Playing** layar penuh: artwork besar, warna latar dari artwork, lirik sinkron LRC (klik baris
  = loncat), queue, info track, visualizer Web Audio yang membaca sinyal asli.
- **Auth**: login (rate-limited), register, lupa/reset password, verifikasi email (opsional),
  remember me, edit profil + foto, ganti password, hapus akun.
- **Home** dari data asli: lanjutkan dengar, baru diputar, rekomendasi (berbasis aturan, bukan AI),
  lagu yang belum pernah diputar, album terbaru, populer, artis, playlist, genre.
- **Search** live (debounce), saran, riwayat pencarian, top result, kategori, halaman.
- **Discover**, **Artist**, **Album**, **Genre**, **Library** (grid/list, sort), **Liked Songs**,
  **Recently Played** + riwayat lengkap.
- **Playlist**: buat, rename, deskripsi, cover, hapus, tambah/hapus lagu (+undo), drag urutan,
  duplikat, publik/privat, share link, cover otomatis dari artwork album.
- **Statistik** dari waktu dengar asli (skip/seek tidak dihitung) + **AFTERTONE Rewind** per tahun.
- **Settings**: tema (Obsidian / OLED), warna aksen, kurangi animasi, video background,
  visualizer, volume default, autoplay, jeda riwayat, hapus riwayat.
- **Admin `/admin`**: overview, kesehatan sistem & storage, tracks (edit metadata, lirik, artwork,
  sembunyikan, versi alternatif), import (upload multi-file dengan progress + scan folder),
  album, artis, genre, user (role, suspend), video background, featured content, log.

**Shortcut keyboard:** `Space` play/pause · `←/→` mundur/maju 5 dtk · `Shift+←/→` lagu
sebelumnya/berikutnya · `Shift+↑/↓` volume · `M` mute · `S` shuffle · `R` repeat · `L` like ·
`Q` queue · `F` Now Playing · `/` search · `Esc` tutup.

### Perintah Artisan

| Perintah | Fungsi |
|---|---|
| `php artisan aftertone:scan [folder]` | Import lagu dari `storage/app/music` (atau sub-folder) |
| `php artisan aftertone:scan --refresh` | Baca ulang tag lagu yang sudah ter-import (like, playlist, history tetap). Lagu yang diedit manual di Admin dilewati |
| `php artisan aftertone:make-admin` | Buat admin (`--promote --email=x` untuk menaikkan user lama) |
| `php artisan aftertone:transcode [--lossless]` | Buat salinan MP3 dari format yang tidak bisa diputar browser (WMA/ALAC/AIFF), atau dari FLAC/WAV dengan `--lossless`. File asli tidak disentuh |
| `php artisan aftertone:doctor [--public]` | Cek kesiapan & keamanan (PHP, DB, migrasi, admin, debug, file publik) |
| `php artisan test` | Jalankan tes otomatis (pakai SQLite in-memory) |

> **Judul lagu diambil dari tag file** (Title/Artist/Album), bukan dari nama file. Kalau beberapa file berbeda di satu folder punya tag judul yang sama persis (tag hasil salin-tempel), AFTERTONE memakai nama file sebagai judul dan menandainya "Needs review". Sudah benerin tag pakai Mp3tag? Jalankan `php artisan aftertone:scan --refresh` atau centang **Re-read tags** di Admin → Import.

### Lokasi file

- Lagu: `storage/app/music/` (ubah dengan `AFTERTONE_MUSIC_PATH` di `.env`)
- Artwork, avatar, cover playlist, video upload: `storage/app/media/`
- Video background bawaan: `public/videos/{login,register,home,search}.mp4` + poster `.jpg`

---

## 5. Keamanan

CSRF di semua form, password di-hash (bcrypt), validasi server-side, rate limit login/register/API,
policy untuk playlist privat, admin hanya untuk role admin, validasi MIME + ekstensi + ukuran upload,
nama file upload dibersihkan, path traversal diblokir, media lewat controller (tidak ada link
langsung ke `storage`), header keamanan (nosniff, frame-options, referrer-policy, HSTS di HTTPS).
Di produksi **wajib** `APP_DEBUG=false`.

---

## 6. Troubleshooting

| Masalah | Solusi |
|---|---|
| `500 Server Error` | Cek `storage/logs/laravel.log`. Biasanya permission `storage/` atau `APP_KEY` kosong |
| `SQLSTATE[HY000] [1045]` | Username/password DB di `.env` salah, lalu `php artisan config:clear` |
| `419 Page Expired` | Session habis — refresh. Di hosting pastikan `APP_URL` sesuai domain (https) |
| Lagu tidak bunyi | Admin → Overview: cek format & file. Safari lama tidak bisa FLAC/OGG → pakai MP3, atau `aftertone:transcode --lossless` |
| Upload gagal "too large" | Naikkan `upload_max_filesize` & `post_max_size`, atau pakai FTP + Scan |
| Artwork tidak muncul | Aktifkan extension `gd`, lalu scan ulang / upload cover di Admin → Albums |
| Video background tidak jalan | Wajar kalau "Reduce motion" atau Data Saver aktif — poster statis dipakai |

---

## 7. Catatan teknis

- Stack: Laravel 12 · Blade · JavaScript murni (tanpa React/Inertia, sengaja: tidak perlu build
  Node sehingga bisa di-upload ke shared hosting biasa) · CSS custom · MySQL.
- Session, cache, dan queue pakai MySQL (`database` driver) — tidak perlu Redis.
- Metadata dibaca dengan getID3 (PHP murni), ffprobe dipakai otomatis kalau tersedia.
- Duplikat dideteksi dengan SHA-1 file; versi format lain dari lagu yang sama (nama file & durasi
  sama di folder yang sama) disimpan sebagai *alternate version*.
