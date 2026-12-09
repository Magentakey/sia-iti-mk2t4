import { useState } from 'react';
import { api } from '../api';
import RefSelect from './RefSelect';
import { Alert, Button, Modal } from './ui';

/** Tetapkan atau lepas Kaprodi sebuah program studi. Aturannya (BR-16 dst.) diputuskan server. */
export default function HeadModal({ program, onClose, onSaved }) {
  const [lecturerId, setLecturerId] = useState(program.headId || '');
  const [error, setError] = useState('');
  const [saving, setSaving] = useState(false);

  async function submit(e) {
    e.preventDefault();
    setSaving(true);
    setError('');
    try {
      await api(`/study-programs/${program.id}/head`, { method: 'PUT', body: { lecturerId: lecturerId || null } });
      onSaved();
    } catch (err) {
      setError(err.payload?.error?.details?.lecturerId?.[0] || err.message);
      setSaving(false);
    }
  }

  return (
    <Modal
      title={`Kaprodi ${program.name}`}
      onClose={onClose}
      footer={(
        <>
          <Button variant="secondary" type="button" onClick={onClose}>Batal</Button>
          <Button type="submit" form="head-form" disabled={saving}>{saving ? 'Menyimpan...' : 'Simpan'}</Button>
        </>
      )}
    >
      <form id="head-form" className="form-grid" onSubmit={submit} noValidate>
        {error && <Alert>{error}</Alert>}
        <RefSelect
          label="Dosen Kaprodi"
          hint="Hanya dosen aktif prodi ini yang bukan Dosen PA. Pilih 'Tanpa Kaprodi' untuk melepas jabatan."
          endpoint="/lecturers"
          params={{ studyProgramId: program.id }}
          optionLabel={(o) => o.name}
          searchable
          emptyHint="Belum ada dosen aktif di prodi ini. Tambahkan akun dosen prodi ini di Akun pengguna dulu."
          placeholder="Tanpa Kaprodi"
          currentLabel={program.headName}
          value={lecturerId}
          onChange={(e) => setLecturerId(e.target.value)}
        />
      </form>
    </Modal>
  );
}
