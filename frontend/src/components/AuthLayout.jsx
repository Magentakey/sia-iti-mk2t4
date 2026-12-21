/** Kerangka halaman masuk (Figma A1): panel merek navy di kiri, form di kanan. */
export default function AuthLayout({ children }) {
  return (
    <div className="auth-page">
      <aside className="auth-brand">
        <div>
          <div className="t-h20">SIA ITI</div>
          <div className="t-body">Institut Teknologi Indonesia</div>
        </div>
        <div className="auth-tagline">
          <div className="t-h20">Sistem Informasi Akademik</div>
          <p className="t-body">KRS, jadwal, kelas, presensi, dan nilai dalam satu akun untuk mahasiswa, dosen, dan staf.</p>
        </div>
      </aside>
      <main className="auth-main">{children}</main>
    </div>
  );
}
