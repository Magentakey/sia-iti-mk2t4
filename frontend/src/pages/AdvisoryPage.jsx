import { useCallback, useEffect, useRef, useState } from 'react';
import { api } from '../api';
import { useAuth } from '../auth/AuthContext';
import { Alert, Badge, Button, Card, DataTable, EmptyState, PageHeader, Skeleton } from '../components/ui';
import { fmtDate, GENERIC_STATUS, Textarea } from './recordsShared';

function Thread({ messages, onSend, disabled }) {
  const [body, setBody] = useState('');
  const [sending, setSending] = useState(false);
  const [error, setError] = useState('');
  const end = useRef(null);
  useEffect(() => { end.current?.scrollIntoView?.({ block: 'end' }); }, [messages]);

  async function send(e) {
    e.preventDefault();
    if (!body.trim()) return;
    setSending(true); setError('');
    try { await onSend(body.trim()); setBody(''); } catch (err) { setError(err.message); } finally { setSending(false); }
  }
  return (
    <>
      <div className="chat" aria-live="polite">
        {messages.length === 0 && <EmptyState title="Belum ada pesan" />}
        {messages.map((m) => (
          <div key={m.id} className={`bubble ${m.mine ? 'mine' : ''}`}>
            <div className="t-caption muted">{m.mine ? 'Saya' : m.authorName} · {fmtDate(m.createdAt)}</div>
            {m.body}
          </div>
        ))}
        <span ref={end} />
      </div>
      {error && <Alert>{error}</Alert>}
      <form onSubmit={send} className="form-grid">
        <Textarea label="Pesan" value={body} maxLength={1500} disabled={disabled} onChange={(e) => setBody(e.target.value)} />
        <div><Button type="submit" disabled={sending || disabled}>Kirim</Button></div>
      </form>
    </>
  );
}

/** Konsultasi Dosen PA. Mahasiswa: /advisory/mine. Dosen: /advisory/students(/{id}). */
export default function AdvisoryPage() {
  const { user } = useAuth();
  return user.role === 'dosen' ? <AdvisorSide /> : <StudentSide />;
}

function StudentSide() {
  const [data, setData] = useState(null);
  const [error, setError] = useState('');
  const load = useCallback(() => api('/advisory/mine').then((r) => setData(r.data)).catch((e) => setError(e.message)), []);
  useEffect(() => { load(); }, [load]);
  async function send(body) { await api('/advisory/mine/messages', { method: 'POST', body: { body } }); await load(); }
  return (
    <>
      <PageHeader title="Konsultasi Dosen PA" subtitle={data?.advisor ? `Dosen PA Anda: ${data.advisor.name}` : 'Anda belum memiliki Dosen PA.'} />
      {error && <Alert>{error}</Alert>}
      {!data && !error && <Card><Skeleton width="100%" height={200} /></Card>}
      {data && (
        <Card
          title="Percakapan"
          actions={data.krsStatus && <span className="t-caption muted">Status KRS <Badge tone={GENERIC_STATUS[data.krsStatus]?.[1] || 'neutral'}>{GENERIC_STATUS[data.krsStatus]?.[0] || data.krsStatus}</Badge></span>}
        >
          <Thread messages={data.messages} onSend={send} disabled={!data.advisor} />
        </Card>
      )}
    </>
  );
}

function AdvisorSide() {
  const [list, setList] = useState([]);
  const [loading, setLoading] = useState(true);
  const [sel, setSel] = useState(null);
  const [error, setError] = useState('');
  const loadList = useCallback(() => api('/advisory/students').then((r) => setList(r.data)).catch((e) => setError(e.message)).finally(() => setLoading(false)), []);
  useEffect(() => { loadList(); }, [loadList]);
  const open = useCallback((id) => api(`/advisory/students/${id}`).then((r) => { setSel(r.data); loadList(); }).catch((e) => setError(e.message)), [loadList]);

  async function send(body) { await api(`/advisory/students/${sel.student.id}/messages`, { method: 'POST', body: { body } }); await open(sel.student.id); }
  const cols = [
    { key: 'studentName', header: 'Mahasiswa', render: (r) => `${r.studentIdentity || '-'} ${r.studentName}` },
    { key: 'skkm', header: 'Poin SKKM', render: (r) => <><Badge tone={r.skkm.met ? 'success' : 'warning'}>{r.skkm.points}/{r.skkm.minPoints}</Badge>{r.skkm.pending > 0 && <span className="t-caption muted"> {r.skkm.pending} menunggu</span>}</> },
    { key: 'unread', header: 'Belum dibaca', num: true }, { key: 'lastMessage', header: 'Pesan terakhir', render: (r) => r.lastMessage || '-' },
    { key: 'lastAt', header: 'Waktu', render: (r) => fmtDate(r.lastAt) },
    { key: '_a', header: '', render: (r) => <Button variant="secondary" onClick={() => open(r.studentId)}>Buka</Button> },
  ].map((c) => c);
  return (
    <>
      <PageHeader title="Konsultasi mahasiswa bimbingan" subtitle="Percakapan dengan mahasiswa PA Anda." />
      {error && <Alert>{error}</Alert>}
      <DataTable columns={cols} rows={list.map((r) => ({ ...r, id: r.studentId }))} loading={loading} empty="Belum ada mahasiswa bimbingan." />
      {sel && (
        <Card title={`${sel.student.identity || ''} ${sel.student.name}`}>
          <dl className="kv-grid advisory-facts">
            {sel.krsStatus && <div><dt className="t-caption muted">Status KRS</dt><dd>{GENERIC_STATUS[sel.krsStatus]?.[0] || sel.krsStatus}</dd></div>}
            {sel.skkm && <div><dt className="t-caption muted">Poin SKKM</dt><dd>{sel.skkm.points} dari minimal {sel.skkm.minPoints} ({sel.skkm.met ? 'terpenuhi' : `kurang ${sel.skkm.remaining}`})</dd></div>}
          </dl>
          <Thread key={sel.student.id} messages={sel.messages} onSend={send} />
        </Card>
      )}
    </>
  );
}
