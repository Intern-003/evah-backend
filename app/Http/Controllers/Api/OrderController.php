<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Cart;
use App\Models\Order;
use App\Models\OrderItem;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class OrderController extends Controller
{
    public function store(Request $request)
    {
        $user = auth()->user();

        $request->validate([
            'email' => ['required', 'email'],
            'name' => ['required', 'regex:/^[A-Za-z\s]+$/'],
            'phone' => ['required', 'regex:/^[0-9]{10}$/'],
            'address' => ['required', 'string', 'max:255'],

            'subtotal' => ['required', 'numeric'],
            'discount' => ['nullable', 'numeric'],
            'shipping' => ['nullable', 'numeric'],
            'gst' => ['nullable', 'numeric'],
            'total' => ['required', 'numeric'],
        ]);

        $cart = Cart::where('user_id', $user->id)
            ->with('items.product')
            ->first();

        if (! $cart || $cart->items->isEmpty()) {
            return response()->json([
                'success' => false,
                'message' => 'Cart empty',
            ]);
        }

        $total = 0;

        foreach ($cart->items as $item) {

            $price = $item->product->sale_price ?? $item->product->price;

            $total += $price * $item->quantity;
        }

        $order = Order::create([
            'user_id' => $user->id,
            'order_number' => 'ORD-'.strtoupper(Str::random(10)),

            'subtotal' => $request->subtotal,
            'discount' => $request->discount ?? 0,
            'shipping' => $request->shipping ?? 0,
            'gst' => $request->gst ?? 0,
            'total' => $request->total, // final total
            'coupon_code' => $request->coupon_code ?? null,

            'status' => 'pending',
            'email' => $request->email,
            'name' => $request->name,
            'phone' => $request->phone,
            'address' => $request->address,

        ]);

        foreach ($cart->items as $item) {

            $price = $item->product->sale_price ?? $item->product->price;

            OrderItem::create([
                'order_id' => $order->id,
                'product_id' => $item->product_id,
                'quantity' => $item->quantity,
                'price' => $price,
                'group_id' => $item->group_id,
                'set_name' => $item->set_name,
            ]);
        }

        return response()->json([
            'success' => true,
            'order' => $order,
        ]);
    }

    public function myOrders()
    {
        $orders = Order::where('user_id', auth()->id())
            ->where('status', 'confirmed')
            ->latest()
            ->get();

        return response()->json([
            'success' => true,
            'orders' => $orders,
        ]);
    }

    public function show($id)
    {
        $order = Order::with('items.product')
            ->where('user_id', auth()->id())
            ->where('id', $id)
            ->first();

        // Order not found
        if (! $order) {
            return response()->json([
                'success' => false,
                'message' => 'Order not found',
            ], 404);
        }

        // GROUP ITEMS (SAME AS CART)
        $grouped = $order->items->groupBy(function ($item) {
            return $item->group_id ?? 'single_'.$item->id;
        });

        // FORMAT RESPONSE
        $formatted = $grouped->map(function ($items) {

            $first = $items->first();

            return [
                'type' => $first->group_id ? 'set' : 'single',
                'set_name' => $first->set_name,

                'products' => $items->map(function ($item) {
                    return [
                        'id' => $item->product->id,
                        'name' => $item->product->name,
                        'price' => $item->price,
                        'image' => $item->product->image_url,
                        'quantity' => $item->quantity,
                    ];
                }),

                'total' => $items->sum(function ($item) {
                    return $item->price * $item->quantity;
                }),
            ];
        })->values();

        // FINAL RESPONSE
        return response()->json([
            'success' => true,
            'order' => [
                'id' => $order->id,
                'order_number' => $order->order_number,
                'status' => $order->status,

                'subtotal' => $order->subtotal,
                'discount' => $order->discount,
                'shipping' => $order->shipping,
                'gst' => $order->gst,
                'total' => $order->total,

                'name' => $order->name,
                'email' => $order->email,
                'phone' => $order->phone,
                'address' => $order->address,

                'coupon_code' => $order->coupon_code,

                'created_at' => $order->created_at,

                'items' => $formatted, // grouped items
            ],
        ]);
    }

    public function cancel($id)
    {
        $order = Order::where('user_id', auth()->id())->find($id);

        if (! $order) {
            return response()->json([
                'success' => false,
                'message' => 'Order not found',
            ]);
        }

        // if ($order->status !== 'pending') {
        if (! in_array($order->status, ['pending', 'confirmed'])) {
            return response()->json([
                'success' => false,
                'message' => 'Cannot cancel order',
            ]);
        }

        $order->update([
            'status' => 'cancelled',
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Order cancelled',
        ]);
    }

    // clear cart logic
    public function confirm($orderId)
    {
        $order = Order::findOrFail($orderId);

        if ($order->status !== 'pending') {
            return response()->json([
                'success' => false,
                'message' => 'Order already processed',
            ]);
        }

        $order->update([
            'status' => 'confirmed',
        ]);

        $cart = Cart::where('user_id', $order->user_id)->first();

        if ($cart) {
            $cart->items()->delete();
        }

        return response()->json([
            'success' => true,
            'message' => 'Payment confirmed',
        ]);
    }

    public function invoice($id)
    {
        $order = Order::with('items.product')
            ->where('user_id', auth()->id())
            ->findOrFail($id);

        $pdf = Pdf::loadView('invoice', compact('order'));

        return $pdf->download("invoice-{$order->order_number}.pdf");
    }
}
