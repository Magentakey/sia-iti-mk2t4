# SIA ITI

Sistem Informasi Akademik, proyek tim T4. Backend memakai Laravel dan PostgreSQL, frontend memakai React + Vite, keduanya dalam satu repo.

## Struktur repo

- `backend/`: API Laravel
- `frontend/`: aplikasi React + Vite
- `.github/workflows/`: CI

## Prasyarat (backend)

- PHP (versi yang diminta Composer saat `composer install`) dengan ekstensi `pdo_pgsql` dan `pgsql` aktif. Cek dengan `php -m`.
- Composer
- PostgreSQL terpasang di komputer lokal (port 5432)

## Setup backend

1. Buat user dan database. Buka psql sebagai `postgres`, lalu jalankan:

```sql
CREATE USER sia WITH PASSWORD 'pw';
CREATE DATABASE sia OWNER sia;
CREATE DATABASE sia_test OWNER sia;
```

2. Pasang dan jalankan:

```
cd backend
composer install
copy .env.example .env
php artisan key:generate
php artisan migrate
php artisan serve
```

(Linux atau macOS: gunakan `cp .env.example .env`.)

3. Cek di `http://127.0.0.1:8000/api/v1/health-check`. Respons yang benar berisi `"success": true`.

## Test dan lint

```
php artisan test
vendor\bin\pint --test
```

Jalankan `vendor\bin\pint` (tanpa `--test`) untuk merapikan kode sebelum commit. CI akan gagal kalau lint belum lolos.

## Format respons API

Semua endpoint berada di bawah `/api/v1` dan memakai bentuk yang sama:

```json
{
  "success": true,
  "code": 200,
  "message": "OK",
  "data": {},
  "meta": null,
  "error": null
}
```

Saat gagal, `success` bernilai `false`, `data` bernilai `null`, dan `error` berisi `type` serta `details`.

## Alur kerja tim

- Satu fitur satu branch, dari `main`: `feat/<id-timeline>-<nama>`, misalnya `feat/fnd-01-scaffold-backend`.
- Pesan commit: `feat(backend): ...`, `fix(frontend): ...`, `docs: ...`, dan seterusnya.
- Sebelum membuka PR: jalankan `vendor\bin\pint` dan `php artisan test`.
- PR digabung ke `main` setelah CI hijau dan ada minimal satu review.
- Jangan commit file `.env`, folder `vendor`, atau data pribadi.

## Standar dari tim lintas

Standar environment dan CI/CD dari T6, serta test plan dan format bug report dari T8, dicatat di bagian ini setelah disepakati.