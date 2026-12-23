import { useCallback, useEffect, useState } from 'react';
import { useNavigate, useParams } from 'react-router-dom';
import { api } from '../api';
import { useAuth } from '../auth/AuthContext';
import QrCode from '../components/QrCode';
import { Alert, Badge, Button, Card, DataTable, Input, Modal, PageHeader, Select, Skeleton } from '../components/ui';
import { fmtDate, fmtDay, firstErrors, GENERIC_STATUS, PrintButton, Textarea, usePaged } from './recordsShared';

const EMPTY_DETAILS = { institution: '', address: '', startDate: '', endDate: '' };
const STATUS_OPTIONS = ['diproses', 'selesai', 'diambil', 'ditolak', 'dibatalkan'];

/** Pengajuan surat. Mahasiswa: /letters/mine, POST /letters, POST /letters/{id}/cancel, GET /letters/mine/{id}/document. */
export function LettersMinePage({ embedded = false }) {
  const navigate = useNavigate();
  const [data, setData] = useState(null);
  const [form, setForm] = useState({ type: '', purpose: '', copies: '1', details: EMPTY_DETAILS });
  const [errors, setErrors] = useState({});
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');
  const load = useCallback(() => api('/letters/mine').then((r) => setData(r.data)).catch((e) => setError(e.message)), []);
  useEffect(() => { load(); }, [load]);

  const options = data?.typeOptions || [];
  const type = form.type || options.find((o) => !o.unavailableReason)?.code || options[0]?.code || '';
  const current = options.find((o) => o.code === type);
  const setDetail = (k) => (e) => setForm({ ...form, details: { ...form.details, [k]: e.target.value } });

  async function submit(e) {
    e.preventDefault(); setError(''); setErrors({}); setNotice('');
    const body = { type, purpose: form.purpose.trim(), copies: Number(form.copies) };
    if (current?.needsDetails) {
      body.details = Object.fromEntries(Object.entries(form.details).map(([k, v]) => [k, v.trim()]).filter(([, v]) => v !== ''));
    }
    try {
      await api('/letters', { method: 'POST', body });
      setForm({ type, purpose: '', copies: '1', details: EMPTY_DETAILS }); setNotice('Pengajuan dikirim.'); load();
    } catch (err) { const f = firstErrors(err); setErrors(f); setError(Object.keys(f).length ? '' : err.message); }
  }

  async function cancel(row) {
    setError(''); setNotice('');
    try { await api(`/letters/${row.id}/cancel`, { method: 'POST' }); setNotice('Pengajuan dibatalkan.'); load(); } catch (err) { setError(err.message); }
  }

  const cols = [
    { key: 'typeLabel', header: 'Jenis' }, { key: 'purpose', header: 'Keperluan' },
    { key: 'createdAt', header: 'Diajukan', render: (r) => fmtDate(r.createdAt) },
    { key: 'status', header: 'Status', render: (r) => (
      <>
        <Badge tone={GENERIC_STATUS[r.status][1]}>{GENERIC_STATUS[r.status][0]}</Badge>
        {r.revokedAt && <> <Badge tone="danger">Dicabut</Badge></>}
      </>
    ) },
    { key: 'letterNumber', header: 'Nomor surat', render: (r) => r.letterNumber || '-' },
    { key: 'note', header: 'Catatan', render: (r) => (r.revokedAt ? 'Surat dicabut. Hubungi Biro Akademik.' : r.note || '-') },
    { key: '_a', header: '', render: (r) => (
      <div className="row-actions">
        {r.status === 'diproses' && <Button variant="secondary" onClick={() => cancel(r)}>Batalkan</Button>}
        {['selesai', 'diambil'].includes(r.status) && !r.revokedAt && <Button variant="secondary" onClick={() => navigate(`/surat/${r.id}/cetak`)}>Cetak templat</Button>}
      </div>
    ) },
  ];
  return (
    <>
      {!embedded && <PageHeader title="Pengajuan surat" subtitle="Ajukan surat keterangan. Setelah selesai, cetak templatnya lalu ambil surat bertanda tangan di Biro Akademik." />}
      {error && <Alert>{error}</Alert>}
      {notice && <Alert tone="success">{notice}</Alert>}
      <Card title="Pengajuan baru">
      {!data && !error ? <Skeleton width="100%" height={200} /> : (
      <form className="form-grid" onSubmit={submit}>
        <Select label="Jenis surat" value={type} error={errors.type} onChange={(e) => setForm({ ...form, type: e.target.value })}
          options={options.map((o) => ({ value: o.code, label: o.unavailableReason ? `${o.label} (belum tersedia)` : o.label }))} />
        {current?.unavailableReason && <Alert tone="warning">{current.unavailableReason}</Alert>}
        {current?.needsDetails && (
          <>
            <Input label="Instansi tujuan" value={form.details.institution} error={errors['details.institution']} onChange={setDetail('institution')} />
            <Input label="Alamat instansi (opsional)" value={form.details.address} error={errors['details.address']} onChange={setDetail('address')} />
            <Input label="Mulai" type="date" value={form.details.startDate} error={errors['details.startDate']} onChange={setDetail('startDate')} />
            <Input label="Selesai" type="date" value={form.details.endDate} error={errors['details.endDate']} onChange={setDetail('endDate')} />
          </>
        )}
        <Textarea label="Keperluan" value={form.purpose} error={errors.purpose} onChange={(e) => setForm({ ...form, purpose: e.target.value })} />
        <Select label="Jumlah salinan" value={form.copies} error={errors.copies} onChange={(e) => setForm({ ...form, copies: e.target.value })}
          options={[1, 2, 3, 4, 5].map((n) => ({ value: String(n), label: String(n) }))} />
        <div><Button type="submit" disabled={Boolean(current?.unavailableReason)}>Ajukan</Button></div>
      </form>
      )}
      </Card>
      <DataTable columns={cols} rows={data?.items || []} loading={!data && !error} empty="Belum ada pengajuan surat." />
    </>
  );
}

