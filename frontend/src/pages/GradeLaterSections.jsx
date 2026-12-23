import { useState } from 'react';
import { api } from '../api';
import { Alert, Button, Card, Input, Select } from '../components/ui';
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
        <Card title="Nilai tunda (T)">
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
                            ? <input className="input grade-input" inputMode="decimal" aria-label={`${c.name} ${s.studentName}`} value={edits[`${s.studentId}:${c.id}`] ?? ''} onChange={(e) => setEdits({ ...edits, [`${s.studentId}:${c.id}`]: e.target.value })} />
                            : '-'
                        )}
                      </td>
                    ))}
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          {data.canDefer && <div className="row-actions mt-16"><Button type="button" disabled={busy || Object.values(edits).every((v) => v === '')} onClick={saveDeferred}>Simpan nilai tunda</Button></div>}
        </Card>
      )}

      {(data.canRemedial || data.remedials.length > 0) && (
        <Card title="Remedial UTS/UAS">
          {data.canRemedial && remComps.length === 0 && <p className="t-body muted">Remedial hanya untuk komponen bernama UTS atau UAS. Kelas ini tidak punya komponen tersebut.</p>}
          {data.canRemedial && remComps.length > 0 && (
            <div className="stack-lg">
              <div className="form-cols">
                <Select label="Mahasiswa" value={form.studentId} onChange={(e) => setForm({ ...form, studentId: e.target.value })}
                  options={[{ value: '', label: 'Pilih mahasiswa' }, ...graded.map((s) => ({ value: s.studentId, label: s.studentName }))]} />
                <Select label="Komponen" value={form.componentId} onChange={(e) => setForm({ ...form, componentId: e.target.value })}
                  options={[{ value: '', label: 'Pilih komponen' }, ...remComps.map((c) => ({ value: c.id, label: c.name }))]} />
                <Input label="Nilai remedial" inputMode="decimal" value={form.score} onChange={(e) => setForm({ ...form, score: e.target.value })} />
                <Select label="Cara menghitung" value={form.mode} onChange={(e) => setForm({ ...form, mode: e.target.value })}
                  options={Object.entries(MODES).map(([value, label]) => ({ value, label }))} />
                {form.mode === 'manual' && <Input label="Nilai komponen hasil hitungan" inputMode="decimal" value={form.appliedScore} onChange={(e) => setForm({ ...form, appliedScore: e.target.value })} />}
              </div>
              <div><Button type="button" variant={data.canDefer && deferred.length > 0 ? 'secondary' : 'primary'} disabled={busy || !ready} onClick={saveRemedial}>Simpan remedial</Button></div>
            </div>
          )}
          {data.canRemedial && <p className="t-caption muted mt-8">Satu kali per mahasiswa per komponen. Nilai komponen diganti sesuai cara yang dipilih dan nilai akhir dihitung ulang.</p>}
          {data.remedials.length > 0 && (
            <div className="table-card mt-16">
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
        </Card>
      )}
    </>
  );
}
