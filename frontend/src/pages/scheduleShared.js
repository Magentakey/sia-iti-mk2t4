export const DAYS = [
  { value: '1', label: 'Senin' }, { value: '2', label: 'Selasa' }, { value: '3', label: 'Rabu' },
  { value: '4', label: 'Kamis' }, { value: '5', label: 'Jumat' }, { value: '6', label: 'Sabtu' }, { value: '7', label: 'Minggu' },
];

/** Ringkasan jadwal satu kelas: "Senin 08:00-10:00 (T-101)". */
export const scheduleText = (slots = []) => slots.map((s) => `${s.dayLabel} ${s.startTime}-${s.endTime} (${s.roomCode})`).join(', ');

/** Jam selesai bawaan: jam mulai (HH:MM) + durasi menit, dibatasi 23:59. Mulai kosong atau tidak valid mengembalikan ''. */
export function endAfter(start, minutes) {
  const m = /^(\d{2}):(\d{2})/.exec(start || '');
  if (!m || !minutes) return '';
  const total = Math.min(Number(m[1]) * 60 + Number(m[2]) + minutes, 23 * 60 + 59);
  return `${String(Math.floor(total / 60)).padStart(2, '0')}:${String(total % 60).padStart(2, '0')}`;
}
