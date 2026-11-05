<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Product;
use Illuminate\Http\Request;
use App\Models\ProductVariant;
use Illuminate\Support\Facades\Validator;

class CartController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | ORDER CAP CONSTANTS
    |--------------------------------------------------------------------------
    */
    private const MAX_ORDER_VALUE          = 10000;
    private const FREE_SHIPPING_THRESHOLD  = 1000;
    private const SHIPPING_FEE             = 99;
    private const GST_RATE                 = 0.18;

    /*
    |--------------------------------------------------------------------------
    | Compute grand total from a subtotal
    |--------------------------------------------------------------------------
    */

    private function computeGrandTotal(float $subtotal): float
    {
        $shipping = $subtotal > (self::FREE_SHIPPING_THRESHOLD - 1)
            ? 0
            : self::SHIPPING_FEE;
        $gst = $subtotal * self::GST_RATE;

        return round($subtotal + $shipping + $gst, 2);
    }

    public function viewCart(Request $request)
    {
        $user = $request->user();
        $cart = Cart::with([
            'items.product.category',
            'items.variant',
        ])
            ->where('user_id', $user->id)
            ->first();
        if (! $cart || $cart->items->isEmpty()) {
            return response()->json([
                'success'      => true,
                'cart_items'   => [],
                'total_items'  => 0,
                'subtotal'     => 0,
                'total_amount' => 0,
            ]);
        }

        $grouped = $cart->items->groupBy(function ($item) {
            return $item->group_id ?? 'single_' . $item->id;
        });

        $formatted = $grouped->map(function ($items) {

            $first = $items->first();
            $products = $items->map(function ($item) {

                $product = $item->product;
                $variant = $item->variant;

                if ($variant) {
                    $unitPrice    = $variant->sale_price ?? $variant->price;
                    $regularPrice = $variant->price;
                    $salePrice    = $variant->sale_price;
                    $image        = $variant->image_url ?? $product->image_url;
                } else {
                    $unitPrice    = $product->sale_price ?? $product->price;
                    $regularPrice = $product->price;
                    $salePrice    = $product->sale_price;
                    $image        = $product->image_url;
                }

                return [
                    'cart_item_id' => $item->id,
                    'product_id'   => $product->id,
                    'variant_id'   => $variant?->id,
                    'name'         => $product->name,
                    'variant_name' => $variant?->name,
                    'price'        => $regularPrice,
                    'sale_price'   => $salePrice,
                    'unit_price'   => $unitPrice,
                    'image'        => $image,
                    'quantity'     => $item->quantity,
                    'item_total'   => round(
                        $unitPrice * $item->quantity,
                        2
                    ),
                ];
            })->values();

            return [
                'type'     => $first->group_id ? 'set' : 'single',
                'group_id' => $first->group_id,
                'set_name' => $first->set_name,
                'products' => $products,
                'total'    => round($products->sum('item_total'), 2),
            ];
        })->values();

        $totalItems = $cart->items->sum('quantity');
        $subtotal = $cart->items->sum(function ($item) {

            $price = $item->variant
                ? ($item->variant->sale_price ?? $item->variant->price)
                : ($item->product->sale_price ?? $item->product->price);

            return $price * $item->quantity;
        });

        $subtotal = round($subtotal, 2);
        return response()->json([
            'success'      => true,
            'cart_items'   => $formatted,
            'total_items'  => $totalItems,
            'subtotal'     => $subtotal,
            'total_amount' => $subtotal,
        ]);
    }

    public function addItem(Request $request)
    {
        $validator = Validator::make(
            $request->all(),
            [
                'product_id' => 'required|exists:products,id',
                'variant_id' => 'nullable|integer|exists:product_variants,id',
                'quantity'   => 'nullable|integer|min:1',
            ],
            [
                'product_id.required' => 'Product is required',
                'product_id.exists'   => 'Product not found',
                'variant_id.exists'   => 'Selected variant not found',
                'quantity.min'        => 'Quantity must be at least 1',
            ]
        );

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors'  => $validator->errors(),
            ], 422);
        }

        $user = $request->user();
        $product = Product::where('id', $request->product_id)
            ->where('is_active', true)
            ->first();
        if (! $product) {
            return response()->json([
                'success' => false,
                'message' => 'Product not available',
            ], 404);
        }

        $variant = null;
        if ($request->filled('variant_id')) {

            $variant = ProductVariant::where('id', $request->variant_id)
                ->where('product_id', $product->id)
                ->where('is_active', true)
                ->first();

            if (! $variant) {
                return response()->json([
                    'success' => false,
                    'message' => 'Selected variant is invalid or unavailable.',
                ], 422);
            }
        } else {

            $hasVariants = $product->activeVariants()->exists();

            if ($hasVariants) {
                return response()->json([
                    'success' => false,
                    'message' => 'Please select a product variant.',
                ], 422);
            }
        }

        $cart = Cart::firstOrCreate([
            'user_id' => $user->id,
        ]);

        $quantity = $request->quantity ?? 1;

        /*
        |--------------------------------------------------------------------------
        | ₹10,000 FINAL-TOTAL GUARD (server-side)
        | Prevents bypassing the frontend cap via direct API calls.
        |--------------------------------------------------------------------------
        */
        $cart->load(['items.product', 'items.variant']);
        // Existing subtotal from DB
        $existingSubtotal = 0;
        foreach ($cart->items as $existingItem) {

            $existingUnit = $existingItem->variant
                ? ($existingItem->variant->sale_price ?? $existingItem->variant->price)
                : ($existingItem->product->sale_price ?? $existingItem->product->price);

            $existingSubtotal += $existingUnit * $existingItem->quantity;
        }
        // Price of the item being added
        $addingUnitPrice = $variant
            ? ($variant->sale_price ?? $variant->price)
            : ($product->sale_price ?? $product->price);

        $projectedSubtotal = $existingSubtotal + ($addingUnitPrice * $quantity);
        $projectedTotal    = $this->computeGrandTotal($projectedSubtotal);

        if ($projectedTotal > self::MAX_ORDER_VALUE) {
            return response()->json([
                'success' => false,
                'message' => 'Cart total cannot exceed ₹10,000 (including GST & shipping).',
            ], 422);
        }

        /*
        |--------------------------------------------------------------------------
        | SAME PRODUCT + SAME VARIANT = SAME CART ITEM
        |--------------------------------------------------------------------------
        */
        $cartItem = CartItem::where('cart_id', $cart->id)
            ->where('product_id', $product->id)
            ->where(function ($query) use ($variant) {
                if ($variant) {
                    $query->where('variant_id', $variant->id);
                } else {
                    $query->whereNull('variant_id');
                }
            })
            ->first();
        if ($cartItem) {
            $cartItem->quantity += $quantity;
            $cartItem->save();
        } else {
            $cartItem = CartItem::create([
                'cart_id'    => $cart->id,
                'product_id' => $product->id,
                'variant_id' => $variant?->id,
                'quantity'   => $quantity,
            ]);
        }
        $unitPrice = $variant
            ? ($variant->sale_price ?? $variant->price)
            : ($product->sale_price ?? $product->price);

        return response()->json([
            'success' => true,
            'message' => 'Product added to cart',

            'cart_item' => [
                'cart_item_id' => $cartItem->id,
                'product_id'   => $product->id,
                'variant_id'   => $variant?->id,
                'variant_name' => $variant?->name,
                'quantity'     => $cartItem->quantity,
                'unit_price'   => $unitPrice,
                'image'        => $variant?->image_url ?? $product->image_url,
            ],
        ], 200);
    }

    public function updateItem($id, Request $request)
    {
        $request->validate([
            'quantity' => 'required|integer|min:1',
        ]);
        $user = $request->user();
        $cart = Cart::where('user_id', $user->id)->first();
        if (! $cart) {
            return response()->json([
                'success' => false,
                'message' => 'Cart not found',
            ], 404);
        }
        $cartItem = CartItem::where('id', $id)
            ->where('cart_id', $cart->id)
            ->first();
        if (! $cartItem) {
            return response()->json([
                'success' => false,
                'message' => 'Cart item not found',
            ], 404);
        }

        /*
        |--------------------------------------------------------------------------
        | ₹10,000 FINAL-TOTAL GUARD on update as well
        |--------------------------------------------------------------------------
        */
        $cart->load(['items.product', 'items.variant']);
        $projectedSubtotal = 0;
        foreach ($cart->items as $existingItem) {

            $unit = $existingItem->variant
                ? ($existingItem->variant->sale_price ?? $existingItem->variant->price)
                : ($existingItem->product->sale_price ?? $existingItem->product->price);

            $qty = $existingItem->id === $cartItem->id
                ? $request->quantity
                : $existingItem->quantity;

            $projectedSubtotal += $unit * $qty;
        }
        $projectedTotal = $this->computeGrandTotal($projectedSubtotal);

        if ($projectedTotal > self::MAX_ORDER_VALUE) {
            return response()->json([
                'success' => false,
                'message' => 'Cart total cannot exceed ₹10,000 (including GST & shipping).',
            ], 422);
        }

        $cartItem->quantity = $request->quantity;
        $cartItem->save();

        return response()->json([
            'success'   => true,
            'message'   => 'Cart item updated',
            'cart_item' => $cartItem->load(['product', 'variant']),
        ]);
    }

    public function removeItem($id, Request $request)
    {
        $user = $request->user();
        $cart = Cart::where('user_id', $user->id)->first();
        if (! $cart) {
            return response()->json([
                'success' => false,
                'message' => 'Cart not found',
            ], 404);
        }
        $cartItem = CartItem::where('id', $id)
            ->where('cart_id', $cart->id)
            ->first();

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
                'success' => true,
                'message' => 'Cart is already empty',
            ]);
        }
        $cart->items()->delete();
        return response()->json([
            'success' => true,
            'message' => 'Cart cleared successfully',
        ]);
    }

    // public function addSet(Request $request)
    // {
    //     $request->validate([
    //         'products'   => 'required|array|min:2',
    //         'products.*' => 'exists:products,id',
    //         'set_name'   => 'required|string',
    //     ]);

    //     $user = $request->user();

    //     $cart = Cart::firstOrCreate([
    //         'user_id' => $user->id,
    //     ]);

    //     $groupId = uniqid();

    //     foreach ($request->products as $productId) {
    //         CartItem::create([
    //             'cart_id'    => $cart->id,
    //             'product_id' => $productId,
    //             'quantity'   => 1,
    //             'group_id'   => $groupId,
    //             'set_name'   => $request->set_name,
    //         ]);
    //     }

    //     return response()->json([
    //         'success' => true,
    //         'message' => 'Set added to cart',
    //     ]);
    // }
    
    public function addSet(Request $request)
    {
        
        $validated = $request->validate([
            'set_name'   => 'required|string|max:255',
            'products'   => 'required|array|min:1|max:2',
        ]);
        $user = $request->user();
        // Validate every product and variant before saving anything.
        $itemsToAdd = [];
                foreach ($validated['products'] as $item) {
                    // Find active product
            $product = Product::where('id', $item['product_id'])
                ->where('is_active', true)
                ->first();
        
            if (!$product) {
                return response()->json([
                    'success' => false,
                    'message' => "Product ID {$item['product_id']} is unavailable.",
                ], 422);
            }
        
            // Verify variant belongs to this product
            $variant = ProductVariant::where('id', $item['variant_id'])
                ->where('product_id', $product->id)
                ->where('is_active', true)
                ->first();
        
            if (!$variant) {
                return response()->json([
                    'success' => false,
                    'message' => "Variant for {$product->name} is unavailable.",
                ], 422);
            }
        
            // Prepare records for insertion
            $itemsToAdd[] = [
                'product_id' => $product->id,
                'variant_id' => $variant->id,
                'quantity'   => $item['quantity'],
            ];
        }
         $cart = Cart::firstOrCreate([
            'user_id' => $user->id,
        ]);
        $groupId = uniqid('set_', true);
    
        \Illuminate\Support\Facades\DB::transaction(function () use (
            $cart,
            $itemsToAdd,
            $groupId,
            $validated
        ) {
            //print_r($itemsToAdd);
            
            foreach ($itemsToAdd as $item) {
                CartItem::create([
                    'cart_id'    => $cart->id,
                    'product_id' => $item['product_id'],
                    'variant_id' => $item['variant_id'],
                    'quantity'   => $item['quantity'],
                    'group_id'   => $groupId,
                    'set_name'   => $validated['set_name'],
                ]);
            }
        });
    
        return response()->json([
            'success' => true,
            'message' => 'Set added to cart successfully.',
        ], 200);
    }
}