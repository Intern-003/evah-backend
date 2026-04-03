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

        if (! $cart) {
            return response()->json([
                'success' => true,
                'cart_items' => [],
                'total_items' => 0,
                'total_amount' => 0,
            ]);
        }

        // GROUP ITEMS (SET + SINGLE)
        $grouped = $cart->items->groupBy(function ($item) {
            return $item->group_id ?? 'single_'.$item->id;
        });

        // FORMAT DATA
        $formatted = $grouped->map(function ($items) {

            $first = $items->first();

            return [
                'type' => $first->group_id ? 'set' : 'single',
                'set_name' => $first->set_name,

                'products' => $items->map(function ($item) {
                    return [
                        'cart_item_id' => $item->id,
                        'id' => $item->product->id,
                        'name' => $item->product->name,
                        'price' => $item->product->price,
                        'sale_price' => $item->product->sale_price,
                        'image' => $item->product->image_url,
                        'quantity' => $item->quantity,
                    ];
                }),

                'total' => $items->sum(function ($item) {
                    return $item->quantity *
                        ($item->product->sale_price ?? $item->product->price);
                }),
            ];
        })->values();

        // TOTAL ITEMS (ALL PRODUCTS COUNT)
        $totalItems = $cart->items->sum('quantity');

        // TOTAL AMOUNT
        $totalAmount = $cart->items->sum(function ($item) {
            return $item->quantity *
                ($item->product->sale_price ?? $item->product->price);
        });

        return response()->json([
            'success' => true,
            'cart_items' => $formatted,
            'total_items' => $totalItems,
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

    public function addSet(Request $request)
    {
        $request->validate([
            'products' => 'required|array|min:2',
            'products.*' => 'exists:products,id',
            'set_name' => 'required|string',
        ]);

        $user = $request->user();

        $cart = Cart::firstOrCreate([
            'user_id' => $user->id,
        ]);

        // 🔥 UNIQUE GROUP ID
        $groupId = uniqid();

        foreach ($request->products as $productId) {
            CartItem::create([
                'cart_id' => $cart->id,
                'product_id' => $productId,
                'quantity' => 1,
                'group_id' => $groupId,   // 🔥 MUST
                'set_name' => $request->set_name, // 🔥 MUST
            ]);
        }

        return response()->json([
            'success' => true,
            'message' => 'Set added to cart',
        ]);
    }
}
