/** Rentang kisi (Senin pertama sampai Minggu terakhir, 42 hari) yang menutup satu bulan: [dari, sampai] ISO. */
export function rangeFor(year, month) {
  const lead = (new Date(Date.UTC(year, month, 1)).getUTCDay() + 6) % 7;
  const iso = (d) => d.toISOString().slice(0, 10);
  return [iso(new Date(Date.UTC(year, month, 1 - lead))), iso(new Date(Date.UTC(year, month, 1 - lead + 41)))];
}

export const EVENT_KIND = {
  kegiatan: ['Kegiatan kampus', 'var(--info-bg)', 'var(--info)'],
  seminar: ['Seminar', 'color-mix(in srgb, var(--kelas-ungu) 14%, var(--neutral-white))', 'var(--kelas-ungu)'],
  libur: ['Libur', 'var(--danger-bg)', 'var(--danger)'],
  cuti_bersama: ['Cuti bersama', 'color-mix(in srgb, var(--kelas-oranye) 14%, var(--neutral-white))', 'var(--kelas-oranye)'],
  cuti_akademik: ['Cuti akademik', 'color-mix(in srgb, var(--kelas-toska) 14%, var(--neutral-white))', 'var(--kelas-toska)'],
  ujian: ['Ujian', 'var(--warning-bg)', 'var(--warning)'],
  lainnya: ['Lainnya', 'color-mix(in srgb, var(--kelas-abu) 14%, var(--neutral-white))', 'var(--kelas-abu)'],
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
