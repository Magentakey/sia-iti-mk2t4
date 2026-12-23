import { useCallback, useEffect, useState } from 'react';
import { api } from '../api';
import { Alert, Badge, Button, Card, DataTable, Input, Modal, PageHeader, Select, Skeleton, Tabs } from '../components/ui';
import { fmtDate, firstErrors, GENERIC_STATUS, usePaged } from './recordsShared';

const FIELDS = [
  ['birthPlace', 'Tempat lahir'], ['birthDate', 'Tanggal lahir', 'date'], ['gender', 'Jenis kelamin', 'gender'], ['religion', 'Agama'],
  ['address', 'Alamat'], ['city', 'Kota'], ['province', 'Provinsi'], ['postalCode', 'Kode pos'], ['nik', 'NIK (16 digit)'],
  ['motherName', 'Nama ibu'], ['fatherName', 'Nama ayah'], ['parentPhone', 'Telepon orang tua'], ['guardianName', 'Nama wali'], ['guardianPhone', 'Telepon wali'],
  ['emergencyName', 'Kontak darurat'], ['emergencyPhone', 'Telepon darurat'], ['schoolName', 'Asal sekolah'], ['schoolYear', 'Tahun lulus sekolah'],
];
const FIELD_LABEL = Object.fromEntries(FIELDS.map(([k, l]) => [k, l]));

/** Biodata mahasiswa (bertab: data, log perubahan). Kontrak: /biodata/mine, /biodata/mine/log. NIK hanya tampil tersamar. */
export function BiodataMinePage() {
  const [tab, setTab] = useState('data');
  const [data, setData] = useState(null);
  const [form, setForm] = useState({});
  const [log, setLog] = useState([]);
  const [errors, setErrors] = useState({});
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');
  const load = useCallback(async () => {
    try {
      const [b, l] = await Promise.all([api('/biodata/mine'), api('/biodata/mine/log')]);
      setData(b.data); setLog(l.data);
      setForm(Object.fromEntries(FIELDS.map(([k]) => [k, k === 'nik' ? '' : (b.data[k] ?? '')])));
    } catch (e) { setError(e.message); }
  }, []);
  useEffect(() => { load(); }, [load]);

  async function save(e) {
    e.preventDefault(); setError(''); setErrors({}); setNotice('');
    const body = {};
    FIELDS.forEach(([k]) => { if (k === 'nik' && form.nik === '') return; body[k] = form[k] === '' ? null : (k === 'schoolYear' ? Number(form[k]) : form[k]); });
    try { const res = await api('/biodata/mine', { method: 'PUT', body }); setNotice(res.message); load(); }
    catch (err) { const f = firstErrors(err); setErrors(f); setError(Object.keys(f).length ? 'Periksa isian yang ditandai.' : err.message); }
  }
  const set = (k) => (e) => setForm({ ...form, [k]: e.target.value });
  return (
    <>
      <PageHeader title="Biodata" subtitle="Data pribadi Anda. Setiap perubahan perlu divalidasi ulang Staf Akademik." />
      {error && <Alert>{error}</Alert>}
      {notice && <Alert tone="success">{notice}</Alert>}
      {data && (
        <div className="row-actions page-status">
          <span className="t-body-m">Status</span>
          <Badge tone={GENERIC_STATUS[data.status][1]}>{GENERIC_STATUS[data.status][0]}</Badge>
          {data.missing.length > 0 && <span className="t-body muted">Belum lengkap: {data.missing.join(', ')}.</span>}
        </div>
      )}
      <Tabs tabs={[{ key: 'data', label: 'Data diri' }, { key: 'log', label: 'Log perubahan' }]} active={tab} onChange={setTab} />
      {tab === 'data' && !data && !error && <Card><Skeleton width="100%" height={240} /></Card>}
      {tab === 'data' && data && (
        <Card>
        <form onSubmit={save}>
          <div className="form-cols">
            {FIELDS.map(([k, label, kind]) => kind === 'gender'
              ? <Select key={k} label={label} value={form[k]} error={errors[k]} onChange={set(k)} options={[{ value: '', label: '-' }, { value: 'L', label: 'Laki-laki' }, { value: 'P', label: 'Perempuan' }]} />
              : <Input key={k} label={label} type={kind || 'text'} value={form[k]} error={errors[k]} onChange={set(k)}
                  hint={k === 'nik' && data.nik ? `Tersimpan: ${data.nik}. Kosongkan bila tidak diubah.` : undefined} autoComplete="off" />)}
          </div>
          <div className="card-foot"><Button type="submit">Simpan</Button></div>
        </form>
        </Card>
      )}
      {tab === 'log' && (
        <DataTable columns={[{ key: 'at', header: 'Waktu', render: (r) => fmtDate(r.at) }, { key: 'fields', header: 'Bagian yang diubah', render: (r) => r.fields.map((f) => FIELD_LABEL[f] || f).join(', ') }]} rows={log} loading={!data && !error} empty="Belum ada perubahan." />
      )}
    </>
  );
}

