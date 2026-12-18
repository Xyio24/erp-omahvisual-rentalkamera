# Deploy ke Server Ubuntu 26.04

Panduan memasang Omah Visual Kamera ERP di server Ubuntu 26.04 dengan Nginx, PHP-FPM, dan MySQL.

- Folder aplikasi: `/var/www/erp-omahvisual-rentalkamera`
- Folder yang dibuka web: `/var/www/erp-omahvisual-rentalkamera/public`
- Contoh domain: `erp.omahvisual.com` (ganti dengan domain Anda)

Semua perintah dijalankan sebagai `root` (atau pakai `sudo`).

---

## 1. Siapkan server

```sh
apt update && apt upgrade -y
apt install -y git unzip curl nginx mysql-server \
  php-fpm php-cli php-mysql php-xml php-mbstring php-curl php-zip php-gd php-intl php-bcmath

php -v        # harus 8.3 atau lebih baru
```

Pasang Composer:

```sh
curl -sS https://getcomposer.org/installer | php -- --install-dir=/usr/local/bin --filename=composer
```

Pasang Node.js 22 (dibutuhkan hanya untuk build CSS/JS):

```sh
apt install -y nodejs npm
node -v       # harus 22.12 atau lebih baru
```

Jika versinya lebih rendah, pakai NodeSource:

```sh
curl -fsSL https://deb.nodesource.com/setup_22.x | bash - && apt install -y nodejs
```

## 2. Firewall

```sh
ufw allow OpenSSH
ufw allow 'Nginx Full'
ufw enable
```

MySQL (port 3306) **tidak** dibuka ke internet.

## 3. Database

```sh
mysql_secure_installation
mysql
```

Di dalam MySQL (ganti `PASSWORD_KUAT` dengan password acak yang panjang):

```sql
CREATE DATABASE omah_visual_erp CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'omahvisual'@'localhost' IDENTIFIED BY 'PASSWORD_KUAT';
GRANT ALL PRIVILEGES ON omah_visual_erp.* TO 'omahvisual'@'localhost';
FLUSH PRIVILEGES;
EXIT;
```

## 4. Ambil kode

```sh
cd /var/www
git clone https://github.com/Xyio24/erp-omahvisual-rentalkamera.git
cd erp-omahvisual-rentalkamera

composer install --no-dev --optimize-autoloader
npm ci && npm run build
```

## 5. Konfigurasi `.env`

```sh
cp .env.example .env
php artisan key:generate
nano .env
```

Ubah baris berikut:

```ini
APP_ENV=production
APP_DEBUG=false
APP_URL=https://erp.omahvisual.com

LOG_LEVEL=warning

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=omah_visual_erp
DB_USERNAME=omahvisual
DB_PASSWORD=PASSWORD_KUAT

SESSION_ENCRYPT=true
SESSION_SECURE_COOKIE=true

ERP_OWNER_EMAIL=email-owner@domain-anda.com
ERP_OWNER_PASSWORD=
```

> `APP_DEBUG=false` wajib di server. Jika `true`, pesan error bisa menampilkan isi `.env` (termasuk password database) ke pengunjung.

Kunci file `.env` agar hanya bisa dibaca server:

```sh
chown root:www-data .env
chmod 640 .env
```

## 6. Isi database

```sh
php artisan migrate --seed --force
```

Jika `ERP_OWNER_PASSWORD` dikosongkan, terminal akan menampilkan password owner yang dibuat acak. **Catat sekali itu**, lalu login dan ganti di menu Pengguna. Setelah itu hapus nilai `ERP_OWNER_PASSWORD` dari `.env` jika tadi diisi.

## 7. Izin folder dan cache

```sh
php artisan storage:link
chown -R www-data:www-data storage bootstrap/cache
chmod -R 775 storage bootstrap/cache

php artisan optimize
```

## 8. Nginx

Buat file `/etc/nginx/sites-available/omahvisual`:

```nginx
server {
    listen 80;
    server_name erp.omahvisual.com;
    root /var/www/erp-omahvisual-rentalkamera/public;
    index index.php;

    client_max_body_size 20M;   # untuk upload file impor & foto nota

    add_header X-Frame-Options "SAMEORIGIN";
    add_header X-Content-Type-Options "nosniff";

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
    }

    location ~ /\.(?!well-known).* {
        deny all;
    }
}
```

Aktifkan:

```sh
ln -s /etc/nginx/sites-available/omahvisual /etc/nginx/sites-enabled/
rm -f /etc/nginx/sites-enabled/default
nginx -t && systemctl reload nginx
```

Naikkan batas upload PHP agar sama dengan Nginx (file `.xlsx` impor bisa besar):

```sh
PHPINI=$(php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;')
sed -i 's/^upload_max_filesize.*/upload_max_filesize = 20M/; s/^post_max_size.*/post_max_size = 20M/' /etc/php/$PHPINI/fpm/php.ini
systemctl restart php$PHPINI-fpm
```

