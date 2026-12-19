<?php

use App\Enums\Role;

/*
|--------------------------------------------------------------------------
| Matriks izin (RBAC)
|--------------------------------------------------------------------------
| izin => daftar role yang boleh. Izin yang tidak terdaftar ditolak (default tolak).
| Ini sumber kebenaran; tes tests/Feature/AuthorizationTest menguji setiap sel
| matriks. Pembatasan lanjutan (prodi sendiri, Dosen PA, kepemilikan) dilakukan
| oleh Policy per modul, bukan di sini. Ringkasan: docs/rbac.md.
*/

$semua = array_map(fn (Role $r) => $r->value, Role::cases());

return [
    'master.read' => $semua,
    // Lonceng notifikasi milik sendiri: semua role.
    'notification.own' => $semua,
    'study_program.write' => [Role::Admin->value, Role::StafAkademik->value],
    'study_program.head' => [Role::Admin->value, Role::StafAkademik->value],
    // Ruang: Staf Prodi mengelola ruang prodinya dan ruang umum; Staf Akademik ruang umum; Admin semuanya (dicek di controller).
    'room.write' => [Role::Admin->value, Role::StafAkademik->value, Role::StafProdi->value],
    // Peminjaman ruang antar prodi: Staf Akademik dan Staf Prodi mengajukan; hanya Staf Prodi pemilik ruang yang memutuskan (dicek di controller).
    'room.loan.read' => [Role::Admin->value, Role::StafAkademik->value, Role::StafProdi->value],
    'room.loan.request' => [Role::StafAkademik->value, Role::StafProdi->value],
    'room.loan.decide' => [Role::StafProdi->value],
    // Peminjaman ruang untuk kegiatan oleh mahasiswa dan dosen; yang memutuskan staf pemilik ruang (dicek di controller).
    'room.request.read' => [Role::Mahasiswa->value, Role::Dosen->value, Role::StafAkademik->value, Role::StafProdi->value],
    'room.request.create' => [Role::Mahasiswa->value, Role::Dosen->value, Role::StafAkademik->value, Role::StafProdi->value],
    'room.request.decide' => [Role::StafAkademik->value, Role::StafProdi->value],
    'room.schedule' => [Role::Admin->value, Role::StafAkademik->value, Role::StafProdi->value],
    'advisor.read' => [Role::Admin->value, Role::StafAkademik->value, Role::StafProdi->value],
    'advisor.manage' => [Role::StafAkademik->value, Role::StafProdi->value],
    'period.write' => [Role::StafAkademik->value],
    'course.write' => [Role::StafAkademik->value, Role::StafProdi->value],
    'class.write' => [Role::StafAkademik->value, Role::StafProdi->value],
    'curriculum.write' => [Role::StafAkademik->value, Role::StafProdi->value],
    // KRS: Mahasiswa mengisi KRS sendiri; baca oleh Dosen (bimbingan, prodi yang dipimpin), Staf Prodi (prodinya),
    // Staf Akademik, Admin; keputusan tahap 1 oleh Dosen PA, tahap 2 oleh Staf Prodi prodi mahasiswa (relasi dicek di controller).
    'krs.own' => [Role::Mahasiswa->value],
    'krs.read' => [Role::Admin->value, Role::StafAkademik->value, Role::StafProdi->value, Role::Dosen->value],
    'krs.decide' => [Role::Dosen->value, Role::StafProdi->value],
    'krs.override' => [Role::StafAkademik->value],
    // Jadwal: tulis lewat class.write; jadwal pribadi untuk Mahasiswa (dari KRS) dan Dosen (kelas yang diampu).
    'schedule.academic.read' => [Role::StafAkademik->value],
    'schedule.mine' => [Role::Mahasiswa->value, Role::Dosen->value],
    // Nilai: dosen pengampu mengelola nilai kelasnya (relasi dicek di controller); koreksi pasca-kunci diajukan
    // Staf Akademik dan diputuskan Staf Prodi prodi kelas (dicek di controller); kunci nilai bisa dibuka Staf Akademik.
    'grade.manage' => [Role::Dosen->value],
    'grade.class.read' => [Role::Dosen->value, Role::StafAkademik->value, Role::StafProdi->value, Role::Admin->value],
    'grade.own' => [Role::Mahasiswa->value],
    'grade.student.read' => [Role::Dosen->value, Role::StafAkademik->value, Role::StafProdi->value, Role::Admin->value],
    'grade.correct' => [Role::StafAkademik->value],
    'grade.correction.read' => [Role::StafAkademik->value, Role::Admin->value, Role::StafProdi->value],
    'grade.correction.decide' => [Role::StafProdi->value],
    'grade.unlock' => [Role::StafAkademik->value],
    // Presensi: dosen pengampu membuka pertemuan dan mengisi (relasi dicek di controller, kunci menurut jam server);
    // koreksi setelah terkunci hanya Staf Akademik; Mahasiswa melihat kehadirannya sendiri.
    'attendance.manage' => [Role::Dosen->value],
    'attendance.reschedule' => [Role::Dosen->value, Role::StafAkademik->value, Role::StafProdi->value],
    'attendance.class.read' => [Role::Dosen->value, Role::StafAkademik->value, Role::StafProdi->value, Role::Admin->value],
    'attendance.own' => [Role::Mahasiswa->value],
    'attendance.scan' => [Role::Mahasiswa->value],
    'attendance.correct' => [Role::StafAkademik->value],
    // Materi dan tugas per kelas (v1.37.0): Dosen pengampu mengelola kelasnya (relasi dicek di controller); Mahasiswa membaca miliknya.
    'class_material.manage' => [Role::Dosen->value],
    'class_material.mine' => [Role::Mahasiswa->value],
    'class_material.file' => [Role::Dosen->value, Role::Mahasiswa->value],
    'assignment.submit' => [Role::Mahasiswa->value],
    'class_material.comment' => [Role::Dosen->value, Role::Mahasiswa->value],
    // Forum kelas (v1.56.0): Dosen pengampu menulis topik; Dosen dan Mahasiswa peserta membaca dan berkomentar (relasi dicek di controller).
    'class_forum.manage' => [Role::Dosen->value],
    'class_forum.read' => [Role::Dosen->value, Role::Mahasiswa->value],
    'class_forum.comment' => [Role::Dosen->value, Role::Mahasiswa->value],
    'lecturer.read' => [Role::StafAkademik->value, Role::StafProdi->value, Role::Admin->value],
    'user.manage' => [Role::Admin->value],
    'audit.read' => [Role::Admin->value],
    // Jadwal akademik (kalender kegiatan kampus, v1.23.0): semua boleh membaca, Staf Akademik mengubah.
    'calendar.read' => $semua,
    'calendar.manage' => [Role::StafAkademik->value],
    // Tagihan (v1.22.0): Staf Keuangan mengelola; Mahasiswa melihat miliknya; Staf Akademik dan Staf Prodi hanya
    // lunas atau belum; ringkasan agregat untuk Staf Keuangan dan Pimpinan (kelompok kecil disamarkan).
    'billing.manage' => [Role::StafKeuangan->value],
    'billing.own' => [Role::Mahasiswa->value],
    'billing.status' => [Role::StafAkademik->value, Role::StafProdi->value],
    // Registrasi ulang (v1.34.0): daftar status per mahasiswa untuk ditindaklanjuti, tanpa nominal.
    'registration.read' => [Role::StafAkademik->value],
    'billing.summary' => [Role::StafKeuangan->value, Role::Pimpinan->value],
    'report.view' => [
        Role::Admin->value, Role::StafAkademik->value, Role::StafProdi->value, Role::Pimpinan->value, Role::Dekan->value,
    ],

    // Rekap KHS per prodi dan periode (v1.67.0, CSV): data per orang, jadi tanpa Pimpinan dan Dekan.
    'report.grades.export' => [Role::Admin->value, Role::StafAkademik->value, Role::StafProdi->value],

    // ---- v1.26: modul dari rancangan SIAKAD ----
    // Beranda ringkas per role dan pengumuman kampus (baca semua; tulis Staf Akademik, Admin, Pimpinan).
    'dashboard.read' => $semua,
    'announcement.read' => $semua,
    'announcement.manage' => [Role::StafAkademik->value, Role::Admin->value, Role::Pimpinan->value],
    // Pengajuan surat: Mahasiswa mengajukan dan membatalkan; Staf Akademik (semua jenis) dan Staf Prodi (jenis wewenang prodi, mahasiswa prodinya)
    // memproses dan mencetak templat; Admin hanya membaca; jenis surat dikelola Staf Akademik.
    'letter.own' => [Role::Mahasiswa->value],
    'letter.read' => [Role::StafAkademik->value, Role::StafProdi->value, Role::Admin->value],
    'letter.manage' => [Role::StafAkademik->value, Role::StafProdi->value],
    'letter.types' => [Role::StafAkademik->value],
    // Cabut surat yang sudah terbit (v1.30.1): hanya Staf Akademik, dengan alasan.
    'letter.revoke' => [Role::StafAkademik->value],
    // Kartu ujian (hanya Mahasiswa, dihitung server dari presensi dan tagihan).
    'exam_card.own' => [Role::Mahasiswa->value],
    'exam.schedule.read' => [Role::Dosen->value, Role::StafAkademik->value, Role::StafProdi->value, Role::Admin->value],
    // Jadwal ujian lengkap prodi (baca saja); Mahasiswa, Dosen, dan Staf Prodi terikat prodinya di controller.
    'exam.schedule.full' => [Role::Mahasiswa->value, Role::Dosen->value, Role::StafAkademik->value, Role::StafProdi->value, Role::Admin->value],
    // Samakan tanggal ujian dengan pertemuan bertanda: Dosen hanya kelas yang diampu, Staf Prodi prodinya (dicek di controller).
    'exam.schedule.align' => [Role::Dosen->value, Role::StafAkademik->value, Role::StafProdi->value],
    'exam.schedule.manage' => [Role::StafAkademik->value, Role::StafProdi->value],
    // Izin ikut ujian bagi presensi kurang: Dosen hanya kelas yang diampu, Staf Prodi prodinya (dicek di controller).
    'exam.exemption.manage' => [Role::Dosen->value, Role::StafAkademik->value, Role::StafProdi->value],
    // Konsultasi Dosen PA: thread per mahasiswa; Dosen hanya mahasiswa bimbingan aktifnya (relasi dicek di controller).
    'advisory.own' => [Role::Mahasiswa->value],
    'advisory.advisor' => [Role::Dosen->value],
    // Status semester (cuti, berhenti studi): Dosen PA memutuskan tahap 1, Dekan tahap 2.
    'status_request.own' => [Role::Mahasiswa->value],
    'status_request.read' => [Role::Dosen->value, Role::StafAkademik->value, Role::StafProdi->value, Role::Admin->value, Role::Dekan->value],
    'status_request.decide_pa' => [Role::Dosen->value],
    'status_request.decide_dean' => [Role::Dekan->value],
    // Kuesioner EDOM: Mahasiswa mengisi; hasil agregat dibaca Dosen (kelasnya) dan pimpinan akademik.
    'evaluation.own' => [Role::Mahasiswa->value],
    'evaluation.read' => [Role::Dosen->value, Role::StafAkademik->value, Role::StafProdi->value, Role::Admin->value, Role::Pimpinan->value, Role::Dekan->value],
    // Biodata mahasiswa (data pribadi): Admin sengaja tidak termasuk (minimisasi data).
    'biodata.own' => [Role::Mahasiswa->value],
    'biodata.read' => [Role::StafAkademik->value, Role::StafProdi->value],
    'biodata.validate' => [Role::StafAkademik->value],
    // Aktivitas, prestasi, SKPI.
    'activity.own' => [Role::Mahasiswa->value],
    'activity.read' => [Role::StafPka->value, Role::StafAkademik->value, Role::StafProdi->value],
    'activity.validate' => [Role::StafPka->value],
    'activity.confirm' => [Role::Dosen->value],
    // Aturan SKKM (v1.74.0): minimal poin per angkatan dan prodi. Staf PKA (Pusat Kemahasiswaan dan Alumni) mengatur; staf lain hanya membaca.
    'skkm.rule.read' => [Role::StafPka->value, Role::StafAkademik->value, Role::StafProdi->value, Role::Admin->value],
    'skkm.rule.manage' => [Role::StafPka->value],
    // Rekap poin SKKM per mahasiswa dan ekspor CSV (v1.76.0). Staf Prodi hanya prodinya (dicek di controller).
    'skkm.report' => [Role::StafPka->value, Role::StafAkademik->value, Role::StafProdi->value],
    // Kegiatan pendukung (KKN, KP, PKL, PKM).
    'evidence.upload' => [Role::Mahasiswa->value],
    'evidence.download' => [Role::Mahasiswa->value, Role::Dosen->value, Role::StafPka->value, Role::StafAkademik->value, Role::StafProdi->value],
    'support.own' => [Role::Mahasiswa->value],
    'support.manage' => [Role::StafProdi->value, Role::StafAkademik->value],
    'support.read' => [Role::Dosen->value, Role::StafProdi->value, Role::StafAkademik->value],
    // Tugas akhir dan yudisium.
    'final.file' => [Role::Mahasiswa->value, Role::Dosen->value, Role::StafProdi->value, Role::StafAkademik->value, Role::Admin->value, Role::Dekan->value],
    'final.own' => [Role::Mahasiswa->value],
    'final.manage' => [Role::StafProdi->value],
    'final.read' => [Role::StafProdi->value, Role::StafAkademik->value, Role::Admin->value, Role::Dekan->value, Role::Dosen->value],
    'final.advise' => [Role::Dosen->value],
    // Lihat detail satu TA (dosen hanya yang ditugaskan, dicek di controller) dan tulis catatan bimbingan.
    'final.view' => [Role::StafProdi->value, Role::StafAkademik->value, Role::Admin->value, Role::Dekan->value, Role::Dosen->value],
    'final.note' => [Role::Mahasiswa->value, Role::Dosen->value],
    'graduation.own' => [Role::Mahasiswa->value],
    'graduation.read' => [Role::StafAkademik->value, Role::StafProdi->value, Role::Dekan->value, Role::Admin->value],
    'graduation.decide' => [Role::StafAkademik->value],
];
