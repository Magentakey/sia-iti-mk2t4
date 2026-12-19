# RBAC dan matriks izin

Sumber kebenaran: `backend/config/permissions.php`. Setiap sel matriks diuji otomatis oleh
`tests/Feature/AuthorizationTest.php` (grup `stride`, ancaman E-01).

## Aturan
- Default tolak. Izin yang tidak terdaftar di config ditolak untuk semua role.
- Route di dalam grup `auth:sanctum` wajib memakai `->middleware('permission:<izin>')`. Satu-satunya pengecualian yang boleh "cukup login" ada di `AuthorizationTest::LOGIN_ONLY` (saat ini `GET /me`, `PATCH /me`, `POST /auth/logout-all`). Route baru yang lupa middleware membuat tes gagal.
- Penolakan dicatat di `audit_logs` dengan aksi `authz.denied` dan `reason` berisi nama izin.
- Pembatasan lanjutan (prodi sendiri, Dosen PA hanya mahasiswa bimbingannya, kepemilikan data) bukan tugas matriks ini. Itu dikerjakan Policy per modul dan diuji dengan uji IDOR (I-01, I-02).
- Menambah izin: tambah baris di config, pakai di route, tes matriks otomatis ikut menguji.

## Matriks saat ini
| Izin | Mahasiswa | Dosen | Staf Akademik | Staf Prodi | Admin | Pimpinan | Staf Keuangan | Dekan | Staf PKA |
|---|---|---|---|---|---|---|---|---|---|
| `master.read` | ya | ya | ya | ya | ya | ya | ya | ya | ya |
| `study_program.write` | | | ya | | ya | |  |  |  |
| `study_program.head` | | | ya | | ya | |  |  |  |
| `room.write` | | | ya | ya | ya | |  |  |  |
| `room.schedule` | | | ya | ya | ya | |  |  |  |
| `room.loan.read` | | | ya | ya | ya | |  |  |  |
| `room.loan.request` | | | ya | ya | | |  |  |  |
| `room.loan.decide` | | | | ya | | |  |  |  |
| `room.request.read` | ya | ya | ya | ya | | |  |  |  |
| `room.request.create` | ya | ya | ya | ya | | |  |  |  |
| `room.request.decide` | | | ya | ya | | |  |  |  |
| `advisor.read` | | | ya | ya | ya | |  |  |  |
| `advisor.manage` | | | ya | ya | | |  |  |  |
| `period.write` | | | ya | | | |  |  |  |
| `course.write` | | | ya | ya | | |  |  |  |
| `class.write` | | | ya | ya | | |  |  |  |
| `curriculum.write` | | | ya | ya | | |  |  |  |
| `krs.own` | ya | | | | | |  |  |  |
| `krs.read` | | ya | ya | ya | ya | |  |  |  |
| `krs.decide` | | ya | | ya | | |  |  |  |
| `krs.override` | | | ya | | | |  |  |  |
| `schedule.academic.read` | | | ya | | | |  |  |  |
| `schedule.mine` | ya | ya | | | | |  |  |  |
| `calendar.read` | ya | ya | ya | ya | ya | ya | ya | ya | ya |
| `calendar.manage` |  |  | ya |  |  |  |  |  |  |
| `grade.manage` | | ya | | | | |  |  |  |
| `grade.class.read` | | ya | ya | ya | ya | |  |  |  |
| `grade.own` | ya | | | | | |  |  |  |
| `grade.student.read` | | ya | ya | ya | ya | |  |  |  |
| `grade.correct` | | | ya | | | |  |  |  |
| `grade.correction.read` | | | ya | ya | ya | |  |  |  |
| `grade.correction.decide` | | | | ya | | |  |  |  |
| `grade.unlock` | | | ya | | | |  |  |  |
| `attendance.manage` | | ya | | | | |  |  |  |
| `attendance.reschedule` | | ya | ya | ya | | |  |  |  |
| `attendance.class.read` | | ya | ya | ya | ya | |  |  |  |
| `attendance.own` | ya | | | | | |  |  |  |
| `attendance.scan` | ya | | | | | |  |  |  |
| `attendance.correct` | | | ya | | | |  |  |  |
| `class_material.manage` | | ya | | | | |  |  |  |
| `class_material.mine` | ya | | | | | |  |  |  |
| `class_material.file` | ya | ya | | | | |  |  |  |
| `assignment.submit` | ya | | | | | |  |  |  |
| `class_material.comment` | ya | ya | | | | |  |  |  |
| `class_forum.manage` | | ya | | | | |  |  |  |
| `class_forum.read` | ya | ya | | | | |  |  |  |
| `class_forum.comment` | ya | ya | | | | |  |  |  |
| `lecturer.read` | | | ya | ya | ya | |  |  |  |
| `user.manage` | | | | | ya | |  |  |  |
| `audit.read` | | | | | ya | |  |  |  |
| `report.view` | | | ya | ya | ya | ya | | ya |  |
| `report.grades.export` | | | ya | ya | ya | | | |  |
| `billing.manage` |  |  |  |  |  |  | ya |  |  |
| `billing.own` | ya |  |  |  |  |  |  |  |  |
| `billing.status` |  |  | ya | ya |  |  |  |  |  |
| `billing.summary` |  |  |  |  |  | ya | ya |  |  |
| `registration.read` |  |  | ya |  |  |  |  |  |  |
| `notification.own` | ya | ya | ya | ya | ya | ya | ya | ya | ya |
| `dashboard.read` | ya | ya | ya | ya | ya | ya | ya | ya | ya |
| `announcement.read` | ya | ya | ya | ya | ya | ya | ya | ya | ya |
| `announcement.manage` | | | ya | | ya | ya | | |  |
| `letter.own` | ya | | | | | | | |  |
| `letter.read` | | | ya | ya | ya | | | |  |
| `letter.manage` | | | ya | ya | | | | |  |
| `letter.types` | | | ya | | | | | |  |
| `letter.revoke` | | | ya | | | | | |  |
| `exam_card.own` | ya | | | | | | | |  |
| `exam.schedule.read` | | ya | ya | ya | ya | | | |  |
| `exam.schedule.full` | ya | ya | ya | ya | ya | | | |  |
| `exam.schedule.align` | | ya | ya | ya | | | | |  |
| `exam.schedule.manage` | | | ya | ya | | | | |  |
| `exam.exemption.manage` | | ya | ya | ya | | | | |  |
| `advisory.own` | ya | | | | | | | |  |
| `advisory.advisor` | | ya | | | | | | |  |
| `status_request.own` | ya | | | | | | | |  |
| `status_request.read` | | ya | ya | ya | ya | | | ya |  |
| `status_request.decide_pa` | | ya | | | | | | |  |
| `status_request.decide_dean` | | | | | | | | ya |  |
| `evaluation.own` | ya | | | | | | | |  |
| `evaluation.read` | | ya | ya | ya | ya | ya | | ya |  |
| `biodata.own` | ya | | | | | | | |  |
| `biodata.read` | | | ya | ya | | | | |  |
| `biodata.validate` | | | ya | | | | | |  |
| `activity.own` | ya | | | | | | | |  |
| `activity.read` | | | ya | ya | | | | | ya |
| `activity.validate` | | | | | | | | | ya |
| `activity.confirm` | | ya | | | | | | |  |
| `skkm.rule.read` | | | ya | ya | ya | |  |  | ya |
| `skkm.rule.manage` | | | | | | |  |  | ya |
| `skkm.report` | | | ya | ya | | |  |  | ya |
| `evidence.upload` | ya | | | | | | | |  |
| `evidence.download` | ya | ya | ya | ya | | | | | ya |
| `support.own` | ya | | | | | | | |  |
| `support.read` | | ya | ya | ya | | | | |  |
| `support.manage` | | | ya | ya | | | | |  |
| `final.own` | ya | | | | | | | |  |
| `final.read` | | ya | ya | ya | ya | | | ya |  |
| `final.view` | | ya | ya | ya | ya | | | ya |  |
| `final.file` | ya | ya | ya | ya | ya | | | ya |  |
| `final.note` | ya | ya | | | | | | |  |
| `final.manage` | | | | ya | | | | |  |
| `graduation.own` | ya | | | | | | | |  |
| `graduation.read` | | | ya | ya | ya | | | ya |  |
| `graduation.decide` | | | ya | | | | | |  |

