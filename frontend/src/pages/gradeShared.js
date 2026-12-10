export const CORRECTION_STATUS = {
  diajukan: ['Menunggu Staf Prodi', 'warning'],
  disetujui: ['Disetujui', 'success'],
  ditolak: ['Ditolak', 'danger'],
};

export const fmtScore = (v) => (v === null || v === undefined ? '-' : Number(v).toLocaleString('id-ID', { maximumFractionDigits: 2 }));

/** Ambil pesan kesalahan pertama per kunci dari respons 422. */
export function firstErrors(err) {
  const out = {};
  Object.entries(err.payload?.error?.details || {}).forEach(([k, v]) => { out[k] = Array.isArray(v) ? v[0] : v; });
  return out;
}
