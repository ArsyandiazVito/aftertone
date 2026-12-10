# AFTERTONE

**Every Sound Leaves Something Behind.** A self-hosted music streaming web app built with Laravel 12.

**Live demo:** https://aftertone.alwaysdata.net

![AFTERTONE sign-in page](docs/screenshot-login.jpg)

## Features

- **Accounts:** registration, login, password reset, optional email verification, suspended-account handling.
- **Player:** one `<audio>` element lives in the app shell, so music keeps playing while you move between pages (partial page loads, no full reloads). It includes a queue, shuffle and repeat, Media Session controls, synced LRC lyrics and a real-time Web Audio visualizer.
- **Streaming:** audio is served with HTTP Range requests (`206 Partial Content`), so seeking is instant without downloading the whole file.
- **Library:** playlists, likes, saved albums, followed artists, recently played and listening stats. A listen is counted only after 30 seconds.
- **YouTube:** search and play YouTube videos through the official IFrame Player API. They share the same likes, playlists and history as local tracks. Audio is never downloaded or ripped.
- **Admin panel:**
  - Scan a music folder, or upload files, and import them from their tags (title, artist, album, artwork, lyrics).
  - Duplicate detection by SHA-1, grouping of alternate formats, and detection of copy-pasted tags.
  - Track editing with a metadata lock, user management and import logs.
- **Security:** server-side authorization for every action, private playlists, path-traversal-safe media serving, security headers, and an `aftertone:doctor` command that checks readiness before going public.

## Tech stack

| Layer | Tools |
|---|---|
| Backend | PHP 8.2+, Laravel 12, MySQL / MariaDB |
| Frontend | Blade, vanilla JavaScript (no build step), CSS |
| Audio | getID3 for metadata, Web Audio API, Media Session API |
| Integrations | YouTube IFrame Player API + Data API v3 |
| Tooling | PHPUnit feature tests, Artisan commands, Cloudflare Tunnel launcher for Windows |

## Run locally

```bash
composer install
cp .env.example .env          # set DB_* for your MySQL database
php artisan key:generate
php artisan migrate
php artisan aftertone:scan     # imports audio from storage/app/music
php artisan aftertone:make-admin
php artisan serve
```

Put your own audio files in `storage/app/music/` (one folder per album works best). Original files are only read and are never modified, moved or renamed.

### Useful commands

| Command | What it does |
|---|---|
| `php artisan aftertone:scan [folder] [--refresh]` | Import new songs; `--refresh` re-reads tags of imported songs |
| `php artisan aftertone:make-admin` | Create an administrator |
| `php artisan aftertone:reset-password {email}` | Set a new password from the server |
| `php artisan aftertone:doctor --public` | Security and readiness checks before deployment |
| `php artisan test` | Run the test suite |

## Deployment

The live demo runs on shared Linux hosting (Apache + MariaDB + HTTPS) with the web root pointed at `public/`. For a full setup guide in Indonesian, including shared hosting and the one-click Cloudflare Tunnel launcher, see [docs/PANDUAN-ID.md](docs/PANDUAN-ID.md) and [docs/CLOUDFLARE-SETUP.md](docs/CLOUDFLARE-SETUP.md).

## Author

**Arsyandiaz Vito Febrian** · [GitHub](https://github.com/ArsyandiazVito) · [itch.io](https://arsyandiazvito.itch.io) · [YouTube: Dropout Radio](https://www.youtube.com/@DropoutRadioID)

Music is not included in this repository.
