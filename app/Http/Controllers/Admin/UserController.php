<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\WhatsAppService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

// Data master: akun admin & staf. Khusus admin ("kelola pengguna").
class UserController extends Controller
{
    public const SORTS = [
        'nama' => 'Nama A sampai Z',
        'terbaru' => 'Terbaru dibuat',
        'peran' => 'Peran',
    ];

    public function index(Request $request)
    {
        $users = User::whereIn('role', User::INTERNAL_ROLES)
            ->when($request->q, fn ($q, $term) => $q->where(fn ($q) => $q->where('name', 'like', "%{$term}%")->orWhere('email', 'like', "%{$term}%")))
            ->when(in_array($request->peran, User::INTERNAL_ROLES, true), fn ($q) => $q->where('role', $request->peran));

        match ($request->urut) {
            'terbaru' => $users->latest(),
            'peran' => $users->orderBy('role')->orderBy('name'),
            default => $users->orderBy('name'),
        };

        return view('admin.users.index', [
            'users' => $users->paginate(15)->withQueryString(),
            'sorts' => self::SORTS,
        ]);
    }

    public function create()
    {
        return view('admin.users.form', ['user' => new User(['role' => 'staf'])]);
    }

    public function store(Request $request)
    {
        $user = User::create($this->validated($request));

        return redirect()->route('admin.users.index')->with('success', 'Akun ' . $user->name . ' (' . $user->roleLabel() . ') dibuat.');
    }

    public function edit(User $user)
    {
        abort_unless($user->isInternal(), 404);

        return view('admin.users.form', ['user' => $user]);
    }

    public function update(Request $request, User $user)
    {
        abort_unless($user->isInternal(), 404);

        $data = $this->validated($request, $user);

        // Jangan sampai toko tidak punya admin sama sekali.
        if ($user->isOwner() && $data['role'] !== 'admin' && $this->ownerCount() === 1) {
            return back()->withInput()->with('error', 'Harus ada minimal satu akun admin.');
        }

        $user->update($data);

        return redirect()->route('admin.users.index')->with('success', 'Akun ' . $user->name . ' diperbarui.');
    }

    public function destroy(Request $request, User $user)
    {
        abort_unless($user->isInternal(), 404);

        if ($user->is($request->user())) {
            return back()->with('error', 'Kamu tidak bisa menghapus akunmu sendiri.');
        }
        if ($user->isOwner() && $this->ownerCount() === 1) {
            return back()->with('error', 'Harus ada minimal satu akun admin.');
        }

        $user->delete();

        return redirect()->route('admin.users.index')->with('success', 'Akun ' . $user->name . ' dihapus.');
    }

    private function ownerCount(): int
    {
        return User::where('role', 'admin')->count();
    }

    private function validated(Request $request, ?User $user = null): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:100',
            'email' => ['required', 'email', 'max:150', Rule::unique('users', 'email')->ignore($user?->id)],
            'phone' => ['nullable', 'regex:/^[0-9+\-\s]{9,20}$/'],
            'role' => ['required', Rule::in(User::INTERNAL_ROLES)],
            // Password wajib saat membuat akun; saat edit boleh dikosongkan (tidak diganti).
            'password' => [$user ? 'nullable' : 'required', 'string', 'min:6', 'confirmed'],
        ], [
            'name.required' => 'Nama wajib diisi.',
            'email.unique' => 'Email ini sudah dipakai akun lain.',
            'phone.regex' => 'Nomor WhatsApp tidak valid. Contoh: 081234567890',
            'role.in' => 'Peran harus Admin atau Staf.',
            'password.required' => 'Password wajib diisi untuk akun baru.',
            'password.min' => 'Password minimal 6 karakter.',
            'password.confirmed' => 'Konfirmasi password tidak sama.',
        ]);

        $data['phone'] = empty($data['phone']) ? null : WhatsAppService::normalize($data['phone']);
        // Password kosong saat edit = tidak diganti. Kalau diisi, otomatis di-hash oleh cast di model User.
        if (empty($data['password'])) {
            unset($data['password']);
        }

        return $data;
    }
}
