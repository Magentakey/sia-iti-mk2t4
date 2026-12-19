import { useCallback, useEffect, useState } from 'react';
import { api } from '../api';
import { useAuth } from '../auth/AuthContext';
import EvidenceFile from '../components/EvidenceFile';
import RefSelect from '../components/RefSelect';
import { Alert, Badge, Button, Input, DataTable, Modal, PageHeader, Select } from '../components/ui';
import { fmtDate, firstErrors, GENERIC_STATUS, Textarea, usePaged } from './recordsShared';

const ROLE_LABEL = { pembimbing_1: 'Pembimbing 1', pembimbing_2: 'Pembimbing 2', penguji_1: 'Penguji 1', penguji_2: 'Penguji 2' };

function Notes({ project, canWrite, onAdded }) {
  const [body, setBody] = useState('');
  const [error, setError] = useState('');
  async function add(e) {
    e.preventDefault(); setError('');
    try { await api(`/final-projects/${project.id}/notes`, { method: 'POST', body: { body: body.trim() } }); setBody(''); onAdded(); } catch (err) { setError(firstErrors(err).body || err.message); }
  }
  return (
    <div className="panel">
      <h2 className="t-h20">Catatan bimbingan</h2>
      {error && <Alert>{error}</Alert>}
      {project.notes.length === 0 && <p className="muted">Belum ada catatan.</p>}
      <div className="chat">{project.notes.map((n) => <div className="bubble" key={n.id}><div className="t-caption muted">{n.authorName} · {fmtDate(n.createdAt)}</div>{n.body}</div>)}</div>
      {canWrite && <form className="form-grid" onSubmit={add}><Textarea label="Catatan baru" value={body} maxLength={1500} onChange={(e) => setBody(e.target.value)} /><div><Button type="submit">Simpan catatan</Button></div></form>}
    </div>
  );
}

