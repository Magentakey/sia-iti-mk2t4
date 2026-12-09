# SIA ITI Tim 4: panduan untuk AI dan kontributor

Baca `docs/README.md` dulu, lalu dokumen yang relevan dengan tugasnya.

Aturan singkat yang selalu berlaku:
- Backend Laravel (`backend/`), frontend React + Vite (`frontend/`), kontrak API di `docs/openapi.yaml`.
- Semua respons API lewat `App\Support\ApiResponse`, bentuk dan kode mengikuti kontrak (`docs/api-conventions.md`).
- Aturan akademik dan otorisasi diputuskan di server. Frontend hanya menyembunyikan tampilan.
- Setiap fitur melewati QA STRIDE (`docs/stride.md`): cek ancaman terkait, tulis uji keamanan, isi checklist PR.
- Tampilan mengikuti Figma lewat token di `frontend/src/theme.css` (`docs/styleguide.md`).
- Setiap PR yang di-merge menambah entri di `CHANGELOG.md` (`docs/workflow.md`).
- Jangan commit `.env`, rahasia, atau data pribadi sungguhan. Data uji hanya dummy.
