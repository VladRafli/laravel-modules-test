<?php

namespace Modules\Auth\Services;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Modules\Auth\Models\User;

class AuthService
{
    /**
     * Handle user login
     */
    public function login(array $credentials)
    {
        if (Auth::attempt($credentials)) {
            return Auth::user();
        }

        return null;
    }

    /**
     * Handle user registration
     */
    public function register(array $data)
    {
        return User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => Hash::make($data['password']),
        ]);
    }

    /**
     * Get user by ID
     */
    public function getUserById(int $id)
    {
        return User::find($id);
    }

    /**
     * Update user profile
     */
    public function updateProfile(User $user, array $data)
    {
        return $user->update($data);
    }
}