## 9. HTTPS (Let's Encrypt)

Arahkan DNS domain ke IP server terlebih dahulu, lalu:

```sh
apt install -y certbot python3-certbot-nginx
certbot --nginx -d erp.omahvisual.com
```

Sertifikat diperpanjang otomatis.

## 10. Backup database harian

```sh
mkdir -p /var/backups/omahvisual && chmod 700 /var/backups/omahvisual
crontab -e
```

Tambahkan (backup jam 02:00, simpan 30 hari):

```cron
0 2 * * * mysqldump --single-transaction omah_visual_erp | gzip > /var/backups/omahvisual/erp-$(date +\%F).sql.gz && find /var/backups/omahvisual -name '*.sql.gz' -mtime +30 -delete
```

Salin file backup secara berkala ke tempat lain (Google Drive, komputer kantor). Backup yang hanya ada di server yang sama tidak menolong bila servernya rusak.

## 11. Scheduler Laravel

Booking online yang belum dibayar sampai batas waktunya dibatalkan otomatis oleh scheduler. Jalankan tiap menit sebagai `www-data`:

```sh
echo '* * * * * www-data cd /var/www/erp-omahvisual-rentalkamera && php artisan schedule:run >> /dev/null 2>&1' > /etc/cron.d/omahvisual-scheduler
chmod 644 /etc/cron.d/omahvisual-scheduler
```

---

## Update aplikasi (setiap ada perubahan di GitHub)

```sh
cd /var/www/erp-omahvisual-rentalkamera
php artisan down
git pull
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan migrate --force
php artisan optimize
chown -R www-data:www-data storage bootstrap/cache
php artisan up
```

## Impor data spreadsheet

Tidak ada menu impor di aplikasi. Data dari spreadsheet lama diimpor oleh admin teknis: file diunggah sementara ke folder `mktemp -d` milik `www-data` (chmod 700) di luar folder aplikasi, dijalankan dengan `sudo -u www-data php artisan erp:import <file>`, lalu folder sementara dihapus. File spreadsheet **jangan** disimpan di folder repository, karena repo ini public.

## Data yang tidak boleh masuk GitHub

Repo ini public. Hal berikut sudah diabaikan oleh `.gitignore` dan harus tetap di server saja:

| Data | Lokasi |
|---|---|
| Password database, APP_KEY | `.env` |
| Data transaksi, customer, aset | database MySQL |
| Foto nota & bukti GA | `storage/app/public` |
| File spreadsheet impor | jangan disimpan di folder project |
| Backup database | `/var/backups/omahvisual` |

Sebelum `git push` dari komputer lokal, cek dulu dengan `git status` bahwa tidak ada file `.env`, `.xlsx`, `.csv`, atau `.sql` yang ikut.

---

## Server produksi saat ini (di belakang Nginx Proxy Manager)

| | |
|---|---|
| Server aplikasi | `10.5.5.34` (Ubuntu 26.04, PHP 8.5, MySQL 8.4, Nginx) |
| Folder | `/var/www/erp-omahvisual-rentalkamera` |
| Domain | `https://rentalkamera.omahvisual.com` (DNS lewat Cloudflare) |
| HTTPS | Ditangani Nginx Proxy Manager; server aplikasi hanya HTTP port 80 |
| Backup | `/etc/cron.d/omahvisual-backup` → `/var/backups/omahvisual` jam 02:00, simpan 30 hari |
| Scheduler | `/etc/cron.d/omahvisual-scheduler` → `php artisan schedule:run` tiap menit sebagai www-data |
| Firewall | `ufw`: SSH terbuka, port 80 hanya dari jaringan internal |

Perbedaan dari panduan di atas: **lewati langkah 9 (Certbot)**. Di server aplikasi `APP_URL=https://rentalkamera.omahvisual.com` dan `SESSION_SECURE_COOKIE=true`, sehingga semua link memakai https dan login hanya bekerja lewat domain (bukan lewat `http://10.5.5.34`).

Pengaturan Proxy Host di Nginx Proxy Manager:

- Domain Names: `rentalkamera.omahvisual.com`
- Scheme `http`, Forward Hostname/IP `10.5.5.34`, Forward Port `80`
- Block Common Exploits: aktif
- Tab SSL: minta sertifikat Let's Encrypt (atau pakai Cloudflare Origin Certificate), aktifkan Force SSL & HTTP/2
- Tab Advanced (agar upload file impor tidak ditolak): `client_max_body_size 20M;`

Jika IP Nginx Proxy Manager sudah pasti, batasi firewall hanya untuk IP itu:

```sh
ufw allow from IP_NPM to any port 80 proto tcp
ufw status numbered        # lalu hapus aturan port 80 lainnya: ufw delete <nomor>
```
