import { test } from 'node:test';
import assert from 'node:assert/strict';
import { countStatuses } from './attendanceCount.js';

const students = [{ studentId: 'a', status: 'hadir' }, { studentId: 'b', status: null }, { studentId: 'c', status: 'izin' }];

test('menghitung status tersimpan', () => {
  assert.deepEqual(countStatuses(students), { hadir: 1, kosong: 1, izin: 1 });
});

test('pilihan belum disimpan menang, termasuk dikosongkan', () => {
  assert.deepEqual(countStatuses(students, { a: '', b: 'hadir' }), { kosong: 1, hadir: 1, izin: 1 });
});

test('tanpa peserta', () => {
  assert.deepEqual(countStatuses([]), {});
});
