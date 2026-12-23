import { useCallback, useEffect, useState } from 'react';
import { Eye, Plus, Trash } from '@phosphor-icons/react';
import { api } from '../api';
import RefSelect from '../components/RefSelect';
import { Alert, Badge, Button, Card, DataTable, EmptyState, Field, Input, Modal, PageHeader, Select, Skeleton, StatTile, Tabs } from '../components/ui';
import BillingInstallments from './BillingInstallments';
import BillingProofsTab from './BillingProofsTab';
import { BillingSummaryTable } from './BillingSummary';
import { INVOICE_STATUS, METHOD_OPTIONS, PAY_STATE, fmtRp, periodLabel, todayIso } from './billingShared';
import { firstErrors } from './gradeShared';
import { fmtDate } from './krsShared';

const TABS = [
  ['tagihan', 'Tagihan'],
  ['bukti', 'Bukti transfer'],
  ['tarif', 'Tarif'],
  ['dispensasi', 'Dispensasi KRS'],
  ['ringkasan', 'Ringkasan'],
];

const PRODI = { endpoint: '/study-programs', optionLabel: (o) => `${o.code} - ${o.name}` };
const PERIOD = { endpoint: '/academic-periods', optionLabel: periodLabel };

/** Staf Keuangan: tarif, tagihan, pembayaran, dispensasi. Kontrak: /billing/*. */
export default function BillingPage() {
  const [tab, setTab] = useState('tagihan');
  return (
    <>
      <PageHeader title="Tagihan dan pembayaran" subtitle="Tarif per prodi dan periode, tagihan mahasiswa, pencatatan pembayaran, dan dispensasi KRS." />
      <Tabs tabs={TABS.map(([key, label]) => ({ key, label }))} active={tab} onChange={setTab} />
      {tab === 'tagihan' && <InvoicesTab />}
      {tab === 'bukti' && <BillingProofsTab />}
      {tab === 'tarif' && <RatesTab />}
      {tab === 'dispensasi' && <WaiversTab />}
      {tab === 'ringkasan' && <BillingSummaryTable />}
    </>
  );
}

