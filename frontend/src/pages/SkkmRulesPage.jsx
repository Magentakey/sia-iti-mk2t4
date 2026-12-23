import { useCallback, useEffect, useState } from 'react';
import { api } from '../api';
import { useAuth } from '../auth/AuthContext';
import RefSelect from '../components/RefSelect';
import { Alert, Button, Card, DataTable, Input, Modal, PageHeader } from '../components/ui';

const EMPTY = { id: null, scope: '', entryYear: '', studyProgramId: '', minPoints: '', note: '', reason: '', errors: {}, saving: false };

/** Aturan minimal poin SKKM per angkatan dan prodi. Staf PKA mengatur; Staf Akademik, Staf Prodi, dan Admin hanya membaca. */
export default function SkkmRulesPage() {
  const { user } = useAuth();
  const canManage = user.role === 'staf_pka';
  const [data, setData] = useState(null);
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');
  const [form, setForm] = useState(null); // null | bentuk EMPTY
  const [removing, setRemoving] = useState(null); // null | { rule, reason, error, saving }

  const load = useCallback(async () => {
    try {
      setData((await api('/skkm/rules')).data);
      setError('');
    } catch (err) {
      setError(err.message);
    }
  }, []);

  useEffect(() => { load(); }, [load]);

  const fieldErrors = (err) => {
    const d = err.payload?.error?.details;
    return d ? Object.fromEntries(Object.entries(d).map(([k, v]) => [k, v[0]])) : { _: err.message };
  };

  async function save(e) {
    e.preventDefault();
    setForm((f) => ({ ...f, saving: true, errors: {} }));
    const body = { minPoints: form.minPoints === '' ? null : Number(form.minPoints), note: form.note || null, reason: form.reason };
    try {
      if (form.id) {
        await api(`/skkm/rules/${form.id}`, { method: 'PATCH', body });
      } else {
        await api('/skkm/rules', { method: 'POST', body: { ...body, entryYear: form.entryYear === '' ? null : Number(form.entryYear), studyProgramId: form.studyProgramId || null } });
      }
      setForm(null);
      setNotice('Aturan SKKM disimpan.');
      load();
    } catch (err) {
      setForm((f) => ({ ...f, saving: false, errors: fieldErrors(err) }));
    }
  }

  async function remove(e) {
    e.preventDefault();
    setRemoving((r) => ({ ...r, saving: true, error: '' }));
    try {
      await api(`/skkm/rules/${removing.rule.id}`, { method: 'DELETE', body: { reason: removing.reason } });
      setRemoving(null);
      setNotice('Aturan SKKM dihapus.');
      load();
    } catch (err) {
      setRemoving((r) => ({ ...r, saving: false, error: fieldErrors(err).reason || err.message }));
    }
  }

  const columns = [
    { key: 'scope', header: 'Berlaku untuk' },
    { key: 'minPoints', header: 'Minimal poin', num: true },
    { key: 'note', header: 'Catatan', render: (r) => r.note || '-' },
    { key: 'updatedByName', header: 'Diubah oleh', render: (r) => r.updatedByName || '-' },
    {
      key: '_act', header: '',
      render: (r) => canManage && (
        <div className="row-actions">
          <Button variant="secondary" onClick={() => setForm({ ...EMPTY, id: r.id, scope: r.scope, minPoints: String(r.minPoints), note: r.note || '' })}>Ubah</Button>
          <Button variant="secondary" onClick={() => setRemoving({ rule: r, reason: '', error: '', saving: false })}>Hapus</Button>
        </div>
      ),
    },
  ];

  return (
    <>
      <PageHeader
        title="Aturan SKKM"
        subtitle="Minimal poin SKKM untuk mengajukan tugas akhir dan yudisium. Tiap angkatan bisa berbeda dan bisa dibatasi per prodi."
        actions={canManage && <Button onClick={() => setForm({ ...EMPTY })}>Tambah aturan</Button>}
      />
      {error && <Alert>{error}</Alert>}
      {notice && <Alert tone="success">{notice}</Alert>}
      <Card title="Urutan pemakaian aturan">
        <p className="t-body muted">
          Yang dipakai untuk satu mahasiswa adalah aturan paling spesifik: angkatan dan prodi, lalu angkatan, lalu prodi, lalu default.
          {data && ` Bila tidak ada aturan yang cocok, sistem memakai cadangan ${data.fallbackMinPoints} poin.`}
        </p>
      </Card>
      <DataTable columns={columns} rows={data?.items || []} loading={!data && !error} empty="Belum ada aturan. Sistem memakai poin cadangan." />

      {form && (
        <Modal
          title={form.id ? `Ubah aturan: ${form.scope}` : 'Aturan SKKM baru'} onClose={() => setForm(null)}
          footer={(
            <>
              <Button variant="secondary" onClick={() => setForm(null)}>Batal</Button>
              <Button type="submit" form="skkm-form" disabled={form.saving}>{form.saving ? 'Menyimpan...' : 'Simpan'}</Button>
            </>
          )}
        >
          <form id="skkm-form" className="form-grid" onSubmit={save} noValidate>
            {form.errors._ && <Alert>{form.errors._}</Alert>}
            {!form.id && (
              <>
                <Input
                  label="Angkatan (kosongkan untuk semua)" type="number" value={form.entryYear} error={form.errors.entryYear}
                  hint="Contoh: 2026. Kosong berarti semua angkatan."
                  onChange={(e) => setForm({ ...form, entryYear: e.target.value })}
                />
                <RefSelect
                  label="Prodi (opsional)" endpoint="/study-programs" optionLabel={(o) => `${o.code} - ${o.name}`} value={form.studyProgramId} error={form.errors.studyProgramId}
                  hint="Kosong berarti semua prodi."
                  onChange={(e) => setForm({ ...form, studyProgramId: e.target.value })}
                />
              </>
            )}
            <Input label="Minimal poin" type="number" value={form.minPoints} error={form.errors.minPoints} onChange={(e) => setForm({ ...form, minPoints: e.target.value })} />
            <Input label="Catatan (opsional)" value={form.note} error={form.errors.note} onChange={(e) => setForm({ ...form, note: e.target.value })} />
            <Input label="Alasan (wajib, masuk audit log)" value={form.reason} error={form.errors.reason} onChange={(e) => setForm({ ...form, reason: e.target.value })} />
          </form>
        </Modal>
      )}

      {removing && (
        <Modal
          title={`Hapus aturan: ${removing.rule.scope}`} onClose={() => setRemoving(null)}
          footer={(
            <>
              <Button variant="secondary" onClick={() => setRemoving(null)}>Batal</Button>
              <Button type="submit" form="skkm-remove" disabled={removing.saving}>{removing.saving ? 'Menghapus...' : 'Hapus'}</Button>
            </>
          )}
        >
          <form id="skkm-remove" className="form-grid" onSubmit={remove} noValidate>
            {removing.error && <Alert>{removing.error}</Alert>}
            <p>Mahasiswa pada cakupan ini akan memakai aturan yang lebih umum, atau poin cadangan bila tidak ada.</p>
            <Input label="Alasan (wajib)" value={removing.reason} onChange={(e) => setRemoving({ ...removing, reason: e.target.value })} />
          </form>
        </Modal>
      )}
    </>
  );
}
