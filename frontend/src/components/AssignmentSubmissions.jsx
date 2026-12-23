import { useState } from 'react';
import { Link } from 'react-router-dom';
import { api } from '../api';
import { Alert, Badge, Button, Input } from './ui';
import { RichEditor } from './RichEditor';
import { Textarea } from '../pages/recordsShared';

const wib = (iso) => new Date(iso).toLocaleString('id-ID', { timeZone: 'Asia/Jakarta', dateStyle: 'medium', timeStyle: 'short' });

// Jawaban lama berupa teks polos, jadi di-escape dulu sebelum masuk editor.
const toHtml = (d) => {
  if (!d?.body) return '';
  if (d.bodyFormat === 'html') return d.body;
  const el = document.createElement('div');
  el.textContent = d.body;
  return el.innerHTML.replace(/\n/g, '<br>');
};

async function download(s) {
  const blob = await api(`/assignment-submissions/${s.id}/file`, { as: 'blob' });
  const href = URL.createObjectURL(blob);
  const a = document.createElement('a');
  a.href = href;
  a.download = s.file.name;
  document.body.appendChild(a);
  a.click();
  a.remove();
  URL.revokeObjectURL(href);
}

function Answer({ s, onError }) {
  return (
    <>
      <div className="t-caption muted">Dikumpulkan {wib(s.submittedAt)} WIB {s.late && <Badge tone="warning">Terlambat</Badge>}</div>
      {s.body && s.bodyFormat === 'html' && <div className="t-body" dangerouslySetInnerHTML={{ __html: s.body }} />}
      {s.body && s.bodyFormat !== 'html' && <p className="t-body" style={{ whiteSpace: 'pre-wrap' }}>{s.body}</p>}
      {s.file && <Button variant="secondary" onClick={() => download(s).catch((e) => onError(e.message))}>Unduh {s.file.name}</Button>}
    </>
  );
}

function Grade({ s, task, onSaved }) {
  const [score, setScore] = useState(s.score ?? '');
  const [feedback, setFeedback] = useState(s.feedback || '');
  const [error, setError] = useState('');
  const save = () => api(`/assignment-submissions/${s.id}/grade`, { method: 'PUT', body: { score: score === '' ? null : Number(score), feedback: feedback.trim() || null } })
    .then(() => { setError(''); onSaved(); })
    .catch((e) => setError(e.message));
  return (
    <div className="form-grid">
      <strong>{s.studentName} ({s.studentUsername})</strong>
      <Answer s={s} onError={setError} />
      <Link to={`/kelas-saya/${task.classId}/pertemuan/${task.meetingNumber || 0}/tugas/${task.id}/${s.studentId}`}>Lihat log kiriman</Link>
      <Input label="Nilai (0-100)" type="number" min="0" max="100" value={score} onChange={(e) => setScore(e.target.value)} />
      <Textarea label="Feedback" value={feedback} maxLength={2000} onChange={(e) => setFeedback(e.target.value)} />
      {error && <Alert>{error}</Alert>}
      <Button onClick={save}>{s.gradedAt ? 'Perbarui nilai' : 'Simpan nilai'}</Button>
    </div>
  );
}

/** Panel pengumpulan satu tugas. Dosen (manage) melihat dan menilai; Mahasiswa mengumpulkan. */
export function AssignmentSubmissions({ task, manage }) {
  const [open, setOpen] = useState(false);
  const [data, setData] = useState(undefined);
  const [body, setBody] = useState('');
  const [file, setFile] = useState(null);
  const [error, setError] = useState('');
  const [busy, setBusy] = useState(false);
  const base = `/class-assignments/${task.id}/${manage ? 'submissions' : 'submission'}`;
  const load = () => api(base)
    .then((res) => { setData(res.data); setBody(manage ? '' : toHtml(res.data)); setError(''); })
    .catch((e) => setError(e.message));
  const toggle = () => { if (!open) load(); setOpen(!open); };

  async function submit() {
    const form = new FormData();
    form.append('body', body);
    form.append('format', 'html');
    if (file) form.append('file', file);
    setBusy(true);
    try {
      const res = await api(base, { method: 'POST', body: form });
      setData(res.data); setFile(null); setError('');
    } catch (e) { setError(e.message); }
    setBusy(false);
  }

  // Kunci harus beda per elemen: kunci kembar dalam satu induk membuat editor lama tidak dibuang (editor ganda).
  const stamp = data?.submittedAt || 'baru';
  const closed = !task.allowLate && new Date(task.dueAt) < new Date();

  return (
    <div style={{ marginTop: 8 }}>
      <Button variant="secondary" onClick={toggle}>{manage ? 'Pengumpulan' : 'Kumpulkan / lihat nilai'}</Button>
      {open && error && <Alert>{error}</Alert>}
      {open && manage && data && (
        <>
          <p className="t-caption muted">{data.items.length} dari {data.participantCount} mahasiswa sudah mengumpulkan.</p>
          {data.items.map((s) => <Grade key={s.id} s={s} task={task} onSaved={load} />)}
        </>
      )}
      {open && !manage && data !== undefined && (
        <div className="form-grid">
          {data && <Answer s={data} onError={setError} />}
          {data?.gradedAt && <Alert tone="success">Nilai {data.score}. {data.feedback}</Alert>}
          {!data?.gradedAt && closed && <p className="muted">Tenggat sudah lewat.</p>}
          {!data?.gradedAt && !closed && (
            <>
              <RichEditor key={`editor-${stamp}`} initial={toHtml(data)} onChange={setBody} />
              <input type="file" key={`file-${stamp}`} accept=".pdf,.doc,.docx,.ppt,.pptx,.xls,.xlsx,.zip,.txt,.png,.jpg,.jpeg" onChange={(e) => setFile(e.target.files?.[0] || null)} />
              <Button disabled={busy} onClick={submit}>{data ? 'Kirim ulang' : 'Kumpulkan'}</Button>
            </>
          )}
        </div>
      )}
    </div>
  );
}
