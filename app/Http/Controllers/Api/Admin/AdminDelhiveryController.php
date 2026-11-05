<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\DelhiveryService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

class AdminDelhiveryController extends Controller
{
    protected DelhiveryService $delhivery;

    public function __construct(DelhiveryService $delhivery)
    {
        $this->delhivery = $delhivery;
    }

    /*
    |--------------------------------------------------------------------------
    | CREATE SHIPMENT
    |--------------------------------------------------------------------------
    |
    | POST /api/admin/delhivery/orders/{orderId}/create-shipment
    |
    | Manual trigger from admin panel. Creates a waybill with Delhivery.
    | Idempotent: if waybill exists, returns existing without calling API.
    |
    */

    public function createShipment(Request $request, $orderId)
    {
        try {
            $order = Order::with(['items.product', 'items.variant'])->find($orderId);

            if (! $order) {
                return response()->json([
                    'success' => false,
                    'message' => 'Order not found',
                ], 404);
            }

            if ($order->status !== 'confirmed') {
                return response()->json([
                    'success' => false,
                    'message' => "Only confirmed orders can be shipped. Current status: {$order->status}",
                ], 422);
            }

            if (! empty($order->waybill)) {
                return response()->json([
                    'success' => true,
                    'message' => 'Shipment already exists',
                    'waybill' => $order->waybill,
                    'tracking_url' => $order->tracking_url,
                    'shipment_status' => $order->shipment_status,
                    'shipment_created_at' => $order->shipment_created_at,
                ]);
            }

            $result = $this->delhivery->createShipment($order);

            if (! ($result['success'] ?? false)) {
                $order->update([
                    'shipment_error' => $result['error'] ?? 'Unknown error',
                ]);

                return response()->json([
                    'success' => false,
                    'message' => $result['error'] ?? 'Failed to create shipment',
                    'raw'     => config('app.debug') ? ($result['raw'] ?? null) : null,
                ], 422);
            }

            $order->refresh();

            return response()->json([
                'success'             => true,
                'message'             => 'Shipment created successfully',
                'waybill'             => $order->waybill,
                'delhivery_order_id'  => $order->delhivery_order_id,
                'shipment_status'     => $order->shipment_status,
                'tracking_url'        => $order->tracking_url,
                'label_url'           => $this->delhivery->getLabelUrl($order->waybill),
                'shipment_created_at' => $order->shipment_created_at,
            ]);
        } catch (\Throwable $e) {
            Log::error('AdminDelhiveryController::createShipment failed', [
                'order_id' => $orderId,
                'error'    => $e->getMessage(),
                'line'     => $e->getLine(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Internal error: ' . $e->getMessage(),
            ], 500);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | TRACK SHIPMENT
    |--------------------------------------------------------------------------
    |
    | GET /api/admin/delhivery/orders/{orderId}/track
    |
    */

    public function trackShipment(Request $request, $orderId)
    {
        try {
            $order = Order::find($orderId);

            if (! $order) {
                return response()->json([
                    'success' => false,
                    'message' => 'Order not found',
                ], 404);
            }

            if (empty($order->waybill)) {
                return response()->json([
                    'success' => false,
                    'message' => 'No shipment created yet for this order',
                ], 422);
            }

            $result = $this->delhivery->trackShipment($order->waybill);

            if (! ($result['success'] ?? false)) {
                return response()->json([
                    'success' => false,
                    'message' => $result['error'] ?? 'Unable to fetch tracking',
                    'waybill' => $order->waybill,
                ], 200);
            }

            $order->update([
                'shipment_status' => $result['status'] ?? $order->shipment_status,
            ]);

            return response()->json([
                'success'         => true,
                'waybill'         => $order->waybill,
                'status'          => $result['status'] ?? 'Unknown',
                'status_type'     => $result['status_type'] ?? '',
                'status_location' => $result['status_location'] ?? '',
                'status_datetime' => $result['status_datetime'] ?? '',
                'destination'     => $result['destination'] ?? '',
                'tracking_url'    => $order->tracking_url,
                'scans'           => $result['scans'] ?? [],
            ]);
        } catch (\Throwable $e) {
            Log::error('AdminDelhiveryController::trackShipment failed', [
                'order_id' => $orderId,
                'error'    => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Internal error: ' . $e->getMessage(),
            ], 500);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | CANCEL SHIPMENT
    |--------------------------------------------------------------------------
    |
    | POST /api/admin/delhivery/orders/{orderId}/cancel
    |
    */

    public function cancelShipment(Request $request, $orderId)
    {
        try {
            $order = Order::find($orderId);

            if (! $order) {
                return response()->json([
                    'success' => false,
                    'message' => 'Order not found',
                ], 404);
            }

            if (empty($order->waybill)) {
                return response()->json([
                    'success' => false,
                    'message' => 'No shipment to cancel',
                ], 422);
            }

            $result = $this->delhivery->cancelShipment($order->waybill);

            if (! ($result['success'] ?? false)) {
                return response()->json([
                    'success' => false,
                    'message' => $result['raw']['error'] ?? 'Cancellation failed. Shipment may already be in transit.',
                    'raw'     => config('app.debug') ? ($result['raw'] ?? null) : null,
                ], 422);
            }

            $order->update([
                'shipment_status' => 'Cancelled',
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Shipment cancelled successfully',
                'waybill' => $order->waybill,
            ]);
        } catch (\Throwable $e) {
            Log::error('AdminDelhiveryController::cancelShipment failed', [
                'order_id' => $orderId,
                'error'    => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Internal error: ' . $e->getMessage(),
            ], 500);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | SCHEDULE PICKUP
    |--------------------------------------------------------------------------
    |
    | POST /api/admin/delhivery/schedule-pickup
    | Body: { "date": "2026-10-15", "time": "10:00:00" }
    |
    */

    public function schedulePickup(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), [
                'date' => 'nullable|date_format:Y-m-d',
                'time' => 'nullable|date_format:H:i:s',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'errors'  => $validator->errors(),
                ], 422);
            }

            $date = $request->input('date', now()->format('Y-m-d'));
            $time = $request->input('time', '10:00:00');

            if (strtotime($date) < strtotime(now()->format('Y-m-d'))) {
                return response()->json([
                    'success' => false,
                    'message' => 'Pickup date cannot be in the past',
                ], 422);
            }

            $result = $this->delhivery->schedulePickup($date, $time);

            if (! ($result['success'] ?? false)) {
                return response()->json([
                    'success' => false,
                    'message' => $result['raw']['error'] ?? 'Unable to schedule pickup',
                    'raw'     => config('app.debug') ? ($result['raw'] ?? null) : null,
                ], 422);
            }

            return response()->json([
                'success' => true,
                'message' => 'Pickup scheduled successfully',
                'date'    => $date,
                'time'    => $time,
                'raw'     => $result['raw'] ?? null,
            ]);
        } catch (\Throwable $e) {
            Log::error('AdminDelhiveryController::schedulePickup failed', [
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Internal error: ' . $e->getMessage(),
            ], 500);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | FETCH LABEL URL
    |--------------------------------------------------------------------------
    |
    | GET /api/admin/delhivery/orders/{orderId}/label
    |
    */

    public function getLabel(Request $request, $orderId)
    {
        try {
            $order = Order::find($orderId);

            if (! $order) {
                return response()->json([
                    'success' => false,
                    'message' => 'Order not found',
                ], 404);
            }

            if (empty($order->waybill)) {
                return response()->json([
                    'success' => false,
                    'message' => 'No shipment created yet',
                ], 422);
            }

            $labelUrl = $this->delhivery->getLabelUrl($order->waybill);

            if (empty($order->label_url)) {
                $order->update(['label_url' => $labelUrl]);
            }

            return response()->json([
                'success'   => true,
                'waybill'   => $order->waybill,
                'label_url' => $labelUrl,
            ]);
        } catch (\Throwable $e) {
            Log::error('AdminDelhiveryController::getLabel failed', [
                'order_id' => $orderId,
                'error'    => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Internal error: ' . $e->getMessage(),
            ], 500);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | ENVIRONMENT INFO
    |--------------------------------------------------------------------------
    |
    | GET /api/admin/delhivery/environment
    |
    */

    public function environment()
    {
        return response()->json([
            'success'     => true,
            'env'         => config('delhivery.env', 'staging'),
            'allow_live'  => (bool) config('delhivery.allow_live', false),
            'pickup_name' => config('delhivery.pickup_name'),
            'base_url'    => config("delhivery.urls." . config('delhivery.env', 'staging')),
            'client_name' => config('delhivery.client_name'),
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | 🆕 CALCULATE SHIPPING COST (by order ID)
    |--------------------------------------------------------------------------
    |
    | GET /api/admin/delhivery/orders/{orderId}/calculate-cost
    |
    | Returns Delhivery charge vs customer-paid margin for a specific order.
    |
    */

    public function calculateCost(Request $request, $orderId)
    {
        try {
            $order = Order::with(['items.product', 'items.variant'])->find($orderId);

            if (! $order) {
                return response()->json([
                    'success' => false,
                    'message' => 'Order not found',
                ], 404);
            }

            if ($order->items->isEmpty()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Order has no items to calculate cost for',
                ], 422);
            }

            $destinationPin = $this->extractPinFromAddress($order->address);

            if (! $destinationPin) {
                return response()->json([
                    'success' => false,
                    'message' => 'Could not detect PIN code from order address',
                ], 422);
            }

            $totalWeight = $this->calculateOrderWeight($order);

            $result = $this->delhivery->calculateShippingCost(
                $destinationPin,
                $totalWeight,
                'Prepaid',
                'S'
            );

            if (! ($result['success'] ?? false)) {
                return response()->json([
                    'success' => false,
                    'message' => $result['error'] ?? 'Unable to calculate cost',
                    'raw'     => config('app.debug') ? ($result['raw'] ?? null) : null,
                ], 200);
            }

            $customerPaid = (float) $order->shipping;
            $delhiveryCharge = (float) $result['total_amount'];
            $margin = $customerPaid - $delhiveryCharge;

            return response()->json([
                'success' => true,
                'order_id'        => $order->id,
                'order_number'    => $order->order_number,
                'destination_pin' => $destinationPin,
                'weight_grams'    => $totalWeight,

                'delhivery' => [
                    'charged_weight' => $result['charged_weight'],
                    'zone'           => $result['zone'],
                    'base_amount'    => $result['base_amount'],
                    'tax_amount'     => $result['tax_amount'],
                    'total_amount'   => $delhiveryCharge,
                    'currency'       => $result['currency'],
                ],

                'customer_paid'   => $customerPaid,
                'margin'          => round($margin, 2),
                'margin_label'    => $margin >= 0
                    ? "₹" . number_format($margin, 2) . " profit"
                    : "₹" . number_format(abs($margin), 2) . " loss",
            ]);
        } catch (\Throwable $e) {
            Log::error('AdminDelhiveryController::calculateCost failed', [
                'order_id' => $orderId,
                'error'    => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Internal error: ' . $e->getMessage(),
            ], 500);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | 🆕 CALCULATE SHIPPING COST (PUBLIC — by pincode + weight + mode)
    |--------------------------------------------------------------------------
    |
    | POST /api/admin/delhivery/calculate-shipping-cost
    | Body: {
    |   "pincode": "400053",
    |   "weight": 500,
    |   "mode": "S"          // S = Surface, E = Express (optional, default S)
    | }
    |
    | No order ID required. Used on checkout to show live shipping rates.
    | Cached 30 minutes per (pincode + weight + mode) combo.
    |
    */

    public function calculateShippingCost(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), [
                'pincode' => 'required|string|regex:/^\d{6}$/',
                'weight'  => 'required|integer|min:1|max:50000',
                'mode'    => 'nullable|string|in:S,E',
            ], [
                'pincode.required' => 'PIN code is required',
                'pincode.regex'    => 'PIN code must be exactly 6 digits',
                'weight.required'  => 'Weight is required',
                'weight.integer'   => 'Weight must be a number in grams',
                'weight.min'       => 'Weight must be at least 1g',
                'weight.max'       => 'Weight too high (max 50kg)',
                'mode.in'          => 'Mode must be S (Surface) or E (Express)',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'errors'  => $validator->errors(),
                ], 422);
            }

            $pincode = $request->input('pincode');
            $weight  = (int) $request->input('weight');
            $mode    = strtoupper($request->input('mode', 'S'));

            // Enforce Delhivery minimum billable weight
            if ($weight < 500) {
                $weight = 500;
            }

            $cacheKey = "delhivery:shipcost:{$pincode}:{$weight}:{$mode}";

            $result = Cache::remember(
                $cacheKey,
                now()->addMinutes(30),
                function () use ($pincode, $weight, $mode) {
                    return $this->delhivery->calculateShippingCost(
                        $pincode,
                        $weight,
                        'Prepaid',
                        $mode
                    );
                }
            );

            if (! ($result['success'] ?? false)) {
                $fallback = $mode === 'E' ? 199 : 99;

                return response()->json([
                    'success'         => false,
                    'message'         => $result['error'] ?? 'Unable to calculate shipping cost',
                    'fallback_amount' => $fallback,
                    'fallback_mode'   => $mode,
                ], 200);
            }

            return response()->json([
                'success'        => true,
                'pincode'        => $pincode,
                'weight_grams'   => $weight,
                'mode'           => $mode,
                'shipping_cost'  => $result['total_amount'],
                'base_amount'    => $result['base_amount'],
                'tax_amount'     => $result['tax_amount'],
                'charged_weight' => $result['charged_weight'],
                'zone'           => $result['zone'],
                'currency'       => $result['currency'],
            ]);
        } catch (\Throwable $e) {
            Log::error('AdminDelhiveryController::calculateShippingCost failed', [
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Internal error: ' . $e->getMessage(),
            ], 500);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | HELPERS
    |--------------------------------------------------------------------------
    */

    protected function extractPinFromAddress(?string $address): ?string
    {
        if (! $address) return null;

        if (preg_match('/\b(\d{6})\b/', $address, $matches)) {
            return $matches[1];
        }

        return null;
    }

    protected function calculateOrderWeight(Order $order): int
    {
        $total = 0;

        foreach ($order->items as $item) {
            $weight = $this->resolveItemWeight($item);
            $total += $weight * (int) $item->quantity;
        }

        return max($total, 500);
    }

    protected function resolveItemWeight($item): int
    {
        if (! empty($item->product->weight_grams)) {
            return (int) $item->product->weight_grams;
        }

        $variantName = strtolower(trim($item->variant->name ?? ''));

        if ($variantName) {
            $map = config('delhivery.size_weight_map', []);

            foreach ($map as $key => $grams) {
                if (str_contains($variantName, strtolower($key))) {
                    return (int) $grams;
                }
            }
        }

        return (int) config('delhivery.default_weight_grams', 500);
    }
}