import { useEffect, useRef, useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import { api } from '../api';
import { Alert, Card, PageHeader, Skeleton } from '../components/ui';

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
      <Card>
        {!result && <div className="stack" role="status" aria-label="Mencatat kehadiran"><Skeleton width="60%" /><span className="t-body muted">Mencatat kehadiran...</span></div>}
        {result && <Alert tone={result.ok ? 'success' : undefined}>{result.message}</Alert>}
        <Link className="link-btn" to="/presensi">Lihat kehadiran saya</Link>
      </Card>
    </>
  );
}
