import { useCallback, useEffect, useState } from 'react';
import { Eye, Plus } from '@phosphor-icons/react';
import { api } from '../api';
import { useAuth } from '../auth/AuthContext';
import RefSelect from '../components/RefSelect';
import { Alert, Badge, Button, Card, DataTable, Field, Input, Modal, PageHeader, Select } from '../components/ui';
import { fmtDate } from './krsShared';
import { CORRECTION_STATUS, firstErrors, fmtScore } from './gradeShared';

const PER_PAGE = 10;
const STATUS_OPTIONS = [{ value: '', label: 'Semua status' }, ...Object.entries(CORRECTION_STATUS).map(([value, [label]]) => ({ value, label }))];

/**
 * Koreksi nilai setelah dikunci: Staf Akademik mengajukan, Staf Prodi memutuskan (BR-11).
 * Staf Akademik juga bisa membuka kunci nilai satu kelas dengan alasan (POST /class-offerings/{id}/grades/unlock).
 * Kontrak: /grade-corrections, /grade-corrections/{id}/decision.
 */
export default function GradeCorrectionPage() {
  const { user } = useAuth();
  const canRequest = user.role === 'staf_akademik';
  const isProdi = user.role === 'staf_prodi';
  const [rows, setRows] = useState([]);
  const [meta, setMeta] = useState(null);
  const [page, setPage] = useState(1);
  const [status, setStatus] = useState('');
  const [needsAction, setNeedsAction] = useState(isProdi);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');
  const [form, setForm] = useState(null);    // { classId, roster, studentId, newScore, reason, errors, error, saving }
  const [detail, setDetail] = useState(null); // { item, note, error, saving }
  const [unlock, setUnlock] = useState(null);   // { classId, reason, error, saving }

  const load = useCallback(async () => {
    setLoading(true); setError('');
    try {
      const qs = new URLSearchParams({ page, perPage: PER_PAGE });
      if (status) qs.set('status', status);
      if (needsAction) qs.set('needsAction', '1');
      const res = await api(`/grade-corrections?${qs}`);
      setRows(res.data); setMeta(res.meta);
    } catch (err) { setError(err.message); } finally { setLoading(false); }
  }, [page, status, needsAction]);

  useEffect(() => { load(); }, [load]);

  async function pickClass(classId) {
    setForm((f) => ({ ...f, classId, roster: [], studentId: '' }));
    if (!classId) return;
    try {
      const res = await api(`/class-offerings/${classId}/grades`);
      setForm((f) => ({
        ...f, locked: res.data.locked,
        roster: res.data.locked ? res.data.students : [],
        error: res.data.locked ? '' : 'Nilai kelas ini belum dikunci, koreksi belum diperlukan.',
      }));
    } catch (err) { setForm((f) => ({ ...f, error: err.message })); }
  }

  async function submitRequest(e) {
    e.preventDefault();
    setForm((f) => ({ ...f, saving: true, error: '', errors: {} }));
    try {
      await api('/grade-corrections', { method: 'POST', body: { classId: form.classId, studentId: form.studentId, newScore: Number(String(form.newScore).replace(',', '.')), reason: form.reason.trim() } });
      setForm(null); setNotice('Koreksi diajukan ke Staf Prodi.'); load();
    } catch (err) {
      const errors = firstErrors(err);
      setForm((f) => ({ ...f, saving: false, errors, error: Object.keys(errors).length ? 'Periksa isian yang ditandai.' : err.message }));
    }
  }

  async function decide(decision) {
    setDetail((d) => ({ ...d, saving: true, error: '' }));
    try {
      await api(`/grade-corrections/${detail.item.id}/decision`, { method: 'POST', body: { decision, note: detail.note.trim() || undefined } });
      setDetail(null); setNotice(decision === 'setuju' ? 'Koreksi disetujui, nilai diperbarui.' : 'Koreksi ditolak.'); load();
    } catch (err) {
      const e = firstErrors(err);
      setDetail((x) => ({ ...x, saving: false, error: e.note || e.decision || err.message }));
    }
  }

  async function submitUnlock(e) {
    e.preventDefault();
    setUnlock((u) => ({ ...u, saving: true, error: '' }));
    try {
      await api(`/class-offerings/${unlock.classId}/grades/unlock`, { method: 'POST', body: { reason: unlock.reason.trim() } });
      setUnlock(null); setNotice('Kunci nilai dibuka. Dosen pengampu bisa mengubah nilai lalu mengunci ulang.');
    } catch (err) {
      const errors = firstErrors(err);
      setUnlock((u) => ({ ...u, saving: false, error: errors.reason || err.message }));
    }
  }

  const columns = [
    { key: 'studentName', header: 'Mahasiswa', render: (r) => `${r.studentIdentity || '-'} ${r.studentName}` },
    { key: 'courseName', header: 'Kelas', render: (r) => `${r.courseCode} ${r.className}` },
    { key: 'change', header: 'Perubahan', render: (r) => `${fmtScore(r.oldFinalScore)} (${r.oldLetter}) menjadi ${fmtScore(r.newFinalScore)} (${r.newLetter})` },
    { key: 'createdAt', header: 'Diajukan', render: (r) => fmtDate(r.createdAt) },
    { key: 'status', header: 'Status', render: (r) => <Badge tone={CORRECTION_STATUS[r.status][1]}>{CORRECTION_STATUS[r.status][0]}</Badge> },
    { key: '_act', header: '', render: (r) => <button className="icon-btn" onClick={() => setDetail({ item: r, note: '', error: '', saving: false })} aria-label={`Lihat koreksi ${r.studentName}`}><Eye size={18} /></button> },
  ];

  const it = detail?.item;
  return (
    <>
      <PageHeader
        title="Koreksi nilai"
        subtitle="Perubahan nilai yang sudah dikunci diajukan Staf Akademik dan hanya berlaku setelah disetujui Staf Prodi. Staf Akademik juga bisa membuka kunci nilai satu kelas."
        actions={canRequest && (
          <>
            <Button variant="secondary" onClick={() => setUnlock({ classId: '', reason: '', error: '', saving: false })}>Buka kunci nilai</Button>
            <Button icon={Plus} onClick={() => setForm({ classId: '', roster: [], studentId: '', newScore: '', reason: '', errors: {}, error: '', saving: false })}>Ajukan koreksi</Button>
          </>
        )}
      />
      {error && <Alert>{error}</Alert>}
      {notice && <Alert tone="success">{notice}</Alert>}
      <Card>
        <div className="filter-grid filter-flush">
        <Select label="Status" value={status} onChange={(e) => { setPage(1); setStatus(e.target.value); }} options={STATUS_OPTIONS} />
        {isProdi && (
          <label className="t-body check-inline">
            <input type="checkbox" checked={needsAction} onChange={(e) => { setPage(1); setNeedsAction(e.target.checked); }} />
            Hanya yang menunggu keputusan saya
          </label>
        )}
        </div>
      </Card>
      <DataTable columns={columns} rows={rows} loading={loading} meta={meta} onPage={setPage} empty="Tidak ada koreksi." />

      {form && (
        <Modal
          wide title="Ajukan koreksi nilai" onClose={() => setForm(null)}
          footer={(
            <>
              <Button variant="secondary" type="button" onClick={() => setForm(null)}>Batal</Button>
              <Button type="submit" form="correction-form" disabled={form.saving}>{form.saving ? 'Mengirim...' : 'Ajukan'}</Button>
            </>
          )}
        >
          <form id="correction-form" className="form-grid" onSubmit={submitRequest} noValidate>
            {form.error && <Alert>{form.error}</Alert>}
            <RefSelect
              label="Kelas" endpoint="/class-offerings" params={{ gradesLocked: 1 }} emptyHint="Belum ada kelas dengan nilai terkunci." searchable value={form.classId}
              optionLabel={(o) => `${o.courseCode} ${o.courseName} kelas ${o.name} (${o.periodLabel || ''})`}
              onChange={(e) => pickClass(e.target.value)}
            />
            <Select
              label="Mahasiswa" value={form.studentId} error={form.errors.studentId}
              onChange={(e) => setForm({ ...form, studentId: e.target.value })}
              options={[{ value: '', label: form.roster.length ? 'Pilih...' : 'Pilih kelas terkunci dulu' }, ...form.roster.map((s) => ({ value: s.studentId, label: `${s.studentName} (nilai ${fmtScore(s.finalScore)}, ${s.letter})` }))]}
            />
            <Input label="Nilai akhir baru (0-100)" inputMode="decimal" value={form.newScore} error={form.errors.newScore} onChange={(e) => setForm({ ...form, newScore: e.target.value })} />
            <Field label="Alasan" id="corr-reason" error={form.errors.reason}>
              <textarea id="corr-reason" className="textarea" rows={3} maxLength={500} value={form.reason} onChange={(e) => setForm({ ...form, reason: e.target.value })} />
            </Field>
          </form>
        </Modal>
      )}

      {unlock && (
        <Modal
          title="Buka kunci nilai kelas" onClose={() => setUnlock(null)}
          footer={(
            <>
              <Button variant="secondary" type="button" onClick={() => setUnlock(null)}>Batal</Button>
              <Button type="submit" form="unlock-form" disabled={unlock.saving || !unlock.classId || unlock.reason.trim().length < 5}>{unlock.saving ? 'Membuka...' : 'Buka kunci'}</Button>
            </>
          )}
        >
          <form id="unlock-form" className="form-grid" onSubmit={submitUnlock} noValidate>
            {unlock.error && <Alert>{unlock.error}</Alert>}
            <p className="t-caption muted">Nilai akhir kelas dihapus dari KHS dan IPK sampai dosen pengampu mengunci ulang. Tidak bisa untuk kelas yang pernah dikoreksi atau periode yang sudah selesai.</p>
            <RefSelect
              label="Kelas" endpoint="/class-offerings" params={{ gradesLocked: 1 }} emptyHint="Belum ada kelas dengan nilai terkunci." searchable value={unlock.classId}
              optionLabel={(o) => `${o.courseCode} ${o.courseName} kelas ${o.name} (${o.periodLabel || ''})`}
              onChange={(e) => setUnlock({ ...unlock, classId: e.target.value })}
            />
            <Field label="Alasan" id="unlock-reason">
              <textarea id="unlock-reason" className="textarea" rows={3} maxLength={500} value={unlock.reason} onChange={(e) => setUnlock({ ...unlock, reason: e.target.value })} />
            </Field>
          </form>
        </Modal>
      )}

      {detail && (
        <Modal
          title={`Koreksi ${it.studentName}`} onClose={() => setDetail(null)}
          footer={it.canDecide ? (
            <>
              <Button variant="secondary" type="button" onClick={() => setDetail(null)}>Tutup</Button>
              <Button variant="secondary" type="button" disabled={detail.saving || !detail.note.trim()} onClick={() => decide('tolak')}>Tolak</Button>
              <Button type="button" disabled={detail.saving} onClick={() => decide('setuju')}>{detail.saving ? 'Memproses...' : 'Setujui'}</Button>
            </>
          ) : <Button variant="secondary" type="button" onClick={() => setDetail(null)}>Tutup</Button>}
        >
          <div className="form-grid">
            {detail.error && <Alert>{detail.error}</Alert>}
            <dl className="kv-grid t-body">
              <div><dt className="t-caption muted">Kelas</dt><dd>{it.courseCode} {it.courseName} kelas {it.className}</dd></div>
              <div><dt className="t-caption muted">Perubahan</dt><dd className="t-body-m">{fmtScore(it.oldFinalScore)} ({it.oldLetter}) menjadi {fmtScore(it.newFinalScore)} ({it.newLetter})</dd></div>
              <div><dt className="t-caption muted">Alasan</dt><dd className="pre-wrap">{it.reason}</dd></div>
              <div><dt className="t-caption muted">Diajukan</dt><dd>{it.requestedByName} · {fmtDate(it.createdAt)}</dd></div>
              {it.decidedByName && <div><dt className="t-caption muted">Diputuskan</dt><dd>{it.decidedByName} · {fmtDate(it.decidedAt)}{it.decisionNote ? `: ${it.decisionNote}` : ''}</dd></div>}
            </dl>
            {it.canDecide && (
              <Field label="Catatan (wajib bila menolak)" id="corr-note">
              <textarea id="corr-note" className="textarea" rows={3} maxLength={500} value={detail.note} onChange={(e) => setDetail({ ...detail, note: e.target.value })} />
            </Field>
            )}
          </div>
        </Modal>
      )}
    </>
  );
}
