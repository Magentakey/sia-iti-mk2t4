import { useCallback, useEffect, useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import { api } from '../api';
import { Alert, Badge, Button, Card, DataTable, EmptyState, Modal, PageHeader, Skeleton, StatTile } from '../components/ui';
import { firstErrors, Textarea } from './recordsShared';

/** EDOM mahasiswa. Nilai kelas tertahan sampai kuesioner diisi. Kontrak: /evaluations/mine, POST /evaluations/{classId}. */
export function EvaluationMinePage() {
  const [data, setData] = useState(null);
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');
  const [form, setForm] = useState(null);
  const load = useCallback(() => api('/evaluations/mine').then((r) => setData(r.data)).catch((e) => setError(e.message)), []);
  useEffect(() => { load(); }, [load]);

  async function submit(e) {
    e.preventDefault();
    const missing = data.questions.filter((q) => !form.answers[q.key]);
    if (missing.length) { setForm({ ...form, error: 'Jawab semua pertanyaan.' }); return; }
    setForm({ ...form, saving: true, error: '' });
    try {
      await api(`/evaluations/${form.item.classId}`, { method: 'POST', body: { answers: form.answers, comment: form.comment.trim() || undefined } });
      setForm(null); setNotice('Terima kasih, kuesioner tersimpan. Nilai kelas ini sekarang terbuka.'); load();
    } catch (err) { const f = firstErrors(err); setForm((x) => ({ ...x, saving: false, error: Object.values(f)[0] || err.message })); }
  }
  const cols = [
    { key: 'courseCode', header: 'Kode', mono: true }, { key: 'courseName', header: 'Mata kuliah' }, { key: 'lecturerName', header: 'Dosen' }, { key: 'period', header: 'Periode' },
    { key: 'done', header: 'Status', render: (r) => (r.done ? <Badge tone="success">Terisi</Badge> : <Badge tone={r.gradeWithheld ? 'danger' : 'warning'}>{r.gradeWithheld ? 'Nilai tertahan' : 'Belum diisi'}</Badge>) },
    { key: '_a', header: '', render: (r) => !r.done && <Button onClick={() => setForm({ item: r, answers: {}, comment: '', error: '' })}>Isi</Button> },
  ].map((c) => c);
  return (
    <>
      <PageHeader title="Evaluasi dosen (EDOM)" subtitle="Isi kuesioner tiap kelas. Jawaban anonim bagi dosen; nilai kelas terbuka setelah Anda mengisi." />
      {error && <Alert>{error}</Alert>}
      {notice && <Alert tone="success">{notice}</Alert>}
      {data && data.krsStatus !== 'disetujui' ? (
        <Alert tone="warning">Evaluasi dosen baru bisa dibuka setelah KRS periode aktif Anda disetujui. <Link to="/krs">Buka KRS</Link></Alert>
      ) : (
      <DataTable columns={cols} rows={(data?.items || []).map((r) => ({ ...r, id: r.classId }))} loading={!data && !error} empty="Tidak ada kelas yang perlu dievaluasi." />
      )}
      {form && (
        <Modal wide title={`${form.item.courseName} · ${form.item.lecturerName}`} onClose={() => setForm(null)}
          footer={<><Button variant="secondary" onClick={() => setForm(null)}>Batal</Button><Button disabled={form.saving} onClick={submit}>Kirim</Button></>}>
          {form.error && <Alert>{form.error}</Alert>}
          <form onSubmit={submit}>
            {data.questions.map((q) => (
              <fieldset key={q.key} className="likert">
                <legend className="t-body-m">{q.text}</legend>
                <div className="row-actions">
                  {[1, 2, 3, 4, 5].map((n) => (
                    <label key={n}><input type="radio" name={q.key} checked={form.answers[q.key] === n} onChange={() => setForm({ ...form, answers: { ...form.answers, [q.key]: n } })} /> {n}</label>
                  ))}
                  <span className="t-caption muted">1 = sangat kurang, 5 = sangat baik</span>
                </div>
              </fieldset>
            ))}
            <Textarea label="Komentar (opsional)" value={form.comment} maxLength={1000} onChange={(e) => setForm({ ...form, comment: e.target.value })} />
          </form>
        </Modal>
      )}
    </>
  );
}

/** Hasil EDOM satu kelas (agregat; tampil bila responden cukup). Kontrak: GET /class-offerings/{id}/evaluation. */
export function EvaluationResultPage() {
  const { classId } = useParams();
  const [d, setD] = useState(null);
  const [error, setError] = useState('');
  useEffect(() => { api(`/class-offerings/${classId}/evaluation`).then((r) => setD(r.data)).catch((e) => setError(e.message)); }, [classId]);
  return (
    <>
      <PageHeader title="Hasil evaluasi dosen" subtitle={d ? `${d.courseName} ${d.className} · ${d.lecturerName} · ${d.period || ''}` : ''} />
      {error && <Alert>{error}</Alert>}
      {!d && !error && <Card><Skeleton width="100%" height={160} /></Card>}
      {d && (
        <>
          <div className="stat-grid">
            <StatTile label="Responden" value={d.respondents} hint={`Dari ${d.participants} peserta`} />
          </div>
          {!d.shown ? <Alert tone="warning">Hasil baru ditampilkan setelah minimal {d.minRespondents} responden, supaya jawaban tetap anonim.</Alert> : (
            <>
              <DataTable columns={[{ key: 'text', header: 'Pertanyaan' }, { key: 'average', header: 'Rata-rata (1–5)', num: true }]} rows={d.questions.map((q) => ({ ...q, id: q.key }))} />
              <Card title="Komentar">
                {d.comments.length ? <ul className="t-body">{d.comments.map((c, i) => <li key={i}>{c}</li>)}</ul> : <EmptyState title="Tidak ada komentar" />}
              </Card>
            </>
          )}
        </>
      )}
    </>
  );
}
