<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class CartController extends Controller
{
    public function viewCart(Request $request)
    {
        $user = $request->user();

        $cart = Cart::with('items.product')
            ->where('user_id', $user->id)
            ->first();

        // 🟢 Agar cart hi nahi hai
        if (! $cart) {
            return response()->json([
                'success' => true,
                'cart_items' => [],
                'total_items' => 0,
                'total_amount' => 0,
            ]);
        }

        // 🟢 Total amount calculate
        $totalAmount = $cart->items->sum(function ($item) {
            return $item->quantity *
                ($item->product->sale_price ?? $item->product->price);
        });

        return response()->json([
            'success' => true,
            'cart_items' => $cart->items,
            'total_items' => $cart->items->sum('quantity'),
            'total_amount' => $totalAmount,
        ]);
    }

    public function addItem(Request $request)
    {
        // 🔹 1. Validation
        $validator = Validator::make(
            $request->all(),
            [
                'product_id' => 'required|exists:products,id',
                'quantity' => 'nullable|integer|min:1',
            ],
            [
                'product_id.required' => 'Product is required',
                'product_id.exists' => 'Product not found',
                'quantity.min' => 'Quantity must be at least 1',
            ]
        );

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors(),
            ], 422);
        }

        // 🔹 2. Logged-in user
        $user = $request->user();

        // 🔹 3. User ka cart ya naya cart
        $cart = Cart::firstOrCreate([
            'user_id' => $user->id,
        ]);

        // 🔹 4. Product fetch (extra safety)
        $product = Product::where('id', $request->product_id)
            ->where('is_active', true)
            ->first();

        if (! $product) {
            return response()->json([
                'success' => false,
                'message' => 'Product not available',
            ], 404);
        }

        // 🔹 5. Cart item check (same product)
        $cartItem = CartItem::where('cart_id', $cart->id)
            ->where('product_id', $product->id)
            ->first();

        $qty = $request->quantity ?? 1;

        if ($cartItem) {
            // 🔥 Already in cart → quantity increase
            $cartItem->quantity += $qty;
            $cartItem->save();
        } else {
            // 🔥 New item add
            CartItem::create([
                'cart_id' => $cart->id,
                'product_id' => $product->id,
                'quantity' => $qty,
            ]);
        }

        return response()->json([
            'success' => true,
            'message' => 'Product added to cart',
        ], 200);
    }

    public function updateItem($id, Request $request)
    {
        $request->validate([
            'quantity' => 'required|integer|min:1',
        ]);

        $cartItem = CartItem::find($id);

        if (! $cartItem) {
            return response()->json([
                'success' => false,
                'message' => 'Cart item not found',
            ], 404);
        }

        $cartItem->quantity = $request->quantity;
        $cartItem->save();

        return response()->json([
            'success' => true,
            'message' => 'Cart item updated',
            'cart_item' => $cartItem,
        ]);
    }

    public function removeItem($id)
    {
        $cartItem = CartItem::find($id);

        if (! $cartItem) {
            return response()->json([
                'success' => false,
                'message' => 'Item not found',
            ], 404);
        }

        $cartItem->delete();

        return response()->json([
            'success' => true,
            'message' => 'Item removed from cart',
        ]);
    }

    public function clearCart(Request $request)
    {
        $user = $request->user();

        $cart = Cart::where('user_id', $user->id)->first();

        if (! $cart) {
            return response()->json([
                'success' => false,
                'message' => 'Cart is already empty',
            ]);
        }

        CartItem::where('cart_id', $cart->id)->delete();

        return response()->json([
            'success' => true,
            'message' => 'Cart cleared successfully',
        ]);
    }
}
