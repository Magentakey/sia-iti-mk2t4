import { useCallback, useEffect, useState } from 'react';
import { MagnifyingGlass, Eye } from '@phosphor-icons/react';
import { api } from '../api';
import { useAuth } from '../auth/AuthContext';
import { Alert, Badge, Button, DataTable, Modal, PageHeader, Select } from '../components/ui';
import { fmtDate, KRS_STATUS } from './krsShared';
import { fmtScore } from './gradeShared';
import { scheduleText } from './scheduleShared';

const PER_PAGE = 10;
const STAGE_LABEL = { pa: 'Tahap Dosen PA', kaprodi: 'Tahap Kaprodi' };
const STATUS_OPTIONS = [{ value: '', label: 'Semua status' }, ...['diajukan', 'disetujui_pa', 'disetujui', 'ditolak'].map((v) => ({ value: v, label: KRS_STATUS[v][0] }))];

/**
 * Persetujuan KRS (Dosen PA, lalu Kaprodi) dan pemantauan (Staf, Admin).
 * Kontrak: docs/openapi.yaml (/krs, /krs/{id}, /krs/{id}/decision). Tahap ditentukan server (myStage).
 */
export default function KrsReviewPage() {
  const { user } = useAuth();
  const isDosen = user.role === 'dosen';
  const [rows, setRows] = useState([]);
  const [meta, setMeta] = useState(null);
  const [page, setPage] = useState(1);
  const [q, setQ] = useState('');
  const [query, setQuery] = useState('');
  const [status, setStatus] = useState('');
  const [needsAction, setNeedsAction] = useState(isDosen);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');
  const [detail, setDetail] = useState(null); // { krs, decision, note, error, saving }

  const load = useCallback(async () => {
    setLoading(true);
    setError('');
    try {
      const qs = new URLSearchParams({ page, perPage: PER_PAGE });
      if (query) qs.set('q', query);
      if (status) qs.set('status', status);
      if (needsAction) qs.set('needsAction', '1');
      const res = await api(`/krs?${qs}`);
      setRows(res.data);
      setMeta(res.meta);
    } catch (err) {
      setError(err.message);
    } finally {
      setLoading(false);
    }
  }, [page, query, status, needsAction]);

  useEffect(() => { load(); }, [load]);

  async function open(row) {
    setError('');
    try {
      const res = await api(`/krs/${row.id}`);
      setDetail({ krs: res.data, decision: '', note: '', error: '', saving: false });
    } catch (err) {
      setError(err.message);
    }
  }

  async function decide(decision) {
    setDetail((d) => ({ ...d, saving: true, error: '' }));
    try {
      await api(`/krs/${detail.krs.id}/decision`, { method: 'POST', body: { decision, note: detail.note.trim() || undefined } });
      setDetail(null);
      setNotice(decision === 'setuju' ? 'KRS disetujui.' : 'KRS ditolak.');
      load();
    } catch (err) {
      const d = err.payload?.error?.details;
      setDetail((x) => ({ ...x, saving: false, error: d?.note?.[0] || d?.decision?.[0] || err.message }));
    }
  }

  const columns = [
    { key: 'studentIdentity', header: 'NRP', mono: true, render: (r) => r.studentIdentity || '-' },
    { key: 'studentName', header: 'Mahasiswa' },
    { key: 'periodLabel', header: 'Periode' },
    { key: 'totalCredits', header: 'SKS', num: true },
    { key: 'submittedAt', header: 'Diajukan', render: (r) => fmtDate(r.submittedAt) },
    {
      key: 'status', header: 'Status',
      render: (r) => (
        <>
          <Badge tone={KRS_STATUS[r.status][1]}>{KRS_STATUS[r.status][0]}</Badge>
          {r.myStage && <div className="t-body muted">{STAGE_LABEL[r.myStage]}</div>}
        </>
      ),
    },
    {
      key: '_act', header: '',
      render: (r) => (
        <button className="icon-btn" onClick={() => open(r)} aria-label={`Tinjau KRS ${r.studentName}`}><Eye size={18} /></button>
      ),
    },
  ];

  const k = detail?.krs;
  const classColumns = [
    { key: 'courseCode', header: 'Kode', mono: true },
    { key: 'courseName', header: 'Mata kuliah' },
    { key: 'name', header: 'Kelas' },
    { key: 'credits', header: 'SKS', num: true },
    { key: 'lecturerName', header: 'Dosen', render: (c) => c.lecturerName || '-' },
    { key: 'schedule', header: 'Jadwal', render: (c) => (c.schedule?.length ? scheduleText(c.schedule) : '-') },
  ];

  return (
    <>
      <PageHeader
        title={isDosen ? 'Persetujuan KRS' : 'KRS mahasiswa'}
        subtitle={isDosen
          ? 'KRS mahasiswa bimbingan Anda (tahap Dosen PA) dan prodi yang Anda pimpin (tahap Kaprodi).'
          : 'Pantau pengajuan dan keputusan KRS. Keputusan hanya diambil Dosen PA dan Kaprodi.'}
      />
      {error && <Alert>{error}</Alert>}
      {notice && <Alert tone="success">{notice}</Alert>}
      <form className="toolbar" onSubmit={(e) => { e.preventDefault(); setPage(1); setQuery(q.trim()); }}>
        <div className="input-wrap grow">
          <MagnifyingGlass size={18} className="input-lead" aria-hidden="true" />
          <input className="input has-lead" placeholder="Cari nama atau NRP..." value={q} onChange={(e) => setQ(e.target.value)} aria-label="Cari" />
        </div>
        <Button variant="secondary" type="submit">Cari</Button>
      </form>
      <div className="toolbar toolbar-wide">
        <Select label="Status" value={status} onChange={(e) => { setPage(1); setStatus(e.target.value); }} options={STATUS_OPTIONS} />
        {isDosen && (
          <label className="t-body" style={{ display: 'flex', gap: 'var(--space-8)', alignItems: 'center' }}>
            <input type="checkbox" checked={needsAction} onChange={(e) => { setPage(1); setNeedsAction(e.target.checked); }} />
            Hanya yang menunggu keputusan saya
          </label>
        )}
      </div>
      <DataTable columns={columns} rows={rows} loading={loading} meta={meta} onPage={setPage} empty="Tidak ada KRS." />

      {detail && (
        <Modal
          wide
          title={`KRS ${k.studentName}`}
          onClose={() => setDetail(null)}
          footer={k.myStage ? (
            <>
              <Button variant="secondary" type="button" onClick={() => setDetail(null)}>Tutup</Button>
              <Button variant="secondary" type="button" disabled={detail.saving || !detail.note.trim()} onClick={() => decide('tolak')}>Tolak</Button>
              <Button type="button" disabled={detail.saving} onClick={() => decide('setuju')}>{detail.saving ? 'Memproses...' : 'Setujui'}</Button>
            </>
          ) : <Button variant="secondary" type="button" onClick={() => setDetail(null)}>Tutup</Button>}
        >
          <div className="form-grid">
            {detail.error && <Alert>{detail.error}</Alert>}
            <p className="t-body">
              {k.studentIdentity || '-'} · Periode {k.periodLabel} · Dosen PA: {k.advisorName || '-'} · IPK {k.studentGpa === null || k.studentGpa === undefined ? '-' : fmtScore(k.studentGpa)} · <Badge tone={KRS_STATUS[k.status][1]}>{KRS_STATUS[k.status][0]}</Badge>
            </p>
            <DataTable columns={classColumns} rows={k.classes} empty="KRS kosong." />
            <p className="t-body-m">Total SKS: {k.totalCredits}</p>
            {k.pa?.decidedByName && (
              <p className="t-body muted">Dosen PA {k.pa.decidedByName} ({fmtDate(k.pa.decidedAt)}){k.pa.note ? `: ${k.pa.note}` : ''}</p>
            )}
            {k.head?.decidedByName && (
              <p className="t-body muted">Kaprodi {k.head.decidedByName} ({fmtDate(k.head.decidedAt)}){k.head.note ? `: ${k.head.note}` : ''}</p>
            )}
            {k.myStage && (
              <div>
                <label className="t-body-m" htmlFor="krs-note">Catatan (wajib bila menolak)</label>
                <textarea
                  id="krs-note" className="input" rows={3} maxLength={500} value={detail.note}
                  onChange={(e) => setDetail({ ...detail, note: e.target.value })}
                />
              </div>
            )}
          </div>
        </Modal>
      )}
    </>
  );
}
