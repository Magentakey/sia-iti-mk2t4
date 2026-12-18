<?php

namespace App\Support;

use App\Mail\NotificationMail;
use App\Models\NotificationPreference;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Notifikasi lonceng dan email. Baris lonceng ditulis di transaksi pemanggil (ikut batal bila transaksi batal);
 * email dikirim setelah commit dan kegagalannya hanya dicatat, tidak pernah menggagalkan aksi pengguna.
 * Dengan $key notifikasi hanya terkirim sekali per akun (pengingat terjadwal aman diulang).
 */
class Notifier
{
    /**
     * Jenis yang boleh diatur pengguna (v1.55.0). Jenis lain (KRS, nilai, tagihan, surat, presensi, dan seterusnya)
     * selalu aktif karena memuat keputusan atau tenggat yang tidak boleh terlewat.
     */
    public const MUTABLE_KINDS = ['komentar' => 'Komentar', 'pengumuman' => 'Pengumuman', 'kalender' => 'Kalender akademik'];

    /**
     * @param  iterable<User|string|null>|User|string|null  $recipients  akun atau id akun; yang tidak aktif dilewati
     * @return int jumlah notifikasi baru
     */
    public static function send(iterable|User|string|null $recipients, string $kind, string $title, string $body, ?string $url = null, ?string $key = null): int
    {
        $ids = collect(is_iterable($recipients) ? $recipients : [$recipients])
            ->map(fn ($r) => $r instanceof User ? $r->id : $r)->filter()->unique()->values();
        if ($ids->isEmpty()) {
            return 0;
        }

        $users = User::whereIn('id', $ids)->where('status', 'aktif')->get(['id', 'name', 'email']);
        $modes = isset(self::MUTABLE_KINDS[$kind])
            ? NotificationPreference::where('kind', $kind)->whereIn('user_id', $users->pluck('id'))->pluck('mode', 'user_id')
            : collect();
        $sent = 0;
        foreach ($users as $u) {
            if ($modes->get($u->id) === 'mati') {
                continue;
            }
            try {
                DB::transaction(fn () => UserNotification::create([
                    'user_id' => $u->id, 'kind' => $kind, 'title' => mb_substr($title, 0, 150), 'body' => mb_substr($body, 0, 500),
                    'url' => $url, 'dedupe_key' => $key,
                ]));
            } catch (UniqueConstraintViolationException) {
                continue;   // pengingat yang sama sudah terkirim ke akun ini
            }
            $sent++;
            if ($u->email && $modes->get($u->id) !== 'lonceng') {
                self::mail($u->email, $title, $body, $url);
            }
        }

        return $sent;
    }

    /** Semua akun aktif (opsional dibatasi role). */
    public static function everyone(?array $roles = null): Collection
    {
        return User::where('status', 'aktif')->when($roles, fn ($q) => $q->whereIn('role', $roles))->pluck('id');
    }

    private static function mail(string $to, string $title, string $body, ?string $url): void
    {
        $link = $url ? config('notifications.frontend_url').$url : null;
        $send = function () use ($to, $title, $body, $link) {
            try {
                Mail::to($to)->send(new NotificationMail($title, $body, $link));
            } catch (Throwable $e) {
                Log::warning('notifier.mail_failed', ['to' => $to, 'error' => $e->getMessage()]);
            }
        };
        DB::afterCommit($send);
    }

    /** Pemanggil dari controller: kegagalan notifikasi tidak boleh menggagalkan aksi utama. */
    public static function safely(callable $fn): void
    {
        try {
            $fn();
        } catch (Throwable $e) {
            Log::warning('notifier.failed', ['error' => $e->getMessage()]);
        }
    }
}
