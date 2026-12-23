import { useEffect, useRef, useState } from 'react';
import { DownloadSimple, Lock, Plus, Trash, UploadSimple } from '@phosphor-icons/react';
import { useParams } from 'react-router-dom';
import { api } from '../api';
import { Alert, Badge, Button, Card, EmptyState, Input, Modal, PageHeader, Skeleton } from '../components/ui';
import { downloadFile } from './billingShared';
import GradeLaterSections from './GradeLaterSections';
import { firstErrors, fmtScore } from './gradeShared';

const MAX_COMPONENTS = 8;
const ATTENDANCE_NAME = /presensi|kehadiran|absen/i;

/**
 * Komponen penilaian, input nilai mentah, dan penguncian nilai akhir satu kelas.
 * Kontrak: GET /class-offerings/{id}/grades, PUT .../grade-components, PUT .../grades, POST .../grades/import, POST .../grades/lock.
 * Hitungan nilai akhir dan huruf diputuskan server; tampilan hanya pratinjau.
 */
export default function GradeEntryPage() {
  const { classId } = useParams();
  const [data, setData] = useState(null);
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');
  const [comps, setComps] = useState([]);          // draf komponen
  const [compErrors, setCompErrors] = useState({});
  const [edits, setEdits] = useState({});          // `${studentId}:${componentId}` -> teks
  const [busy, setBusy] = useState(false);
  const [confirmLock, setConfirmLock] = useState(false);
  const [skipDefer, setSkipDefer] = useState({}); // id mahasiswa yang tidak ditandai T
  const [target, setTarget] = useState('');        // komponen yang diisi dari nilai tugas
  const [imp, setImp] = useState(null);            // { file, preview } impor CSV
  const fileRef = useRef(null);

  function apply(d) {
    setData(d);
    setComps(d.components.map((c) => ({ id: c.id, name: c.name, weight: String(c.weight) })));
    setEdits({});
  }

  useEffect(() => {
    api(`/class-offerings/${classId}/grades`).then((res) => apply(res.data)).catch((err) => setError(err.message));
  }, [classId]);

  const totalWeight = comps.reduce((a, c) => a + (Number(c.weight) || 0), 0);
  const base = `/class-offerings/${classId}`;

  async function saveComponents() {
    setBusy(true); setError(''); setNotice(''); setCompErrors({});
    try {
      const res = await api(`${base}/grade-components`, {
        method: 'PUT',
        body: { components: comps.map((c) => ({ ...(c.id ? { id: c.id } : {}), name: c.name, weight: Number(c.weight) })) },
      });
      apply(res.data);
      setNotice('Komponen disimpan. Nilai pada komponen yang dihapus ikut terhapus.');
    } catch (err) {
      const e = firstErrors(err);
      setCompErrors(e);
      setError(Object.keys(e).length ? 'Periksa komponen yang ditandai.' : err.message);
    } finally { setBusy(false); }
  }

  async function saveScores() {
    const scores = Object.entries(edits).map(([key, text]) => {
      const [studentId, componentId] = key.split(':');
      const t = String(text).trim().replace(',', '.');
      return { studentId, componentId, score: t === '' ? null : Number(t) };
    });
    if (scores.length === 0) return;
    setBusy(true); setError(''); setNotice('');
    try {
      const res = await api(`${base}/grades`, { method: 'PUT', body: { scores } });
      apply(res.data);
      setNotice('Nilai disimpan.');
    } catch (err) {
      const e = firstErrors(err);
      setError(Object.values(e)[0] || err.message);
    } finally { setBusy(false); }
  }

  async function fillFromTasks() {
    setError(''); setNotice('');
    try {
      const res = await api(`${base}/assignment-scores`);
      const filled = res.data.filter((r) => r.score !== null);
      setEdits((prev) => ({ ...prev, ...Object.fromEntries(filled.map((r) => [`${r.studentId}:${target}`, String(r.score)])) }));
      const pending = res.data.filter((r) => r.provisional).length;
      setNotice(`${filled.length} nilai diisikan, belum disimpan. ${pending ? `${pending} mahasiswa masih sementara (ada tugas yang belum dinilai atau masih terbuka). ` : ''}Periksa, ubah bila perlu, lalu Simpan nilai.`);
    } catch (err) { setError(err.message); }
  }

  async function fillFromAttendance(componentId) {
    setError(''); setNotice('');
    try {
      const res = await api(`${base}/attendance`);
      const filled = res.data.students.filter((r) => r.percent !== null);
      setEdits((prev) => ({ ...prev, ...Object.fromEntries(filled.map((r) => [`${r.studentId}:${componentId}`, String(r.percent)])) }));
      setNotice(filled.length
        ? `${filled.length} nilai presensi diisikan (persen hadir, ${res.data.finishedMeetings} pertemuan selesai), belum disimpan. Periksa lalu Simpan nilai.`
        : 'Belum ada catatan presensi untuk diisikan.');
    } catch (err) { setError(err.message); }
  }

  async function importCsv(file, applyNow) {
    const form = new FormData();
    form.append('file', file);
    form.append('apply', applyNow ? '1' : '0');
    setBusy(true); setError(''); setNotice('');
    try {
      const res = await api(`${base}/grades/import`, { method: 'POST', body: form });
      if (!applyNow) { setImp({ file, preview: res.data }); return; }
      setImp(null);
      const fresh = await api(base + '/grades');
      apply(fresh.data);
      setNotice(`Impor selesai: ${res.data.created} nilai baru, ${res.data.changed} diubah.`);
    } catch (err) {
      setImp(null);
      setError(err.message);
    } finally { setBusy(false); }
  }

  function pickFile(e) {
    const f = e.target.files?.[0];
    e.target.value = '';
    if (!f) return;
    if (f.size > 1024 * 1024) { setError('Ukuran berkas maksimal 1 MB.'); return; }
    importCsv(f, false);
  }

  async function lock() {
    setBusy(true); setError(''); setNotice('');
    try {
      const res = await api(`${base}/grades/lock`, { method: 'POST', body: { deferred: incomplete.filter((s) => !skipDefer[s.studentId]).map((s) => s.studentId) } });
      apply(res.data);
      setConfirmLock(false);
      setNotice('Nilai akhir dikunci. Perubahan berikutnya lewat koreksi Staf Akademik (disetujui Staf Prodi) atau pembukaan kunci oleh Staf Akademik.');
    } catch (err) {
      setConfirmLock(false);
      const e = firstErrors(err);
      setError(Object.values(e)[0] || err.message);
    } finally { setBusy(false); }
  }

  if (!data) {
    return (
      <>
        <PageHeader title="Nilai kelas" />
        {error ? <Alert>{error}</Alert> : <Card><div className="stack"><Skeleton width="40%" /><Skeleton width="80%" /><Skeleton width="65%" /></div></Card>}
      </>
    );
  }

  const editable = data.canEdit;
  const dirty = Object.keys(edits).length > 0;
  const attendanceComp = data.components.find((c) => ATTENDANCE_NAME.test(c.name));
  const incomplete = data.students.filter((s) => data.components.some((c) => s.scores[c.id] === null || s.scores[c.id] === undefined));
  const cellValue = (s, c) => {
    const key = `${s.studentId}:${c.id}`;
    return key in edits ? edits[key] : (s.scores[c.id] ?? '');
  };

  return (
    <>
      <PageHeader
        title={`Nilai ${data.courseCode} kelas ${data.className}`}
        subtitle={`${data.courseName} · ${data.credits} SKS · ${data.students.length} peserta`}
        breadcrumb={[{ label: 'Beranda', to: '/' }, { label: 'Nilai', to: '/nilai' }, { label: `${data.courseCode} kelas ${data.className}` }]}
        actions={(
          <div className="header-actions">
            {data.locked ? <Badge tone="success">Terkunci</Badge> : <Badge tone="warning">Belum dikunci</Badge>}
            {data.students.length > 0 && (
              <Button variant="secondary" icon={DownloadSimple} type="button" onClick={() => downloadFile(`/class-offerings/${classId}/grades/export`, `rekap-${data.courseCode}-${data.className}.csv`).catch((err) => setError(err.message))}>Unduh rekap CSV</Button>
            )}
          </div>
        )}
      />
      {error && <Alert>{error}</Alert>}
      {notice && <Alert tone="success">{notice}</Alert>}
      {data.locked && <Alert tone="info">Nilai dikunci oleh {data.lockedByName || '-'}. Perubahan lewat koreksi nilai atau pembukaan kunci oleh Staf Akademik.</Alert>}

      <Card title="Komponen penilaian" subtitle="Total bobot harus 100%.">
        {comps.map((c, i) => (
          <div key={c.id || `n${i}`} className="comp-row">
            <Input label="Nama" value={c.name} disabled={!editable} maxLength={60}
              onChange={(e) => setComps(comps.map((x, k) => (k === i ? { ...x, name: e.target.value } : x)))}
              error={compErrors[`components.${i}.name`]} />
            <Input label="Bobot (%)" type="number" min="1" max="100" value={c.weight} disabled={!editable}
              onChange={(e) => setComps(comps.map((x, k) => (k === i ? { ...x, weight: e.target.value } : x)))}
              error={compErrors[`components.${i}.weight`]} />
            {editable && <button type="button" className="icon-btn comp-del" aria-label={`Hapus komponen ${i + 1}`} onClick={() => setComps(comps.filter((_, k) => k !== i))}><Trash size={18} /></button>}
          </div>
        ))}
        <p className="t-body-m">Total bobot: {totalWeight}%{totalWeight !== 100 && <span className="muted"> (harus 100)</span>}</p>
        {compErrors.components && <p className="field-error t-caption" role="alert">{compErrors.components}</p>}
        {editable && (
          <div className="row-actions mt-16">
            {comps.length < MAX_COMPONENTS && <Button variant="secondary" icon={Plus} type="button" onClick={() => setComps([...comps, { name: '', weight: '' }])}>Tambah komponen</Button>}
            {comps.length < MAX_COMPONENTS && !comps.some((c) => ATTENDANCE_NAME.test(c.name)) && <Button variant="secondary" icon={Plus} type="button" onClick={() => setComps([...comps, { name: 'Presensi', weight: '' }])}>Tambah komponen presensi</Button>}
            <Button type="button" variant={data.components.length === 0 ? 'primary' : 'secondary'} disabled={busy || comps.length === 0} onClick={saveComponents}>Simpan komponen</Button>
          </div>
        )}
      </Card>

      <Card title="Nilai peserta">
        {data.components.length === 0 ? (
          <EmptyState title="Belum ada komponen">Simpan komponen penilaian lebih dulu.</EmptyState>
        ) : data.students.length === 0 ? (
          <EmptyState title="Belum ada peserta">Peserta adalah mahasiswa dengan KRS yang sudah disetujui penuh.</EmptyState>
        ) : (
          <div className="table-card">
            <table className="table t-table">
              <thead>
                <tr>
                  <th className="t-table-m">NRP</th><th className="t-table-m">Mahasiswa</th>
                  {data.components.map((c) => <th key={c.id} className="t-table-m right">{c.name} ({c.weight}%)</th>)}
                  <th className="t-table-m right">Akhir</th><th className="t-table-m">Huruf</th>
                </tr>
              </thead>
              <tbody>
                {data.students.map((s) => (
                  <tr key={s.studentId}>
                    <td className="t-mono13">{s.studentIdentity || '-'}</td>
                    <td>{s.studentName}</td>
                    {data.components.map((c) => (
                      <td key={c.id} className="right">
                        {editable ? (
                          <input className="input grade-input" inputMode="decimal" value={cellValue(s, c)}
                            aria-label={`${c.name} ${s.studentName}`}
                            onChange={(e) => setEdits({ ...edits, [`${s.studentId}:${c.id}`]: e.target.value })} />
                        ) : fmtScore(s.scores[c.id])}
                      </td>
                    ))}
                    <td className="t-num13 right">{fmtScore(s.finalScore)}</td>
                    <td>{s.letter || '-'}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
        {editable && data.students.length > 0 && data.components.length > 0 && (
          <div className="row-actions mt-16">
            <select className="input fill-select" aria-label="Komponen tujuan nilai tugas" value={target} onChange={(e) => setTarget(e.target.value)}>
              <option value="">Pilih komponen</option>
              {data.components.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
            </select>
            <Button variant="secondary" type="button" disabled={!data.components.some((c) => c.id === target)} onClick={fillFromTasks}>Isi dari nilai tugas</Button>
            {attendanceComp && <Button variant="secondary" type="button" onClick={() => fillFromAttendance(attendanceComp.id)}>Isi {attendanceComp.name} dari presensi</Button>}
          </div>
        )}
        {editable && data.students.length > 0 && data.components.length > 0 && (
          <div className="row-actions mt-16">
            <Button type="button" disabled={busy || !dirty} onClick={saveScores}>Simpan nilai</Button>
            <Button variant="secondary" icon={UploadSimple} type="button" disabled={busy || dirty} onClick={() => fileRef.current?.click()}>Impor CSV</Button>
            <input ref={fileRef} type="file" accept=".csv,.txt,text/csv" hidden onChange={pickFile} />
            <Button variant="secondary" icon={Lock} type="button" disabled={busy || dirty} onClick={() => setConfirmLock(true)}>Kunci nilai akhir</Button>
          </div>
        )}
        {editable && dirty && <p className="t-caption muted mt-8">Simpan perubahan nilai sebelum mengunci.</p>}
      </Card>

      {data.locked && <GradeLaterSections data={data} base={base} onData={apply} setError={setError} setNotice={setNotice} />}

      {imp && (
        <Modal
          title="Pratinjau impor nilai"
          onClose={() => setImp(null)}
          footer={(
            <>
              <Button variant="secondary" type="button" onClick={() => setImp(null)}>Batal</Button>
              <Button type="button" disabled={busy || imp.preview.errorCount > 0 || imp.preview.created + imp.preview.changed === 0} onClick={() => importCsv(imp.file, true)}>{busy ? 'Memproses...' : 'Terapkan'}</Button>
            </>
          )}
        >
          <p className="t-body">{imp.preview.rows} baris peserta: {imp.preview.created} nilai baru, {imp.preview.changed} diubah, {imp.preview.unchanged} tidak berubah. Sel kosong dilewati. Nilai belum dikunci, bisa dicek dan diubah lagi.</p>
          {imp.preview.ignoredColumns.length > 0 && <p className="t-caption muted">Kolom diabaikan: {imp.preview.ignoredColumns.join(', ')}.</p>}
          {imp.preview.errorCount > 0 && (
            <Alert>
              <strong>{imp.preview.errorCount} kesalahan, tidak ada nilai yang disimpan.</strong> Perbaiki berkas lalu impor lagi.
              <ul>
                {imp.preview.errors.map((er, i) => <li key={i}>{er.row ? `Baris ${er.row}${er.column ? `, ${er.column}` : ''}: ` : ''}{er.message}</li>)}
              </ul>
              {imp.preview.errorCount > imp.preview.errors.length && <p className="t-caption">Hanya {imp.preview.errors.length} kesalahan pertama yang ditampilkan.</p>}
            </Alert>
          )}
        </Modal>
      )}

      {confirmLock && (
        <Modal
          title="Kunci nilai akhir?"
          onClose={() => setConfirmLock(false)}
          footer={(
            <>
              <Button variant="secondary" type="button" onClick={() => setConfirmLock(false)}>Batal</Button>
              <Button type="button" disabled={busy} onClick={lock}>{busy ? 'Memproses...' : 'Kunci'}</Button>
            </>
          )}
        >
          <p className="t-body">Setelah dikunci, nilai tidak bisa diubah oleh Anda. Perubahan lewat koreksi Staf Akademik yang disetujui Staf Prodi, atau Staf Akademik membuka kunci. Nilai peserta harus lengkap, atau ditandai T (tunda).</p>
          {incomplete.length > 0 && (
            <>
              <p className="t-body">Nilai belum lengkap. Mahasiswa yang dicentang ditandai <strong>T</strong>: tidak masuk IPK, dan Anda melengkapinya dalam 14 hari. Setelah itu komponen kosong dihitung 0.</p>
              {incomplete.map((s) => (
                <label key={s.studentId} className="t-body block-label">
                  <input type="checkbox" checked={!skipDefer[s.studentId]} onChange={(e) => setSkipDefer({ ...skipDefer, [s.studentId]: !e.target.checked })} /> {s.studentName}
                </label>
              ))}
            </>
          )}
        </Modal>
      )}
    </>
  );
}
