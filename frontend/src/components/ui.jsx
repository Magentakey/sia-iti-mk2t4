import { useId, useState } from 'react';
import { Link } from 'react-router-dom';
import { CaretLeft, CaretRight, Eye, EyeSlash, Tray, WarningCircle, X } from '@phosphor-icons/react';

export function Button({ variant = 'primary', icon: Icon, children, ...props }) {
  return (
    <button className={`btn btn-${variant}`} {...props}>
      {Icon && <Icon size={18} aria-hidden="true" />}
      {children}
    </button>
  );
}

export function Field({ label, error, hint, children, id }) {
  return (
    <div className="field">
      <label className="t-body-m" htmlFor={id}>{label}</label>
      {children}
      {hint && !error && <span className="t-caption muted">{hint}</span>}
      {error && <span className="t-caption field-error" role="alert">{error}</span>}
    </div>
  );
}

export function Input({ label, error, hint, type = 'text', ...props }) {
  const id = useId();
  const [show, setShow] = useState(false);
  const isPassword = type === 'password';
  return (
    <Field label={label} error={error} hint={hint} id={id}>
      <div className="input-wrap">
        <input
          id={id}
          className={`input ${error ? 'is-error' : ''}`}
          type={isPassword && show ? 'text' : type}
          aria-invalid={!!error}
          {...props}
        />
        {isPassword && (
          <button type="button" className="icon-btn input-affix" onClick={() => setShow(!show)}
            aria-label={show ? 'Sembunyikan password' : 'Tampilkan password'}>
            {show ? <EyeSlash size={18} /> : <Eye size={18} />}
          </button>
        )}
      </div>
    </Field>
  );
}

export function Select({ label, error, hint, options, ...props }) {
  const id = useId();
  return (
    <Field label={label} error={error} hint={hint} id={id}>
      <select id={id} className={`input ${error ? 'is-error' : ''}`} {...props}>
        {options.map((o) => <option key={o.value} value={o.value} disabled={o.disabled}>{o.label}</option>)}
      </select>
    </Field>
  );
}

const BADGE = {
  success: ['var(--success-bg)', 'var(--success)'],
  danger: ['var(--danger-bg)', 'var(--danger)'],
  warning: ['var(--warning-bg)', 'var(--warning)'],
  info: ['var(--info-bg)', 'var(--info)'],
  neutral: ['var(--neutral-subtle)', 'var(--neutral-text-muted)'],
};

export function Badge({ tone = 'neutral', children }) {
  const [bg, fg] = BADGE[tone];
  return (
    <span className="badge t-badge" style={{ background: bg, color: fg }}>
      <span className="badge-dot" style={{ background: fg }} />
      {children}
    </span>
  );
}

export function Alert({ tone = 'danger', children }) {
  const [bg, fg] = BADGE[tone];
  return (
    <div className="alert t-body" role="alert" style={{ background: bg, borderLeftColor: fg }}>
      <WarningCircle size={20} color={fg} aria-hidden="true" />
      <div>{children}</div>
    </div>
  );
}

export function PageHeader({ title, subtitle, actions, breadcrumb }) {
  return (
    <div className="page-header">
      <div>
        {breadcrumb && <Breadcrumb items={breadcrumb} />}
        <h1 className="t-h24">{title}</h1>
        {subtitle && <p className="t-body muted">{subtitle}</p>}
      </div>
      <div className="page-actions">{actions}</div>
    </div>
  );
}

export function Modal({ title, onClose, children, footer, wide }) {
  return (
    <div className="scrim" onMouseDown={(e) => e.target === e.currentTarget && onClose()}>
      <div className={`modal ${wide ? 'modal-wide' : ''}`} role="dialog" aria-modal="true" aria-label={title}>
        <div className="modal-head">
          <h2 className="t-h20">{title}</h2>
          <button className="icon-btn" onClick={onClose} aria-label="Tutup"><X size={20} /></button>
        </div>
        <div className="modal-body">{children}</div>
        {footer && <div className="modal-foot">{footer}</div>}
      </div>
    </div>
  );
}