Catatan v1.25.0: `notification.own` untuk semua role (hanya notifikasi sendiri; milik orang lain dijawab 404). Foto profil (`/me/photo`) dan `/me` hanya butuh login (daftar `LOGIN_ONLY` di `AuthorizationTest`). Detail pertemuan dan komentar memakai `schedule.mine` (Mahasiswa dan Dosen), lalu dibatasi lagi per kelas: Dosen pengampu atau Mahasiswa dengan KRS diajukan, disetujui_pa, atau disetujui di kelas itu.

Catatan v1.30.0: `GET /public/letters/verify/{code}` (verifikasi QR surat) sengaja publik tanpa izin; hanya baca, data minimal dan tersamar, 404 seragam, 30 per menit per IP. Ia terdaftar di `PUBLIC_ROUTES` pada `RouteAccessTest`. Penerbitan dan cetak surat tetap memakai `letter.manage` dan `letter.own`.

Catatan v1.30.1: `letter.revoke` (cabut surat yang sudah terbit) hanya Staf Akademik, dengan alasan wajib dan audit `letter.revoke`. Staf Prodi tetap memproses surat wewenang prodinya tetapi tidak mencabut.

Izin tulis master data mengikuti ringkasan peran di `openapi.yaml` (misalnya periode hanya Staf Akademik). Matriks ini draf awal dari openapi dan domain. Tim perlu menyetujui sebelum modul terkait dibangun.

