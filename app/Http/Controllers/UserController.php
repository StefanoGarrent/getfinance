<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class UserController extends Controller
{
    public function index(): View
    {
        return view('users.index', ['users' => User::orderBy('name')->get()]);
    }

    public function create(): View
    {
        return view('users.form', ['user' => new User(['is_active' => true])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        DB::transaction(fn () => User::create(collect($data)->except('roles')->all() + ['is_active' => true])->syncRoles($data['roles']));

        return redirect()->route('users.index')->with('success', 'Akun ditambahkan.');
    }

    public function edit(int $id): View
    {
        return view('users.form', ['user' => User::findOrFail($id)]);
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        DB::transaction(function () use ($request, $id) {
            $user = User::lockForUpdate()->findOrFail($id);
            $data = $this->validated($request, $user);
            $aktif = $request->boolean('is_active');
            $sendiri = $user->is($request->user());

            // Admin tidak bisa mencabut aksesnya sendiri, sehingga selalu tersisa satu admin aktif.
            if ($sendiri && (! $aktif || ! in_array('admin', $data['roles'], true))) {
                throw ValidationException::withMessages(['roles' => 'Peran admin dan status akun sendiri tidak bisa dicabut.']);
            }

            $peranBerubah = $user->roles()->sort()->values()->all() !== collect($data['roles'])->sort()->values()->all();
            $gantiPassword = filled($data['password'] ?? null);
            $dinonaktifkan = $user->is_active && ! $aktif;
            $user->update(collect($data)->only($gantiPassword ? ['username', 'name', 'password'] : ['username', 'name'])->all() + ['is_active' => $aktif]);
            $user->syncRoles($data['roles']);

            if ($gantiPassword || $dinonaktifkan || $peranBerubah) {
                $user->endSessions($sendiri ? $request->session()->getId() : null);
            }
        });

        return redirect()->route('users.index')->with('success', 'Akun diperbarui.');
    }

    private function validated(Request $request, ?User $user = null): array
    {
        return $request->validate([
            'username' => ['required', 'string', 'regex:/^[A-Za-z0-9._-]{3,50}$/', Rule::unique('users')->ignore($user)],
            'name' => 'required|string|max:200',
            'roles' => 'required|array',
            'roles.*' => ['string', 'distinct', Rule::in(array_keys(config('akses.peran')))],
            'password' => [$user ? 'nullable' : 'required', 'string', 'min:8', 'max:72'],
        ], ['username.regex' => 'Username 3-50 karakter: huruf, angka, titik, garis bawah, atau strip.', 'roles.required' => 'Pilih minimal satu peran.']);
    }
}
