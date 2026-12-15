<?php

namespace App\Http\Controllers;

use App\Models\Muzakki;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    // GET /api/users (khusus Admin — hanya menampilkan akun pengelola Admin & Petugas)
    public function index(Request $request)
    {
        if (!$request->user()->isAdmin()) {
            return response()->json(['message' => 'Akses ditolak. Hanya Admin yang dapat mengelola pengguna.'], 403);
        }

        $query = User::query()->whereIn('role', User::STAFF_ALIASES);

        if ($search = $request->query('search')) {
            $like = Muzakki::likeOperator();
            $query->where(function ($q) use ($search, $like) {
                $q->where('name', $like, "%{$search}%")
                  ->orWhere('email', $like, "%{$search}%");
            });
        }

        if ($role = $request->query('role')) {
            $canonical = User::normalizeRole($role);
            if ($canonical === User::ROLE_ADMIN) {
                $query->whereIn('role', User::ADMIN_ALIASES);
            } elseif ($canonical === User::ROLE_PETUGAS) {
                $query->whereIn('role', User::PETUGAS_ALIASES);
            } else {
                $query->where('role', $canonical);
            }
        }

        $perPage = min((int) $request->query('per_page', 10), 100);
        $data = $query->orderByDesc('created_at')->paginate($perPage);

        $totalAdmin = User::whereIn('role', User::ADMIN_ALIASES)->count();
        $totalPetugas = User::whereIn('role', User::PETUGAS_ALIASES)->count();

        return response()->json([
            'data' => collect($data->items())->map(fn ($u) => [
                'id'         => $u->id,
                'name'       => $u->name,
                'email'      => $u->email,
                'role'       => $u->canonicalRole() ?: User::ROLE_PETUGAS,
                'created_at' => $u->created_at,
            ]),
            'meta' => [
                'current_page'   => $data->currentPage(),
                'last_page'      => $data->lastPage(),
                'per_page'       => $data->perPage(),
                'total'          => $data->total(),
                'total_admin'    => $totalAdmin,
                'total_petugas'  => $totalPetugas,
                'total_operator' => $totalPetugas,
            ],
        ]);
    }

    // POST /api/users
    public function store(Request $request)
    {
        if (!$request->user()->isAdmin()) {
            return response()->json(['message' => 'Akses ditolak.'], 403);
        }

        $request->merge([
            'role' => User::normalizeRole($request->input('role')),
        ]);

        $validated = $request->validate([
            'name'     => 'required|string|max:255',
            'email'    => 'required|email|max:255|unique:users,email',
            'password' => 'required|string|min:8',
            'role'     => ['required', Rule::in([User::ROLE_ADMIN, User::ROLE_PETUGAS])],
        ], [
            'name.required'     => 'Nama pengguna wajib diisi.',
            'email.required'    => 'Alamat email wajib diisi.',
            'email.unique'      => 'Email sudah terdaftar.',
            'password.required' => 'Kata sandi wajib diisi.',
            'password.min'      => 'Kata sandi minimal 8 karakter.',
            'role.required'     => 'Peran pengguna wajib dipilih.',
            'role.in'           => 'Peran pengelola hanya boleh Admin atau Petugas.',
        ]);

        $user = User::create([
            'name'     => $validated['name'],
            'email'    => $validated['email'],
            'password' => Hash::make($validated['password']),
            'role'     => $validated['role'],
        ]);

        return response()->json([
            'message' => 'Pengguna baru berhasil ditambahkan.',
            'data'    => [
                'id'         => $user->id,
                'name'       => $user->name,
                'email'      => $user->email,
                'role'       => $user->canonicalRole(),
                'created_at' => $user->created_at,
            ],
        ], 201);
    }

    // PUT /api/users/{user}
    public function update(Request $request, User $user)
    {
        if (!$request->user()->isAdmin()) {
            return response()->json(['message' => 'Akses ditolak.'], 403);
        }

        $request->merge([
            'role' => User::normalizeRole($request->input('role')),
        ]);

        $validated = $request->validate([
            'name'     => 'required|string|max:255',
            'email'    => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'role'     => ['required', Rule::in([User::ROLE_ADMIN, User::ROLE_PETUGAS])],
            'password' => 'nullable|string|min:8',
        ], [
            'name.required'  => 'Nama pengguna wajib diisi.',
            'email.required' => 'Alamat email wajib diisi.',
            'email.unique'   => 'Email sudah digunakan pengguna lain.',
            'password.min'   => 'Kata sandi baru minimal 8 karakter.',
            'role.in'        => 'Peran pengelola hanya boleh Admin atau Petugas.',
        ]);

        // Cegah demote satu-satunya Admin di sistem
        if ($user->isAdmin() && $validated['role'] !== User::ROLE_ADMIN) {
            $adminCount = User::whereIn('role', User::ADMIN_ALIASES)->count();
            if ($adminCount <= 1) {
                return response()->json(['message' => 'Tidak dapat mengubah peran. Sistem harus memiliki minimal satu Admin.'], 422);
            }
        }

        $user->name = $validated['name'];
        $user->email = $validated['email'];
        $user->role = $validated['role'];

        if (!empty($validated['password'])) {
            $user->password = Hash::make($validated['password']);
        }

        $user->save();

        return response()->json([
            'message' => 'Data pengguna berhasil diperbarui.',
            'data'    => [
                'id'         => $user->id,
                'name'       => $user->name,
                'email'      => $user->email,
                'role'       => $user->canonicalRole(),
                'created_at' => $user->created_at,
            ],
        ]);
    }

    // DELETE /api/users/{user}
    public function destroy(Request $request, User $user)
    {
        if (!$request->user()->isAdmin()) {
            return response()->json(['message' => 'Akses ditolak.'], 403);
        }

        if ($user->id === $request->user()->id) {
            return response()->json(['message' => 'Anda tidak dapat menghapus akun Anda sendiri saat sedang masuk.'], 422);
        }

        if ($user->isAdmin()) {
            $adminCount = User::whereIn('role', User::ADMIN_ALIASES)->count();
            if ($adminCount <= 1) {
                return response()->json(['message' => 'Tidak dapat menghapus satu-satunya Admin di sistem.'], 422);
            }
        }

        $user->tokens()->delete();
        $user->delete();

        return response()->json(['message' => "Pengguna {$user->name} berhasil dihapus."]);
    }
}
