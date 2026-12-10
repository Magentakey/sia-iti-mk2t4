/** Rentang kisi (Senin pertama sampai Minggu terakhir, 42 hari) yang menutup satu bulan: [dari, sampai] ISO. */
export function rangeFor(year, month) {
  const lead = (new Date(Date.UTC(year, month, 1)).getUTCDay() + 6) % 7;
  const iso = (d) => d.toISOString().slice(0, 10);
  return [iso(new Date(Date.UTC(year, month, 1 - lead))), iso(new Date(Date.UTC(year, month, 1 - lead + 41)))];
}

export const EVENT_KIND = {
  kegiatan: ['Kegiatan kampus', '#dbeafe', '#1e3a8a'],
  seminar: ['Seminar', '#ede9fe', '#4c1d95'],
  libur: ['Libur', '#fee2e2', '#991b1b'],
  cuti_bersama: ['Cuti bersama', '#ffedd5', '#9a3412'],
  cuti_akademik: ['Cuti akademik', '#ccfbf1', '#115e59'],
  ujian: ['Ujian', '#fef9c3', '#854d0e'],
  lainnya: ['Lainnya', '#e5e7eb', '#1f2937'],
};

export const KIND_OPTIONS = Object.entries(EVENT_KIND).map(([value, [label]]) => ({ value, label }));

/** Sebar kegiatan berentang ke setiap tanggal dalam [from, to] (ISO). */
export function eventsByDate(events, from, to) {
  const out = {};
  events.forEach((e) => {
    const [, bg, fg] = EVENT_KIND[e.kind] || EVENT_KIND.lainnya;
    for (let d = new Date(`${e.startDate}T00:00:00Z`); d.toISOString().slice(0, 10) <= e.endDate; d.setUTCDate(d.getUTCDate() + 1)) {
      const iso = d.toISOString().slice(0, 10);
      if (iso < from || iso > to) continue;
      (out[iso] ||= []).push({ key: `${e.id}-${iso}`, label: e.title, title: `${EVENT_KIND[e.kind]?.[0] || ''}: ${e.title}`, bg, fg });
    }
  });
  return out;
}

export const todayLocal = () => new Date().toLocaleDateString('en-CA', { timeZone: 'Asia/Jakarta' });
