<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Http\Request;

class SettingController extends Controller
{
    // GET SETTINGS (frontend use karega)
    public function index()
    {
        $setting = Setting::first();

        return response()->json([
            'success' => true,
            'settings' => $setting,
        ]);
    }

    // UPDATE SETTINGS (admin panel)
    public function update(Request $request)
    {
        $request->validate([
            'store_description' => 'required|string|max:100',
            'email' => 'required|email',
            'phone' => 'required|regex:/^[0-9]{10}$/',
            'address' => 'required|string',
            'shipping_fee' => 'required|numeric',
            'free_shipping_limit' => 'required|numeric',
            'payment_mode' => 'required|string',
            'maintenance' => 'required|boolean',
        ]);

        $setting = Setting::first();

        if (! $setting) {
            $setting = Setting::create($request->all());
        } else {
            $setting->update($request->all());
        }

        return response()->json([
            'success' => true,
            'message' => 'Settings updated successfully',
            'settings' => $setting,
        ]);
    }
}
