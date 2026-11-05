<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Cart;
use App\Models\Order;
use App\Models\OrderItem;
use App\Services\DelhiveryService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Log;

class OrderController extends Controller
{
    public function store(Request $request)
    {
        $user = $request->user();

        $request->validate([
            'email' => ['required', 'email'],
            'name' => ['required', 'regex:/^[A-Za-z\s]+$/'],
            'phone' => ['required', 'regex:/^[0-9]{10}$/'],
            'address' => ['required', 'string', 'max:255'],
            'discount' => ['nullable', 'numeric', 'min:0'],
            'shipping' => ['nullable', 'numeric', 'min:0'],
            'gst' => ['nullable', 'numeric', 'min:0'],
            'coupon_code' => ['nullable', 'string', 'max:100'],
        ]);

        $cart = Cart::where('user_id', $user->id)
            ->with(['items.product', 'items.variant'])
            ->first();

        if (! $cart || $cart->items->isEmpty()) {
            return response()->json(['success' => false, 'message' => 'Cart empty'], 422);
        }

        $subtotal = 0;

        foreach ($cart->items as $item) {
            $product = $item->product;
            $variant = $item->variant;

            if (! $product || ! $product->is_active) {
                return response()->json([
                    'success' => false,
                    'message' => "Product {$item->product_id} is no longer available.",
                ], 422);
            }

            if ($variant) {
                if ($variant->product_id !== $product->id || ! $variant->is_active) {
                    return response()->json([
                        'success' => false,
                        'message' => "Selected variant for {$product->name} is unavailable.",
                    ], 422);
                }
                $price = $variant->sale_price ?? $variant->price;
            } else {
                if ($product->activeVariants()->exists()) {
                    return response()->json([
                        'success' => false,
                        'message' => "Please select a variant for {$product->name}.",
                    ], 422);
                }
                $price = $product->sale_price ?? $product->price;
            }
            $subtotal += $price * $item->quantity;
        }

        $subtotal = round($subtotal, 2);
        $discount = min(max((float) ($request->discount ?? 0), 0), $subtotal);
        $shipping = max((float) ($request->shipping ?? 0), 0);
        $gst = max((float) ($request->gst ?? 0), 0);

        $total = round($subtotal - $discount + $shipping + $gst, 2);
        if ($total < 0) $total = 0;

        $order = Order::create([
            'user_id' => $user->id,
            'order_number' => 'ORD-' . strtoupper(Str::random(10)),
            'subtotal' => $subtotal,
            'discount' => $discount,
            'shipping' => $shipping,
            'gst' => $gst,
            'total' => $total,
            'coupon_code' => $request->coupon_code ?? null,
            'status' => 'pending',
            'email' => $request->email,
            'name' => $request->name,
            'phone' => $request->phone,
            'address' => $request->address,
        ]);

        foreach ($cart->items as $item) {
            $product = $item->product;
            $variant = $item->variant;

            $price = $variant
                ? ($variant->sale_price ?? $variant->price)
                : ($product->sale_price ?? $product->price);

            OrderItem::create([
                'order_id' => $order->id,
                'product_id' => $product->id,
                'variant_id' => $variant?->id,
                'quantity' => $item->quantity,
                'price' => $price,
                'group_id' => $item->group_id,
                'set_name' => $item->set_name,
            ]);
        }

        $order->load(['items.product', 'items.variant']);

        return response()->json([
            'success' => true,
            'message' => 'Order created successfully',
            'order' => $order,
        ], 201);
    }

    public function myOrders()
    {
        $orders = Order::where('user_id', auth()->id())
            ->where('status', 'confirmed')
            ->latest()
            ->get();
            
        return response()->json(['success' => true, 'orders' => $orders]);
    }

    public function show($id)
    {
        $order = Order::with(['items.product', 'items.variant'])
            ->where('user_id', auth()->id())
            ->where('id', $id)
            ->first();
            
        if (! $order) {
            return response()->json(['success' => false, 'message' => 'Order not found'], 404);
        }

        $grouped = $order->items->groupBy(function ($item) {
            return $item->group_id ?? 'single_' . $item->id;
        });

        $formatted = $grouped->map(function ($items) {
            $first = $items->first();

            return [
                'type' => $first->group_id ? 'set' : 'single',
                'group_id' => $first->group_id,
                'set_name' => $first->set_name,
                'products' => $items->map(function ($item) {
                    $product = $item->product;
                    $variant = $item->variant;

                    return [
                        'id' => $product->id,
                        'product_id' => $product->id,
                        'variant_id' => $variant?->id,
                        'variant_name' => $variant?->name,
                        'name' => $product->name,
                        'price' => $item->price,
                        'quantity' => $item->quantity,
                        'image' => $variant?->image_url ?? $product->image_url,
                        'total' => round($item->price * $item->quantity, 2),
                    ];
                })->values(),
                'total' => round($items->sum(function ($item) {
                    return $item->price * $item->quantity;
                }), 2),
            ];
        })->values();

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
                
                // 🔥 ADD THESE FIELDS TO THE RESPONSE
                'waybill' => $order->waybill,
                'delhivery_order_id' => $order->delhivery_order_id,
                'shipment_status' => $order->shipment_status,
                'tracking_url' => $order->tracking_url,
                'label_url' => $order->label_url,
                'shipment_created_at' => $order->shipment_created_at,

                'items' => $formatted,
            ],
        ]);
    }

    public function cancel($id)
    {
        $order = Order::where('user_id', auth()->id())->find($id);
        if (! $order) {
            return response()->json(['success' => false, 'message' => 'Order not found']);
        }
        if (! in_array($order->status, ['pending', 'confirmed'])) {
            return response()->json(['success' => false, 'message' => 'Cannot cancel order']);
        }
        $order->update(['status' => 'cancelled']);
        return response()->json(['success' => true, 'message' => 'Order cancelled']);
    }

    public function confirm($orderId)
    {
        $order = Order::where('id', $orderId)
            ->where('user_id', auth()->id())
            ->first();
        if (! $order) {
            return response()->json(['success' => false, 'message' => 'Order not found'], 404);
        }
        if ($order->status !== 'pending') {
            return response()->json(['success' => false, 'message' => 'Order already processed'], 422);
        }
        // 1. Update status
        $order->update(['status' => 'confirmed']);
        // 2. Clear Cart
        $cart = Cart::where('user_id', $order->user_id)->first();
        if ($cart) {
            $cart->items()->delete();
        }

        // 3. 🔥 AUTOMATIC DELHIVERY SHIPMENT CREATION 🔥
        try {
            $delhivery = app(DelhiveryService::class);
            $result = $delhivery->createShipment($order);
            
            Log::info('Auto Delhivery Shipment Generated', [
                'order_id' => $order->id,
                'result' => $result
            ]);
        } catch (\Throwable $e) {
            // If Delhivery fails, don't crash the payment confirmation.
            // The admin can still create the shipment manually from the dashboard.
            Log::error('Auto Delhivery Failed: ' . $e->getMessage());
        }

        return response()->json([
            'success' => true,
            'message' => 'Payment confirmed and shipment generated',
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