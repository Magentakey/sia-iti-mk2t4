import { useRef, useState } from 'react';
import { DownloadSimple, Paperclip, Trash } from '@phosphor-icons/react';
import { api } from '../api';
import { Button } from './ui';

const MAX_BYTES = 5 * 1024 * 1024;
const MAX_FILES = 3;

async function download(path, name) {
  const blob = await api(path, { as: 'blob' });
  const href = URL.createObjectURL(blob);
  const a = document.createElement('a');
  a.href = href;
  a.download = name;
  document.body.appendChild(a);
  a.click();
  a.remove();
  URL.revokeObjectURL(href);
}

/**
 * Berkas bukti pengajuan SKKM (maksimal 3: sertifikat, foto kegiatan, surat tugas). path = '/activities/{id}'.
 * canEdit: Mahasiswa pemilik selagi belum disetujui; tanpa itu hanya tombol unduh.
 */
export default function EvidenceFiles({ path, files = [], canEdit = false, onChanged, onError }) {
  const input = useRef(null);
  const [busy, setBusy] = useState(false);

  async function run(fn) {
    setBusy(true);
    try { onError?.(''); await fn(); } catch (e) { onError?.(e.message); } finally { setBusy(false); }
  }
  function pick(e) {
    const f = e.target.files?.[0];
    e.target.value = '';
    if (!f) return;
    if (f.size > MAX_BYTES) { onError?.('Ukuran berkas maksimal 5 MB.'); return; }
    run(async () => {
      const data = new FormData();
      data.append('file', f);
      await api(`${path}/evidences`, { method: 'POST', body: data });
      onChanged?.();
    });
  }
  return (
    <div className="row-actions">
      {files.map((f, i) => (
        <span key={f.id} className="row-actions">
          <Button variant="secondary" icon={DownloadSimple} disabled={busy} onClick={() => run(() => download(`${path}/evidences/${f.id}/file`, f.name))}>Bukti {i + 1}</Button>
          {canEdit && <button className="icon-btn" aria-label={`Hapus bukti ${i + 1}`} disabled={busy} onClick={() => run(async () => { await api(`${path}/evidences/${f.id}`, { method: 'DELETE' }); onChanged?.(); })}><Trash size={18} /></button>}
        </span>
      ))}
      {canEdit && files.length < MAX_FILES && (
        <>
          <input ref={input} type="file" accept=".pdf,.jpg,.jpeg,.png" hidden onChange={pick} />
          <Button variant="secondary" icon={Paperclip} disabled={busy} onClick={() => input.current?.click()}>{files.length ? 'Tambah bukti' : 'Unggah bukti'}</Button>
          <span className="t-caption muted">PDF, JPG, PNG, maks. 5 MB</span>
        </>
      )}
      {files.length === 0 && !canEdit && <span className="muted">-</span>}
    </div>
  );
}
