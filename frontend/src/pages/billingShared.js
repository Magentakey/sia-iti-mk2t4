export const fmtRp = (v) => (v === null || v === undefined ? '-' : `Rp ${Number(v).toLocaleString('id-ID')}`);

export const PAY_STATE = {
  belum_bayar: ['Belum bayar', 'danger'],
  sebagian: ['Sebagian', 'warning'],
  lunas: ['Lunas', 'success'],
};

export const INVOICE_STATUS = {
  draf: ['Draf', 'neutral'],
  terbit: ['Terbit', 'info'],
  dibatalkan: ['Dibatalkan', 'neutral'],
};

export const METHOD_OPTIONS = [
  { value: 'transfer', label: 'Transfer' },
  { value: 'tunai', label: 'Tunai' },
  { value: 'lainnya', label: 'Lainnya' },
];

export const periodLabel = (o) => `${o.academicYear} ${o.semester}`;

export const todayIso = () => new Date().toLocaleDateString('en-CA', { timeZone: 'Asia/Jakarta' });
