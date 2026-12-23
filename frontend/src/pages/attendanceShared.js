export const ATT_STATUS = [
  { value: 'hadir', label: 'Hadir' },
  { value: 'izin', label: 'Izin' },
  { value: 'sakit', label: 'Sakit' },
  { value: 'alpa', label: 'Alpa' },
];

export const ATT_TONE = { hadir: 'success', izin: 'info', sakit: 'warning', alpa: 'danger' };

export const MEETING_STATE = {
  dijadwalkan: ['Dijadwalkan', 'info'],
  terbuka: ['Terbuka', 'success'],
  ditutup: ['Ditutup', 'warning'],
  terkunci: ['Terkunci', 'neutral'],
  terlewat: ['Terlewat', 'warning'],
  dibatalkan: ['Dibatalkan', 'danger'],
};

export const fmtDay = (iso) => (iso ? new Date(`${iso}T00:00:00`).toLocaleDateString('id-ID', { weekday: 'long', day: 'numeric', month: 'short', year: 'numeric' }) : '-');
export const fmtPercent = (v) => (v === null || v === undefined ? '-' : `${Number(v).toLocaleString('id-ID', { maximumFractionDigits: 1 })}%`);

/** Hari ini (WIB), YYYY-MM-DD: batas bawah input tanggal pinjam ruang. Server tetap menolak tanggal lewat. */
export const todayWib = () => new Date().toLocaleDateString('en-CA', { timeZone: 'Asia/Jakarta' });
