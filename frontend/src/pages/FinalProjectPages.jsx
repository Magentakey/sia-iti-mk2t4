import { useCallback, useEffect, useState } from 'react';
import { api } from '../api';
import { useAuth } from '../auth/AuthContext';
import EvidenceFile from '../components/EvidenceFile';
import RefSelect from '../components/RefSelect';
import { Alert, Badge, Button, Card, EmptyState, Input, DataTable, Modal, PageHeader, Select, Skeleton } from '../components/ui';
import { fmtDate, firstErrors, GENERIC_STATUS, Textarea, usePaged } from './recordsShared';

const ROLE_LABEL = { pembimbing_1: 'Pembimbing 1', pembimbing_2: 'Pembimbing 2', penguji_1: 'Penguji 1', penguji_2: 'Penguji 2' };

function Notes({ project, canWrite, onAdded, buttonVariant = 'primary' }) {
  const [body, setBody] = useState('');
  const [error, setError] = useState('');
  async function add(e) {
    e.preventDefault(); setError('');
    try { await api(`/final-projects/${project.id}/notes`, { method: 'POST', body: { body: body.trim() } }); setBody(''); onAdded(); } catch (err) { setError(firstErrors(err).body || err.message); }
  }
  return (
    <Card title="Catatan bimbingan">
      <div className="form-grid">
        {error && <Alert>{error}</Alert>}
        {project.notes.length === 0
          ? <EmptyState title="Belum ada catatan bimbingan" />
          : <div className="chat">{project.notes.map((n) => <div className="bubble" key={n.id}><div className="t-caption muted">{n.authorName} · {fmtDate(n.createdAt)}</div>{n.body}</div>)}</div>}
        {canWrite && <form className="form-grid" onSubmit={add}><Textarea label="Catatan baru" value={body} maxLength={1500} onChange={(e) => setBody(e.target.value)} /><div><Button type="submit" variant={buttonVariant}>Simpan catatan</Button></div></form>}
      </div>
    </Card>
  );
}

function ProjectView({ p }) {
  const facts = [
    ...p.staff.map((s) => [ROLE_LABEL[s.role], s.lecturerName]),
    ...(p.defenseAt ? [['Sidang', fmtDate(p.defenseAt)], ['Ruang sidang', p.defenseRoom]] : []),
    ...(p.finalLetter ? [['Nilai akhir', `${p.finalScore} (${p.finalLetter})`]] : []),
  ];
  return (
    <Card title={p.title} actions={<Badge tone={GENERIC_STATUS[p.status][1]}>{GENERIC_STATUS[p.status][0]}</Badge>}>
      <p className="t-body pre-wrap">{p.abstract}</p>
      {p.note && <p className="t-body muted">Catatan: {p.note}</p>}
      {facts.length > 0 && (
        <dl className="kv-grid">{facts.map(([label, value]) => <div key={label}><dt className="t-caption muted">{label}</dt><dd>{value || '-'}</dd></div>)}</dl>
      )}
    </Card>
  );
}

/** Tugas akhir mahasiswa. Kontrak: /final-project/mine, POST /final-project, POST /final-projects/{id}/notes. */
export function FinalProjectMinePage() {
  const [data, setData] = useState(null);
  const [form, setForm] = useState({ title: '', abstract: '' });
  const [errors, setErrors] = useState({});
  const [error, setError] = useState('');
  const load = useCallback(() => api('/final-project/mine').then((r) => setData(r.data)).catch((e) => setError(e.message)), []);
  useEffect(() => { load(); }, [load]);
  async function submit(e) {
    e.preventDefault(); setError(''); setErrors({});
    try { await api('/final-project', { method: 'POST', body: { title: form.title.trim(), abstract: form.abstract.trim() } }); load(); }
    catch (err) { const f = firstErrors(err); setErrors(f); setError(Object.keys(f).length ? '' : err.message); }
  }
  const p = data?.project;
  return (
    <>
      <PageHeader title="Tugas akhir" subtitle={data ? `SKS lulus ${data.passedCredits}; syarat mengajukan ${data.minCredits}. Poin SKKM ${data.points} dari minimal ${data.minPoints}.` : ''} />
      {error && <Alert>{error}</Alert>}
      {!data && !error && <Card><Skeleton width="100%" height={160} /></Card>}
      {p && <ProjectView p={p} />}
      {p && (
        <Card title="Berkas proposal atau naskah" subtitle="PDF, JPG, atau PNG, maksimal 5 MB. Bisa diganti sampai hasil sidang keluar.">
          <EvidenceFile path={`/final-projects/${p.id}`} file={p.file} canEdit={!['lulus', 'tidak_lulus'].includes(p.status)} onChanged={load} onError={setError} />
        </Card>
      )}
      {p && ['disetujui', 'sidang_terjadwal'].includes(p.status) && <Notes project={p} canWrite onAdded={load} />}
      {p && p.status === 'tidak_lulus' && <Alert tone="warning">Anda belum lulus sidang. Staf Prodi akan menjadwalkan ulang.</Alert>}
      {data && (!p || p.status === 'ditolak') && (
        <Card title={p ? 'Ajukan ulang proposal' : 'Ajukan proposal'}>
        <form className="form-grid" onSubmit={submit}>
          <Input label="Judul" value={form.title} error={errors.title} onChange={(e) => setForm({ ...form, title: e.target.value })} />
          <Textarea label="Abstrak" value={form.abstract} error={errors.abstract} onChange={(e) => setForm({ ...form, abstract: e.target.value })} />
          <div><Button type="submit">Ajukan</Button></div>
        </form>
        </Card>
      )}
    </>
  );
}