## Audit log
Tabel `audit_logs` bersifat append-only (R-03): model menolak update/delete, dan trigger PostgreSQL menolak `UPDATE`/`DELETE` langsung. Tidak ada endpoint ubah atau hapus. Endpoint baca `GET /audit-logs` hanya untuk Admin. Filter: `action`, `userId`, `objectType`, `actor` (sebagian username), `from` dan `to` (hari WIB). Halaman Admin: `/admin/audit-log`.

Mencatat kejadian dari kode: `Audit::record('aksi', actor: $user, objectType: ..., objectId: ..., old: [...], new: [...], reason: '...')`.
Field yang namanya memuat `password`, `token`, `secret`, atau `otp` otomatis dibuang dari nilai lama/baru.

Aksi yang sudah tercatat: `auth.login_success`, `auth.login_failed`, `auth.account_locked`, `authz.denied`, serta `study_program|academic_period|course|class_offering` `.create` dan `.update` (dengan nilai lama dan baru), `user.create`, `user.update` (nilai lama dan baru), `user.password_reset`, `auth.password_changed`, `auth.password_change_failed`, `profile.update`, `auth.logout`, `auth.logout_all`, `auth.refresh_reuse_detected`, `room.create`, `room.update`, `study_program.head_set`, `advisor.assign`, `advisor.end`.

## Pengelolaan akun (`user.manage`, hanya Admin)
- Endpoint: `GET/POST /users`, `GET/PATCH /users/{id}`, `PUT /users/{id}/password`.
- Username huruf kecil (`a-z 0-9 . _ -`, 3-50) dan tidak bisa diubah. Program studi wajib untuk Staf Prodi, Dosen, Mahasiswa.
- Role berubah atau akun dinonaktifkan: semua token akun itu dicabut seketika. Reset password oleh Admin juga mencabut token.
- Admin tidak bisa mengubah role atau menonaktifkan akunnya sendiri.
- Dosen yang masih mengampu kelas tidak bisa dipindah role.
- Hanya field yang tervalidasi yang disimpan (E-02): `id`, `googleEmail`, `photoUrl`, `remember_token`, dan field asing diabaikan.
- Dosen yang Kaprodi atau masih Dosen PA tidak bisa dinonaktifkan, diganti role, atau dipindah prodi (422); mahasiswa yang dinonaktifkan atau diganti role otomatis kehilangan Dosen PA aktifnya. Sejak v1.30.4 KRS-nya yang menunggu keputusan (`diajukan`, `disetujui_pa`) juga ditarik menjadi draf dan kursinya dilepas (audit `krs.auto_withdraw`); itu berlaku juga saat berhenti studi atau yudisium disetujui. KRS `disetujui` tidak diubah. Keputusan atas KRS mahasiswa nonaktif dijawab 409 `student_inactive`.
- Belum ada: 2FA wajib untuk role berhak tinggi, penghapusan akun (sengaja tidak ada; pakai `status: nonaktif`).

