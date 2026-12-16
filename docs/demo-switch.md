# Pindah akun untuk demo (fitur sementara)

Ikon pindah akun di topbar (di sebelah lonceng) berpindah antar akun demo tanpa login ulang. Fitur ini **melewati
password dan kode login**, jadi hanya untuk demo dan harus dimatikan atau dihapus sesudahnya.

## Pengaman
- **Mati secara bawaan.** Selama `DEMO_ACCOUNT_SWITCH` bukan `true`, `GET /demo/accounts` dan `POST /demo/switch`
  dijawab 404 dan ikon tidak tampil.
- **Daftar putih akun demo** di `backend/config/demo.php`: pemanggil dan tujuan harus ada di daftar itu (20 akun bawaan
  seeder). Akun lain yang dibuat sendiri tidak pernah bisa menjadi asal maupun tujuan.
- **Sesi akun asal dicabut** saat berpindah, jadi tidak ada sesi ganda yang menumpuk.
- **Tercatat di audit log** sebagai `demo.switch` (pelaku, asal, tujuan).
- Dibatasi 30 permintaan per menit.

## Menyalakan untuk demo
1. Di `backend/.env` isi `DEMO_ACCOUNT_SWITCH=true`.
2. Jalankan `php artisan config:clear` (dan `php artisan config:cache` bila memakai cache konfigurasi).
3. Pastikan data demo ada (`php artisan db:seed --class=DemoSeeder`; hanya akun yang ada di database yang tampil).
4. Login sebagai salah satu akun demo. Ikon pindah akun muncul di topbar.

## Mematikan setelah demo
Isi `DEMO_ACCOUNT_SWITCH=false` (atau hapus barisnya), lalu `php artisan config:clear`. Itu cukup untuk menutupnya.

## Menghapus fitur ini
Semua kode terpisah dari modul lain:
- Hapus `backend/app/Http/Controllers/DemoSwitchController.php`, `backend/config/demo.php`,
  `backend/tests/Feature/DemoSwitchTest.php`, `frontend/src/components/DemoSwitcher.jsx`, dan berkas ini.
- `backend/routes/api.php`: hapus tiga baris bertanda "FITUR SEMENTARA DEMO" dan `use ...DemoSwitchController`.
- `backend/tests/Feature/AuthorizationTest.php`: hapus dua entri `demo` dari `LOGIN_ONLY`.
- `frontend/src/layout/AppShell.jsx`: hapus `import DemoSwitcher` dan `<DemoSwitcher />`.
- `backend/.env.example`: hapus baris `DEMO_ACCOUNT_SWITCH`.
- `docs/openapi.yaml`: hapus path `/demo/accounts` dan `/demo/switch`. Tidak ada migrasi yang perlu dibatalkan.
