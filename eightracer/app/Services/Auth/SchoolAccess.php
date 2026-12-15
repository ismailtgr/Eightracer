<?php

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class SchoolAccess
{
    public static function canAuthenticate(?User $user): bool
    {
        if ($user === null) {
            return false;
        }

        if ($user->role === 'administrator') {
            return true;
        }
        if ($user->role === 'guru' && ($user->relationLoaded('guru') ? $user->guru !== null : $user->guru()->exists())) {
            return true;
        }
        if ($user->role === 'siswa' && ($user->relationLoaded('siswa') ? $user->siswa !== null : $user->siswa()->exists())) {
            return true;
        }

        return $user->email_verified_at !== null
            || ($user->role === 'siswa' && $user->school_provisioned_at !== null && ($user->relationLoaded('siswa') ? $user->siswa !== null : $user->siswa()->exists()));
    }

    public static function isStaff(?User $user): bool
    {
        if ($user === null) {
            return false;
        }

        if ($user->role === 'administrator') {
            return true;
        }
        if ($user->role !== 'guru' || ! $user->email_verified_at || ! self::schoolEmail((string) $user->email) || ! Schema::hasTable('school_staff_grants')) {
            return false;
        }

        return DB::table('school_staff_grants')->where('user_id', $user->id)->where('granted_email', mb_strtolower($user->email))->whereNull('revoked_at')->exists();
    }

    public static function schoolEmail(string $email): bool
    {
        $domain = mb_strtolower((string) substr(strrchr($email, '@') ?: '', 1));

        return in_array(mb_strtolower($email), config('b4.school_staff_emails', []), true) || ($domain !== '' && in_array($domain, config('b4.school_email_domains', []), true));
    }
}
