import { useState } from 'react';
import { api } from '../api';
import { firstErrors } from '../pages/recordsShared';
import { Alert, Button, Input, Modal } from './ui';
import { todayWib } from '../pages/attendanceShared';

/**
 * Tawaran mengajukan ruang langsung dari form ganti ruang, saat ruang tidak cocok (jenis atau pemilik) untuk kelas.
 * Mengirim POST /room-requests dengan tanggal dan jam pertemuan; setelah disetujui staf pemilik, ganti ruang bisa diulang.
 */
export default function RoomRequestOfferModal({ room, reason, defaults, onClose, onDone }) {
  const [form, setForm] = useState({ title: defaults.title, reason: '', date: defaults.date, startTime: defaults.startTime, endTime: defaults.endTime });
  const [errors, setErrors] = useState({});
  const [saving, setSaving] = useState(false);
  const set = (k) => (e) => setForm({ ...form, [k]: e.target.value });

  async function submit(e) {
    e.preventDefault();
    setSaving(true); setErrors({});
    try {
      await api('/room-requests', { method: 'POST', body: { ...form, roomId: room.id, participants: defaults.participants || null, meetingId: defaults.meetingId || null } });
      onDone(`Pengajuan ruang ${room.code} dikirim. Setelah disetujui staf pemilik ruang, pertemuan otomatis pindah ke ruang itu. Bila gagal, tekan Terapkan ke pertemuan di halaman Pengajuan.`);
    } catch (err) { setErrors(firstErrors(err)); setErrors((x) => (Object.keys(x).length ? x : { _: err.message })); }
    setSaving(false);
  }

  return (
    <Modal
      title={`Ajukan ruang ${room.code}`} onClose={onClose}
      footer={(<><Button variant="secondary" onClick={onClose}>Nanti saja</Button><Button type="submit" form="offer-form" disabled={saving}>{saving ? 'Mengirim...' : 'Ajukan ruang'}</Button></>)}
    >
      <form id="offer-form" className="form-grid" onSubmit={submit} noValidate>
        <Alert tone="warning">{reason || `Ruang ${room.code} belum bisa dipakai kelas ini.`} Ajukan ruang ini sekarang, tanpa meninggalkan halaman.</Alert>
        {errors._ && <Alert>{errors._}</Alert>}
        <Input label="Nama kegiatan" value={form.title} error={errors.title} onChange={set('title')} />
        <Input label="Tanggal" type="date" min={todayWib()} value={form.date} error={errors.date || errors.roomId} onChange={set('date')} />
        <div className="form-cols">
          <Input label="Mulai" type="time" value={form.startTime} error={errors.startTime} onChange={set('startTime')} />
          <Input label="Selesai" type="time" value={form.endTime} error={errors.endTime} onChange={set('endTime')} />
        </div>
        <Input label="Keperluan" value={form.reason} error={errors.reason} hint="Contoh: praktikum butuh peralatan lab." onChange={set('reason')} />
      </form>
    </Modal>
  );
}
