import { useEffect, useState } from 'react';
import { api } from '../api';
import { Alert } from './ui';
import QrCode from './QrCode';

/**
 * QR presensi untuk dosen. Token berganti tiap beberapa detik (ditentukan server), jadi panel meminta token baru
 * sesuai interval itu. Tiap permintaan juga membawa status presensi yang sudah masuk, diteruskan ke onRecords.
 */
export default function AttendanceQrPanel({ meetingId, onRecords }) {
  const [qr, setQr] = useState(null);
  const [error, setError] = useState('');

  useEffect(() => {
    let alive = true;
    let timer;
    async function tick() {
      try {
        const res = await api(`/class-meetings/${meetingId}/qr`);
        if (!alive) return;
        setQr(res.data); setError('');
        onRecords?.(res.data.records);
        timer = setTimeout(tick, res.data.intervalSeconds * 1000);
      } catch (err) {
        if (alive) setError(err.message);
      }
    }
    tick();
    return () => { alive = false; clearTimeout(timer); };
  }, [meetingId]);

  const link = qr ? `${window.location.origin}${qr.path}` : '';

  return (
    <div className="table-card" style={{ marginTop: 'var(--space-16)', padding: 'var(--space-16)', textAlign: 'center' }}>
      {error && <Alert>{error}</Alert>}
      {qr && (
        <>
          <QrCode value={link} size={240} label="QR presensi" />
          <p className="t-caption muted">QR berganti tiap {qr.intervalSeconds} detik. Mahasiswa memindai dengan kamera HP lalu login bila diminta.</p>
          <p className="t-caption muted" style={{ wordBreak: 'break-all' }}>Demo, buka tanpa HP: <a href={link} target="_blank" rel="noreferrer">{link}</a></p>
        </>
      )}
    </div>
  );
}
