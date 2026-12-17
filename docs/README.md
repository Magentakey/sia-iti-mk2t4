# Dokumentasi kerja SIA ITI Tim 4

Folder ini berisi catatan singkat untuk tim dan AI supaya keputusan yang sama tidak dibahas ulang.
Rancangan lengkap (kebutuhan, alur, desain sistem) ada di Claude Doc "Perancangan Sistem Informasi Akademik (SIA)"; file di sini adalah ringkasan kerja, bukan penggantinya.
Kalau file di sini berbeda dengan rancangan, rancangan yang benar. Perbaiki file ini.

| File | Isi | Baca saat |
|---|---|---|
| `openapi.yaml` | Kontrak API v1 (sumber kebenaran bentuk request dan respons) | Membuat atau memakai endpoint |
| `api-conventions.md` | Format respons, kode, ID, paginasi, autentikasi, role | Menulis controller atau klien API |
| `domain.md` | Role, relasi, aturan akademik ringkas | Menulis aturan bisnis |
| `styleguide.md` | Token Figma, komponen UI, gaya kode, aksesibilitas | Menulis UI atau kode |
| `rbac.md` | Matriks izin per role, aturan default tolak, audit log | Menambah endpoint, role, atau pencatatan audit |
| `stride.md` | QA keamanan metode STRIDE: ancaman, kontrol, status, checklist, bukti | Setiap fitur, setiap PR |
| `demo-data.md` | Akun dan skenario data demo lokal | Uji manual di browser |
| `panduan-demo/panduan-demo-sia.pdf` | Panduan demo browser (PDF, bertangkapan layar): persiapan, akun, alur per modul, rundown, reset, asumsi | Menyiapkan atau membawakan demo |
| `letters-signing.md` | QR dan tanda tangan digital surat: cara kerja, kunci, verifikasi publik | Mengubah modul surat atau menyalakan QR di server |
| `registrasi-ulang-draf.md` | Rancangan registrasi ulang penuh (belum dibangun; versi ringan sudah ada sejak v1.34.0) | Membahas registrasi ulang |
| `workflow.md` | Git, PR, CI, changelog, definisi selesai, perintah | Setiap kali bekerja |

Timeline kerja (26 Nov sampai 30 Des 2026) adalah patokan, bukan jadwal kaku. Pekerjaan yang belum tercantum ditambahkan saat berjalan, tanpa dokumen baru.

## Cara memakai dengan AI
1. Sebutkan ID pekerjaan (misalnya MST-01) dan minta AI membaca `CLAUDE.md` serta file yang relevan di tabel.
2. Untuk fitur baru, minta AI mengecek ancaman terkait di `stride.md` sebelum menulis kode.
3. Hasil AI tetap dijalankan dan diuji tim (`php artisan test`, `npm run build`) sebelum commit.
