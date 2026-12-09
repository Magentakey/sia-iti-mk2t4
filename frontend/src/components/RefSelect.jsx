import { useEffect, useId, useState } from 'react';
import { api } from '../api';
import { Field } from './ui';

/**
 * Pilihan yang diisi dari API (mata kuliah, periode, dosen...).
 * Memuat maksimal 100 opsi; dengan `searchable` ada kotak cari yang memuat ulang lewat ?q=.
 * `currentLabel` dipakai bila nilai tersimpan belum ada di 100 opsi pertama (saat ubah data).
 */
export default function RefSelect({
  label, hint, endpoint, optionLabel, value, onChange, error, disabled, searchable, currentLabel, placeholder = 'Pilih...',
}) {
  const id = useId();
  const [options, setOptions] = useState([]);
  const [term, setTerm] = useState('');
  const [state, setState] = useState('loading'); // loading | ready | failed

  useEffect(() => {
    let cancelled = false;
    const timer = setTimeout(async () => {
      setState('loading');
      try {
        const qs = new URLSearchParams({ perPage: 100 });
        if (term.trim()) qs.set('q', term.trim());
        const res = await api(`${endpoint}?${qs}`);
        if (!cancelled) {
          setOptions(res.data);
          setState('ready');
        }
      } catch {
        if (!cancelled) setState('failed');
      }
    }, term ? 300 : 0);
    return () => { cancelled = true; clearTimeout(timer); };
  }, [endpoint, term]);

  const known = options.some((o) => o.id === value);
  const items = [
    { value: '', label: state === 'loading' ? 'Memuat...' : placeholder },
    ...(value && !known ? [{ value, label: currentLabel || value }] : []),
    ...options.map((o) => ({ value: o.id, label: optionLabel(o) })),
  ];

  return (
    <Field label={label} hint={hint} error={error || (state === 'failed' ? 'Pilihan gagal dimuat.' : '')} id={id}>
      {searchable && !disabled && (
        <input
          className="input ref-search"
          placeholder="Ketik untuk mencari..."
          value={term}
          onChange={(e) => setTerm(e.target.value)}
          aria-label={`Cari ${label.toLowerCase()}`}
        />
      )}
      <select id={id} className={`input ${error ? 'is-error' : ''}`} value={value} onChange={onChange} disabled={disabled}>
        {items.map((o) => <option key={o.value || '_empty'} value={o.value}>{o.label}</option>)}
      </select>
    </Field>
  );
}
