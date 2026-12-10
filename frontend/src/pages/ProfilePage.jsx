import { useRef, useState } from 'react';
import { api } from '../api';
import { useAuth } from '../auth/AuthContext';
import Avatar from '../components/Avatar';
import { TwoFactorSettings } from './TwoFactorSteps';
import { Alert, Button, Input, PageHeader } from '../components/ui';
import { ROLE_LABEL } from '../layout/nav';
import { firstErrors } from './gradeShared';

const Row = ({ label, value }) => (
  <div style={{ display: 'grid', gridTemplateColumns: '180px 1fr', gap: 'var(--space-12)', padding: 'var(--space-8) 0', borderBottom: '1px solid var(--neutral-border)' }}>
    <span className="t-body muted">{label}</span>
    <span className="t-body-m">{value || '-'}</span>
  </div>
);

/** Profil semua role. Nama, NIM, email, dan prodi diatur Admin (E-02); pengguna mengubah foto, telepon, dan password. */
export default function ProfilePage() {
  const { user, reloadUser } = useAuth();
  const fileRef = useRef(null);
  const [notice, setNotice] = useState('');
  const [error, setError] = useState('');
  const [busy, setBusy] = useState(false);
  const [phone, setPhone] = useState(user.phone || '');
  const [phoneErr, setPhoneErr] = useState('');
  const [pw, setPw] = useState({ currentPassword: '', newPassword: '', confirm: '' });
  const [pwErr, setPwErr] = useState({});

  const flash = (msg) => { setNotice(msg); setError(''); };

  async function uploadPhoto(e) {
    const file = e.target.files?.[0];
    e.target.value = '';
    if (!file) return;
    setBusy(true);
    try {
      const body = new FormData();
      body.append('photo', file);
      await api('/me/photo', { method: 'POST', body });
      await reloadUser();
      flash('Foto profil diperbarui.');
    } catch (err) {
      setNotice('');
      setError(firstErrors(err).photo || err.message);
    } finally { setBusy(false); }
  }

  async function removePhoto() {
    setBusy(true);
    try {
      await api('/me/photo', { method: 'DELETE' });
      await reloadUser();
      flash('Foto profil dihapus.');
    } catch (err) { setError(err.message); } finally { setBusy(false); }
  }

  async function savePhone(e) {
    e.preventDefault();
    setPhoneErr('');
    try {
      await api('/me', { method: 'PATCH', body: { phone: phone.trim() || null } });
      await reloadUser();
      flash('Nomor telepon disimpan.');
    } catch (err) { setPhoneErr(firstErrors(err).phone || err.message); }
  }

  async function savePassword(e) {
    e.preventDefault();
    setPwErr({});
    if (pw.newPassword !== pw.confirm) { setPwErr({ confirm: 'Konfirmasi tidak sama.' }); return; }
    try {
      await api('/me', { method: 'PATCH', body: { currentPassword: pw.currentPassword, newPassword: pw.newPassword } });
      setPw({ currentPassword: '', newPassword: '', confirm: '' });
      flash('Password diganti. Sesi di perangkat lain diakhiri.');
    } catch (err) { setPwErr(firstErrors(err)); setNotice(''); }
  }

  return (
    <>
      <PageHeader title="Profil saya" subtitle={`${ROLE_LABEL[user.role] || user.role} · ${user.username}`} />
      {error && <Alert>{error}</Alert>}
      {notice && <Alert tone="success">{notice}</Alert>}

      <section style={{ display: 'flex', gap: 'var(--space-24)', alignItems: 'center', marginBottom: 'var(--space-24)' }}>
        <Avatar size={96} />
        <div className="toolbar">
          <input ref={fileRef} type="file" accept="image/png,image/jpeg,image/webp" onChange={uploadPhoto} hidden aria-label="Pilih foto profil" />
          <Button variant="secondary" onClick={() => fileRef.current?.click()} disabled={busy}>{user.photoUrl ? 'Ganti foto' : 'Unggah foto'}</Button>
          {user.photoUrl && <Button variant="secondary" onClick={removePhoto} disabled={busy}>Hapus foto</Button>}
          <span className="t-caption muted">JPG, PNG, atau WebP, maksimal 2 MB. Foto dipotong persegi.</span>
        </div>
      </section>

      <section style={{ marginBottom: 'var(--space-24)', maxWidth: 640 }}>
        <h2 className="t-h20">Data akun</h2>
        <Row label="Nama" value={user.name} />
        <Row label={user.role === 'mahasiswa' ? 'NIM' : 'NIP / NIDN / ID'} value={user.identityNumber} />
        <Row label="Username" value={user.username} />
        <Row label="Email" value={user.email} />
        <Row label="Program studi" value={user.studyProgram ? `${user.studyProgram.code} - ${user.studyProgram.name}` : null} />
        {user.role === 'mahasiswa' && <Row label="Angkatan" value={user.entryYear} />}
        {user.role === 'mahasiswa' && <Row label="Dosen PA" value={user.advisorName} />}
        {user.role === 'dosen' && <Row label="Peran akademik" value={[user.relations?.isKaprodi && 'Kaprodi', user.relations?.isDosenPa && 'Dosen PA'].filter(Boolean).join(', ')} />}
        <p className="t-caption muted" style={{ marginTop: 'var(--space-8)' }}>Nama, NIM, email, dan program studi diubah oleh Admin. Hubungi Admin bila ada yang keliru.</p>
      </section>

      <section style={{ marginBottom: 'var(--space-24)', maxWidth: 640 }}>
        <h2 className="t-h20">Kontak</h2>
        <form className="form-grid" onSubmit={savePhone} noValidate>
          <Input label="Nomor telepon" value={phone} error={phoneErr} onChange={(e) => setPhone(e.target.value)} />
          <div><Button type="submit">Simpan telepon</Button></div>
        </form>
      </section>

      <section style={{ marginBottom: 'var(--space-24)', maxWidth: 640 }}>
        <h2 className="t-h20">Ganti password</h2>
        <form className="form-grid" onSubmit={savePassword} noValidate>
          <Input label="Password saat ini" type="password" autoComplete="current-password" value={pw.currentPassword} error={pwErr.currentPassword} onChange={(e) => setPw({ ...pw, currentPassword: e.target.value })} />
          <Input label="Password baru" type="password" autoComplete="new-password" hint="Minimal 8 karakter." value={pw.newPassword} error={pwErr.newPassword} onChange={(e) => setPw({ ...pw, newPassword: e.target.value })} />
          <Input label="Ulangi password baru" type="password" autoComplete="new-password" value={pw.confirm} error={pwErr.confirm} onChange={(e) => setPw({ ...pw, confirm: e.target.value })} />
          <div><Button type="submit">Ganti password</Button></div>
        </form>
      </section>

      <TwoFactorSettings />
    </>
  );
}
