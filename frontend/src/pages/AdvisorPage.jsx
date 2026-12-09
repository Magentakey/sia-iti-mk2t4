import { useCallback, useEffect, useState } from 'react';
import { MagnifyingGlass, UserMinus, UserPlus } from '@phosphor-icons/react';
import { api } from '../api';
import { useAuth } from '../auth/AuthContext';
import RefSelect from '../components/RefSelect';
import { Alert, Badge, Button, DataTable, Modal, PageHeader, Select } from '../components/ui';

const PER_PAGE = 10;
const MANAGE_ROLES = ['staf_akademik', 'staf_prodi']; // Admin hanya membaca

/** Penugasan Dosen PA per mahasiswa. Kontrak: docs/openapi.yaml (/students, /advisor-assignments). */
export default function AdvisorPage() {
  const { user } = useAuth();
  const canManage = MANAGE_ROLES.includes(user.role);
  const [rows, setRows] = useState([]);
  const [meta, setMeta] = useState(null);
  const [page, setPage] = useState(1);
  const [q, setQ] = useState('');
  const [query, setQuery] = useState('');
  const [advisor, setAdvisor] = useState('');
  const [programs, setPrograms] = useState([]);
  const [programId, setProgramId] = useState('');
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [assigning, setAssigning] = useState(null); // { student, lecturerId, error, saving }
  const [ending, setEnding] = useState(null); // { student, error, saving }

  const load = useCallback(async () => {
    setLoading(true);
    setError('');
    try {
      const qs = new URLSearchParams({ page, perPage: PER_PAGE });
      if (query) qs.set('q', query);
      if (advisor) qs.set('advisor', advisor);
      if (programId) qs.set('studyProgramId', programId);
      const res = await api(`/students?${qs}`);
      setRows(res.data);
      setMeta(res.meta);
    } catch (err) {
      setError(err.message);
    } finally {
      setLoading(false);
    }
  }, [page, query, advisor, programId]);

  useEffect(() => { load(); }, [load]);

  // Staf Prodi otomatis hanya melihat prodinya; filter prodi hanya berguna untuk peran lintas prodi.
  const crossProgram = user.role !== 'staf_prodi';
  useEffect(() => {
    if (!crossProgram) return;
    api('/study-programs?perPage=100').then((res) => setPrograms(res.data)).catch(() => {});
  }, [crossProgram]);

  async function submitAssign(e) {
    e.preventDefault();
    setAssigning((a) => ({ ...a, saving: true, error: '' }));
    try {
      await api('/advisor-assignments', { method: 'POST', body: { studentId: assigning.student.id, lecturerId: assigning.lecturerId } });
      setAssigning(null);
      load();
    } catch (err) {
      const d = err.payload?.error?.details;
      setAssigning((a) => ({ ...a, saving: false, error: d?.lecturerId?.[0] || d?.studentId?.[0] || err.message }));
    }
  }

  async function submitEnd(e) {
    e.preventDefault();
    setEnding((x) => ({ ...x, saving: true, error: '' }));
    try {
      await api(`/advisor-assignments/${ending.student.advisorAssignmentId}/end`, { method: 'POST' });
      setEnding(null);
      load();
    } catch (err) {
      setEnding((x) => ({ ...x, saving: false, error: err.message }));
    }
  }

  const columns = [
    { key: 'identityNumber', header: 'NRP', mono: true, render: (r) => r.identityNumber || '-' },
    { key: 'name', header: 'Mahasiswa' },
    {
      key: 'advisorName', header: 'Dosen PA',
      render: (r) => (r.advisorName ? r.advisorName : <Badge tone="warning">Belum ada</Badge>),
    },
    ...(canManage ? [{
      key: '_act', header: '',
      render: (r) => (
        <>
          <button className="icon-btn" onClick={() => setAssigning({ student: r, lecturerId: r.advisorId || '', error: '', saving: false })}
            aria-label={`${r.advisorId ? 'Ganti' : 'Tetapkan'} Dosen PA ${r.name}`}>
            <UserPlus size={18} />
          </button>
          {r.advisorAssignmentId && (
            <button className="icon-btn" onClick={() => setEnding({ student: r, error: '', saving: false })} aria-label={`Akhiri Dosen PA ${r.name}`}>
              <UserMinus size={18} />
            </button>
          )}
        </>
      ),
    }] : []),
  ];

  return (
    <>
      <PageHeader title="Dosen PA" subtitle={canManage ? 'Tetapkan Dosen PA untuk tiap mahasiswa aktif.' : 'Daftar Dosen PA tiap mahasiswa aktif.'} />
      <form className="toolbar" onSubmit={(e) => { e.preventDefault(); setPage(1); setQuery(q.trim()); }}>
        <div className="input-wrap grow">
          <MagnifyingGlass size={18} className="input-lead" aria-hidden="true" />
          <input className="input has-lead" placeholder="Cari nama atau NRP..." value={q} onChange={(e) => setQ(e.target.value)} aria-label="Cari" />
        </div>
        <Button variant="secondary" type="submit">Cari</Button>
      </form>
      <div className="toolbar">
        <Select
          label="Status Dosen PA" value={advisor}
          onChange={(e) => { setPage(1); setAdvisor(e.target.value); }}
          options={[{ value: '', label: 'Semua' }, { value: 'tanpa', label: 'Belum punya Dosen PA' }, { value: 'ada', label: 'Sudah punya Dosen PA' }]}
        />
        {crossProgram && (
          <Select
            label="Program studi" value={programId}
            onChange={(e) => { setPage(1); setProgramId(e.target.value); }}
            options={[{ value: '', label: 'Semua program studi' }, ...programs.map((p) => ({ value: p.id, label: `${p.code} - ${p.name}` }))]}
          />
        )}
      </div>
      {error && <Alert>{error}</Alert>}
      <DataTable columns={columns} rows={rows} loading={loading} meta={meta} onPage={setPage} empty="Tidak ada mahasiswa." />

      {assigning && (
        <Modal
          title={`Dosen PA ${assigning.student.name}`}
          onClose={() => setAssigning(null)}
          footer={(
            <>
              <Button variant="secondary" type="button" onClick={() => setAssigning(null)}>Batal</Button>
              <Button type="submit" form="advisor-form" disabled={assigning.saving || !assigning.lecturerId}>{assigning.saving ? 'Menyimpan...' : 'Simpan'}</Button>
            </>
          )}
        >
          <form id="advisor-form" className="form-grid" onSubmit={submitAssign} noValidate>
            {assigning.error && <Alert>{assigning.error}</Alert>}
            <RefSelect
              label="Dosen PA"
              hint="Dosen aktif dari prodi mahasiswa ini. Kaprodi tidak bisa menjadi Dosen PA. Penugasan lama (bila ada) diakhiri dan tetap tercatat."
              endpoint="/lecturers"
              params={{ studyProgramId: assigning.student.studyProgramId }}
              optionLabel={(o) => o.name}
              searchable
              emptyHint="Belum ada dosen aktif di prodi mahasiswa ini."
              currentLabel={assigning.student.advisorName}
              value={assigning.lecturerId}
              onChange={(e) => setAssigning({ ...assigning, lecturerId: e.target.value })}
            />
          </form>
        </Modal>
      )}
      {ending && (
        <Modal
          title="Akhiri Dosen PA"
          onClose={() => setEnding(null)}
          footer={(
            <>
              <Button variant="secondary" type="button" onClick={() => setEnding(null)}>Batal</Button>
              <Button type="submit" form="end-form" disabled={ending.saving}>{ending.saving ? 'Memproses...' : 'Akhiri'}</Button>
            </>
          )}
        >
          <form id="end-form" className="form-grid" onSubmit={submitEnd} noValidate>
            {ending.error && <Alert>{ending.error}</Alert>}
            <p className="t-body">
              Akhiri {ending.student.advisorName} sebagai Dosen PA {ending.student.name}? Riwayat penugasan tetap tersimpan.
            </p>
          </form>
        </Modal>
      )}
    </>
  );
}