function InvoicesTab() {
  const [rows, setRows] = useState([]);
  const [meta, setMeta] = useState(null);
  const [page, setPage] = useState(1);
  const [f, setF] = useState({ periodId: '', studyProgramId: '', status: '', paymentStatus: '', q: '' });
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');
  const [bulk, setBulk] = useState(null);     // { studyProgramId, periodId, error, saving }
  const [detail, setDetail] = useState(null); // { inv, pay, reverse, cancel, waiver, error, saving }

  const load = useCallback(async () => {
    setLoading(true); setError('');
    try {
      const qs = new URLSearchParams({ page, perPage: 10 });
      Object.entries(f).forEach(([k, v]) => { if (v.trim()) qs.set(k, v.trim()); });
      const res = await api(`/billing/invoices?${qs}`);
      setRows(res.data); setMeta(res.meta);
    } catch (err) { setError(err.message); } finally { setLoading(false); }
  }, [page, f]);

  useEffect(() => {
    const t = setTimeout(load, 250);
    return () => clearTimeout(t);
  }, [load]);

  async function runBulk(kind) {
    setBulk((b) => ({ ...b, saving: true, error: '' }));
    try {
      const res = await api(`/billing/invoices/${kind}`, { method: 'POST', body: { studyProgramId: bulk.studyProgramId, periodId: bulk.periodId } });
      setNotice(kind === 'generate' ? `Draf dibuat: ${res.data.created} baru, ${res.data.skipped} sudah ada.` : `${res.data.issued} tagihan diterbitkan.`);
      setBulk(null); load();
    } catch (err) {
      const e = firstErrors(err);
      setBulk((b) => ({ ...b, saving: false, error: e.studyProgramId || e.periodId || err.message }));
    }
  }

  async function open(id) {
    try {
      const res = await api(`/billing/invoices/${id}`);
      setDetail({ inv: res.data, pay: null, reverse: null, cancel: null, waiver: null, error: '', saving: false });
    } catch (err) { setError(err.message); }
  }

  async function act(path, body, okMsg, reset) {
    setDetail((d) => ({ ...d, saving: true, error: '' }));
    try {
      const res = await api(path, { method: 'POST', body });
      setNotice(okMsg); load();
      if (res.data?.id && res.data?.payments) setDetail((d) => ({ ...d, inv: res.data, ...reset, saving: false }));
      else setDetail(null);
    } catch (err) {
      const e = firstErrors(err);
      setDetail((d) => ({ ...d, saving: false, error: Object.values(e)[0] || err.message }));
    }
  }

  async function removePlan() {
    setDetail((d) => ({ ...d, saving: true, error: '' }));
    try {
      const res = await api(`/billing/invoices/${detail.inv.id}/installments`, { method: 'DELETE' });
      setNotice('Rencana cicilan dihapus.'); load();
      setDetail((d) => ({ ...d, inv: res.data, saving: false }));
    } catch (err) { setDetail((d) => ({ ...d, saving: false, error: err.message })); }
  }

  const inv = detail?.inv;
  const columns = [
    { key: 'studentName', header: 'Mahasiswa', render: (r) => `${r.studentIdentity || '-'} ${r.studentName}` },
    { key: 'periodLabel', header: 'Periode' },
    { key: 'status', header: 'Status', render: (r) => <Badge tone={INVOICE_STATUS[r.status][1]}>{INVOICE_STATUS[r.status][0]}</Badge> },
    { key: 'state', header: 'Pembayaran', render: (r) => (r.state ? <Badge tone={PAY_STATE[r.state][1]}>{PAY_STATE[r.state][0]}</Badge> : '-') },
    { key: 'total', header: 'Total', num: true, render: (r) => fmtRp(r.total) },
    { key: 'remaining', header: 'Sisa', num: true, render: (r) => (r.status === 'terbit' ? fmtRp(r.remaining) : '-') },
    { key: '_act', header: '', render: (r) => <button className="icon-btn" onClick={() => open(r.id)} aria-label={`Lihat tagihan ${r.studentName}`}><Eye size={18} /></button> },
  ];

  return (
    <>
      {error && <Alert>{error}</Alert>}
      {notice && <Alert tone="success">{notice}</Alert>}
      <Card title="Tagihan mahasiswa" actions={<Button icon={Plus} onClick={() => setBulk({ studyProgramId: '', periodId: '', error: '', saving: false })}>Buat dan terbitkan</Button>}>
        <div className="filter-grid filter-flush">
        <RefSelect label="Periode" {...PERIOD} value={f.periodId} onChange={(e) => { setPage(1); setF({ ...f, periodId: e.target.value }); }} placeholder="Semua periode" />
        <RefSelect label="Program studi" {...PRODI} value={f.studyProgramId} onChange={(e) => { setPage(1); setF({ ...f, studyProgramId: e.target.value }); }} placeholder="Semua prodi" />
        <Select label="Status" value={f.status} onChange={(e) => { setPage(1); setF({ ...f, status: e.target.value }); }}
          options={[{ value: '', label: 'Semua' }, ...Object.entries(INVOICE_STATUS).map(([value, [label]]) => ({ value, label }))]} />
        <Select label="Pembayaran" value={f.paymentStatus} onChange={(e) => { setPage(1); setF({ ...f, paymentStatus: e.target.value }); }}
          options={[{ value: '', label: 'Semua' }, ...Object.entries(PAY_STATE).map(([value, [label]]) => ({ value, label }))]} />
        <Input label="Cari mahasiswa" value={f.q} onChange={(e) => { setPage(1); setF({ ...f, q: e.target.value }); }} />
        </div>
      </Card>
      <DataTable columns={columns} rows={rows} loading={loading} meta={meta} onPage={setPage} empty="Belum ada tagihan." />

      {bulk && (
        <Modal
          title="Buat dan terbitkan tagihan" onClose={() => setBulk(null)}
          footer={(
            <>
              <Button variant="secondary" type="button" onClick={() => setBulk(null)}>Tutup</Button>
              <Button variant="secondary" type="button" disabled={bulk.saving || !bulk.studyProgramId || !bulk.periodId} onClick={() => runBulk('generate')}>Buat draf</Button>
              <Button type="button" disabled={bulk.saving || !bulk.studyProgramId || !bulk.periodId} onClick={() => runBulk('issue')}>Terbitkan draf</Button>
            </>
          )}
        >
          <div className="form-grid">
            {bulk.error && <Alert>{bulk.error}</Alert>}
            <p className="t-body muted">Draf dibuat untuk mahasiswa aktif prodi yang belum punya tagihan pada periode itu, memakai tarif yang berlaku saat ini. Tagihan baru terlihat mahasiswa setelah diterbitkan.</p>
            <RefSelect label="Program studi" {...PRODI} value={bulk.studyProgramId} onChange={(e) => setBulk({ ...bulk, studyProgramId: e.target.value })} />
            <RefSelect label="Periode" {...PERIOD} value={bulk.periodId} onChange={(e) => setBulk({ ...bulk, periodId: e.target.value })} />
          </div>
        </Modal>
      )}

      {detail && (
        <Modal wide title={`Tagihan ${inv.studentName}`} onClose={() => setDetail(null)}
          footer={<Button variant="secondary" type="button" onClick={() => setDetail(null)}>Tutup</Button>}>
          <div className="form-grid">
            {detail.error && <Alert>{detail.error}</Alert>}
            <div className="row-actions">
              <span className="t-body-m">{inv.periodLabel}</span>
              <Badge tone={INVOICE_STATUS[inv.status][1]}>{INVOICE_STATUS[inv.status][0]}</Badge>
              {inv.state && <Badge tone={PAY_STATE[inv.state][1]}>{PAY_STATE[inv.state][0]}</Badge>}
              {inv.waiverId && <Badge tone="info">Ada dispensasi KRS</Badge>}
            </div>
            <div className="stat-grid stat-compact">
              <StatTile text label="Total" value={fmtRp(inv.total)} />
              <StatTile text label="Terbayar" value={fmtRp(inv.paid)} />
              <StatTile text label="Sisa" value={fmtRp(inv.remaining)} />
            </div>
            {inv.cancelReason && <Alert tone="warning">Dibatalkan: {inv.cancelReason}</Alert>}
            <Tabs
              tabs={[{ key: 'rincian', label: 'Rincian' }, { key: 'cicilan', label: 'Cicilan' }, { key: 'bayar', label: 'Pembayaran' }]}
              active={detail.tab || 'rincian'} onChange={(tab) => setDetail({ ...detail, tab })}
            />
            {(detail.tab || 'rincian') === 'rincian' && (
              <DataTable columns={[{ key: 'name', header: 'Komponen' }, { key: 'amount', header: 'Jumlah', num: true, render: (r) => fmtRp(r.amount) }]}
                rows={inv.items.map((it, i) => ({ ...it, id: `i${i}` }))} />
            )}
            {detail.tab === 'cicilan' && (inv.installments?.length
              ? <BillingInstallments rows={inv.installments} heading={false} />
              : <EmptyState title="Belum ada rencana cicilan" />)}
            {detail.tab === 'bayar' && <DataTable
              columns={[
                { key: 'paidAt', header: 'Tanggal' },
                { key: 'kind', header: 'Jenis', render: (r) => (r.kind === 'bayar' ? 'Pembayaran' : 'Pembalikan') },
                { key: 'reference', header: 'Nomor bukti', mono: true },
                { key: 'amount', header: 'Jumlah', num: true, render: (r) => `${r.kind === 'bayar' ? '' : '-'}${fmtRp(r.amount)}` },
                { key: 'recordedByName', header: 'Dicatat oleh', render: (r) => r.recordedByName || '-' },
                { key: '_act', header: '', render: (r) => (r.reversible ? <button className="icon-btn" onClick={() => setDetail({ ...detail, reverse: { id: r.id, reason: '' }, error: '' })} aria-label={`Balik pembayaran ${r.reference}`}><Trash size={18} /></button> : null) },
              ]}
              rows={inv.payments} empty="Belum ada pembayaran."
            />}

            {inv.status === 'terbit' && !detail.pay && !detail.plan && !detail.reverse && !detail.cancel && !detail.waiver && (
              <div className="row-actions">
                {inv.remaining > 0 && <Button onClick={() => setDetail({ ...detail, pay: { amount: String(inv.remaining), paidAt: todayIso(), method: 'transfer', reference: '', note: '' }, error: '' })}>Catat pembayaran</Button>}
                {inv.remaining > 0 && <Button variant="secondary" onClick={() => setDetail({ ...detail, plan: { count: '3', firstDueDate: todayIso(), intervalDays: '30' }, error: '' })}>{inv.installments?.length ? 'Ganti cicilan' : 'Atur cicilan'}</Button>}
                {inv.installments?.some((c) => c.state === 'terlambat' && !c.feeAmount) && <Button variant="secondary" disabled={detail.saving} onClick={() => act(`/billing/invoices/${inv.id}/late-fees`, {}, 'Denda diterapkan.', {})}>Terapkan denda</Button>}
                {inv.installments?.length > 0 && !inv.installments.some((c) => c.feeAmount) && <Button variant="secondary" disabled={detail.saving} onClick={removePlan}>Hapus cicilan</Button>}
                {!inv.waiverId && inv.state !== 'lunas' && <Button variant="secondary" onClick={() => setDetail({ ...detail, waiver: { reason: '' }, error: '' })}>Beri dispensasi KRS</Button>}
                <Button variant="secondary" onClick={() => setDetail({ ...detail, cancel: { reason: '' }, error: '' })}>Batalkan tagihan</Button>
              </div>
            )}

            {detail.plan && (
              <form className="form-cols" noValidate onSubmit={(e) => {
                e.preventDefault();
                act(`/billing/invoices/${inv.id}/installments`, { count: Number(detail.plan.count), firstDueDate: detail.plan.firstDueDate, intervalDays: Number(detail.plan.intervalDays) }, 'Rencana cicilan disimpan.', { plan: null });
              }}>
                <Input label="Jumlah cicilan" type="number" min="2" max="6" value={detail.plan.count} onChange={(e) => setDetail({ ...detail, plan: { ...detail.plan, count: e.target.value } })} hint="2 sampai 6. Sisa tagihan dibagi rata." />
                <Input label="Jatuh tempo pertama" type="date" min={todayIso()} value={detail.plan.firstDueDate} onChange={(e) => setDetail({ ...detail, plan: { ...detail.plan, firstDueDate: e.target.value } })} />
                <Input label="Jarak antar cicilan (hari)" type="number" min="7" max="120" value={detail.plan.intervalDays} onChange={(e) => setDetail({ ...detail, plan: { ...detail.plan, intervalDays: e.target.value } })} />
                <div className="row-actions form-span">
                  <Button type="submit" disabled={detail.saving}>{detail.saving ? 'Menyimpan...' : 'Simpan cicilan'}</Button>
                  <Button variant="secondary" type="button" onClick={() => setDetail({ ...detail, plan: null })}>Batal</Button>
                </div>
              </form>
            )}

            {detail.pay && (
              <form className="form-cols" noValidate onSubmit={(e) => {
                e.preventDefault();
                act(`/billing/invoices/${inv.id}/payments`, { amount: Number(detail.pay.amount), paidAt: detail.pay.paidAt, method: detail.pay.method, reference: detail.pay.reference.trim(), note: detail.pay.note.trim() || undefined }, 'Pembayaran dicatat.', { pay: null });
              }}>
                <Input label="Jumlah (Rp)" type="number" min="1" value={detail.pay.amount} onChange={(e) => setDetail({ ...detail, pay: { ...detail.pay, amount: e.target.value } })} />
                <Input label="Tanggal bayar" type="date" max={todayIso()} value={detail.pay.paidAt} onChange={(e) => setDetail({ ...detail, pay: { ...detail.pay, paidAt: e.target.value } })} />
                <Select label="Metode" value={detail.pay.method} options={METHOD_OPTIONS} onChange={(e) => setDetail({ ...detail, pay: { ...detail.pay, method: e.target.value } })} />
                <Input label="Nomor bukti" value={detail.pay.reference} onChange={(e) => setDetail({ ...detail, pay: { ...detail.pay, reference: e.target.value } })} hint="Wajib dan unik, misalnya nomor referensi transfer." />
                <Input label="Catatan (opsional)" value={detail.pay.note} onChange={(e) => setDetail({ ...detail, pay: { ...detail.pay, note: e.target.value } })} />
                <div className="row-actions form-span">
                  <Button type="submit" disabled={detail.saving}>{detail.saving ? 'Menyimpan...' : 'Simpan pembayaran'}</Button>
                  <Button variant="secondary" type="button" onClick={() => setDetail({ ...detail, pay: null })}>Batal</Button>
                </div>
              </form>
            )}

            {(detail.reverse || detail.cancel || detail.waiver) && (() => {
              const kind = detail.reverse ? 'reverse' : detail.cancel ? 'cancel' : 'waiver';
              const cfg = {
                reverse: { label: 'Alasan pembalikan', btn: 'Balik pembayaran', path: `/billing/payments/${detail.reverse?.id}/reverse`, ok: 'Pembayaran dibalik.' },
                cancel: { label: 'Alasan pembatalan', btn: 'Batalkan tagihan', path: `/billing/invoices/${inv.id}/cancel`, ok: 'Tagihan dibatalkan.' },
                waiver: { label: 'Alasan dispensasi', btn: 'Beri dispensasi', path: '/billing/waivers', ok: 'Dispensasi diberikan.' },
              }[kind];
              const reason = detail[kind].reason;
              const body = kind === 'waiver' ? { studentId: inv.studentId, periodId: inv.periodId, reason: reason.trim() } : { reason: reason.trim() };
              return (
                <form className="form-grid" noValidate onSubmit={(e) => {
                  e.preventDefault();
                  if (kind === 'waiver') {
                    api(cfg.path, { method: 'POST', body }).then(() => { setNotice(cfg.ok); open(inv.id); load(); })
                      .catch((err) => setDetail((d) => ({ ...d, error: firstErrors(err).reason || err.message })));
                  } else act(cfg.path, body, cfg.ok, { reverse: null, cancel: null });
                }}>
                  <Field label={cfg.label} id="billing-reason" hint="Minimal 5 karakter.">
                    <textarea id="billing-reason" className="input" rows={3} maxLength={500} value={reason} onChange={(e) => setDetail({ ...detail, [kind]: { ...detail[kind], reason: e.target.value } })} />
                  </Field>
                  <div className="row-actions">
                    <Button type="submit" disabled={detail.saving || reason.trim().length < 5}>{cfg.btn}</Button>
                    <Button variant="secondary" type="button" onClick={() => setDetail({ ...detail, reverse: null, cancel: null, waiver: null })}>Batal</Button>
                  </div>
                </form>
              );
            })()}
          </div>
        </Modal>
      )}
    </>
  );
}

