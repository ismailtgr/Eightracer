<?php

namespace App\Http\Middleware;

use App\Models\Siswa;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user('sanctum') ?? $request->user();

        if (!$user) {
            return response()->json(['message' => 'Tidak terautentikasi. Silakan login terlebih dahulu.'], 401);
        }

        $allowedRoles = [];
        foreach ($roles as $r) {
            foreach (explode(',', $r) as $subRole) {
                $trimmed = trim($subRole);
                if ($trimmed !== '') {
                    $allowedRoles[] = $trimmed;
                }
            }
        }

        if (!in_array($user->role, $allowedRoles, true)) {
            return response()->json(['message' => 'Anda tidak memiliki akses ke fitur ini.'], 403);
        }

        if ($user->role === 'siswa') {
            $param = $request->route('siswa');
            if ($param !== null) {
                $paramId = $param instanceof Siswa ? $param->id : (int) $param;
                $ownId   = $user->siswa?->id;

                if ($ownId === null || (int) $paramId !== (int) $ownId) {
                    return response()->json(['message' => 'Anda hanya dapat mengakses data milik sendiri.'], 403);
                }
            }
        }

        return $next($request);
    }
}

