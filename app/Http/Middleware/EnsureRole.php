<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureRole
{
    // Pastikan pengguna memiliki salah satu role yang diizinkan (termasuk alias role lama)
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (!$user) {
            return response()->json([
                'message' => 'Sesi tidak valid. Silakan masuk terlebih dahulu.',
            ], 401);
        }

        $allowedRoles = array_map(fn (string $role) => User::normalizeRole($role), $roles);
        $userRole = $user instanceof User
            ? $user->canonicalRole()
            : User::normalizeRole($user->role ?? null);

        if (!empty($allowedRoles) && !in_array($userRole, $allowedRoles, true)) {
            return response()->json([
                'message' => 'Akses ditolak. Anda tidak memiliki izin untuk mengakses sumber daya ini.',
            ], 403);
        }

        return $next($request);
    }
}