/** Staf Prodi mengelola; Staf Akademik/Admin/Dekan membaca; Dosen hanya TA yang ditugaskan padanya. */
export function FinalProjectsManagePage() {
  const { user } = useAuth();
  const manage = user.role === 'staf_prodi';
  const [status, setStatus] = useState(manage ? 'diajukan' : '');
  const [q, setQ] = useState('');
  const { rows, meta, loading, error, setPage, reload } = usePaged('/final-projects', { status, q });
  const [sel, setSel] = useState(null);
  const [notice, setNotice] = useState('');

  const open = useCallback(async (id) => {
    try { const r = await api(`/final-projects/${id}`); setSel((s) => ({ ...(s || {}), project: r.data, form: s?.form || {}, error: '' })); } catch (e) { setSel((s) => ({ ...(s || {}), error: e.message })); }
  }, []);
  async function call(path, body, msg) {
    setSel((s) => ({ ...s, saving: true, error: '' }));
    try { await api(`/final-projects/${sel.project.id}/${path}`, { method: 'POST', body }); setNotice(msg); await open(sel.project.id); reload(); setSel((s) => ({ ...s, saving: false })); }
    catch (err) { const f = firstErrors(err); setSel((s) => ({ ...s, saving: false, error: Object.values(f)[0] || err.message })); }
  }
  const f = sel?.form || {};
  const setF = (patch) => setSel({ ...sel, form: { ...f, ...patch } });
  const p = sel?.project;
  const cols = [
    { key: 'studentName', header: 'Mahasiswa', render: (r) => `${r.studentIdentity || '-'} ${r.studentName}` }, { key: 'title', header: 'Judul' },
    { key: 'status', header: 'Status', render: (r) => <Badge tone={GENERIC_STATUS[r.status][1]}>{GENERIC_STATUS[r.status][0]}</Badge> },
    { key: 'defenseAt', header: 'Sidang', render: (r) => (r.defenseAt ? fmtDate(r.defenseAt) : '-') },
    { key: '_a', header: '', render: (r) => <Button variant="secondary" onClick={() => setSel({ form: {}, error: '' }) || open(r.id)}>Buka</Button> },
  ];
  const isAdvisor = p?.staff.some((s) => s.lecturerId === user.id && s.role.startsWith('pembimbing'));
  return (
    <>
      <PageHeader title="Tugas akhir mahasiswa" subtitle={user.role === 'dosen' ? 'TA yang Anda bimbing atau uji.' : 'Proposal, pembimbing, sidang, dan hasil.'} />
      {error && <Alert>{error}</Alert>}
      {notice && <Alert tone="success">{notice}</Alert>}
      <Card>
        <div className="filter-grid filter-flush">
          <Select label="Status" value={status} onChange={(e) => setStatus(e.target.value)} options={[{ value: '', label: 'Semua' }, ...Object.keys(GENERIC_STATUS).filter((k) => ['diajukan', 'ditolak', 'disetujui', 'sidang_terjadwal', 'lulus', 'tidak_lulus'].includes(k)).map((v) => ({ value: v, label: GENERIC_STATUS[v][0] }))]} />
          <Input label="Cari" value={q} onChange={(e) => setQ(e.target.value)} placeholder="Nama atau NIM" />
        </div>
      </Card>
      <DataTable columns={cols} rows={rows} loading={loading} meta={meta} onPage={setPage} empty="Tidak ada tugas akhir yang cocok." />
      {sel && (
        <Modal wide title={p ? `${p.studentName}` : 'Tugas akhir'} onClose={() => setSel(null)}>
          {sel.error && <Alert>{sel.error}</Alert>}
          {!p && !sel.error && <Skeleton width="100%" height={160} />}
          {p && (
            <>
              <ProjectView p={p} />
              {manage && p.status === 'diajukan' && (
                <Card title="Keputusan proposal">
                <div className="form-grid">
                  <RefSelect label="Pembimbing 1" endpoint="/lecturers" optionLabel={(o) => o.name} value={f.s1 || ''} onChange={(e) => setF({ s1: e.target.value })} searchable />
                  <RefSelect label="Pembimbing 2 (opsional)" endpoint="/lecturers" optionLabel={(o) => o.name} value={f.s2 || ''} onChange={(e) => setF({ s2: e.target.value })} searchable />
                  <Textarea label="Catatan (wajib bila menolak)" value={f.note || ''} onChange={(e) => setF({ note: e.target.value })} />
                  <div className="row-actions">
                    <Button variant="secondary" disabled={sel.saving} onClick={() => call('decision', { decision: 'tolak', note: f.note }, 'Proposal ditolak.')}>Tolak</Button>
                    <Button disabled={sel.saving} onClick={() => call('decision', { decision: 'setuju', supervisor_1: f.s1 || undefined, supervisor_2: f.s2 || undefined, note: f.note || undefined }, 'Proposal disetujui.')}>Setujui</Button>
                  </div>
                </div>
                </Card>
              )}
              {manage && ['disetujui', 'sidang_terjadwal', 'tidak_lulus'].includes(p.status) && (
                <Card title={p.status === 'tidak_lulus' ? 'Jadwalkan ulang sidang' : 'Jadwal sidang'}>
                <div className="form-grid">
                  <div className="form-cols">
                    <Input label="Waktu sidang" type="datetime-local" value={f.at || ''} onChange={(e) => setF({ at: e.target.value })} />
                    <Input label="Ruang" value={f.room || ''} onChange={(e) => setF({ room: e.target.value })} />
                    <RefSelect label="Penguji 1" endpoint="/lecturers" optionLabel={(o) => o.name} value={f.e1 || ''} onChange={(e) => setF({ e1: e.target.value })} searchable />
                    <RefSelect label="Penguji 2 (opsional)" endpoint="/lecturers" optionLabel={(o) => o.name} value={f.e2 || ''} onChange={(e) => setF({ e2: e.target.value })} searchable />
                  </div>
                  <div><Button variant={p.status === 'sidang_terjadwal' ? 'secondary' : 'primary'} disabled={sel.saving} onClick={() => call('schedule', { defense_at: (f.at || '').replace('T', ' '), defense_room: f.room, examiner_1: f.e1 || undefined, examiner_2: f.e2 || undefined }, 'Sidang dijadwalkan.')}>Jadwalkan</Button></div>
                </div>
                </Card>
              )}
              {manage && p.status === 'sidang_terjadwal' && (
                <Card title="Hasil sidang">
                <div className="form-grid">
                  <Input label="Nilai akhir (0–100)" value={f.score || ''} onChange={(e) => setF({ score: e.target.value })} />
                  <div><Button disabled={sel.saving} onClick={() => call('result', { score: Number(String(f.score).replace(',', '.')) }, 'Hasil sidang tersimpan.')}>Simpan hasil</Button></div>
                </div>
                </Card>
              )}
              {p.file && <Card title="Berkas proposal atau naskah"><EvidenceFile path={`/final-projects/${p.id}`} file={p.file} onError={(m) => setSel((x) => ({ ...x, error: m }))} /></Card>}
              {['disetujui', 'sidang_terjadwal'].includes(p.status) || p.notes.length > 0 ? <Notes project={p} buttonVariant="secondary" canWrite={Boolean(isAdvisor) && ['disetujui', 'sidang_terjadwal'].includes(p.status)} onAdded={() => open(p.id)} /> : null}
            </>
          )}
        </Modal>
      )}
    </>
  );
}