function RatesTab() {
  const [sel, setSel] = useState({ studyProgramId: '', periodId: '' });
  const [items, setItems] = useState([]);
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');
  const [saving, setSaving] = useState(false);
  const [loadedFor, setLoadedFor] = useState('');
  const ready = sel.studyProgramId && sel.periodId;
  const loading = ready && loadedFor !== `${sel.studyProgramId}:${sel.periodId}`;

  useEffect(() => {
    if (!ready) return undefined;
    let cancelled = false;
    api(`/billing/rates?studyProgramId=${sel.studyProgramId}&periodId=${sel.periodId}`)
      .then((res) => { if (!cancelled) setItems(res.data.map((r) => ({ name: r.name, amount: String(r.amount) }))); })
      .catch((err) => { if (!cancelled) setError(err.message); })
      .finally(() => { if (!cancelled) setLoadedFor(`${sel.studyProgramId}:${sel.periodId}`); });
    return () => { cancelled = true; };
  }, [ready, sel.studyProgramId, sel.periodId]);

  async function save() {
    setSaving(true); setError(''); setNotice('');
    try {
      await api('/billing/rates', { method: 'PUT', body: { ...sel, items: items.map((i) => ({ name: i.name.trim(), amount: Number(i.amount) })) } });
      setNotice('Tarif disimpan. Tagihan yang sudah dibuat tidak berubah.');
    } catch (err) {
      const e = firstErrors(err);
      setError(Object.values(e)[0] || err.message);
    } finally { setSaving(false); }
  }

  const set = (i, patch) => setItems(items.map((it, j) => (j === i ? { ...it, ...patch } : it)));
  const total = items.reduce((s, i) => s + (Number(i.amount) || 0), 0);

  return (
    <>
      {error && <Alert>{error}</Alert>}
      {notice && <Alert tone="success">{notice}</Alert>}
      <Card>
        <div className="filter-grid filter-flush">
          <RefSelect label="Program studi" {...PRODI} value={sel.studyProgramId} onChange={(e) => { setItems([]); setError(''); setNotice(''); setLoadedFor(''); setSel({ ...sel, studyProgramId: e.target.value }); }} />
          <RefSelect label="Periode" {...PERIOD} value={sel.periodId} onChange={(e) => { setItems([]); setError(''); setNotice(''); setLoadedFor(''); setSel({ ...sel, periodId: e.target.value }); }} />
        </div>
      </Card>
      {!ready && <EmptyState title="Pilih program studi dan periode">Komponen tarif tampil setelah keduanya dipilih.</EmptyState>}
      {ready && (
        <Card title="Komponen tarif" subtitle="Maksimal 10 komponen.">
          {loading ? <Skeleton width="100%" height={120} /> : (
            <div className="form-grid">
              {items.length === 0 && <EmptyState title="Belum ada komponen tarif">Tambahkan komponen, lalu simpan.</EmptyState>}
              {items.map((it, i) => (
                <div key={i} className="rate-row">
                  <Input label="Komponen" value={it.name} onChange={(e) => set(i, { name: e.target.value })} />
                  <Input label="Jumlah (Rp)" type="number" min="1" value={it.amount} onChange={(e) => set(i, { amount: e.target.value })} />
                  <Button variant="secondary" type="button" onClick={() => setItems(items.filter((_, j) => j !== i))}>Hapus</Button>
                </div>
              ))}
              <p className="t-body-m">Total per mahasiswa: {fmtRp(total)}</p>
              <div className="card-foot">
                <Button variant="secondary" icon={Plus} disabled={items.length >= 10} onClick={() => setItems([...items, { name: '', amount: '' }])}>Tambah komponen</Button>
                <Button disabled={saving || items.length === 0} onClick={save}>{saving ? 'Menyimpan...' : 'Simpan tarif'}</Button>
              </div>
            </div>
          )}
        </Card>
      )}
    </>
  );
}