// columns: [{ key, header, render?, mono?, num? }]
export function DataTable({ columns, rows, loading, meta, onPage, empty = 'Belum ada data.' }) {
  return (
    <div className="table-card">
      <table className="table t-table">
        <thead>
          <tr>
            {columns.map((c) => (
              <th key={c.key} className={`t-table-m ${c.num ? 'right' : ''}`}>{c.header}</th>
            ))}
          </tr>
        </thead>
        <tbody>
          {loading && Array.from({ length: 4 }).map((_, i) => (
            <tr key={i}>{columns.map((c) => <td key={c.key}><span className="skeleton" /></td>)}</tr>
          ))}
          {!loading && rows.length === 0 && (
            <tr><td colSpan={columns.length} className="empty">{empty}</td></tr>
          )}
          {!loading && rows.map((r) => (
            <tr key={r.id}>
              {columns.map((c) => (
                <td key={c.key} className={`${c.mono ? 't-mono13' : ''} ${c.num ? 't-num13 right' : ''}`}>
                  {c.render ? c.render(r) : r[c.key]}
                </td>
              ))}
            </tr>
          ))}
        </tbody>
      </table>
      {meta && (
        <div className="table-foot t-caption">
          <span className="muted">{meta.total} data · halaman {meta.page} dari {Math.max(meta.totalPages, 1)}</span>
          <div className="pager">
            <button className="icon-btn" disabled={meta.page <= 1} onClick={() => onPage(meta.page - 1)} aria-label="Sebelumnya"><CaretLeft size={16} /></button>
            <button className="icon-btn" disabled={meta.page >= meta.totalPages} onClick={() => onPage(meta.page + 1)} aria-label="Berikutnya"><CaretRight size={16} /></button>
          </div>
        </div>
      )}
    </div>
  );
}

// items: [{ label, to? }]; item terakhir = halaman sekarang
export function Breadcrumb({ items }) {
  return (
    <nav className="breadcrumb t-caption" aria-label="Jejak halaman">
      {items.map((it, i) => (
        <span key={it.label}>
          {i > 0 && ' / '}
          {it.to && i < items.length - 1 ? <Link to={it.to}>{it.label}</Link> : <span aria-current={i === items.length - 1 ? 'page' : undefined}>{it.label}</span>}
        </span>
      ))}
    </nav>
  );
}

export function Skeleton({ width = '60%', height }) {
  return <span className="skeleton" style={{ width, height }} aria-hidden="true" />;
}

// Tile angka: label, angka besar (Inter tabular), keterangan.
export function StatTile({ label, value, hint, loading, text }) {
  return (
    <div className="stat-tile">
      <div className="t-body muted">{label}</div>
      <div className={text ? 't-h20' : 't-num32'}>{loading ? <Skeleton width="48%" height={text ? 28 : 40} /> : value}</div>
      {hint && <div className="t-caption muted">{loading ? <Skeleton width="70%" /> : hint}</div>}
    </div>
  );
}

export function Card({ title, subtitle, actions, children }) {
  return (
    <section className="card">
      {(title || actions) && (
        <div className="card-head">
          <div>
            {title && <h2 className="t-h16">{title}</h2>}
            {subtitle && <p className="t-caption muted">{subtitle}</p>}
          </div>
          {actions && <div>{actions}</div>}
        </div>
      )}
      {children}
    </section>
  );
}

// tabs: [{ key, label }]
export function Tabs({ tabs, active, onChange }) {
  return (
    <div className="tabs" role="tablist">
      {tabs.map((t) => (
        <button key={t.key} type="button" role="tab" aria-selected={active === t.key}
          className={`tab t-body-m ${active === t.key ? 'is-active' : ''}`} onClick={() => onChange(t.key)}>
          {t.label}
        </button>
      ))}
    </div>
  );
}

export function EmptyState({ title, children, icon: Icon = Tray }) {
  return (
    <div className="empty-state">
      <Icon size={40} aria-hidden="true" />
      <div className="t-body-s">{title}</div>
      {children && <div className="t-body">{children}</div>}
    </div>
  );
}
