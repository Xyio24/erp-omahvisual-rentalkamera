# Setup Pengembangan Lokal di Windows

Panduan menyiapkan PC Windows untuk mengembangkan ERP Omah Visual Kamera, termasuk menjalankan Claude Code di proyek ini.
Versi mengikuti server produksi: PHP 8.5, Laravel 13, Node 22+, Vite 8. PhpSpreadsheet (impor & mutasi rekening) butuh ekstensi `zip`, `gd`, `xml`.

## 1. Install program

Di PowerShell:

```powershell
winget install --id Git.Git -e
winget install --id GitHub.cli -e
winget install --id OpenJS.NodeJS.LTS -e
winget install --id Microsoft.VisualStudioCode -e
```

Lalu:

- **Laravel Herd for Windows**: unduh dari https://herd.laravel.com/windows. Berisi PHP, Composer, dan ekstensi yang dibutuhkan. Buka Herd → **PHP** → pilih **PHP 8.5**.
- **Claude Code**:
  ```powershell
  irm https://claude.ai/install.ps1 | iex
  ```
  Claude Code di Windows memakai Git Bash (terpasang bersama Git).

Aktifkan **Developer Mode** (Settings → System → For developers). Tanpa ini `php artisan storage:link` gagal membuat symlink.

## 2. Cek instalasi

Tutup lalu buka lagi PowerShell:

```powershell
php -v          # 8.5.x
php -m | findstr /i "zip gd intl mbstring pdo_sqlite pdo_mysql fileinfo"
composer -V
node -v         # 22.x atau lebih baru
git --version
gh --version
claude --version
```

Semua ekstensi di baris kedua harus muncul.

## 3. Git & GitHub

```powershell
git config --global user.name "<nama>"
git config --global user.email "<email GitHub>"
git config --global core.autocrlf false
gh auth login        # GitHub.com → HTTPS → login lewat browser
```

`core.autocrlf false` wajib: repo memakai akhiran baris LF (`.gitattributes`), jangan diubah ke CRLF.

## 4. Ambil kode & jalankan

Simpan di folder tanpa spasi dan di luar OneDrive, misalnya `C:\Projects`.

```powershell
mkdir C:\Projects; cd C:\Projects
git clone https://github.com/Xyio24/erp-omahvisual-rentalkamera.git
cd erp-omahvisual-rentalkamera
copy .env.example .env
```

Di `.env`, pakai SQLite untuk lokal: set `DB_CONNECTION=sqlite` dan hapus baris `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`. Lalu:

```powershell
New-Item database\database.sqlite -ItemType File
composer install
php artisan key:generate
php artisan migrate --seed      # catat akun owner yang tercetak
php artisan storage:link
npm install
composer run dev                # http://localhost:8000
```

Bila `composer run dev` bermasalah di Windows, jalankan terpisah: `php artisan serve` dan `npm run dev` di dua jendela.

Cek dengan test:

```powershell
php artisan test --compact
```

## 5. Akses deploy ke server (opsional)

Server `10.5.5.34` hanya bisa dijangkau dari jaringan internal. Buat kunci SSH khusus PC ini dan minta didaftarkan ke `authorized_keys` server:

```powershell
ssh-keygen -t ed25519 -C "pc-windows-omahvisual"
type $env:USERPROFILE\.ssh\id_ed25519.pub
```

Bagikan hanya baris `.pub` (kunci publik). Jangan pernah menyalin kunci privat dari komputer lain. Cek akses: `ssh root@10.5.5.34 "hostname"`. Langkah update server ada di `DEPLOY.md`.

## 6. Catatan untuk Claude Code

- Aturan kode proyek ada di `CLAUDE.md`; prosedur deploy dan impor di `DEPLOY.md`.
- Catatan keputusan proyek (memory Claude) **tidak ada di repo** karena berisi link data bisnis. Salin manual dari komputer lama: jalankan `claude` sekali di folder proyek, lalu taruh file memory ke `%USERPROFILE%\.claude\projects\<folder-proyek>\memory\`.

## Yang tidak boleh ada di PC / repo

- Data asli (customer, invoice, aset) hanya ada di database server. Database lokal berisi data seeder saja.
- `.env` server dan password database tidak disalin.
- File `.xlsx`, `.csv`, `.sql` jangan disimpan di folder proyek: repo ini public.
