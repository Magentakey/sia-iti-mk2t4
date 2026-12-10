export const DAYS = [
  { value: '1', label: 'Senin' }, { value: '2', label: 'Selasa' }, { value: '3', label: 'Rabu' },
  { value: '4', label: 'Kamis' }, { value: '5', label: 'Jumat' }, { value: '6', label: 'Sabtu' }, { value: '7', label: 'Minggu' },
];

/** Ringkasan jadwal satu kelas: "Senin 08:00-10:00 (T-101)". */
export const scheduleText = (slots = []) => slots.map((s) => `${s.dayLabel} ${s.startTime}-${s.endTime} (${s.roomCode})`).join(', ');