function WaiversTab() {
  const [rows, setRows] = useState([]);
  const [meta, setMeta] = useState(null);
  const [page, setPage] = useState(1);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');

  const load = useCallback(async () => {
    setLoading(true); setError('');
    try {
      const res = await api(`/billing/waivers?page=${page}&perPage=10`);
      setRows(res.data); setMeta(res.meta);
    } catch (err) { setError(err.message); } finally { setLoading(false); }
  }, [page]);

  useEffect(() => { load(); }, [load]);

  async function revoke(id) {
    try {
      await api(`/billing/waivers/${id}`, { method: 'DELETE' });
      setNotice('Dispensasi dicabut.'); load();
    } catch (err) { setError(err.message); }
  }

  const columns = [
    { key: 'studentName', header: 'Mahasiswa', render: (r) => `${r.studentIdentity || '-'} ${r.studentName}` },
    { key: 'reason', header: 'Alasan' },
    { key: 'grantedByName', header: 'Diberikan oleh', render: (r) => r.grantedByName || '-' },
    { key: 'createdAt', header: 'Tanggal', render: (r) => fmtDate(r.createdAt) },
    { key: '_act', header: '', render: (r) => <button className="icon-btn" onClick={() => revoke(r.id)} aria-label={`Cabut dispensasi ${r.studentName}`}><Trash size={18} /></button> },
  ];

  return (
    <>
      <p className="t-body muted">Dispensasi diberikan dari rincian tagihan mahasiswa. Dengan dispensasi, mahasiswa boleh mengajukan KRS walau tagihan belum lunas.</p>
      {error && <Alert>{error}</Alert>}
      {notice && <Alert tone="success">{notice}</Alert>}
      <DataTable columns={columns} rows={rows} loading={loading} meta={meta} onPage={setPage} empty="Belum ada dispensasi." />
    </>
  );
}
