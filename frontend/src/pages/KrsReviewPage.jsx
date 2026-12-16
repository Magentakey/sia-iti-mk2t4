import { useCallback, useEffect, useState } from 'react';
import { MagnifyingGlass, Eye } from '@phosphor-icons/react';
import { api } from '../api';
import { useAuth } from '../auth/AuthContext';
import { Alert, Badge, Button, DataTable, Modal, PageHeader, Select } from '../components/ui';
import { fmtDate, KRS_STATUS } from './krsShared';
import { fmtScore } from './gradeShared';
import { scheduleText } from './scheduleShared';

const PER_PAGE = 10;
const STAGE_LABEL = { pa: 'Tahap Dosen PA', prodi: 'Tahap Staf Prodi' };
const STATUS_OPTIONS = [{ value: '', label: 'Semua status' }, ...['diajukan', 'disetujui_pa', 'disetujui', 'ditolak'].map((v) => ({ value: v, label: KRS_STATUS[v][0] }))];

/**
 * Persetujuan KRS (Dosen PA, lalu Staf Prodi) dan pemantauan (Staf, Admin).
 * Kontrak: docs/openapi.yaml (/krs, /krs/{id}, /krs/{id}/decision). Tahap ditentukan server (myStage).
 */
export default function KrsReviewPage() {
  const { user } = useAuth();
  const isDosen = user.role === 'dosen';
  const isApprover = isDosen || user.role === 'staf_prodi';
  const [rows, setRows] = useState([]);
  const [meta, setMeta] = useState(null);
  const [page, setPage] = useState(1);
  const [q, setQ] = useState('');
  const [query, setQuery] = useState('');
  const [status, setStatus] = useState('');
  const [needsAction, setNeedsAction] = useState(isApprover);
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

  async function override(action, classId) {
    const reason = window.prompt('Alasan override (min. 5 karakter). Tercatat di audit log:');
    if (!reason) return;
    setDetail((x) => ({ ...x, saving: true, error: '' }));
    try {
      const res = await api(`/krs/${detail.krs.id}/override`, { method: 'POST', body: { action, classId, reason } });
      setDetail((x) => ({ ...x, krs: res.data, saving: false, addId: '' }));
      setNotice(action === 'add' ? 'Kelas ditambahkan ke KRS.' : 'Kelas dilepas dari KRS.');
      load();
    } catch (err) {
      const d = err.payload?.error?.details;
      setDetail((x) => ({ ...x, saving: false, error: d?.classId?.[0] || d?.reason?.[0] || err.message }));
    }
  }

  async function cancelKrs() {
    const reason = window.prompt('Batalkan seluruh KRS ini? Tulis alasan atau nomor surat (min. 5 karakter). Kursi dilepas dan KRS kembali menjadi draf.');
    if (!reason) return;
    setDetail((x) => ({ ...x, saving: true, error: '' }));
    try {
      await api(`/krs/${detail.krs.id}/cancel`, { method: 'POST', body: { reason } });
      setDetail(null);
      setNotice('KRS dibatalkan.');
      load();
    } catch (err) {
      const d = err.payload?.error?.details;
      setDetail((x) => ({ ...x, saving: false, error: d?.reason?.[0] || err.message }));
    }
  }

  useEffect(() => {
    const k0 = detail?.krs;
    if (!k0 || user.role !== 'staf_akademik' || k0.status !== 'disetujui') return;
    api(`/class-offerings?periodId=${k0.periodId}&studyProgramId=${k0.studyProgramId}&perPage=100`)
      .then((res) => setDetail((x) => (x ? { ...x, options: res.data } : x)))
      .catch(() => {});
  }, [detail?.krs?.id, detail?.krs?.status, user.role]); // eslint-disable-line react-hooks/exhaustive-deps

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
        title={isApprover ? 'Persetujuan KRS' : 'KRS mahasiswa'}
        subtitle={isDosen
          ? 'KRS mahasiswa bimbingan Anda (tahap Dosen PA).'
          : user.role === 'staf_prodi'
            ? 'KRS mahasiswa prodi Anda. Anda memutuskan tahap kedua, setelah Dosen PA menyetujui.'
            : 'Pantau pengajuan dan keputusan KRS. Keputusan diambil Dosen PA lalu Staf Prodi.'}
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
              <p className="t-body muted">Staf Prodi {k.head.decidedByName} ({fmtDate(k.head.decidedAt)}){k.head.note ? `: ${k.head.note}` : ''}</p>
            )}
            {user.role === 'staf_akademik' && k.status === 'disetujui' && (
              <div className="form-grid">
                <h3 className="t-h16">Override Staf Akademik</h3>
                <p className="t-caption muted">Boleh melewati jendela KRS, prasyarat, dan kuota penuh. Tidak melewati 24 SKS, bentrok jadwal, atau prodi mahasiswa. Alasan wajib dan tercatat.</p>
                <div className="toolbar toolbar-wide">
                  <Select
                    label="Tambah kelas" value={detail.addId || ''}
                    onChange={(e) => setDetail({ ...detail, addId: e.target.value })}
                    options={[{ value: '', label: 'Pilih kelas' }, ...(detail.options || []).filter((c) => !k.classes.some((x) => x.id === c.id)).map((c) => ({ value: c.id, label: `${c.courseCode} ${c.courseName} kelas ${c.name} (${c.filled}/${c.quota})` }))]}
                  />
                  <Button type="button" disabled={detail.saving || !detail.addId} onClick={() => override('add', detail.addId)}>Tambah</Button>
                </div>
                <div className="toolbar toolbar-wide">
                  {k.classes.length > 1 && k.classes.map((c) => (
                    <Button key={c.id} type="button" variant="secondary" disabled={detail.saving} onClick={() => override('remove', c.id)}>Lepas {c.courseCode}</Button>
                  ))}
                </div>
              </div>
            )}
            {user.role === 'staf_akademik' && ['diajukan', 'disetujui_pa', 'disetujui'].includes(k.status) && (
              <div>
                <Button type="button" variant="secondary" disabled={detail.saving} onClick={cancelKrs}>Batalkan KRS</Button>
              </div>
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
