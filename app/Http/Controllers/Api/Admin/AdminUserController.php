<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;

class AdminUserController extends Controller
{
    public function index()
    {
        $users = User::where('role', 'user')
            ->latest()
            ->get();

        return response()->json([
            'success' => true,
            'users' => $users,
        ]);
    }

    public function count()
    {
        $totalUsers = User::where('role', 'user')->count();

        return response()->json([
            'success' => true,
            'total_users' => $totalUsers,
        ]);
    }
}
