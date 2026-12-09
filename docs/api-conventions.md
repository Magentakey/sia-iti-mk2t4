# Konvensi API

Sumber kebenaran: `docs/openapi.yaml`. Contoh mock: `npx prism mock docs/openapi.yaml` (port 4010, tanpa prefiks `/api/v1`).
Backend lokal: `http://127.0.0.1:8000/api/v1`.

## Format respons
Semua respons memakai `App\Support\ApiResponse`. Jangan menulis `response()->json([...])` sendiri.

```
{ "success": true,  "code": 200, "message": "OK", "data": {...}, "meta": null, "error": null }
{ "success": false, "code": 422, "message": "...", "data": null, "meta": null,
  "error": { "type": "validation_error", "details": { "username": ["Username wajib diisi"] } } }
```
- `code` selalu bilangan bulat (kode HTTP). Bukan string seperti "OK".
- `error.type`: `validation_error`, `unauthenticated`, `forbidden`, `not_found`, dan seterusnya.
- Daftar: `data` berupa array, `meta` = `{ page, perPage, total, totalPages }`. Parameter: `page`, `perPage` (maks 100), `q`.
- Paginasi wajib di semua listing (D-01).

## Umum
- ID entitas memakai ULID (`HasUlids`, `foreignUlid`).
- Nama field JSON memakai camelCase, kolom database snake_case. Konversi dilakukan di API Resource, bukan di controller.
- Field yang keluar ditentukan eksplisit (API Resource atau array whitelist). Jangan mengembalikan model mentah (I-03).
- Input hanya lewat FormRequest dengan field yang diizinkan eksplisit (E-02).
- Pesan untuk pengguna berbahasa Indonesia. Pesan login gagal selalu seragam: "Username atau password salah."

## Autentikasi
- Access token Sanctum 15 menit, header `Authorization: Bearer <token>`. Disimpan di memori frontend, bukan localStorage.
- Refresh token 7 hari, dirotasi, cookie httpOnly + Secure + SameSite, disimpan sebagai hash di server (rencana, S-02).
- Login: `POST /auth/login`, dibatasi 5 percobaan gagal per menit per akun+IP (S-01).
- Aturan akses dicek per request di server, default tolak (E-01).

## Role
`mahasiswa`, `dosen`, `staf_akademik`, `staf_prodi`, `admin`, `pimpinan`. Kaprodi dan Dosen PA bukan role, melainkan relasi pada akun dosen (lihat `domain.md`).
