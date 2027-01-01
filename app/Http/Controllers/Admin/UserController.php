<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\WhatsAppService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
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

        Log::info('audit.user_created', [
            'actor_id' => $request->user()->id,
            'target_user_id' => $user->id,
            'role' => $user->role,
            'ip' => $request->ip(),
        ]);

        return redirect()->route('admin.users.index')->with('success', 'Akun '.$user->name.' ('.$user->roleLabel().') dibuat.');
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

        $roleChanged = $user->role !== $data['role'];
        $passwordChanged = isset($data['password']);
        $oldRole = $user->role;

        $user->update($data);

        if (($roleChanged || $passwordChanged) && config('session.driver') === 'database') {
            DB::table(config('session.table', 'sessions'))
                ->where('user_id', $user->id)
                ->when($user->is($request->user()), fn ($q) => $q->where('id', '!=', $request->session()->getId()))
                ->delete();
        }
        if ($passwordChanged && $user->is($request->user())) {
            $request->session()->regenerate();
        }

        Log::info('audit.user_updated', [
            'actor_id' => $request->user()->id,
            'target_user_id' => $user->id,
            'role_before' => $oldRole,
            'role_after' => $user->role,
            'password_changed' => $passwordChanged,
            'ip' => $request->ip(),
        ]);

        return redirect()->route('admin.users.index')->with('success', 'Akun '.$user->name.' diperbarui.');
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

        foreach (['order_events' => 'user_id', 'stock_movements' => 'user_id', 'orders' => 'created_by', 'stock_requests' => 'user_id', 'refunds' => 'reviewer'] as $table => $column) {
            if (DB::table($table)->where($column, $user->id)->exists()) {
                return back()->with('error', 'Akun memiliki riwayat transaksi.');
            }
        }
        if (DB::table('stock_requests')->where('reviewer', $user->id)->exists()) {
            return back()->with('error', 'Akun memiliki riwayat verifikasi.');
        }
        $targetId = $user->id;
        $targetRole = $user->role;

        if (config('session.driver') === 'database') {
            DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
        }

        $user->delete();

        Log::info('audit.user_deleted', [
            'actor_id' => $request->user()->id,
            'target_user_id' => $targetId,
            'role' => $targetRole,
            'ip' => $request->ip(),
        ]);

        return redirect()->route('admin.users.index')->with('success', 'Akun '.$user->name.' dihapus.');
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
            'phone' => ['nullable', 'string', 'max:20', WhatsAppService::validationRule()],
            'branch' => ['sometimes', Rule::in(array_keys(config('laundry.branches')))],
            'role' => ['required', Rule::in(User::INTERNAL_ROLES)],
            // Password wajib saat membuat akun; saat edit boleh dikosongkan (tidak diganti).
            'password' => [$user ? 'nullable' : 'required', 'string', 'min:8', 'max:72', 'confirmed'],
        ], [
            'name.required' => 'Nama wajib diisi.',
            'email.unique' => 'Email ini sudah dipakai akun lain.',
            'role.in' => 'Peran harus Admin atau Staf.',
            'password.required' => 'Password wajib diisi untuk akun baru.',
            'password.min' => 'Password minimal 8 karakter.',
            'password.max' => 'Password maksimal 72 karakter.',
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
