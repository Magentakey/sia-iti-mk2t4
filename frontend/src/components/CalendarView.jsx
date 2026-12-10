import { useMemo } from 'react';
import { CaretLeft, CaretRight, ChatCircle } from '@phosphor-icons/react';

const DOW = ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'];
const MONTHS = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

/**
 * Kalender bulanan. `itemsByDate`: { 'YYYY-MM-DD': [{ key, label, title, bg, fg }] }.
 * Item dengan `onClick` tampil sebagai tombol. Bulan dikendalikan induk lewat `year`, `month` (0-11), dan `onChange(year, month)`.
 */
export default function CalendarView({ year, month, onChange, itemsByDate, todayIso }) {
  const cells = useMemo(() => {
    const first = new Date(Date.UTC(year, month, 1));
    const lead = (first.getUTCDay() + 6) % 7;
    return Array.from({ length: 42 }, (_, i) => {
      const d = new Date(Date.UTC(year, month, 1 - lead + i));
      return { iso: d.toISOString().slice(0, 10), day: d.getUTCDate(), inMonth: d.getUTCMonth() === month };
    });
  }, [year, month]);

  const go = (delta) => {
    const d = new Date(Date.UTC(year, month + delta, 1));
    onChange(d.getUTCFullYear(), d.getUTCMonth());
  };

  return (
    <div>
      <div className="cal-head">
        <button className="icon-btn" onClick={() => go(-1)} aria-label="Bulan sebelumnya"><CaretLeft size={18} /></button>
        <h2 className="t-h20">{MONTHS[month]} {year}</h2>
        <button className="icon-btn" onClick={() => go(1)} aria-label="Bulan berikutnya"><CaretRight size={18} /></button>
      </div>
      <div className="cal-grid">
        {DOW.map((d) => <div key={d} className="cal-dow t-table-m">{d}</div>)}
        {cells.map((c) => (
          <div key={c.iso} className={`cal-day${c.inMonth ? '' : ' out'}${c.iso === todayIso ? ' today' : ''}`}>
            <span className="cal-num t-caption">{c.day}</span>
            {(itemsByDate[c.iso] || []).map((it) => (
              it.onClick
                ? (
                  <button key={it.key} type="button" className="cal-chip" title={it.title || it.label} onClick={it.onClick} style={{ background: it.bg, color: it.fg, cursor: 'pointer' }}>
                    {it.label}
                    {it.count > 0 && (
                      <span style={{ float: 'right', display: 'inline-flex', alignItems: 'center', gap: 2 }} aria-label={`${it.count} komentar`}>
                        <ChatCircle size={12} weight="fill" aria-hidden="true" />{it.count}
                      </span>
                    )}
                  </button>
                )
                : <span key={it.key} className="cal-chip" title={it.title || it.label} style={{ background: it.bg, color: it.fg }}>{it.label}</span>
            ))}
          </div>
        ))}
      </div>
    </div>
  );
}
