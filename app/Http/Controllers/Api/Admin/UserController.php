<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;

class UserController extends Controller
{
    public function index(Request $request)
    {
        $users = User::withCount(['eventRegistrations', 'orders'])
            ->when($request->role, fn ($q, $r) => $q->where('role', $r))
            ->when($request->q, function ($q, $s) {
                $q->where(function ($w) use ($s) {
                    $w->where('name', 'like', "%{$s}%")
                      ->orWhere('email', 'like', "%{$s}%")
                      ->orWhere('phone', 'like', "%{$s}%");
                });
            })
            ->latest()
            ->paginate(20);

        if ($users->isEmpty()) {
            return $this->failed('Pengguna tidak ditemukan.', 404);
        }

        return $this->success('Pengguna ditemukan.', [
            'users' => $users->items(),
            'meta'  => [
                'current_page' => $users->currentPage(),
                'last_page'    => $users->lastPage(),
                'per_page'     => $users->perPage(),
                'total'        => $users->total(),
            ],
        ]);
    }

    public function show(User $user)
    {
        $user->load([
            'addresses',
            'eventRegistrations' => fn ($q) => $q->with(['event:id,judul', 'subject:id,nama'])->latest(),
            'orders' => fn ($q) => $q->with('items.book:id,judul')->latest(),
        ]);

        return $this->success('Pengguna ditemukan.', ['user' => $user]);
    }

    public function updateRole(Request $request, User $user)
    {
        $validated = $request->validate([
            'role' => ['required', 'in:admin,user'],
        ]);

        if ($user->id === $request->user()->id) {
            return $this->failed('Tidak dapat mengubah role akun yang sedang digunakan.', 422);
        }

        $user->forceFill(['role' => $validated['role']])->save();

        return $this->success('Role pengguna berhasil diperbarui.', ['user' => $user]);
    }

    public function destroy(Request $request, User $user)
    {
        if ($user->id === $request->user()->id) {
            return $this->failed('Tidak dapat menghapus akun yang sedang digunakan.', 422);
        }

        $user->delete();

        return $this->success('Pengguna berhasil dihapus.');
    }
}
