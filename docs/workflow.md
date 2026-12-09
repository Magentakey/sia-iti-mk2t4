# Alur kerja

## Git
- Satu cabang per pekerjaan dari `main`: `feat/<id>-<nama>`, `fix/<nama>`, `docs/<nama>`, `chore/<nama>`. Contoh: `feat/mst-01-master-data`.
- Commit pendek dengan awalan `feat:`, `fix:`, `docs:`, `chore:`, `test:`.
- Buka PR ke `main`. Merge hanya kalau CI hijau dan checklist PR terisi.
- Jangan commit `.env`, rahasia, atau `node_modules`. Cek `git status` sebelum `git add`.

## CI (GitHub Actions)
Backend: `pint --test` dan `php artisan test` (PostgreSQL 16). Frontend (`.github/workflows/frontend.yml`, jalan bila `frontend/` berubah): `npm ci`, `npm run lint`, `npm run build` (Node 22). Peringatan lint tidak menggagalkan job, hanya error.

## Perintah harian
```
cd backend
php artisan migrate:fresh --seed
php artisan serve
php artisan test
php artisan test --group=stride
./vendor/bin/pint

cd frontend
copy .env.example .env
npm install
npm run dev
npm run build
npm run lint
```
Mock API: `npx prism mock docs/openapi.yaml` lalu `VITE_API_BASE_URL=http://127.0.0.1:4010`. Setelah mengubah `.env`, restart `npm run dev`.

## Definisi selesai (DoD)
Sebuah pekerjaan selesai kalau semuanya terpenuhi:
1. Sesuai kontrak `openapi.yaml` (ubah kontrak lebih dulu kalau berbeda).
2. Ada uji fungsi dan uji keamanan STRIDE yang relevan, semuanya lulus.
3. `pint --test`, `php artisan test`, `npm run build`, `npm run lint` lulus.
4. Dicoba manual di lokal (backend asli, bukan hanya mock).
5. Checklist STRIDE di PR terisi (`docs/stride.md`).
6. Entri ditambahkan di `CHANGELOG.md`.

## Changelog
`CHANGELOG.md` di root, terbaru di atas. Format entri:

```
### 14:05 10/12/2026 · v1.6.0 · Judul singkat
- Perubahan (satu baris per hal), sebut ID pekerjaan dan nomor PR.
- Status: belum diuji | diuji manual | merged ke main, CI hijau
```
Versi: MINOR naik untuk fitur baru, PATCH untuk perbaikan, MAJOR hanya untuk perubahan kontrak yang memutus klien. Waktu dalam WIB. Status "belum diuji" diganti setelah tim mencoba. Entri yang belum merge ada di bagian "Belum dirilis".

## Timeline
Timeline pengerjaan adalah patokan. Pekerjaan boleh bergeser, milestone akhir minggu yang dijaga. Pekerjaan baru yang muncul ditambahkan ke daftar kerja tim saat berjalan, tanpa membuat dokumen timeline baru.
