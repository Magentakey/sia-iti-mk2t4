# Styleguide

UI belum final, tetapi gaya mengikuti Figma "UI-UX-SIA-ITI-T4" (halaman 00 Foundation). Tim desain yang memegang Figma. Kode hanya memakai token di `frontend/src/theme.css`: kalau desain berubah, ubah token di sana, bukan di tiap halaman.

## Warna
- Navy `#0B2545` (`--primary-900`): bilah atas, sidebar, tooltip.
- Biru tua `#134074` (`--primary-500`): tombol utama, link, fokus, tab aktif, info. Hover `#0F3561`, pressed `#0C2B50`.
- Biru muda `#8DB4DE` (`--secondary-500`): hanya di area navy (ikon menu aktif, titik tugas baru). Bukan warna teks di latar putih.
- Tint `#EEF4F9` (hover baris) dan `#DCE7F2` (baris terpilih).
- Netral: teks `#1B2430`, teks sekunder `#5A6675`, garis `#DDE0E8`, garis input `#858E9C`. Latar putih.
- Status: sukses `#276B43`, bahaya `#B3261E`, peringatan `#8A5300`, info = biru tua. Setiap status punya latar tint (`--*-bg`).
- Warna kelas dipilih dosen dari 8 pilihan (`--kelas-*`).
- Jangan menulis kode warna langsung di komponen. Pakai variabel CSS.

## Tipografi
- Poppins untuk teks, Inter untuk angka (tabular), IBM Plex Mono untuk kode akademik (IF201, CLS-IF201-A, 20261).
- Skala 12, 13, 14, 16, 20, 24, 32 px. Bobot 400, 500, 600 saja. Maksimal 3 level tipografi per layar.
- Kelas utilitas siap pakai: `.t-h24`, `.t-h20`, `.t-h16`, `.t-body`, `.t-body-m`, `.t-body-s`, `.t-table`, `.t-table-m`, `.t-caption`, `.t-badge`, `.t-num32`, `.t-num14`, `.t-num13`, `.t-mono14`, `.t-mono13`.
- Kode akademik dan angka di tabel: rata kanan untuk angka, mono untuk kode.

## Jarak dan bentuk
Jarak 4, 8, 12, 16, 24, 32, 40 px (`--space-*`). Radius 4, 6, 8 px. Ikon: Phosphor (`@phosphor-icons/react`), ukuran 18 atau 20 px di tombol dan menu.

## Komponen
Pakai komponen di `frontend/src/components/ui.jsx` sebelum membuat yang baru: `Button`, `Input`, `Select`, `Badge`, `Alert`, `PageHeader`, `Modal`, `DataTable`. Layout: `layout/AppShell.jsx` (bilah atas navy + sidebar Penuh atau Mini), menu per role di `layout/nav.js`. Komponen baru mengikuti Figma; kalau belum ada di Figma, minta tim desain atau tandai di PR.

## Teks UI
- Bahasa Indonesia, kalimat pendek, tanpa jargon teknis.
- Pesan error tidak membocorkan detail teknis atau membedakan "username salah" dari "password salah".
- Kosong, memuat, dan gagal selalu ada tampilannya (tabel kosong, skeleton, Alert).

## Aksesibilitas
- Kontras teks mengikuti tabel kontras WCAG di Figma. Teks putih pada biru tua dan navy aman. Biru muda jangan untuk teks di latar putih.
- Semua kontrol bisa dioperasikan dengan keyboard. Fokus terlihat (`:focus-visible`, cincin biru tua).
- Tombol ikon wajib `aria-label`. Field form punya `label` dan pesan error `role="alert"`.

## Kode frontend
- Panggilan API hanya lewat `src/api.js`. Token di memori (`setToken`), tidak di localStorage atau cookie yang bisa dibaca JS.
- Pemeriksaan role di frontend hanya untuk menu dan tombol. Server yang memutuskan (E-01).
- Teks kaya wajib disanitasi di server dan ditampilkan lewat React tanpa `dangerouslySetInnerHTML` kecuali sudah disanitasi (T-03).
- Jangan menaruh secret di kode atau `VITE_*` selain URL API (I-03). `.env` tidak masuk git.
- Lint: `npm run lint` tanpa error. Build: `npm run build` harus lulus.

## Kode backend
- Format dengan Pint (`./vendor/bin/pint`), CI menjalankan `pint --test`.
- Controller tipis. Validasi di FormRequest, aturan akses di Policy, keluaran di API Resource, respons lewat `ApiResponse`.
- Nama kelas dan variabel dalam bahasa Inggris, pesan ke pengguna dalam bahasa Indonesia.
- Query yang menyentuh data per prodi, per kelas, atau per pemilik wajib memakai scope (I-01, I-02).
