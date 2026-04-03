<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Cart;
use App\Models\Coupon;
use Illuminate\Http\Request;

class CouponController extends Controller
{
    // GET ALL
    public function index()
    {
        return response()->json([
            'coupons' => Coupon::latest()->get(),
        ]);
    }

    // CREATE
    public function store(Request $request)
    {
        $data = $request->validate([
            'code' => 'required|unique:coupons',
            'title' => 'required',
            'description' => 'nullable',
            'discount_type' => 'required|in:percent,flat',
            'discount_value' => 'required|numeric',
            'min_order_value' => 'nullable|numeric',
            'expiry_date' => 'nullable|date',
            'is_active' => 'boolean',
        ]);

        $coupon = Coupon::create($data);

        return response()->json(['success' => true, 'data' => $coupon]);
    }

    // UPDATE
    public function update(Request $request, $id)
    {
        $coupon = Coupon::findOrFail($id);

        $data = $request->validate([
            'code' => 'required|unique:coupons,code,'.$id,
            'title' => 'required',
            'description' => 'nullable',
            'discount_type' => 'required|in:percent,flat',
            'discount_value' => 'required|numeric',
            'min_order_value' => 'nullable|numeric',
            'expiry_date' => 'nullable|date',
            'is_active' => 'boolean',
        ]);

        $coupon->update($data);

        return response()->json(['success' => true]);
    }

    // DELETE
    public function destroy($id)
    {
        Coupon::findOrFail($id)->delete();

        return response()->json(['success' => true]);
    }

    // USER ALL ACTIVE COUPONS
    public function getActiveCoupons()
    {
        $coupons = Coupon::where('is_active', true)->latest()->get();

        return response()->json([
            'coupons' => $coupons,
        ]);
    }

    // SINGLE COUPON
    public function getCoupon($code)
    {
        $coupon = Coupon::where('code', $code)
            ->where('is_active', true)
            ->firstOrFail();

        return response()->json([
            'coupon' => $coupon,
        ]);
    }

    public function applyCoupon(Request $request)
    {
        $request->validate([
            'code' => 'required',
            'subtotal' => 'required|numeric',
        ]);

        $user = auth()->user();

        // CART LOAD KAR
        $cart = Cart::where('user_id', $user->id)
            ->with('items.product')
            ->first();

        if (! $cart || $cart->items->isEmpty()) {
            return response()->json([
                'success' => false,
                'message' => 'Cart is empty',
            ], 400);
        }

        // CHECK: ANY PRODUCT HAS ACTIVE OFFER
        foreach ($cart->items as $item) {
            if ($item->product->is_offer) {
                return response()->json([
                    'success' => false,
                    'message' => $item->product->name.' already has an active offer',
                ], 400);
            }
        }

        $coupon = Coupon::where('code', $request->code)
            ->where('is_active', true)
            ->first();

        if (! $coupon) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid coupon code',
            ], 400);
        }

        // expiry check
        if ($coupon->expiry_date && now()->gt($coupon->expiry_date)) {
            return response()->json([
                'success' => false,
                'message' => 'Coupon expired',
            ], 400);
        }

        // min order check
        if ($coupon->min_order_value && $request->subtotal < $coupon->min_order_value) {
            return response()->json([
                'success' => false,
                'message' => 'Minimum order not met',
            ], 400);
        }

        // discount calculation
        if ($coupon->discount_type === 'percent') {
            $discount = ($request->subtotal * $coupon->discount_value) / 100;
        } else {
            $discount = $coupon->discount_value;
        }

        $finalAmount = max(0, $request->subtotal - $discount);

        return response()->json([
            'success' => true,
            'discount' => $discount,
            'coupon' => $coupon,
            'final_amount' => $finalAmount,
            'message' => 'Coupon applied successfully',
        ]);
    }
}