function ProjectView({ p }) {
  return (
    <div className="panel">
      <h2 className="t-h20">{p.title}</h2>
      <Badge tone={GENERIC_STATUS[p.status][1]}>{GENERIC_STATUS[p.status][0]}</Badge>
      <p style={{ whiteSpace: 'pre-wrap' }}>{p.abstract}</p>
      {p.note && <p className="muted">Catatan: {p.note}</p>}
      {p.staff.length > 0 && <ul>{p.staff.map((s) => <li key={s.role}>{ROLE_LABEL[s.role]}: {s.lecturerName}</li>)}</ul>}
      {p.defenseAt && <p>Sidang: {fmtDate(p.defenseAt)} · Ruang {p.defenseRoom}</p>}
      {p.finalLetter && <p>Nilai akhir: {p.finalScore} ({p.finalLetter})</p>}
    </div>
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
      {p && <ProjectView p={p} />}
      {p && (
        <div className="panel">
          <h2 className="t-h20">Berkas proposal atau naskah</h2>
          <p className="t-caption muted">PDF, JPG, atau PNG, maksimal 5 MB. Bisa diganti sampai hasil sidang keluar.</p>
          <EvidenceFile path={`/final-projects/${p.id}`} file={p.file} canEdit={!['lulus', 'tidak_lulus'].includes(p.status)} onChanged={load} onError={setError} />
        </div>
      )}
      {p && ['disetujui', 'sidang_terjadwal'].includes(p.status) && <Notes project={p} canWrite onAdded={load} />}
      {p && p.status === 'tidak_lulus' && <Alert tone="warning">Anda belum lulus sidang. Staf Prodi akan menjadwalkan ulang.</Alert>}
      {data && (!p || p.status === 'ditolak') && (
        <form className="panel form-grid" onSubmit={submit}>
          <h2 className="t-h20">{p ? 'Ajukan ulang proposal' : 'Ajukan proposal'}</h2>
          <Input label="Judul" value={form.title} error={errors.title} onChange={(e) => setForm({ ...form, title: e.target.value })} />
          <Textarea label="Abstrak" value={form.abstract} error={errors.abstract} onChange={(e) => setForm({ ...form, abstract: e.target.value })} />
          <div><Button type="submit">Ajukan</Button></div>
        </form>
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
      <div className="toolbar toolbar-wide">
        <Select label="Status" value={status} onChange={(e) => setStatus(e.target.value)} options={[{ value: '', label: 'Semua' }, ...Object.keys(GENERIC_STATUS).filter((k) => ['diajukan', 'ditolak', 'disetujui', 'sidang_terjadwal', 'lulus', 'tidak_lulus'].includes(k)).map((v) => ({ value: v, label: GENERIC_STATUS[v][0] }))]} />
        <Input label="Cari" value={q} onChange={(e) => setQ(e.target.value)} placeholder="Nama atau NIM" />
      </div>
      <DataTable columns={cols} rows={rows} loading={loading} meta={meta} onPage={setPage} />
      {sel && (
        <Modal wide title={p ? `${p.studentName}` : 'Tugas akhir'} onClose={() => setSel(null)}>
          {sel.error && <Alert>{sel.error}</Alert>}
          {p && (
            <>
              <ProjectView p={p} />
              {manage && p.status === 'diajukan' && (
                <div className="panel form-grid">
                  <RefSelect label="Pembimbing 1" endpoint="/lecturers" optionLabel={(o) => o.name} value={f.s1 || ''} onChange={(e) => setF({ s1: e.target.value })} searchable />
                  <RefSelect label="Pembimbing 2 (opsional)" endpoint="/lecturers" optionLabel={(o) => o.name} value={f.s2 || ''} onChange={(e) => setF({ s2: e.target.value })} searchable />
                  <Textarea label="Catatan (wajib bila menolak)" value={f.note || ''} onChange={(e) => setF({ note: e.target.value })} />
                  <div className="row-actions">
                    <Button variant="secondary" disabled={sel.saving} onClick={() => call('decision', { decision: 'tolak', note: f.note }, 'Proposal ditolak.')}>Tolak</Button>
                    <Button disabled={sel.saving} onClick={() => call('decision', { decision: 'setuju', supervisor_1: f.s1 || undefined, supervisor_2: f.s2 || undefined, note: f.note || undefined }, 'Proposal disetujui.')}>Setujui</Button>
                  </div>
                </div>
              )}
              {manage && ['disetujui', 'sidang_terjadwal', 'tidak_lulus'].includes(p.status) && (
                <div className="panel form-grid">
                  <h2 className="t-h20">{p.status === 'tidak_lulus' ? 'Jadwalkan ulang sidang' : 'Jadwal sidang'}</h2>
                  <div className="form-cols">
                    <Input label="Waktu sidang" type="datetime-local" value={f.at || ''} onChange={(e) => setF({ at: e.target.value })} />
                    <Input label="Ruang" value={f.room || ''} onChange={(e) => setF({ room: e.target.value })} />
                    <RefSelect label="Penguji 1" endpoint="/lecturers" optionLabel={(o) => o.name} value={f.e1 || ''} onChange={(e) => setF({ e1: e.target.value })} searchable />
                    <RefSelect label="Penguji 2 (opsional)" endpoint="/lecturers" optionLabel={(o) => o.name} value={f.e2 || ''} onChange={(e) => setF({ e2: e.target.value })} searchable />
                  </div>
                  <div><Button disabled={sel.saving} onClick={() => call('schedule', { defense_at: (f.at || '').replace('T', ' '), defense_room: f.room, examiner_1: f.e1 || undefined, examiner_2: f.e2 || undefined }, 'Sidang dijadwalkan.')}>Jadwalkan</Button></div>
                </div>
              )}
              {manage && p.status === 'sidang_terjadwal' && (
                <div className="panel form-grid">
                  <h2 className="t-h20">Hasil sidang</h2>
                  <Input label="Nilai akhir (0–100)" value={f.score || ''} onChange={(e) => setF({ score: e.target.value })} />
                  <div><Button disabled={sel.saving} onClick={() => call('result', { score: Number(String(f.score).replace(',', '.')) }, 'Hasil sidang tersimpan.')}>Simpan hasil</Button></div>
                </div>
              )}
              {p.file && <div className="panel"><h2 className="t-h20">Berkas proposal atau naskah</h2><EvidenceFile path={`/final-projects/${p.id}`} file={p.file} onError={(m) => setSel((x) => ({ ...x, error: m }))} /></div>}
              {['disetujui', 'sidang_terjadwal'].includes(p.status) || p.notes.length > 0 ? <Notes project={p} canWrite={Boolean(isAdvisor) && ['disetujui', 'sidang_terjadwal'].includes(p.status)} onAdded={() => open(p.id)} /> : null}
            </>
          )}
        </Modal>
      )}
    </>
  );
}
