export const KRS_STATUS = {
  draf: ['Draf', 'neutral'],
  diajukan: ['Menunggu validasi Dosen PA', 'warning'],
  disetujui_pa: ['Menunggu validasi Staf Prodi', 'info'],
  disetujui: ['Disetujui', 'success'],
  ditolak: ['Ditolak', 'danger'],
};

export const fmtDate = (v) => (v ? new Date(v).toLocaleString('id-ID', { dateStyle: 'medium', timeStyle: 'short' }) : '-');