/** Templat surat untuk dicetak lewat browser. Mahasiswa: /letters/mine/{id}/document; staf: /letters/{id}/document. */
export function LetterPrintPage({ mine = false }) {
  const { id } = useParams();
  const [d, setD] = useState(null);
  const [error, setError] = useState('');
  useEffect(() => { api(mine ? `/letters/mine/${id}/document` : `/letters/${id}/document`).then((r) => setD(r.data)).catch((e) => setError(e.message)); }, [id, mine]);
  const c = d?.content;
  const issued = d?.issuedAt ? fmtDay(d.issuedAt.slice(0, 10)) : '';
  return (
    <>
      <PageHeader title="Templat surat" subtitle="Cetak lewat dialog cetak browser (atau simpan sebagai PDF), lalu minta tanda tangan di Biro Akademik. Kode QR di bagian bawah memungkinkan pihak lain memeriksa keaslian surat." actions={d && <PrintButton />} />
      {error && <Alert>{error}</Alert>}
      {d && (
        <>
          {d.copies > 1 && <Alert tone="info">Surat ini diminta {d.copies} salinan. Cetak sebanyak itu.</Alert>}
          <div className="sheet letter">
            <p className="letter-head"><strong>{c.institution}</strong><br />{c.office}</p>
            <h1 className="t-h20">{c.title}</h1>
            <p className="letter-number">Nomor: {d.letterNumber}</p>
            <p>{c.intro}</p>
            <table className="letter-fields"><tbody>{c.fields.map(([k, v]) => <tr key={k}><td>{k}</td><td>: {v}</td></tr>)}</tbody></table>
            {c.paragraphs.map((p) => <p key={p}>{p}</p>)}
            {c.table && (
              <table><thead><tr>{c.table.columns.map((h) => <th key={h}>{h}</th>)}</tr></thead>
                <tbody>{c.table.rows.map((r, i) => <tr key={i}>{r.map((v, j) => <td key={j}>{v}</td>)}</tr>)}</tbody></table>
            )}
            {c.purpose && <p>Surat ini dibuat untuk keperluan: {c.purpose}</p>}
            <p>{c.closing}</p>
            <div className="letter-sign">
              <p>{c.city ? `${c.city}, ` : ''}{issued}</p>
              <p>{c.signerTitle}</p>
              <p className="letter-sign-space">{c.signerName ? `(${c.signerName})` : '(................................)'}</p>
            </div>
            {d.verification && (
              <div className="letter-verify">
                <QrCode value={d.verification.url} size={96} label="Kode QR verifikasi surat" />
                <p>
                  Dokumen ini ditandatangani secara elektronik. Periksa keaslian dengan memindai kode QR atau membuka<br />
                  <span className="letter-verify-url">{d.verification.url}</span>
                </p>
              </div>
            )}
          </div>
        </>
      )}
    </>
  );
}

