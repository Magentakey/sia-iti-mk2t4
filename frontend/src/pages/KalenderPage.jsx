import { useCallback, useEffect, useMemo, useState } from 'react';
import { PencilSimple, Plus, Trash } from '@phosphor-icons/react';
import { api } from '../api';
import { useAuth } from '../auth/AuthContext';
import CalendarView from '../components/CalendarView';
import { Alert, Button, DataTable, Input, Modal, PageHeader, Select } from '../components/ui';
import { EVENT_KIND, KIND_OPTIONS, eventsByDate, rangeFor, todayLocal } from './calendarShared';
import { firstErrors } from './gradeShared';

const EMPTY = { id: null, title: '', kind: 'kegiatan', startDate: '', endDate: '', description: '', errors: {}, error: '', saving: false };

/**
 * Jadwal akademik: kalender kegiatan kampus (seminar, libur, cuti bersama, ujian). Semua role membaca;
 * Staf Akademik menambah, mengubah, dan menghapus. Kontrak: /academic-events.
 */
export default function KalenderPage() {
  const { user } = useAuth();
  const canManage = user.role === 'staf_akademik';
  const today = todayLocal();
  const [ym, setYm] = useState({ year: Number(today.slice(0, 4)), month: Number(today.slice(5, 7)) - 1 });
  const [events, setEvents] = useState([]);
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');
  const [form, setForm] = useState(null);

  const [from, to] = useMemo(() => rangeFor(ym.year, ym.month), [ym]);

  const load = useCallback(async () => {
    try {
      setEvents((await api(`/academic-events?from=${from}&to=${to}`)).data);
      setError('');
    } catch (err) {
      setError(err.message);
    }
  }, [from, to]);

  useEffect(() => { load(); }, [load]);

  async function save(e) {
    e.preventDefault();
    setForm((f) => ({ ...f, saving: true, error: '', errors: {} }));
    const body = { title: form.title.trim(), kind: form.kind, startDate: form.startDate, endDate: form.endDate || form.startDate, description: form.description.trim() || null };
    try {
      if (form.id) await api(`/academic-events/${form.id}`, { method: 'PUT', body });
      else await api('/academic-events', { method: 'POST', body });
      setForm(null); setNotice(form.id ? 'Kegiatan diubah.' : 'Kegiatan ditambahkan.'); load();
    } catch (err) {
      const errors = firstErrors(err);
      setForm((f) => ({ ...f, saving: false, errors, error: Object.keys(errors).length ? 'Periksa isian yang ditandai.' : err.message }));
    }
  }

  async function remove(ev) {
    if (!window.confirm(`Hapus kegiatan "${ev.title}"?`)) return;
    try {
      await api(`/academic-events/${ev.id}`, { method: 'DELETE' });
      setNotice('Kegiatan dihapus.'); load();
    } catch (err) { setError(err.message); }
  }

  const monthPrefix = `${ym.year}-${String(ym.month + 1).padStart(2, '0')}`;
  const inMonth = events.filter((e) => e.startDate.slice(0, 7) <= monthPrefix && e.endDate.slice(0, 7) >= monthPrefix);
  const columns = [
    { key: 'title', header: 'Kegiatan', render: (r) => (r.source === 'resmi' ? <>{r.title} <span className="t-caption muted">(resmi)</span></> : r.title) },
    { key: 'kind', header: 'Jenis', render: (r) => EVENT_KIND[r.kind]?.[0] },
    { key: 'date', header: 'Tanggal', render: (r) => (r.startDate === r.endDate ? r.startDate : `${r.startDate} s.d. ${r.endDate}`) },
    { key: 'description', header: 'Keterangan', render: (r) => r.description || '-' },
    ...(canManage ? [{
      key: '_act', header: '',
      render: (r) => (
        <>
          <button className="icon-btn" aria-label={`Ubah ${r.title}`} onClick={() => setForm({ ...EMPTY, ...r, description: r.description || '' })}><PencilSimple size={18} /></button>
          <button className="icon-btn" aria-label={`Hapus ${r.title}`} onClick={() => remove(r)}><Trash size={18} /></button>
        </>
      ),
    }] : []),
  ];

  return (
    <>
      <PageHeader
        title="Kalender akademik"
        subtitle="Seminar, libur, cuti bersama, cuti akademik, ujian, dan kegiatan kampus. Libur nasional dan cuti bersama resmi terisi otomatis tiap tahun dan boleh diubah atau dihapus staf. Libur dan cuti bersama tidak dihitung sebagai pertemuan kuliah; cuti akademik tidak mengubah jadwal pembelajaran."
        actions={canManage && <Button icon={Plus} onClick={() => setForm({ ...EMPTY })}>Tambah kegiatan</Button>}
      />
      {error && <Alert>{error}</Alert>}
      {notice && <Alert tone="success">{notice}</Alert>}
      <div className="cal-legend">
        {Object.entries(EVENT_KIND).map(([k, [label, bg, fg]]) => <span key={k} className="cal-chip" style={{ background: bg, color: fg, width: 'auto' }}>{label}</span>)}
      </div>
      <CalendarView year={ym.year} month={ym.month} onChange={(year, month) => setYm({ year, month })} itemsByDate={eventsByDate(events, from, to)} todayIso={today} />
      <h2 className="t-h20" style={{ margin: 'var(--space-24) 0 var(--space-12)' }}>Kegiatan bulan ini</h2>
      <DataTable columns={columns} rows={inMonth} empty="Tidak ada kegiatan pada bulan ini." />

      {form && (
        <Modal
          title={form.id ? 'Ubah kegiatan' : 'Tambah kegiatan'} onClose={() => setForm(null)}
          footer={(
            <>
              <Button variant="secondary" type="button" onClick={() => setForm(null)}>Batal</Button>
              <Button type="submit" form="event-form" disabled={form.saving}>{form.saving ? 'Menyimpan...' : 'Simpan'}</Button>
            </>
          )}
        >
          <form id="event-form" className="form-grid" onSubmit={save} noValidate>
            {form.error && <Alert>{form.error}</Alert>}
            <Input label="Judul" value={form.title} error={form.errors.title} onChange={(e) => setForm({ ...form, title: e.target.value })} />
            <Select label="Jenis" value={form.kind} options={KIND_OPTIONS} error={form.errors.kind} onChange={(e) => setForm({ ...form, kind: e.target.value })} />
            <Input label="Tanggal mulai" type="date" value={form.startDate} error={form.errors.startDate} onChange={(e) => setForm({ ...form, startDate: e.target.value })} />
            <Input label="Tanggal selesai" type="date" value={form.endDate} error={form.errors.endDate} hint="Kosongkan bila hanya satu hari." onChange={(e) => setForm({ ...form, endDate: e.target.value })} />
            <Input label="Keterangan (opsional)" value={form.description} error={form.errors.description} onChange={(e) => setForm({ ...form, description: e.target.value })} />
          </form>
        </Modal>
      )}
    </>
  );
}
