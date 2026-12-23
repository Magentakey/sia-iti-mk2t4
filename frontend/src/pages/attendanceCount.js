/** Jumlah mahasiswa per status; pilihan yang belum disimpan (edits) menang atas status tersimpan. */
export function countStatuses(students, edits = {}) {
  const counts = {};
  for (const s of students) {
    const key = (edits[s.studentId] ?? s.status) || 'kosong';
    counts[key] = (counts[key] || 0) + 1;
  }
  return counts;
}
