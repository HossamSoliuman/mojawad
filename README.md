<p align="center">
  <img src="https://img.shields.io/badge/Laravel-12.x-FF2D20?style=for-the-badge&logo=laravel&logoColor=white" alt="Laravel 12">
  <img src="https://img.shields.io/badge/Livewire-4.x-FB70A9?style=for-the-badge&logo=livewire&logoColor=white" alt="Livewire 4">
  <img src="https://img.shields.io/badge/PHP-8.2+-777BB4?style=for-the-badge&logo=php&logoColor=white" alt="PHP 8.2+">
  <img src="https://img.shields.io/badge/TailwindCSS-4.x-06B6D4?style=for-the-badge&logo=tailwindcss&logoColor=white" alt="Tailwind CSS 4">
  <img src="https://img.shields.io/badge/License-MIT-green?style=for-the-badge" alt="MIT License">
</p>

<h1 align="center">Mojawad — منصة التلاوات القرآنية</h1>

<p align="center">
  A web platform for streaming and downloading Quran recitations (Tilawat), with a content pipeline that turns them into branded videos and shorts.
</p>

---

## Features

### Listeners

- Qaris, Tilawat, Surahs and Collections — browse by reciter, by surah or by curated collection
- Persistent player — playback keeps going while navigating between pages
- Live search across Qaris and Tilawat
- Downloads with rate limiting
- Likes, saved library, followed Qaris and watch history, synced from the browser to the account on sign-in
- Profile dashboard with listening stats
- Next prayer time chip on the home page
- Podcast RSS feed at `/podcast/feed.xml`
- Arabic and English interface

### Admin and creators

- Qari, Tilawa, Collection and User management, with bulk edit and a chunked audio uploader
- Studio — import recitations from YouTube links or audio files (yt-dlp + ffmpeg)
- Review queue — reviewers approve or reject Tilawat before they go public
- Publishing Factory and Production — audio mastering, ayah range detection, branded covers and videos
- Clip editor — short vertical videos cut from a Tilawa
- Auto shorts — mosque-background shorts with the recited ayat burned in as subtitles, aligned to the Uthmani text
- Social — YouTube and Facebook copy kits, Facebook post campaigns and posters
- Reports

---

## Tech Stack

| Layer    | Technology                                   |
|----------|----------------------------------------------|
| Backend  | Laravel 12 (PHP 8.2+)                        |
| Frontend | Livewire 4, Blade, Alpine, Tailwind CSS 4, Vite |
| Database | SQLite or MySQL                              |
| Roles    | `spatie/laravel-permission`                  |
| Queue    | Database driver                              |
| Media    | ffmpeg, yt-dlp, Browsershot (Node + Chrome)  |
| Speech   | Gemini transcription (ayah detection, subtitles) |
| Testing  | Pest 3                                       |

---

## Getting Started

### Prerequisites

- PHP 8.2+ and Composer
- Node.js 18+ and npm
- SQLite or MySQL/MariaDB
- ffmpeg and yt-dlp on the path (or set `FFMPEG_PATH` and `YTDLP_PATH`)
- Google Chrome for cover rendering (or set `COVER_DRIVER=ffmpeg`)

### Installation

```bash
git clone https://github.com/HossamSoliuman/mojawad.git
cd mojawad
composer run setup
php artisan storage:link
php artisan db:seed
```

`composer run setup` installs dependencies, creates `.env`, generates the key, runs migrations and builds the assets.

---

## Running Locally

```bash
composer run dev
```

This starts the web server, a queue worker and Vite together. Imports, mastering, rendering and auto shorts all run on the queue, so keep the worker running.

The scheduler cleans temporary uploads hourly. In production add a cron entry for `php artisan schedule:run` every minute.

---

## Environment Configuration

Beyond the standard Laravel values, these keys enable the media and publishing features:

```dotenv
FFMPEG_PATH=ffmpeg
YTDLP_PATH=yt-dlp

ASR_DRIVER=gemini
GEMINI_API_KEY=

COVER_DRIVER=browsershot
BROWSERSHOT_CHROME_PATH=

YOUTUBE_CLIENT_ID=
YOUTUBE_CLIENT_SECRET=
YOUTUBE_REFRESH_TOKEN=

FACEBOOK_PAGE_ID=
FACEBOOK_PAGE_TOKEN=

PODCAST_EMAIL=
```

See `.env.example` for the full list.

---

## Roles

| Role       | Access                                                     |
|------------|------------------------------------------------------------|
| `admin`    | Everything, including user and role management            |
| `creator`  | Content, Studio, publishing, clips and shorts             |
| `reviewer` | Review queue and review history                           |
| `user`     | Likes, saves, follows, history and profile                |
| (guest)    | Browse, search, stream and download                       |

Assign a role:

```bash
php artisan tinker
>>> \App\Models\User::find(1)->assignRole('admin');
```

---

## Artisan Commands

| Command                       | Purpose                                          |
|-------------------------------|--------------------------------------------------|
| `clips:auto-shorts`           | Queue auto shorts for a Qari                     |
| `tilawa:update-durations`     | Recalculate audio durations                      |
| `tilawat:organize-storage`    | Move audio files into the storage layout (`--dry-run` to preview) |
| `uploads:clean-tmp`           | Delete expired temporary uploads                 |
| `quran:download` / `quran:select` / `quran:rename` | Import and tidy archive.org collections |
| `facebook:check` / `facebook:test-post` / `facebook:publish-due` | Facebook page checks and posting |

---

## Testing

```bash
composer run test
```

---

## License

This project is open-sourced under the [MIT License](https://opensource.org/licenses/MIT).