function csvCell(v) { return `"${String(v ?? '').replace(/"/g, '""')}"`; }

/** Staf Akademik/Staf Prodi memproses; Admin hanya membaca. Jenis surat dikelola Staf Akademik. */
export function LettersManagePage() {
  const { user } = useAuth();
  const navigate = useNavigate();
  const canDecide = ['staf_akademik', 'staf_prodi'].includes(user.role);
  const canRevoke = user.role === 'staf_akademik';
  const [f, setF] = useState({ status: 'diproses', type: '', q: '', from: '', to: '', overdue: '' });
  const { rows, meta, loading, error, setPage, reload } = usePaged('/letters', f);
  const [types, setTypes] = useState([]);
  const [sel, setSel] = useState(null);
  const [rev, setRev] = useState(null);
  const [notice, setNotice] = useState('');
  const [exporting, setExporting] = useState(false);
  const [exportError, setExportError] = useState('');
  const loadTypes = useCallback(() => api('/letter-types').then((r) => setTypes(r.data)).catch(() => setTypes([])), []);
  useEffect(() => { loadTypes(); }, [loadTypes]);
  const set = (k) => (e) => setF({ ...f, [k]: e.target.value });

  async function act(action) {
    setSel((s) => ({ ...s, saving: true, error: '' }));
    try {
      await api(`/letters/${sel.item.id}/decision`, { method: 'POST', body: { action, note: sel.note.trim() || undefined } });
      setSel(null); setNotice('Tersimpan.'); reload();
    } catch (err) { const g = firstErrors(err); setSel((s) => ({ ...s, saving: false, error: g.note || g.action || err.message })); }
  }

  async function revoke() {
    setRev((x) => ({ ...x, saving: true, error: '' }));
    try {
      await api(`/letters/${rev.item.id}/revoke`, { method: 'POST', body: { reason: rev.reason.trim() } });
      setRev(null); setNotice('Surat dicabut.'); reload();
    } catch (err) { const g = firstErrors(err); setRev((x) => ({ ...x, saving: false, error: g.reason || err.message })); }
  }

  async function exportCsv() {
    setExporting(true); setExportError('');
    try {
      const all = [];
      for (let page = 1; ; page += 1) {
        const qs = new URLSearchParams({ page, perPage: 100 });
        Object.entries(f).forEach(([k, v]) => v !== '' && qs.set(k, v));
        const res = await api(`/letters?${qs}`);
        all.push(...res.data);
        if (page >= res.meta.totalPages) break;
      }
      const head = ['NIM', 'Nama', 'Jenis', 'Keperluan', 'Salinan', 'Status', 'Nomor surat', 'Diajukan', 'Menunggu (hari)'];
      const lines = [head, ...all.map((r) => [r.studentIdentity, r.studentName, r.typeLabel, r.purpose, r.copies, r.revokedAt ? 'Dicabut' : GENERIC_STATUS[r.status][0], r.letterNumber, r.createdAt?.slice(0, 10), r.waitingDays])];
      const blob = new Blob([`\uFEFF${lines.map((l) => l.map(csvCell).join(',')).join('\r\n')}`], { type: 'text/csv;charset=utf-8' });
      const a = document.createElement('a');
      a.href = URL.createObjectURL(blob); a.download = 'rekap-pengajuan-surat.csv'; a.click(); URL.revokeObjectURL(a.href);
    } catch (err) { setExportError(err.message); } finally { setExporting(false); }
  }

  const cols = [
    { key: 'studentName', header: 'Mahasiswa', render: (r) => `${r.studentIdentity || '-'} ${r.studentName}` },
    { key: 'typeLabel', header: 'Jenis', render: (r) => (r.copies > 1 ? `${r.typeLabel} (${r.copies}x)` : r.typeLabel) },
    { key: 'purpose', header: 'Keperluan' },
    { key: 'status', header: 'Status', render: (r) => (
      <>
        <Badge tone={GENERIC_STATUS[r.status][1]}>{GENERIC_STATUS[r.status][0]}</Badge>
        {r.revokedAt && <> <Badge tone="danger">Dicabut</Badge></>}
        {r.waitingDays !== null && <> <Badge tone={r.overdue ? 'danger' : 'neutral'}>{r.waitingDays} hari{r.overdue ? ' (terlambat)' : ''}</Badge></>}
      </>
    ) },
    { key: 'letterNumber', header: 'Nomor', render: (r) => r.letterNumber || '-' },
    { key: '_a', header: '', render: (r) => (
      <div className="row-actions">
        {canDecide && !r.revokedAt && ['diproses', 'selesai'].includes(r.status) && <Button variant="secondary" onClick={() => setSel({ item: r, note: '', error: '' })}>Proses</Button>}
        {canDecide && !r.revokedAt && ['selesai', 'diambil'].includes(r.status) && <Button variant="secondary" onClick={() => navigate(`/akademik/surat/${r.id}/cetak`)}>Cetak templat</Button>}
        {canRevoke && !r.revokedAt && ['selesai', 'diambil'].includes(r.status) && <Button variant="secondary" onClick={() => setRev({ item: r, reason: '', error: '' })}>Cabut</Button>}
      </div>
    ) },
  ];
  const d = sel?.item.details;
  return (
    <>
      <PageHeader title="Pengajuan surat" subtitle={canDecide ? 'Terbitkan nomor surat, tolak dengan alasan, cetak templat, atau tandai sudah diambil.' : 'Daftar pengajuan surat (hanya baca).'}
        actions={<Button variant="secondary" disabled={exporting} onClick={exportCsv}>{exporting ? 'Menyiapkan...' : 'Ekspor CSV'}</Button>} />
      {error && <Alert>{error}</Alert>}
      {notice && <Alert tone="success">{notice}</Alert>}
      {exportError && <Alert>{exportError}</Alert>}
      <Card>
        <div className="filter-grid filter-flush">
          <Select label="Status" value={f.status} onChange={set('status')} options={[{ value: '', label: 'Semua' }, ...STATUS_OPTIONS.map((v) => ({ value: v, label: GENERIC_STATUS[v][0] }))]} />
          <Select label="Jenis" value={f.type} onChange={set('type')} options={[{ value: '', label: 'Semua' }, ...types.map((t) => ({ value: t.code, label: t.label }))]} />
          <Input label="Cari mahasiswa" value={f.q} onChange={set('q')} />
          <Input label="Diajukan dari" type="date" value={f.from} onChange={set('from')} />
          <Input label="Sampai" type="date" value={f.to} onChange={set('to')} />
          <Select label="SLA" value={f.overdue} onChange={set('overdue')} options={[{ value: '', label: 'Semua' }, { value: '1', label: 'Terlambat saja' }]} />
        </div>
      </Card>
      <DataTable columns={cols} rows={rows} loading={loading} meta={meta} onPage={setPage} empty="Tidak ada pengajuan yang cocok." />
      {user.role === 'staf_akademik' && <LetterTypesPanel types={types} reload={loadTypes} />}
      {rev && (
        <Modal title={`Cabut surat ${rev.item.letterNumber}`} onClose={() => setRev(null)}
          footer={<Button disabled={rev.saving || rev.reason.trim().length < 5} onClick={revoke}>Cabut surat</Button>}>
          <div className="form-grid">
          {rev.error && <Alert>{rev.error}</Alert>}
          <p>{rev.item.typeLabel} · {rev.item.studentName}</p>
          <Alert tone="warning">Surat tidak berlaku lagi: halaman verifikasi QR menyatakan dicabut, cetak ditutup, dan mahasiswa diberi tahu. Tidak bisa dibatalkan.</Alert>
          <Textarea label="Alasan pencabutan (minimal 5 karakter)" value={rev.reason} onChange={(e) => setRev({ ...rev, reason: e.target.value })} />
          </div>
        </Modal>
      )}
      {sel && (
        <Modal title={`${sel.item.typeLabel} · ${sel.item.studentName}`} onClose={() => setSel(null)}
          footer={<>
            {sel.item.status === 'diproses' && <><Button variant="secondary" disabled={sel.saving} onClick={() => act('tolak')}>Tolak</Button><Button disabled={sel.saving} onClick={() => act('selesai')}>Selesai dan beri nomor</Button></>}
            {sel.item.status === 'selesai' && <Button disabled={sel.saving} onClick={() => act('diambil')}>Tandai sudah diambil</Button>}
          </>}>
          <div className="form-grid">
          {sel.error && <Alert>{sel.error}</Alert>}
          <dl className="kv-grid">
            <div><dt className="t-caption muted">Keperluan</dt><dd>{sel.item.purpose}</dd></div>
            <div><dt className="t-caption muted">Salinan</dt><dd>{sel.item.copies}</dd></div>
            {d && <div><dt className="t-caption muted">Instansi</dt><dd>{d.institution}{d.address ? `, ${d.address}` : ''}</dd></div>}
            {d && <div><dt className="t-caption muted">Rencana</dt><dd>{fmtDay(d.startDate)} sampai {fmtDay(d.endDate)}</dd></div>}
          </dl>
          {sel.item.status === 'diproses' && <Textarea label="Catatan (wajib bila menolak)" value={sel.note} onChange={(e) => setSel({ ...sel, note: e.target.value })} />}
          </div>
        </Modal>
      )}
    </>
  );
}

