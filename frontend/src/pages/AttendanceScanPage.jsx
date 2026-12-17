import { useEffect, useRef, useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import { api } from '../api';
import { Alert, PageHeader } from '../components/ui';

/** Tujuan link QR presensi. Identitas dari akun yang login; hasilnya langsung ditampilkan. */
export default function AttendanceScanPage() {
  const { token } = useParams();
  const [result, setResult] = useState(null); // { ok, message, title }
  const sent = useRef(false);

  useEffect(() => {
    if (sent.current) return;
    sent.current = true;
    api('/attendance/scan', { method: 'POST', body: { token } })
      .then((res) => setResult({ ok: true, message: res.message, title: res.data?.title }))
      .catch((err) => setResult({ ok: false, message: err.message }));
  }, [token]);

  return (
    <>
      <PageHeader title="Presensi QR" subtitle={result?.title || ''} />
      {!result && <p className="t-body">Mencatat kehadiran...</p>}
      {result && <Alert tone={result.ok ? 'success' : undefined}>{result.message}</Alert>}
      <p className="t-body"><Link to="/presensi">Lihat kehadiran saya</Link></p>
    </>
  );
}