## Profil sendiri (`PATCH /me`, cukup login)
Hanya membaca `phone`, `currentPassword`, `newPassword`. `role`, `status`, `username`, `studyProgramId`, `email`, `identityNumber` diabaikan. Ganti password wajib password lama yang benar, password baru harus beda, sesi lain dicabut, dan dibatasi 5 permintaan per menit.

## Kaprodi, Dosen PA, dan Ruang
- Kaprodi dan Dosen PA bukan role; keduanya relasi pada akun Dosen yang dihitung server (`relations.isKaprodi`, `relations.isDosenPa` di `GET /me`, login, dan refresh).
- Kaprodi: `PUT /study-programs/{id}/head` (Staf Akademik, Admin). Satu dosen aktif dari prodi itu, satu dosen hanya satu prodi. Kolom `head_id` tidak bisa diisi lewat `POST` atau `PATCH` program studi (E-02).
- Dosen PA: `POST /advisor-assignments`, `POST /advisor-assignments/{id}/end` (Staf Akademik, Staf Prodi); `GET /advisor-assignments` (ditambah Admin). Satu mahasiswa hanya satu Dosen PA aktif (dijaga juga oleh indeks unik di database); mengganti dosen mengakhiri penugasan lama dan menyimpan riwayatnya.
- Daftar pilihan untuk halaman Dosen PA: `GET /students` (izin `advisor.read`; Staf Prodi dibatasi ke prodinya, mahasiswa aktif saja, field minimal tanpa kontak) dan `GET /lecturers?studyProgramId=` (izin `lecturer.read`).
- BR-16 dijaga dua arah dengan kunci baris dosen di dalam transaksi: Dosen PA tidak bisa jadi Kaprodi, Kaprodi tidak bisa jadi Dosen PA.
- Scope (I-02): Staf Prodi hanya melihat dan mengubah penugasan mahasiswa prodinya sendiri; mahasiswa prodi lain dijawab sama seperti tidak ada (422 pada penugasan, 404 pada mengakhiri). Staf Akademik dan Admin lintas prodi (Admin hanya baca).
- Ruang: `GET /rooms` semua role; `POST/PATCH /rooms` Staf Akademik, Staf Prodi, dan Admin sesuai pemilik ruang (lihat Pemilik ruang); tidak ada hapus (pakai `status: nonaktif`). `GET /rooms?classId=` memfilter ke ruang yang bisa dipakai kelas itu (dosen hanya kelasnya, Staf Prodi prodinya, Staf Akademik semua; role lain 403). `GET /rooms/{id}/day` (`room.schedule`): Staf Akademik, Staf Prodi, Admin.
- Jenis ruang (v1.68.0): ruang berjenis `teori` atau `lab`, mata kuliah punya `roomType` (jenis ruang yang dibutuhkan, default `teori`). Jadwal kelas dan pindah ruang pertemuan ditolak 422 bila jenis ruang tidak sama; jadwal ujian tidak dibatasi jenis ruang. Tanpa izin baru.
- Pemilik ruang (v1.69.0): ruang dimiliki satu prodi atau umum (kosong). Admin mengelola semua ruang, Staf Akademik ruang umum, Staf Prodi ruang umum dan ruang prodinya; ruang prodi lain dijawab 403. Mengganti pemilik: Admin, atau Staf Akademik untuk ruang umum. Kelas prodi X hanya boleh memakai ruang umum atau milik X (jadwal kelas, pindah ruang pertemuan, jadwal ujian), selain itu 422; mata kuliah umum hanya di ruang umum. Peminjaman antar prodi: lihat di bawah.
- Asumsi yang perlu disetujui tim: Dosen PA harus dari prodi yang sama dengan mahasiswa; Staf Prodi boleh menetapkan Dosen PA prodinya; hanya Staf Akademik dan Admin yang menetapkan Kaprodi.

