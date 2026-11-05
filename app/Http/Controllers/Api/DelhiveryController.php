<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\DelhiveryService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

class DelhiveryController extends Controller
{
    protected DelhiveryService $delhivery;

    public function __construct(DelhiveryService $delhivery)
    {
        $this->delhivery = $delhivery;
    }

    /*
    |--------------------------------------------------------------------------
    | CHECK PINCODE SERVICEABILITY
    |--------------------------------------------------------------------------
    |
    | POST /api/delhivery/check-pincode
    | Body: { "pincode": "400053" }
    |
    | Public endpoint. Cached 24h per pincode.
    |
    */

    public function checkPincode(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'pincode' => 'required|string|regex:/^\d{6}$/',
        ], [
            'pincode.required' => 'PIN code is required',
            'pincode.regex'    => 'PIN code must be exactly 6 digits',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors'  => $validator->errors(),
            ], 422);
        }

        $pincode = $request->input('pincode');
        $cacheKey = "delhivery:pincode:{$pincode}";

        // 24-hour cache (serviceability rarely changes)
        $result = Cache::remember($cacheKey, now()->addHours(24), function () use ($pincode) {
            try {
                return $this->delhivery->checkPincode($pincode);
            } catch (\Throwable $e) {
                Log::error('Delhivery pincode check failed', [
                    'pincode' => $pincode,
                    'error'   => $e->getMessage(),
                ]);

                return [
                    'serviceable' => false,
                    'error'       => 'Service temporarily unavailable',
                ];
            }
        });

        if (! ($result['serviceable'] ?? false)) {
            return response()->json([
                'success'     => false,
                'serviceable' => false,
                'pincode'     => $pincode,
                'message'     => $result['error'] ?? 'Delivery not available to this PIN code',
            ], 200);
        }

        return response()->json([
            'success'     => true,
            'serviceable' => true,
            'pincode'     => $pincode,
            'city'        => $result['city'] ?? '',
            'state'       => $result['state'] ?? '',
            'cod'         => $result['cod'] ?? false,
            'prepaid'     => $result['prepaid'] ?? true,
            'remark'      => $result['remark'] ?? '',
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | GET EXPECTED TAT (delivery estimate in days)
    |--------------------------------------------------------------------------
    |
    | POST /api/delhivery/tat
    | Body: { "pincode": "400053" }
    |
    | Public endpoint. Cached 12h per pincode.
    |
    */

    public function getTat(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'pincode' => 'required|string|regex:/^\d{6}$/',
        ], [
            'pincode.required' => 'PIN code is required',
            'pincode.regex'    => 'PIN code must be exactly 6 digits',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors'  => $validator->errors(),
            ], 422);
        }

        $pincode = $request->input('pincode');
        $cacheKey = "delhivery:tat:{$pincode}";

        $result = Cache::remember($cacheKey, now()->addHours(12), function () use ($pincode) {
            try {
                return $this->delhivery->getTAT($pincode);
            } catch (\Throwable $e) {
                Log::error('Delhivery TAT failed', [
                    'pincode' => $pincode,
                    'error'   => $e->getMessage(),
                ]);

                return ['success' => false, 'days' => null];
            }
        });

        if (! ($result['success'] ?? false) || ! ($result['days'] ?? null)) {
            return response()->json([
                'success' => false,
                'message' => 'Unable to calculate delivery estimate',
            ], 200);
        }

        $days = (int) $result['days'];

        return response()->json([
            'success'    => true,
            'pincode'    => $pincode,
            'tat_days'   => $days,
            'estimate'   => $this->formatTatEstimate($days),
            'from_date'  => now()->addDays($days)->toDateString(),
            'to_date'    => now()->addDays($days + 1)->toDateString(),
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | COMBINED CHECK (pincode + TAT in a single call)
    |--------------------------------------------------------------------------
    |
    | POST /api/delhivery/check-delivery
    | Body: { "pincode": "400053" }
    |
    | Saves the client a round trip. Widget uses this.
    |
    */

    public function checkDelivery(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'pincode' => 'required|string|regex:/^\d{6}$/',
        ], [
            'pincode.required' => 'PIN code is required',
            'pincode.regex'    => 'PIN code must be exactly 6 digits',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors'  => $validator->errors(),
            ], 422);
        }

        $pincode = $request->input('pincode');

        $serviceability = Cache::remember(
            "delhivery:pincode:{$pincode}",
            now()->addHours(24),
            fn () => $this->safeServiceability($pincode)
        );

        if (! ($serviceability['serviceable'] ?? false)) {
            return response()->json([
                'success'     => false,
                'serviceable' => false,
                'pincode'     => $pincode,
                'message'     => $serviceability['error'] ?? 'Delivery not available to this PIN code',
            ], 200);
        }

        $tat = Cache::remember(
            "delhivery:tat:{$pincode}",
            now()->addHours(12),
            fn () => $this->safeTat($pincode)
        );

        $days = (int) ($tat['days'] ?? 0);

        return response()->json([
            'success'     => true,
            'serviceable' => true,
            'pincode'     => $pincode,
            'city'        => $serviceability['city'] ?? '',
            'state'       => $serviceability['state'] ?? '',
            'cod'         => $serviceability['cod'] ?? false,
            'prepaid'     => $serviceability['prepaid'] ?? true,
            'tat_days'    => $days,
            'estimate'    => $days > 0 ? $this->formatTatEstimate($days) : 'Ships within 24 hours',
            'from_date'   => $days > 0 ? now()->addDays($days)->toDateString() : null,
            'to_date'     => $days > 0 ? now()->addDays($days + 1)->toDateString() : null,
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | DIAGNOSTIC — Check Delhivery connectivity
    |--------------------------------------------------------------------------
    |
    | GET /api/delhivery/diagnose
    |
    | Returns the actual HTTP status + response from Delhivery for a known
    | pincode. Use this when debugging.
    |
    */

    public function diagnose(Request $request)
    {
        // Bypass cache to hit Delhivery fresh
        $pincode = $request->input('pincode', '400053');
        $service = app(\App\Services\DelhiveryService::class);

        // Test pincode serviceability
        $pincodeResult = $service->checkPincode($pincode);

        // Test TAT
        $tatResult = $service->getTAT($pincode);

        return response()->json([
            'env'        => config('delhivery.env'),
            'base_url'   => config('delhivery.urls.' . config('delhivery.env')),
            'key_prefix' => substr(config('delhivery.api_key'), 0, 8) . '...',
            'pickup'     => config('delhivery.pickup_name'),
            'pincode_test' => $pincodeResult,
            'tat_test'     => $tatResult,
        ]);
    }
    
        /*
    |--------------------------------------------------------------------------
    | PUBLIC — Calculate Shipping Cost
    |--------------------------------------------------------------------------
    |
    | POST /api/delhivery/calculate-shipping-cost
    | Body: { "pincode": "400053", "weight": 500, "mode": "S" }
    |
    | Used on checkout to fetch live shipping rate.
    | mode: S = Surface, E = Express
    |
    | Cached 30 min per (pincode, weight, mode) to reduce API calls.
    |
    */

    public function calculateShippingCost(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'pincode' => 'required|string|regex:/^\d{6}$/',
            'weight'  => 'required|integer|min:1|max:50000',
            'mode'    => 'nullable|string|in:S,E',
        ], [
            'pincode.required' => 'PIN code is required',
            'pincode.regex'    => 'PIN code must be exactly 6 digits',
            'weight.required'  => 'Weight is required',
            'weight.integer'   => 'Weight must be a number in grams',
            'weight.max'       => 'Weight too high',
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
        $mode    = $request->input('mode', 'S'); // default Surface

        // Delhivery minimum billable weight
        if ($weight < 500) {
            $weight = 500;
        }

        $cacheKey = "delhivery:shipcost:{$pincode}:{$weight}:{$mode}";

        $result = Cache::remember($cacheKey, now()->addMinutes(30), function () use ($pincode, $weight, $mode) {
            try {
                $service = app(\App\Services\DelhiveryService::class);

                // Fallback to config mode if API accepts mode param later
                return $service->calculateShippingCost(
                    $pincode,
                    $weight,
                    'Prepaid'
                );
            } catch (\Throwable $e) {
                Log::error('Delhivery calculate shipping cost failed', [
                    'pincode' => $pincode,
                    'weight'  => $weight,
                    'mode'    => $mode,
                    'error'   => $e->getMessage(),
                ]);

                return [
                    'success' => false,
                    'error'   => 'Service temporarily unavailable',
                ];
            }
        });

        if (! ($result['success'] ?? false)) {
            // Fall back to default rates based on mode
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
    }

    /*
    |--------------------------------------------------------------------------
    | HELPERS
    |--------------------------------------------------------------------------
    */

    protected function safeServiceability(string $pincode): array
    {
        try {
            return $this->delhivery->checkPincode($pincode);
        } catch (\Throwable $e) {
            Log::error('Delhivery serviceability failed', [
                'pincode' => $pincode,
                'error'   => $e->getMessage(),
            ]);
            return ['serviceable' => false, 'error' => 'Service temporarily unavailable'];
        }
    }

    protected function safeTat(string $pincode): array
    {
        try {
            return $this->delhivery->getTAT($pincode);
        } catch (\Throwable $e) {
            Log::error('Delhivery TAT failed', [
                'pincode' => $pincode,
                'error'   => $e->getMessage(),
            ]);
            return ['success' => false, 'days' => null];
        }
    }

    protected function formatTatEstimate(int $days): string
    {
        if ($days <= 0) return 'Ships within 24 hours';
        if ($days === 1) return 'Delivers in 1 day';
        return "Delivers in {$days}–" . ($days + 1) . ' days';
    }
}