import { useCallback, useEffect, useState } from 'react';
import { Printer } from '@phosphor-icons/react';
import { api } from '../api';
import { Button, Field } from '../components/ui';

export { fmtDate } from './krsShared';
export { firstErrors } from './gradeShared';

// status => [label, tone]
export const GENERIC_STATUS = {
  diajukan: ['Diajukan', 'warning'], diproses: ['Diproses', 'warning'], disetujui: ['Disetujui', 'success'], ditolak: ['Ditolak', 'danger'],
  selesai: ['Selesai', 'success'], diambil: ['Sudah diambil', 'neutral'], dibatalkan: ['Dibatalkan', 'neutral'],
  disetujui_dosen: ['Menunggu Dekan', 'warning'], sidang_terjadwal: ['Sidang terjadwal', 'info'], lulus: ['Lulus', 'success'], tidak_lulus: ['Belum lulus', 'danger'],
  kosong: ['Belum diisi', 'neutral'], perlu_validasi: ['Menunggu validasi', 'warning'], valid: ['Valid', 'success'],
};

export const fmtDay = (v) => (v ? new Date(`${v}T00:00:00`).toLocaleDateString('id-ID', { dateStyle: 'long' }) : '-');

export function PrintButton({ label = 'Cetak / simpan PDF' }) {
  return <span className="no-print"><Button variant="secondary" icon={Printer} onClick={() => window.print()}>{label}</Button></span>;
}

/** Daftar berhalaman dari endpoint Listing: { rows, meta, loading, error, page, setPage, reload }. */
export function usePaged(path, params = {}, perPage = 10) {
  const [rows, setRows] = useState([]);
  const [meta, setMeta] = useState(null);
  const [page, setPage] = useState(1);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const key = JSON.stringify(params);

  const reload = useCallback(async () => {
    setLoading(true); setError('');
    try {
      const qs = new URLSearchParams({ page, perPage });
      Object.entries(JSON.parse(key)).forEach(([k, v]) => v !== '' && v !== undefined && v !== null && qs.set(k, v));
      const res = await api(`${path}?${qs}`);
      setRows(res.data); setMeta(res.meta);
    } catch (e) { setError(e.message); } finally { setLoading(false); }
  }, [path, page, perPage, key]);

  useEffect(() => { reload(); }, [reload]);
  useEffect(() => { setPage(1); }, [key]);
  return { rows, meta, loading, error, page, setPage, reload };
}

export function Textarea({ label, error, hint, id, ...props }) {
  return (
    <Field label={label} error={error} hint={hint} id={id}>
      <textarea id={id} className="textarea" {...props} />
    </Field>
  );
}