## Pembatasan prodi: mata kuliah, kelas, kurikulum (I-02)
- Peminjaman ruang (v1.71.0): kelas yang bukan prodi pemilik meminta pakai ruang milik prodi lewat `POST /room-loans` (Staf Akademik semua kelas, Staf Prodi kelas prodinya). Hanya Staf Prodi pemilik ruang yang memutuskan (`setuju`, `tolak`) dan boleh mencabut pinjaman yang sudah disetujui (prioritas pemilik); selain itu 404. Pinjaman disetujui membuka ruang itu untuk kelas tersebut di jadwal kelas, pindah ruang pertemuan, dan jadwal ujian. Pinjaman boleh untuk satu tanggal (`dateFrom`), rentang (`dateFrom` + `dateTo`), atau tanggal tertentu yang tidak berurutan (`dates`); kosong = semua tanggal, jadwal mingguan, dan ujian. Pinjaman bertanggal hanya membuka pindah ruang pertemuan dan ujian pada tanggal itu. Saat disetujui, pertemuan kelas yang belum dimulai dan tanggalnya tercakup otomatis dipindah ke ruang pinjaman (yang bentrok dilewati); saat dicabut, yang dipindah otomatis dikembalikan. `GET /rooms/{id}/day` memuat pertemuan, ujian, jadwal mingguan, dan pinjaman bertanggal yang disetujui; menerima `days` 2-7 (berpaginasi). Jadwal tersimpan tidak dibatalkan otomatis saat dicabut. Admin hanya membaca.
- Mata kuliah punya `studyProgramId` (null = mata kuliah umum, hanya dikelola Staf Akademik). Kelas dan kurikulum selalu punya prodi.
- Staf Prodi hanya menambah dan mengubah objek prodinya sendiri. Menambah untuk prodi lain atau mata kuliah umum dijawab 403; mengubah objek prodi lain atau mata kuliah umum dijawab 404 (sama seperti tidak ada). Staf Prodi tanpa prodi tidak bisa menulis apa pun. Staf Akademik lintas prodi. Aturannya ada di `App\Support\ProgramScope`, dipakai bersama oleh tiga controller.
- Membaca tetap terbuka untuk semua role yang login (`master.read`); halaman hanya menyembunyikan tombol ubah.
- Kelas gabungan lintas prodi (v1.70.0): `isJoint` + `programIds` (minimal 2), tanpa prodi tunggal. Hanya Staf Akademik dan Admin yang membuat, mengubah, dan menjadwalkan (Staf Prodi 403 saat membuat, 404 saat mengubah); Dosen pengampu tetap mengelola pertemuan, presensi, dan nilai. Mahasiswa prodi peserta boleh memilihnya di KRS dan hanya boleh di ruang umum. Staf Prodi belum memantau presensi, EDOM, dan koreksi nilainya (asumsi).
- Kelas dari mata kuliah milik prodi lain ditolak (422); mata kuliah umum boleh dibuka oleh prodi mana pun. Prodi kelas tidak bisa diubah setelah dibuat. Mata kuliah tidak bisa dipindah ke prodi lain bila sudah dipakai kelas atau kurikulum prodi lain.
- Kurikulum dibatasi sampai ke pembacaan: Staf Prodi, Dosen, dan Mahasiswa hanya melihat kurikulum prodi pada akunnya (`users.study_program_id`; daftar disaring di server, detail prodi lain 404, tanpa prodi tidak melihat apa pun). Staf Akademik, Admin, dan Pimpinan membaca semua prodi. Mata kuliah dan kelas tetap terbaca semua role karena dipakai sebagai referensi lintas prodi.
- Kurikulum: draf, aktif, arsip; arsip terkunci (409). Isinya hanya mata kuliah prodi itu atau umum, prasyarat dalam kurikulum harus di semester lebih awal. Audit: `curriculum.create`, `curriculum.update`, `curriculum.courses.update`.

