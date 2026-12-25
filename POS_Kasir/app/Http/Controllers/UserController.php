<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use App\Support\ApiResponse;

class UserController extends Controller
{
    /**
     * Show the user management page (only for admin).
     */
    public function index(Request $request)
    {
        // Only admin can view this page – the route should be protected by admin middleware.
        return view('owner.users');
    }

    /**
     * Return a JSON list of all users (admin view).
     */
    public function list(Request $request): JsonResponse
    {
        $users = User::orderBy('id')->get();
        return ApiResponse::success(['users' => $users]);
    }

    /**
     * Store a newly created staff (cashier/owner) account.
     */
    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'username' => 'required|string|unique:users,username',
            'name'     => 'required|string',
            'email'    => 'required|email|unique:users,email',
            'password' => 'required|string|min:6',
            'role'     => 'required|in:admin,owner_makanan,owner_minuman,dapur',
        ]);

        if ($validator->fails()) {
            return ApiResponse::error(
                $validator->errors()->first() ?: 'Input tidak valid',
                422,
                $validator->errors()->toArray()
            );
        }

        $data = $validator->validated();
        $data['password'] = Hash::make($data['password']);

        $user = User::create($data);

        return ApiResponse::success(['user' => $user], 'User created');
    }

    /**
     * Update a staff account. Password is optional – if supplied it will be re‑hashed.
     */
    public function update(Request $request, $id): JsonResponse
    {
        $user = User::findOrFail($id);

        $validator = Validator::make($request->all(), [
            'username' => "sometimes|required|string|unique:users,username,{$id}",
            'name'     => 'sometimes|required|string',
            'email'    => "sometimes|required|email|unique:users,email,{$id}",
            'password' => 'sometimes|nullable|string|min:6',
            'role'     => 'sometimes|required|in:admin,owner_makanan,owner_minuman,dapur',
        ]);

        if ($validator->fails()) {
            return ApiResponse::error(
                $validator->errors()->first() ?: 'Input tidak valid',
                422,
                $validator->errors()->toArray()
            );
        }

        $data = $validator->validated();
        if (array_key_exists('password', $data) && $data['password'] !== null && $data['password'] !== '') {
            $data['password'] = Hash::make($data['password']);
        } else {
            unset($data['password']); // keep existing hash
        }

        $result = DB::transaction(function () use ($request, $id, $data): array {
            // Kunci daftar admin & user target supaya jumlah admin tidak pernah jatuh ke nol.
            $adminCount = User::where('role', 'admin')->lockForUpdate()->count();
            $target = User::where('id', $id)->lockForUpdate()->firstOrFail();

            if (array_key_exists('role', $data) && $data['role'] !== $target->role) {
                if ((int) $request->user()?->id === (int) $target->id && $target->role === 'admin' && $data['role'] !== 'admin') {
                    return [
                        'error' => 'Admin tidak dapat mengubah role akunnya sendiri.',
                        'status' => 422,
                    ];
                }

                if ($target->role === 'admin' && $data['role'] !== 'admin' && $adminCount <= 1) {
                    return [
                        'error' => 'Tidak dapat mengubah role Admin terakhir agar sistem tidak kehilangan akses pengelolaan.',
                        'status' => 422,
                    ];
                }

                if ($target->role === 'admin' && $data['role'] !== 'admin') {
                    $hasOpenShift = $target->cashShifts()
                        ->where('status', 'open')
                        ->lockForUpdate()
                        ->exists();

                    if ($hasOpenShift) {
                        return [
                            'error' => 'Akun tidak dapat diubah role karena masih memiliki shift kasir aktif. Tutup shift terlebih dahulu.',
                            'status' => 422,
                        ];
                    }
                }
            }

            $target->update($data);

            return ['user' => $target->fresh()];
        });

        if (isset($result['error'])) {
            return ApiResponse::error($result['error'], $result['status']);
        }

        return ApiResponse::success(['user' => $result['user']], 'User updated');
    }

    /**
     * Delete a staff account.
     */
    public function destroy(Request $request, $id): JsonResponse
    {
        $user = User::findOrFail($id);

        if ((int) $request->user()?->id === (int) $user->id) {
            return ApiResponse::error('Tidak dapat menghapus akun yang sedang digunakan untuk login.', 422);
        }

        if ($user->role === 'admin' && User::where('role', 'admin')->count() <= 1) {
            return ApiResponse::error('Tidak dapat menghapus akun Admin terakhir.', 422);
        }

        if ($user->cashShifts()->exists()) {
            return ApiResponse::error(
                'Akun tidak dapat dihapus karena memiliki riwayat transaksi kas shift.',
                409
            );
        }

        $user->delete();
        return ApiResponse::success(null, 'User deleted');
    }
}
