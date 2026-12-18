import { useState } from 'react';
import { api } from '../api';
import { Alert, Button } from '../components/ui';
import { fmtScore } from './gradeShared';

const MODES = { ganti: 'Ganti dengan nilai remedial', rata: 'Rata-rata nilai lama dan remedial', manual: 'Nilai hitungan sendiri' };
const fmtDate = (iso) => new Date(iso).toLocaleDateString('id-ID', { day: 'numeric', month: 'long', year: 'numeric' });

/**
 * Setelah nilai dikunci: melengkapi nilai tunda (T) dan remedial UTS/UAS.
 * Kontrak: PUT /class-offerings/{id}/grades/deferred, POST /class-offerings/{id}/remedials.
 */
export default function GradeLaterSections({ data, base, onData, setError, setNotice }) {
  const [edits, setEdits] = useState({});
  const [form, setForm] = useState({ studentId: '', componentId: '', score: '', mode: 'ganti', appliedScore: '' });
  const [busy, setBusy] = useState(false);

  const deferred = data.students.filter((s) => s.deferredUntil);
  const graded = data.students.filter((s) => s.letter && s.letter !== 'T');
  const remComps = data.components.filter((c) => data.remedialComponents.includes(c.id));

  async function run(fn, message) {
    setBusy(true); setError(''); setNotice('');
    try { onData((await fn()).data); setNotice(message); } catch (err) { setError(err.message); } finally { setBusy(false); }
  }

  function saveDeferred() {
    const scores = Object.entries(edits).filter(([, v]) => v !== '').map(([k, v]) => {
      const [studentId, componentId] = k.split(':');
      return { studentId, componentId, score: Number(v) };
    });
    return run(async () => {
      const res = await api(`${base}/grades/deferred`, { method: 'PUT', body: { scores } });
      setEdits({});
      return res;
    }, 'Nilai tunda disimpan. Nilai akhir terbit otomatis bila semua komponen sudah terisi.');
  }

  function saveRemedial() {
    const body = { studentId: form.studentId, componentId: form.componentId, score: Number(form.score), mode: form.mode };
    if (form.mode === 'manual') body.appliedScore = Number(form.appliedScore);
    return run(async () => {
      const res = await api(`${base}/remedials`, { method: 'POST', body });
      setForm({ ...form, studentId: '', score: '', appliedScore: '' });
      return res;
    }, 'Remedial disimpan dan nilai akhir dihitung ulang.');
  }

  const ready = form.studentId && form.componentId && form.score !== '' && (form.mode !== 'manual' || form.appliedScore !== '');

  return (
    <>
      {deferred.length > 0 && (
        <section>
          <h2 className="t-h20">Nilai tunda (T)</h2>
          <Alert tone="info">Mahasiswa bernilai T tidak masuk IPK. Lengkapi sebelum batas waktu; setelah itu nilai diselesaikan otomatis dan komponen yang kosong dihitung 0.</Alert>
          <div className="table-card">
            <table className="table t-table">
              <thead><tr><th className="t-table-m">NRP</th><th className="t-table-m">Mahasiswa</th><th className="t-table-m">Batas</th>{data.components.map((c) => <th key={c.id} className="t-table-m right">{c.name}</th>)}</tr></thead>
              <tbody>
                {deferred.map((s) => (
                  <tr key={s.studentId}>
                    <td className="t-mono13">{s.studentIdentity || '-'}</td><td>{s.studentName}</td><td>{fmtDate(s.deferredUntil)}</td>
                    {data.components.map((c) => (
                      <td key={c.id} className="right">
                        {s.scores[c.id] !== null && s.scores[c.id] !== undefined ? fmtScore(s.scores[c.id]) : (
                          data.canDefer
                            ? <input className="input" style={{ width: 80, textAlign: 'right' }} inputMode="decimal" aria-label={`${c.name} ${s.studentName}`} value={edits[`${s.studentId}:${c.id}`] ?? ''} onChange={(e) => setEdits({ ...edits, [`${s.studentId}:${c.id}`]: e.target.value })} />
                            : '-'
                        )}
                      </td>
                    ))}
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          {data.canDefer && <div className="toolbar toolbar-wide" style={{ marginTop: 'var(--space-16)' }}><Button type="button" disabled={busy || Object.values(edits).every((v) => v === '')} onClick={saveDeferred}>Simpan nilai tunda</Button></div>}
        </section>
      )}

      {(data.canRemedial || data.remedials.length > 0) && (
        <section>
          <h2 className="t-h20">Remedial UTS/UAS</h2>
          {data.canRemedial && remComps.length === 0 && <p className="t-body muted">Remedial hanya untuk komponen bernama UTS atau UAS. Kelas ini tidak punya komponen tersebut.</p>}
          {data.canRemedial && remComps.length > 0 && (
            <div className="toolbar toolbar-wide">
              <select className="input" aria-label="Mahasiswa remedial" value={form.studentId} onChange={(e) => setForm({ ...form, studentId: e.target.value })}>
                <option value="">Pilih mahasiswa</option>
                {graded.map((s) => <option key={s.studentId} value={s.studentId}>{s.studentName}</option>)}
              </select>
              <select className="input" aria-label="Komponen remedial" value={form.componentId} onChange={(e) => setForm({ ...form, componentId: e.target.value })}>
                <option value="">Pilih komponen</option>
                {remComps.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
              </select>
              <input className="input" style={{ width: 120 }} inputMode="decimal" aria-label="Nilai remedial" placeholder="Nilai remedial" value={form.score} onChange={(e) => setForm({ ...form, score: e.target.value })} />
              <select className="input" aria-label="Cara menghitung" value={form.mode} onChange={(e) => setForm({ ...form, mode: e.target.value })}>
                {Object.entries(MODES).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
              </select>
              {form.mode === 'manual' && <input className="input" style={{ width: 140 }} inputMode="decimal" aria-label="Nilai komponen hasil hitungan" placeholder="Nilai komponen" value={form.appliedScore} onChange={(e) => setForm({ ...form, appliedScore: e.target.value })} />}
              <Button type="button" disabled={busy || !ready} onClick={saveRemedial}>Simpan remedial</Button>
            </div>
          )}
          {data.canRemedial && <p className="t-caption muted">Satu kali per mahasiswa per komponen. Nilai komponen diganti sesuai cara yang dipilih dan nilai akhir dihitung ulang.</p>}
          {data.remedials.length > 0 && (
            <div className="table-card">
              <table className="table t-table">
                <thead><tr><th className="t-table-m">Mahasiswa</th><th className="t-table-m">Komponen</th><th className="t-table-m right">Lama</th><th className="t-table-m right">Remedial</th><th className="t-table-m">Cara</th><th className="t-table-m right">Dipakai</th><th className="t-table-m right">Akhir</th></tr></thead>
                <tbody>
                  {data.remedials.map((r) => (
                    <tr key={`${r.studentId}${r.componentName}`}>
                      <td>{r.studentName}</td><td>{r.componentName}</td><td className="right">{fmtScore(r.originalScore)}</td><td className="right">{fmtScore(r.remedialScore)}</td>
                      <td>{MODES[r.mode]}</td><td className="right">{fmtScore(r.appliedScore)}</td><td className="right">{fmtScore(r.oldFinal)} → {fmtScore(r.newFinal)}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
        </section>
      )}
    </>
  );
}
