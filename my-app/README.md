<div align="center">

<img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="340" alt="Laravel">

# SIM INVENTARIS — Backend

**REST API untuk Sistem Informasi Manajemen Inventaris**

Backend Laravel untuk mengelola data inventaris, transaksi stok, pengguna, dan laporan melalui API.

<br>

![Laravel](https://img.shields.io/badge/Laravel-13-FF2D20?style=for-the-badge&logo=laravel&logoColor=white)
![PHP](https://img.shields.io/badge/PHP-Backend-777BB4?style=for-the-badge&logo=php&logoColor=white)
![SQLite](https://img.shields.io/badge/SQLite-Database-003B57?style=for-the-badge&logo=sqlite&logoColor=white)
![Docker](https://img.shields.io/badge/Docker-Container-2496ED?style=for-the-badge&logo=docker&logoColor=white)

[Dokumentasi Laravel](https://laravel.com/docs) · [Instalasi](#-instalasi) · [Docker](#-menjalankan-dengan-docker)

</div>

---

## 📌 Tentang Proyek

Repository ini berisi bagian **backend** dari SIM Inventaris, aplikasi pengelolaan inventaris berbasis web. Backend dibangun menggunakan Laravel 13 untuk menangani proses bisnis, pengelolaan database, dan penyediaan API bagi frontend.

Arsitektur aplikasi memisahkan frontend dan backend agar pengembangan serta deployment setiap layanan dapat dilakukan secara fleksibel.

## ✨ Fitur Utama

| Modul | Keterangan |
|---|---|
| Dashboard | Ringkasan informasi inventaris |
| Produk | Pengelolaan data produk dan stok |
| Kategori | Pengelompokan produk |
| Supplier | Pengelolaan data pemasok |
| Transaksi | Pencatatan aktivitas stok |
| Laporan | Rekap dan informasi inventaris |
| Pengguna & Role | Pengaturan pengguna dan hak akses |

## 🧰 Tech Stack

| Teknologi | Fungsi |
|---|---|
| **Laravel 13** | Framework backend dan REST API |
| **PHP** | Bahasa pemrograman |
| **SQLite** | Database |
| **Docker** | Containerisasi aplikasi |
| **Nginx** | Web server |
| **Supervisor** | Pengelolaan proses di container |

## 🗂️ Struktur Direktori

```text
backend/
├── app/
│   ├── Http/
│   │   ├── Controllers/
│   │   └── Middleware/
│   └── Models/
├── bootstrap/
├── config/
├── database/
│   ├── migrations/
│   ├── seeders/
│   └── database.sqlite
├── docker/
│   ├── entrypoint.sh
│   ├── nginx.conf
│   └── supervisord.conf
├── entrypoint.d/
├── routes/
│   └── api.php
├── Dockerfile
├── artisan
├── composer.json
└── .env.example
```

*Struktur di atas merupakan gambaran direktori utama dan dapat berbeda mengikuti implementasi repository.*

## ⚙️ Persyaratan

**Menjalankan secara lokal**
- PHP yang kompatibel dengan Laravel 13
- Composer
- SQLite
- Ekstensi PHP yang dibutuhkan Laravel

**Menjalankan dengan container**
- Docker
- Docker Compose

## 🚀 Instalasi

### 1. Clone repository

```bash
git clone https://github.com/USERNAME/REPOSITORY.git
cd REPOSITORY
```

Jika backend berada di dalam monorepo:

```bash
cd backend
```

### 2. Instal dependency

```bash
composer install
```

### 3. Siapkan environment

```bash
cp .env.example .env
php artisan key:generate
```

Sesuaikan konfigurasi database pada file `.env`. Untuk SQLite, contohnya:

```env
DB_CONNECTION=sqlite
DB_DATABASE=/absolute/path/to/database/database.sqlite
```

Buat file database jika belum tersedia:

```bash
touch database/database.sqlite
```

### 4. Jalankan migration dan seeder

```bash
php artisan migrate --seed
```

### 5. Jalankan aplikasi

```bash
php artisan serve
```

Backend secara default tersedia di `http://127.0.0.1:8000`.

## 🐳 Menjalankan dengan Docker

Jalankan perintah dari direktori yang berisi file `docker-compose.yml`:

```bash
docker compose up -d --build
```

Periksa status container:

```bash
docker compose ps
```

Lihat log backend:

```bash
docker compose logs -f backend
```

Hentikan layanan:

```bash
docker compose down
```

> Pastikan konfigurasi environment, volume database SQLite, dan Docker network sudah sesuai dengan konfigurasi Compose proyek.

## 🔌 API

Definisi endpoint API berada di:

```text
routes/api.php
```

Untuk melihat seluruh route yang terdaftar:

```bash
php artisan route:list
```

Endpoint aplikasi mencakup modul inventaris seperti produk, kategori, supplier, transaksi, laporan, pengguna, dan stok.

## 🧪 Testing dan Maintenance

Jalankan pengujian:

```bash
php artisan test
```

Bersihkan cache aplikasi:

```bash
php artisan optimize:clear
```

## 🔐 Keamanan

- Jangan mengunggah file `.env` ke repository publik.
- Hindari menyimpan password, token, atau kredensial di source code.
- Gunakan konfigurasi environment khusus untuk production.
- Pastikan permission direktori `storage`, `bootstrap/cache`, dan file database sudah sesuai.
- Gunakan HTTPS ketika aplikasi dipublikasikan.

## 🤝 Kontribusi

1. Fork repository.
2. Buat branch baru untuk perubahan.
3. Lakukan perubahan dan pengujian.
4. Commit dengan pesan yang jelas.
5. Ajukan Pull Request.

## 📚 Referensi

- [Laravel Documentation](https://laravel.com/docs)
- [Laravel Deployment](https://laravel.com/docs/deployment)
- [Docker Documentation](https://docs.docker.com/)
- [SQLite Documentation](https://www.sqlite.org/docs.html)

## 👨‍💻 Pengembang

**Nama:** Nama Pengembang  
**GitHub:** [@akbarachdev-coder](https://github.com/akbarachdev-coder)

---

<div align="center">

Dikembangkan sebagai bagian dari proyek **Sistem Informasi Manajemen Inventaris**.

**Built with Laravel. Powered by good ideas.**

</div>