## KRS (T-01, E-01, I-01, I-02, R-02)
- `krs.own`: Mahasiswa mengisi dan mengajukan KRS miliknya lewat `/krs/mine/*`. Id mahasiswa tidak pernah dari klien, selalu akun yang login.
- `krs.read`: daftar dan detail KRS yang sudah diajukan (draf hanya terlihat pemiliknya lewat `/krs/mine`). Cakupan dihitung server: Admin dan Staf Akademik semua; Staf Prodi prodinya (tanpa prodi, kosong); Dosen mahasiswa bimbingannya dan prodi yang ia pimpin. Di luar cakupan dijawab 404.
- `krs.decide`: izin hanya membuka pintu. Hak memutuskan ditentukan relasi per request: Dosen PA mahasiswa memutuskan tahap `diajukan`, Staf Prodi prodi mahasiswa memutuskan tahap `disetujui_pa` (v1.21.0; Kaprodi tidak lagi memutuskan). Dosen lain dan Staf Prodi prodi lain 404, status tidak sesuai tahap 409 `invalid_status`. Staf dan Admin tidak memutuskan (override Staf Akademik menyusul).
- Mahasiswa hanya melihat kelas prodinya (`GET /class-offerings`, detail prodi lain 404); role lain tetap lintas prodi.
- Asumsi yang perlu disetujui tim: Staf Prodi memutuskan setelah Dosen PA (dua tahap penuh, permintaan tim 11/12/2026); penolakan di tahap mana pun mengembalikan KRS ke Mahasiswa dan melepas kursi.

- Sejak v1.33.0 Mahasiswa tidak bisa menarik atau membatalkan KRS. `krs.override` juga mengizinkan `POST /krs/{id}/cancel` (batalkan seluruh KRS dengan alasan); cuti yang disetujui membatalkan KRS periode itu otomatis.
- `krs.override` (hanya Staf Akademik, E-03): tambah atau lepas satu kelas pada KRS `disetujui` dengan alasan wajib dan audit `krs.override`. Boleh melewati jendela, prasyarat, dan kuota penuh; tidak pernah melewati 24 SKS, bentrok, duplikasi, atau prodi mahasiswa. Asumsi yang perlu disetujui tim: kelas penuh dinaikkan kuotanya satu (database menjaga filled <= quota); override hanya pada KRS yang sudah disetujui penuh.

## Jadwal kelas (T-01, I-02, R-01)
- Menyusun jadwal memakai izin `class.write` (`PUT /class-offerings/{id}/schedules`): Staf Akademik semua prodi, Staf Prodi hanya kelas prodinya (prodi lain 404). Membaca jadwal satu kelas ikut `master.read` (Mahasiswa hanya kelas prodinya). Admin hanya melihat.
- `calendar.read` (semua role) dan `calendar.manage` (hanya Staf Akademik): kalender akademik `/academic-events`. Libur dan cuti bersama dipakai server untuk melewati tanggal pada jadwal pembelajaran.
- `schedule.mine` (juga `/schedule/learning`): Mahasiswa (dari KRS yang menahan kursi) dan Dosen (kelas yang diampu) melihat jadwal pribadinya; role lain 403.
- Asumsi yang perlu disetujui tim: hari, jam, dan ruang kelas boleh diubah kapan saja (dosen berhalangan, ruang berubah), asalkan tidak bentrok dengan kelas lain di KRS mahasiswa yang sudah memilihnya; kuota kelas tidak boleh melebihi kapasitas ruang terkecil yang dipakainya.

