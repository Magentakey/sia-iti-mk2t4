export const KRS_STATUS = {
  draf: ['Draf', 'neutral'],
  diajukan: ['Menunggu Dosen PA', 'warning'],
  disetujui_pa: ['Menunggu Kaprodi', 'info'],
  disetujui: ['Disetujui', 'success'],
  ditolak: ['Ditolak', 'danger'],
};

export const fmtDate = (v) => (v ? new Date(v).toLocaleString('id-ID', { dateStyle: 'medium', timeStyle: 'short' }) : '-');
