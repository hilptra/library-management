<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class RegisterController extends Controller
{
    public function showRegisterForm()
    {
        return view('auth.register');
    }

    public function register(Request $request)
    {
        $validate = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email',
            'password' => 'required|min:8|confirmed',
            'phone' => 'nullable|string|max:20',
        ]);

        $user = new User([
            'name' => $validate['name'],
            'email' => $validate['email'],
            'password' => $validate['password'],
            'phone' => $validate['phone'] ?? null,
        ]);
        $user->role = 'member';
        $user->status = 'active';
        $user->save();

        Auth::login($user);

        return redirect('/member/dashboard')->with('success', 'Pendaftaran berhasil! Selamat datang, '.$user->name.'!');
    }
}