function LetterTypesPanel({ types, reload }) {
  const [label, setLabel] = useState('');
  const [prodi, setProdi] = useState(false);
  const [error, setError] = useState('');

  async function add(e) {
    e.preventDefault(); setError('');
    try { await api('/letter-types', { method: 'POST', body: { label: label.trim(), prodiCanProcess: prodi } }); setLabel(''); setProdi(false); reload(); } catch (err) { setError(firstErrors(err).label || err.message); }
  }
  async function patch(t, body) {
    setError('');
    try { await api(`/letter-types/${t.id}`, { method: 'PATCH', body }); reload(); } catch (err) { setError(err.message); }
  }
  const cols = [
    { key: 'label', header: 'Jenis surat' },
    { key: 'builtin', header: 'Templat', render: (r) => (r.builtin ? 'Bawaan' : 'Umum') },
    { key: 'usedCount', header: 'Dipakai' },
    { key: 'prodiCanProcess', header: 'Staf Prodi boleh memproses', render: (r) => <Button variant="secondary" onClick={() => patch(r, { prodiCanProcess: !r.prodiCanProcess })}>{r.prodiCanProcess ? 'Ya' : 'Tidak'}</Button> },
    { key: 'active', header: 'Status', render: (r) => <Button variant="secondary" onClick={() => patch(r, { active: !r.active })}>{r.active ? 'Aktif (nonaktifkan)' : 'Nonaktif (aktifkan)'}</Button> },
  ];
  return (
    <>
      <Card title="Jenis surat" subtitle="Jenis baru memakai templat umum (data mahasiswa dan keperluan). Jenis tidak dihapus, cukup dinonaktifkan.">
        <form className="form-grid" onSubmit={add}>
          {error && <Alert>{error}</Alert>}
          <Input label="Nama jenis surat baru" value={label} onChange={(e) => setLabel(e.target.value)} />
          <label className="t-body"><input type="checkbox" checked={prodi} onChange={(e) => setProdi(e.target.checked)} /> Staf Prodi boleh memproses</label>
          <div><Button type="submit" variant="secondary" disabled={label.trim().length < 3}>Tambah jenis</Button></div>
        </form>
      </Card>
      <DataTable columns={cols} rows={types} />
    </>
  );
}
