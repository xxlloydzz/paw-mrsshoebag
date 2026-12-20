<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Services\WhatsAppService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ProfileController extends Controller
{
    public function edit(Request $request)
    {
        return view('customer.profile', ['user' => $request->user()]);
    }

    public function update(Request $request)
    {
        $user = $request->user();

        $data = $request->validate([
            'name' => 'required|string|max:100',
            'email' => ['required', 'email', 'max:150', Rule::unique('users', 'email')->ignore($user->id)],
            'phone' => ['required', 'regex:/^[0-9+\-\s]{9,20}$/'],
            'password' => 'nullable|string|min:6|confirmed',
        ], [
            'phone.regex' => 'Nomor WhatsApp tidak valid. Contoh: 081234567890',
        ]);

        $user->name = $data['name'];
        $user->email = $data['email'];
        $user->phone = WhatsAppService::normalize($data['phone']);
        if (! empty($data['password'])) {
            $user->password = $data['password'];
        }
        $user->save();

        return back()->with('success', 'Profil berhasil diperbarui.');
    }
}
