import { useCallback, useEffect, useState } from 'react';
import { api } from '../api';
import { useAuth } from '../auth/AuthContext';
import { Alert, Badge, Button, Card, DataTable, Input, Modal, PageHeader, Select, Skeleton } from '../components/ui';

const YA_TIDAK = [{ value: 'tidak', label: 'Tidak' }, { value: 'ya', label: 'Ya' }];
const EMPTY = { id: null, key: '', label: '', basePoints: '', lecturerRequired: 'tidak', maxPoints: '', required: 'tidak', active: 'ya', reason: '', errors: {}, saving: false };

/** Katalog jenis kegiatan SKKM dan poinnya. Staf PKA mengatur; Staf Akademik, Staf Prodi, dan Admin hanya membaca. */
export default function SkkmKindsPage() {
  const { user } = useAuth();
  const canManage = user.role === 'staf_pka';
  const [data, setData] = useState(null);
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');
  const [form, setForm] = useState(null);

  const load = useCallback(async () => {
    try { setData((await api('/skkm/kinds')).data); setError(''); } catch (err) { setError(err.message); }
  }, []);
  useEffect(() => { load(); }, [load]);

  async function save(e) {
    e.preventDefault();
    setForm((f) => ({ ...f, saving: true, errors: {} }));
    const body = {
      label: form.label, basePoints: form.basePoints === '' ? null : Number(form.basePoints), lecturerRequired: form.lecturerRequired === 'ya',
      maxPoints: form.maxPoints === '' ? null : Number(form.maxPoints), required: form.required === 'ya', active: form.active === 'ya', reason: form.reason,
    };
    try {
      await api(form.id ? `/skkm/kinds/${form.id}` : '/skkm/kinds', { method: form.id ? 'PATCH' : 'POST', body: form.id ? body : { ...body, key: form.key } });
      setForm(null); setNotice('Jenis kegiatan disimpan.'); load();
    } catch (err) {
      const d = err.payload?.error?.details;
      setForm((f) => ({ ...f, saving: false, errors: d ? Object.fromEntries(Object.entries(d).map(([k, v]) => [k, v[0]])) : { _: err.message } }));
    }
  }

  const columns = [
    { key: 'label', header: 'Jenis kegiatan', render: (r) => <>{r.label}{r.required ? ' *' : ''}{!r.active && <> <Badge>Nonaktif</Badge></>}</> },
    { key: 'basePoints', header: 'Poin dasar', num: true },
    { key: 'lecturerRequired', header: 'Dosen terkait', render: (r) => (r.lecturerRequired ? 'Wajib' : 'Tidak wajib') },
    { key: 'maxPoints', header: 'Batas total', render: (r) => (r.maxPoints ?? '-') },
    { key: '_a', header: '', render: (r) => canManage && (
      <Button variant="secondary" onClick={() => setForm({ ...EMPTY, id: r.id, label: r.label, basePoints: String(r.basePoints), lecturerRequired: r.lecturerRequired ? 'ya' : 'tidak', maxPoints: r.maxPoints === null ? '' : String(r.maxPoints), required: r.required ? 'ya' : 'tidak', active: r.active ? 'ya' : 'tidak' })}>Ubah</Button>) },
  ];
  const mult = data ? Object.entries(data.levelMultipliers).map(([k, v]) => `${k} x${v}`).join(', ') : '';

  return (
    <>
      <PageHeader title="Jenis kegiatan SKKM" subtitle="Poin = poin dasar jenis x pengali tingkat, dibulatkan. Poin yang sudah disetujui tidak berubah bila katalog diubah."
        actions={canManage && <Button onClick={() => setForm({ ...EMPTY })}>Tambah jenis</Button>} />
      {error && <Alert>{error}</Alert>}
      {notice && <Alert tone="success">{notice}</Alert>}
      <Card title="Cara membaca katalog">
        <p className="t-body muted">{data ? `Pengali tingkat: ${mult}.` : <Skeleton />}</p>
        <p className="t-caption muted">Tanda * = wajib diikuti minimal sekali (hanya pemberitahuan bagi mahasiswa). Batas total membatasi jumlah poin satu jenis per mahasiswa.</p>
      </Card>
      <DataTable columns={columns} rows={data?.items || []} loading={!data && !error} empty="Belum ada jenis kegiatan." />
      {form && (
        <Modal title={form.id ? `Ubah jenis: ${form.label}` : 'Jenis kegiatan baru'} onClose={() => setForm(null)}
          footer={<><Button variant="secondary" onClick={() => setForm(null)}>Batal</Button><Button type="submit" form="skkm-kind-form" disabled={form.saving}>{form.saving ? 'Menyimpan...' : 'Simpan'}</Button></>}>
          <form id="skkm-kind-form" className="form-grid" onSubmit={save} noValidate>
            {form.errors._ && <Alert>{form.errors._}</Alert>}
            {!form.id && <Input label="Kode (huruf kecil, angka, garis bawah)" value={form.key} error={form.errors.key} onChange={(e) => setForm({ ...form, key: e.target.value })} />}
            <Input label="Nama jenis" value={form.label} error={form.errors.label} onChange={(e) => setForm({ ...form, label: e.target.value })} />
            <Input label="Poin dasar" type="number" value={form.basePoints} error={form.errors.basePoints} onChange={(e) => setForm({ ...form, basePoints: e.target.value })} />
            <Select label="Dosen terkait wajib" value={form.lecturerRequired} options={YA_TIDAK} error={form.errors.lecturerRequired} onChange={(e) => setForm({ ...form, lecturerRequired: e.target.value })} />
            <Input label="Batas total poin (kosong = tanpa batas)" type="number" value={form.maxPoints} error={form.errors.maxPoints} onChange={(e) => setForm({ ...form, maxPoints: e.target.value })} />
            <Select label="Wajib diikuti sekali (tanda *)" value={form.required} options={YA_TIDAK} error={form.errors.required} onChange={(e) => setForm({ ...form, required: e.target.value })} />
            <Select label="Aktif (bisa dipilih mahasiswa)" value={form.active} options={YA_TIDAK} error={form.errors.active} onChange={(e) => setForm({ ...form, active: e.target.value })} />
            <Input label="Alasan (wajib, masuk audit log)" value={form.reason} error={form.errors.reason} onChange={(e) => setForm({ ...form, reason: e.target.value })} />
          </form>
        </Modal>
      )}
    </>
  );
}
