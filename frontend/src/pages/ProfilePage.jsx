import { useRef, useState } from 'react';
import { api } from '../api';
import { useAuth } from '../auth/AuthContext';
import Avatar from '../components/Avatar';
import { Alert, Button, Card, Input, Modal, PageHeader } from '../components/ui';
import { ROLE_LABEL } from '../layout/nav';
import NotificationPrefs from './NotificationPrefs';
import { firstErrors } from './gradeShared';

const ReadOnly = ({ label, value }) => <Input label={label} value={value || '-'} readOnly />;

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
  const [pwOpen, setPwOpen] = useState(false);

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

  function closePassword() {
    setPwOpen(false);
    setPw({ currentPassword: '', newPassword: '', confirm: '' });
    setPwErr({});
  }

  async function savePassword(e) {
    e?.preventDefault();
    setPwErr({});
    if (pw.newPassword !== pw.confirm) { setPwErr({ confirm: 'Konfirmasi tidak sama.' }); return; }
    try {
      await api('/me', { method: 'PATCH', body: { currentPassword: pw.currentPassword, newPassword: pw.newPassword } });
      closePassword();
      flash('Password diganti. Sesi di perangkat lain diakhiri.');
    } catch (err) { setPwErr(firstErrors(err)); setNotice(''); }
  }

  return (
    <>
      <PageHeader title="Profil saya" subtitle={`${ROLE_LABEL[user.role] || user.role} · ${user.username}`} />
      {error && <Alert>{error}</Alert>}
      {notice && <Alert tone="success">{notice}</Alert>}

      <div className="profile-grid">
        <Card title="Identitas" subtitle="Dikelola Admin. Hubungi Admin bila ada yang keliru.">
          <div className="form-grid">
            <ReadOnly label="Nama lengkap" value={user.name} />
            <ReadOnly label={user.role === 'mahasiswa' ? 'NIM' : 'NIP / NIDN / ID'} value={user.identityNumber} />
            <ReadOnly label="Username" value={user.username} />
            <ReadOnly label="Email" value={user.email} />
            <ReadOnly label="Program studi" value={user.studyProgram ? `${user.studyProgram.code} - ${user.studyProgram.name}` : null} />
            {user.role === 'mahasiswa' && <ReadOnly label="Angkatan" value={user.entryYear} />}
            {user.role === 'mahasiswa' && <ReadOnly label="Dosen PA" value={user.advisorName} />}
            {user.role === 'dosen' && <ReadOnly label="Peran akademik" value={[user.relations?.isKaprodi && 'Kaprodi', user.relations?.isDosenPa && 'Dosen PA'].filter(Boolean).join(', ')} />}
          </div>
        </Card>

        <div>
          <Card title="Kontak" subtitle="Bisa Anda ubah sendiri.">
            <form className="form-grid" onSubmit={savePhone} noValidate>
              <Input label="Nomor telepon" value={phone} error={phoneErr} onChange={(e) => setPhone(e.target.value)} />
              <div><Button type="submit">Simpan telepon</Button></div>
            </form>
          </Card>

          <Card title="Akun" subtitle="Foto dan kata sandi.">
            <div className="account-row">
              <Avatar size={40} />
              <div className="account-text">
                <span className="t-body-s">Foto profil</span>
                <span className="t-caption muted">{user.photoUrl ? 'JPG, PNG, atau WebP, maksimal 2 MB.' : 'Belum ada foto'}</span>
              </div>
              <div className="account-actions">
                <input ref={fileRef} type="file" accept="image/png,image/jpeg,image/webp" onChange={uploadPhoto} hidden aria-label="Pilih foto profil" />
                <Button variant="secondary" onClick={() => fileRef.current?.click()} disabled={busy}>{user.photoUrl ? 'Ganti foto' : 'Unggah foto'}</Button>
                {user.photoUrl && <Button variant="secondary" onClick={removePhoto} disabled={busy}>Hapus foto</Button>}
              </div>
            </div>
            <div className="account-row">
              <div className="account-text">
                <span className="t-body-s">Kata sandi</span>
                <span className="t-caption muted">Mengganti kata sandi mengakhiri sesi di perangkat lain.</span>
              </div>
              <Button variant="secondary" onClick={() => setPwOpen(true)}>Ganti kata sandi</Button>
            </div>
          </Card>
        </div>
      </div>

      <NotificationPrefs />

      {pwOpen && (
        <Modal title="Ganti kata sandi" onClose={closePassword}
          footer={<><Button variant="secondary" onClick={closePassword}>Batal</Button><Button onClick={savePassword}>Simpan</Button></>}>
          <form className="form-grid" onSubmit={savePassword} noValidate>
            <Input label="Password saat ini" type="password" autoComplete="current-password" value={pw.currentPassword} error={pwErr.currentPassword} onChange={(e) => setPw({ ...pw, currentPassword: e.target.value })} autoFocus />
            <Input label="Password baru" type="password" autoComplete="new-password" hint="Minimal 8 karakter." value={pw.newPassword} error={pwErr.newPassword} onChange={(e) => setPw({ ...pw, newPassword: e.target.value })} />
            <Input label="Ulangi password baru" type="password" autoComplete="new-password" value={pw.confirm} error={pwErr.confirm} onChange={(e) => setPw({ ...pw, confirm: e.target.value })} />
          </form>
        </Modal>
      )}
    </>
  );
}