## Laporan (I-02, R-01)
- `report.view` (Staf Akademik, Staf Prodi, Admin, Pimpinan): `GET /reports/overview`, hanya angka agregat per prodi dan periode, tidak ada data per orang. Staf Prodi hanya prodinya (prodi lain 404); Staf Akademik dan Admin lintas prodi; Mahasiswa dan Dosen 403.
- Pimpinan hanya agregat: rata-rata, kelulusan, sebaran nilai, jumlah KRS, dan kelayakan ujian dari kelompok kurang dari 5 orang disamarkan (`suppressed`), supaya angka tidak dipakai mengenali individu. Staf dan Admin sudah berhak melihat data per orang lewat modulnya, jadi tidak disamarkan.
- Setiap pembukaan laporan masuk audit (`report.view`).
- `report.grades.export` (Admin, Staf Akademik, Staf Prodi): `GET /reports/grades/export`, rekap KHS per mahasiswa untuk satu periode (CSV). Data per orang, jadi Pimpinan dan Dekan 403; Staf Prodi hanya prodinya (prodi lain 404). Masuk audit `report.export`.
- Tagihan (v1.22.0, role baru `staf_keuangan`): `billing.manage` (hanya Staf Keuangan) untuk tarif, tagihan, pembayaran, pembalikan, dan dispensasi KRS; `billing.own` (Mahasiswa) untuk `GET /billing/mine`, hanya tagihan terbit miliknya; `billing.status` (Staf Akademik, Staf Prodi) hanya status lunas atau belum tanpa nominal, Staf Prodi hanya prodinya (prodi lain 404); `billing.summary` (Staf Keuangan, Pimpinan) agregat per prodi, kelompok kurang dari 5 disamarkan untuk Pimpinan. Admin tidak punya akses data tagihan. Staf Keuangan hanya punya `master.read` selain izin tagihan, sehingga tidak melihat KRS, nilai, atau presensi. Pembayaran tidak pernah diubah atau dihapus; salah catat dikoreksi lewat pembalikan.
- Registrasi ulang dan QRIS demo (v1.34.0): `registration.read` (Staf Akademik) daftar status registrasi periode aktif tanpa nominal; Mahasiswa melihat statusnya lewat `GET /registration/mine` (`billing.own`). `GET /billing/mine/{id}/qris` (`billing.own`) hanya untuk tagihan terbit milik sendiri (milik orang lain 404) dan tidak mengubah status bayar.
- Bukti transfer (v1.52.0), tanpa izin baru: Mahasiswa (`billing.own`) melihat rekening (`GET /billing/mine/bank`), mengirim bukti ke tagihan terbit miliknya (`POST /billing/mine/{id}/proofs`), menarik bukti yang masih menunggu, dan mengunduh bukti miliknya; milik orang lain 404. Staf Keuangan (`billing.manage`) mendaftar, mengunduh, menerima, dan menolak bukti di `/billing/proofs`. Menerima membuat pembayaran lewat jalur pencatatan yang sama dengan pencatatan manual; nominal tidak boleh melebihi sisa tagihan.
- Asumsi yang perlu disetujui tim: batas kelompok minimal 5 orang untuk Pimpinan; nilai hanya dari kelas yang sudah dikunci; layak ujian memakai batas 75% yang sama dengan modul presensi.


## v1.27.0: layanan mahasiswa dan role Dekan
- Role baru `dekan` (satu fakultas; melihat semua prodi). Tahap 2 persetujuan cuti dan berhenti studi, baca TA, yudisium, laporan, dan hasil EDOM.
- Cakupan di controller (selain izin): Dosen hanya mahasiswa PA aktifnya (konsultasi, tahap 1 status), kegiatan pendukung yang ia bimbing, TA yang ia bimbing atau uji; Staf Prodi hanya prodinya (biodata, aktivitas, kegiatan, TA, yudisium); di luar cakupan dijawab 404.
- Admin sengaja tanpa `biodata.*` (minimisasi data pribadi); Dekan, Dosen, dan Pimpinan juga tidak membaca biodata.
- Izin wave 4 yang berbeda dari rancangan awal: `final.view` dan `final.note` dipisah dari `final.read`/`final.advise` agar Dosen dan Mahasiswa bisa membuka TA miliknya tanpa izin daftar.

Catatan v1.37.0: `class_material.manage` hanya membuka pintu; Dosen hanya mengelola materi dan tugas kelas yang ia ampu (kelas lain dijawab 404). Mahasiswa membaca lewat `class_material.mine`, terbatas pada kelas dengan KRS disetujui. `class_material.file` (unduh lampiran) dicek lagi di controller: hanya Dosen pengampu atau Mahasiswa peserta, selain itu 404. Staf dan Admin belum punya akses.

