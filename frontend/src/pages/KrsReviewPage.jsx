import { useCallback, useEffect, useState } from 'react';
import { MagnifyingGlass, Eye } from '@phosphor-icons/react';
import { api } from '../api';
import { useAuth } from '../auth/AuthContext';
import { Alert, Badge, Button, Card, DataTable, Modal, PageHeader, Select, Tabs } from '../components/ui';
import { fmtDate, KRS_STATUS } from './krsShared';
import { fmtScore } from './gradeShared';
import { scheduleText } from './scheduleShared';

const PER_PAGE = 10;
const STAGE_LABEL = { pa: 'Tahap Dosen PA', prodi: 'Tahap Staf Prodi' };
// Tab = filter server yang sama dengan sebelumnya: status dan needsAction.
const TABS_APPROVER = [
  { key: 'menunggu', label: 'Menunggu keputusan saya', params: { needsAction: '1' } },
  { key: 'disetujui', label: 'Disetujui', params: { status: 'disetujui' } },
  { key: 'ditolak', label: 'Ditolak', params: { status: 'ditolak' } },
  { key: 'semua', label: 'Semua', params: {} },
];
const TABS_MONITOR = [
  { key: 'semua', label: 'Semua', params: {} },
  ...['diajukan', 'disetujui_pa', 'disetujui', 'ditolak'].map((v) => ({ key: v, label: KRS_STATUS[v][0], params: { status: v } })),
];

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
  const tabs = isApprover ? TABS_APPROVER : TABS_MONITOR;
  const [tab, setTab] = useState(tabs[0].key);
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
      Object.entries(tabs.find((t) => t.key === tab).params).forEach(([k, v]) => qs.set(k, v));
      const res = await api(`/krs?${qs}`);
      setRows(res.data);
      setMeta(res.meta);
    } catch (err) {
      setError(err.message);
    } finally {
      setLoading(false);
    }
  }, [page, query, tab, tabs]);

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
      <Tabs tabs={tabs} active={tab} onChange={(key) => { setPage(1); setTab(key); }} />
      <Card>
        <DataTable columns={columns} rows={rows} loading={loading} meta={meta} onPage={setPage} empty="Tidak ada KRS pada tab ini." />
      </Card>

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
            <dl className="kv-grid">
              <div><dt className="t-caption muted">NIM</dt><dd className="t-mono13">{k.studentIdentity || '-'}</dd></div>
              <div><dt className="t-caption muted">Periode</dt><dd className="t-body-m">{k.periodLabel}</dd></div>
              <div><dt className="t-caption muted">Dosen PA</dt><dd className="t-body-m">{k.advisorName || '-'}</dd></div>
              <div><dt className="t-caption muted">IPK</dt><dd className="t-num13">{k.studentGpa === null || k.studentGpa === undefined ? '-' : fmtScore(k.studentGpa)}</dd></div>
              <div><dt className="t-caption muted">Status</dt><dd><Badge tone={KRS_STATUS[k.status][1]}>{KRS_STATUS[k.status][0]}</Badge></dd></div>
            </dl>
            <DataTable columns={classColumns} rows={k.classes} empty="KRS kosong." />
            <p className="t-body-m">Total SKS: {k.totalCredits}</p>
            <ol className="timeline" aria-label="Riwayat keputusan">
              <li className="t-body">Diajukan mahasiswa{k.submittedAt ? ` · ${fmtDate(k.submittedAt)}` : ''}</li>
              {k.pa?.decidedByName && <li className="t-body">Dosen PA {k.pa.decidedByName} · {fmtDate(k.pa.decidedAt)}{k.pa.note ? `: ${k.pa.note}` : ''}</li>}
              {k.head?.decidedByName && <li className="t-body">Staf Prodi {k.head.decidedByName} · {fmtDate(k.head.decidedAt)}{k.head.note ? `: ${k.head.note}` : ''}</li>}
              {k.myStage && <li className="t-body muted">Menunggu keputusan Anda ({STAGE_LABEL[k.myStage]})</li>}
            </ol>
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
