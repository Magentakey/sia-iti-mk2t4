## Prasyarat

- PHP dengan ekstensi `pdo_pgsql` dan `pgsql` aktif (cek dengan `php -m`)
- Composer
- PostgreSQL di komputer lokal (port 5432)
- Node.js 20 atau lebih baru (untuk frontend)

## Menjalankan di lokal

### 1. Database

Buka psql sebagai `postgres`, lalu jalankan:

```sql
CREATE USER sia WITH PASSWORD 'pw';
CREATE DATABASE sia OWNER sia;
CREATE DATABASE sia_test OWNER sia;
```

Password `pw` hanya untuk pengembangan lokal. Nilainya sama dengan yang dipakai CI.

### 2. Backend

```
cd backend
composer install
copy .env.example .env
php artisan key:generate
php artisan migrate:fresh --seed
php artisan serve
```

(Linux atau macOS: gunakan `cp .env.example .env`.)

API berjalan di `http://127.0.0.1:8000/api/v1`. Cek di `/health-check`, responsnya berisi `"success": true`.

### 3. Frontend

Buka terminal baru:

```
cd frontend
npm install
copy .env.example .env
npm run dev
```

Aplikasi berjalan di `http://localhost:5173`. Variabel `VITE_API_BASE_URL` di `frontend/.env` menunjuk ke API (bawaan: `http://127.0.0.1:8000/api/v1`). Restart `npm run dev` setelah mengubah `.env`. Backend harus sudah berjalan sebelum login dicoba.

### Akun contoh

Dibuat oleh seeder, semuanya berpassword `password` (hanya untuk lokal):

| Username | Role |
|---|---|
| `admin` | Admin |
| `stafakademik` | Staf Akademik |
| `stafprodi` | Staf Prodi |
| `pimpinan` | Pimpinan |
| `dosen01` | Dosen |
| `mahasiswa01` | Mahasiswa |

### Mock API (untuk FE tanpa backend)

Kontrak API ada di `docs/openapi.yaml`. Untuk menjalankan mock:

```
npx @stoplight/prism-cli mock docs/openapi.yaml
```

Mock berjalan di `http://127.0.0.1:4010` (tanpa awalan `/api/v1`) dan mewajibkan header `Authorization: Bearer apa-saja` pada endpoint yang butuh login. Untuk memeriksa kontrak: `npx @redocly/cli lint docs/openapi.yaml`.

### Masalah umum

- **`could not find driver`**: aktifkan `pdo_pgsql` dan `pgsql` di `php.ini`, lalu buka terminal baru.
- **`password authentication failed`**: password user `sia` di PostgreSQL harus sama dengan `DB_PASSWORD` di `backend/.env`.
- **Login dari browser gagal (CORS)**: pastikan frontend dibuka lewat `http://localhost:5173` atau `http://127.0.0.1:5173`, dan jalankan `php artisan config:clear` setelah mengubah `backend/config/cors.php`.
- **`Failed to fetch` di halaman login**: `php artisan serve` belum berjalan, atau `VITE_API_BASE_URL` salah.