/** Staf Akademik/Staf Prodi membaca; hanya Staf Akademik memvalidasi. Kontrak: /biodata, /biodata/{id}, /biodata/{id}/validate. */
export function BiodataManagePage({ canValidate }) {
  const [status, setStatus] = useState('perlu_validasi');
  const [q, setQ] = useState('');
  const { rows, meta, loading, error, setPage, reload } = usePaged('/biodata', { status, q });
  const [sel, setSel] = useState(null);
  const [notice, setNotice] = useState('');
  async function open(r) { try { const res = await api(`/biodata/${r.studentId}`); setSel({ ...res.data, id: r.studentId }); } catch (e) { setSel({ error: e.message }); } }
  async function validate() {
    try { await api(`/biodata/${sel.id}/validate`, { method: 'POST' }); setSel(null); setNotice('Biodata divalidasi.'); reload(); } catch (e) { const f = firstErrors(e); setSel((s) => ({ ...s, error: f.biodata || e.message })); }
  }
  const cols = [
    { key: 'studentName', header: 'Mahasiswa', render: (r) => `${r.studentIdentity || '-'} ${r.studentName}` },
    { key: 'status', header: 'Status', render: (r) => <Badge tone={GENERIC_STATUS[r.status][1]}>{GENERIC_STATUS[r.status][0]}</Badge> },
    { key: '_a', header: '', render: (r) => r.status !== 'kosong' && <Button variant="secondary" onClick={() => open(r)}>Lihat</Button> },
  ].map((c) => c);
  return (
    <>
      <PageHeader title="Biodata mahasiswa" subtitle="Data pribadi bersifat rahasia; setiap pembukaan tercatat." />
      {error && <Alert>{error}</Alert>}
      {notice && <Alert tone="success">{notice}</Alert>}
      <Card>
        <div className="filter-grid filter-flush">
          <Select label="Status" value={status} onChange={(e) => setStatus(e.target.value)} options={[{ value: '', label: 'Semua' }, ...['kosong', 'perlu_validasi', 'valid'].map((v) => ({ value: v, label: GENERIC_STATUS[v][0] }))]} />
          <Input label="Cari" value={q} onChange={(e) => setQ(e.target.value)} placeholder="Nama atau NIM" />
        </div>
      </Card>
      <DataTable columns={cols} rows={rows.map((r) => ({ ...r, id: r.studentId }))} loading={loading} meta={meta} onPage={setPage} empty="Tidak ada mahasiswa yang cocok." />
      {sel && (
        <Modal wide title={sel.studentName || 'Biodata'} onClose={() => setSel(null)}
          footer={canValidate && sel.status === 'perlu_validasi' && <Button onClick={validate}>Validasi</Button>}>
          {sel.error && <Alert>{sel.error}</Alert>}
          <dl className="kv-grid">{FIELDS.map(([k, l]) => <div key={k}><dt className="t-caption muted">{l}</dt><dd>{sel[k] ?? '-'}</dd></div>)}</dl>
        </Modal>
      )}
    </>
  );
}
