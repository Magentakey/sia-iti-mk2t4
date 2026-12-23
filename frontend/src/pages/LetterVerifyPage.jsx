import { useEffect, useState } from 'react';
import { useParams } from 'react-router-dom';
import { api } from '../api';
import AuthLayout from '../components/AuthLayout';
import { Alert, Badge, Skeleton } from '../components/ui';
import { fmtDay } from './recordsShared';

/** Halaman publik hasil pindai QR surat (tanpa login): GET /public/letters/verify/{code}. Hanya data minimal dan tersamar. */
export default function LetterVerifyPage() {
  const { code } = useParams();
  const [state, setState] = useState({ loading: true });
  useEffect(() => {
    let alive = true;
    api(`/public/letters/verify/${encodeURIComponent(code)}`)
      .then((r) => { if (alive) setState({ data: r.data }); })
      .catch((e) => { if (alive) setState({ error: e.status === 404 ? 'notfound' : e.status === 429 ? 'busy' : 'fail' }); });
    return () => { alive = false; };
  }, [code]);

  const d = state.data;
  const signer = d && [d.signerName, d.signerTitle].filter(Boolean).join(', ');
  return (
    <AuthLayout>
      <div className="auth-form verify-card">
        <h1 className="t-h24">Verifikasi surat</h1>
        {state.loading && <div aria-busy="true" aria-label="Memeriksa surat"><Skeleton width="50%" /><br /><Skeleton width="80%" /></div>}
        {state.error === 'notfound' && <Alert tone="warning">Surat tidak ditemukan. Pastikan kode QR berasal dari surat asli, atau hubungi Biro Akademik.</Alert>}
        {state.error === 'busy' && <Alert tone="warning">Terlalu banyak pemeriksaan. Coba lagi sebentar lagi.</Alert>}
        {state.error === 'fail' && <Alert>Pemeriksaan gagal. Coba lagi nanti.</Alert>}
        {d?.status === 'tidak_sah' && (
          <>
            <Badge tone="danger">Tidak sah</Badge>
            <Alert>Isi atau tanda tangan surat ini tidak cocok dengan catatan kami. Jangan percaya surat ini dan hubungi Biro Akademik.</Alert>
          </>
        )}
        {d?.status === 'dicabut' && (
          <>
            <Badge tone="danger">Dicabut</Badge>
            <dl className="verify-list">
              <dt>Nomor surat</dt><dd>{d.letterNumber}</dd>
              <dt>Jenis surat</dt><dd>{d.typeLabel}</dd>
              <dt>Tanggal terbit</dt><dd>{fmtDay(d.issuedAt)}</dd>
              <dt>Dicabut pada</dt><dd>{fmtDay(d.revokedAt)}</dd>
            </dl>
            <Alert>Surat ini sudah dicabut dan tidak berlaku lagi. Hubungi Biro Akademik bila ada pertanyaan.</Alert>
          </>
        )}
        {d?.status === 'sah' && (
          <>
            <Badge tone="success">Sah</Badge>
            <dl className="verify-list">
              <dt>Nomor surat</dt><dd>{d.letterNumber}</dd>
              <dt>Jenis surat</dt><dd>{d.typeLabel}</dd>
              <dt>Tanggal terbit</dt><dd>{fmtDay(d.issuedAt)}</dd>
              <dt>Pemohon</dt><dd>{[d.holderName, d.holderIdentity].filter(Boolean).join(' · ') || '-'}</dd>
              <dt>Penanda tangan</dt><dd>{signer || '-'}</dd>
              <dt>Institusi</dt><dd>{d.institution || '-'}</dd>
            </dl>
            <p className="t-body muted">
              Halaman ini memastikan surat diterbitkan oleh institusi dan isinya belum diubah. Cocokkan nomor dan nama dengan surat di tangan Anda.
            </p>
          </>
        )}
      </div>
    </AuthLayout>
  );
}
