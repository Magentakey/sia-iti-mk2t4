import { useEffect, useState } from 'react';
import { api } from '../api';
import { Alert, Card, Select } from '../components/ui';

const MODES = [
  { value: 'semua', label: 'Lonceng dan email' },
  { value: 'lonceng', label: 'Lonceng saja' },
  { value: 'mati', label: 'Matikan' },
];

/** Preferensi notifikasi per jenis yang boleh diatur. Kontrak: GET dan PUT /notifications/preferences. Tersimpan saat diubah. */
export default function NotificationPrefs() {
  const [rows, setRows] = useState(null);
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');

  useEffect(() => {
    api('/notifications/preferences').then((res) => setRows(res.data)).catch((err) => setError(err.message));
  }, []);

  async function change(kind, mode) {
    setError(''); setNotice('');
    try {
      const res = await api('/notifications/preferences', { method: 'PUT', body: { preferences: { [kind]: mode } } });
      setRows(res.data);
      setNotice('Preferensi disimpan.');
    } catch (err) { setError(err.message); }
  }

  return (
    <Card title="Notifikasi" subtitle="Notifikasi penting (KRS, nilai, tagihan, surat, presensi, dan sejenisnya) selalu aktif.">
      {error && <Alert>{error}</Alert>}
      {notice && <Alert tone="success">{notice}</Alert>}
      <div className="form-grid">
        {rows?.map((r) => (
          <Select key={r.kind} label={r.label} value={r.mode} options={MODES} onChange={(e) => change(r.kind, e.target.value)} />
        ))}
      </div>
    </Card>
  );
}