Catatan v1.41.0: `assignment.submit` hanya membuka pintu; controller membatasi ke Mahasiswa peserta. Penilaian memakai `class_material.manage` dan dibatasi ke Dosen pengampu.

Catatan v1.56.0: `class_forum.*` hanya membuka pintu; controller membatasi ke Dosen pengampu dan Mahasiswa peserta (KRS disetujui), selain itu 404. `class_forum.manage` (tulis dan hapus topik) hanya Dosen pengampu. Periode selesai menutup topik dan komentar baru.

Catatan v1.40.0: `class_material.comment` hanya membuka pintu; controller membatasi ke Dosen pengampu dan Mahasiswa peserta (selain itu 404).

Catatan v1.47.0: `evidence.upload` dan `evidence.download` mengatur berkas bukti aktivitas dan kegiatan pendukung. Unggah, ganti, dan hapus hanya oleh Mahasiswa pemilik selagi data belum diputuskan (kegiatan: hanya diajukan). Unduh dicek lagi di controller: pemilik, Staf Akademik, Staf Prodi (prodi mahasiswa), dan Dosen pembimbing (kegiatan pendukung); selain itu 404. Sejak v1.75.1 berkas bukti aktivitas SKKM (maksimal 3 per pengajuan, `/activities/{id}/evidences`) memakai izin yang sama; yang selain disetujui boleh diubah, dan unduh juga untuk Staf PKA serta Dosen terkait yang ditunjuk (selain itu 404).

Catatan v1.48.0: pembatalan persetujuan (`POST /activities/{id}/revoke`, `POST /support-activities/{id}/revoke`) memakai izin yang sama dengan memutuskan, yaitu `activity.validate` dan `support.manage` (Staf Akademik dan Staf Prodi; Staf Prodi hanya prodinya, di luar itu 404). Alasan wajib dan masuk audit.

Catatan v1.49.0: berkas proposal atau naskah tugas akhir diunggah, diganti, dan dihapus Mahasiswa pemilik lewat `final.own` selama TA belum lulus atau tidak lulus sidang. Unduh memakai `final.file` dan dicek lagi di controller: pemilik, Dosen yang ditugaskan pada TA itu, Staf Prodi (prodi mahasiswa), Staf Akademik, Admin, dan Dekan; selain itu 404.

- SKKM (v1.74.0, role baru `staf_pka` = Pusat Kemahasiswaan dan Alumni): `skkm.rule.manage` (hanya Staf PKA) menambah, mengubah, dan menghapus aturan minimal poin per angkatan dan prodi (`/skkm/rules`), alasan wajib dan masuk audit log; `skkm.rule.read` (Staf PKA, Staf Akademik, Staf Prodi, Admin) membaca aturan. Mahasiswa melihat minimal miliknya lewat `GET /activities/mine` dan `GET /final-project/mine`. Sejak v1.75.0 validasi aktivitas (`activity.validate`, termasuk pembatalan persetujuan) hanya Staf PKA; Staf Akademik dan Staf Prodi (prodinya) hanya membaca (`activity.read`). `activity.confirm` (Dosen) mengonfirmasi atau menolak kegiatan yang menunjuknya sebagai dosen terkait (`GET /activities/assigned`, `POST /activities/{id}/confirm`; selain dosen yang ditunjuk 404); dosen tidak memberi poin. Katalog jenis kegiatan (`/skkm/kinds`) memakai izin `skkm.rule.read` dan `skkm.rule.manage`. Sejak v1.76.0 `skkm.report` (Staf PKA, Staf Akademik, Staf Prodi) membaca rekap poin per mahasiswa aktif dan CSV-nya (`/skkm/summary`, `/skkm/summary/export`); Staf Prodi hanya prodinya (tanpa prodi, kosong), isinya angka saja. Dosen PA melihat ringkasan poin mahasiswa bimbingannya lewat `/advisory/students` dengan izin `advisory.advisor` yang sudah ada (selain PA-nya 404).
