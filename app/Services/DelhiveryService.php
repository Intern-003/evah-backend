<?php

namespace App\Services;

use App\Models\Order;
use App\Models\DelhiveryLog;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class DelhiveryService
{
    protected string $baseUrl;
    protected string $apiKey;
    protected string $clientName;
    protected string $pickupName;
    protected string $env;

    public function __construct()
    {
        $this->env        = config('delhivery.env', 'staging');
        $this->baseUrl    = config("delhivery.urls.{$this->env}");
        $this->apiKey     = (string) config('delhivery.api_key');
        $this->clientName = (string) config('delhivery.client_name');
        $this->pickupName = (string) config('delhivery.pickup_name');

        if (empty($this->apiKey)) {
            throw new \RuntimeException('DELHIVERY_API_KEY is not set in .env');
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Low-level request helper
    |--------------------------------------------------------------------------
    */

    protected function request(
        string $method,
        string $endpoint,
        array $payload = [],
        array $query = [],
        ?int $orderId = null,
    ): array {
        $url = rtrim($this->baseUrl, '/') . '/' . ltrim($endpoint, '/');

        $headers = [
            'Authorization' => 'Token ' . $this->apiKey,
            'Accept'        => 'application/json',
        ];

        if ($method === 'GET') {
            $response = Http::withHeaders($headers)
                ->timeout(config('delhivery.timeout', 30))
                ->get($url, $query);
        } else {
            $headers['Content-Type'] = 'application/x-www-form-urlencoded';
            $response = Http::withHeaders($headers)
                ->timeout(config('delhivery.timeout', 30))
                ->asForm()
                ->send($method, $url, ['form_params' => $payload]);
        }

        $success    = $response->successful();
        $httpCode   = $response->status();
        $body       = $response->json() ?? $response->body();

        if (config('delhivery.log_requests', true)) {
            try {
                DelhiveryLog::create([
                    'order_id'         => $orderId,
                    'endpoint'         => $endpoint,
                    'method'           => $method,
                    'request_payload'  => json_encode(['payload' => $payload, 'query' => $query]),
                    'response_payload' => is_string($body) ? $body : json_encode($body),
                    'http_code'        => $httpCode,
                    'success'          => $success,
                    'error_message'    => $success ? null : substr(json_encode($body), 0, 500),
                ]);
            } catch (\Throwable $e) {
                Log::warning('DelhiveryService: failed to write log', ['error' => $e->getMessage()]);
            }
        }

        return [
            'success'   => $success,
            'http_code' => $httpCode,
            'body'      => $body,
            'raw'       => $response->body(),
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | 1. PINCODE SERVICEABILITY
    |--------------------------------------------------------------------------
    */

    public function checkPincode(string $pincode): array
    {
        if (! preg_match('/^\d{6}$/', $pincode)) {
            return ['serviceable' => false, 'error' => 'Invalid 6-digit PIN'];
        }

        $res = $this->request(
            'GET',
            '/c/api/pin-codes/json/',
            [],
            ['filter_codes' => $pincode],
        );

        if (! $res['success']) {
            $reason = 'API error';

            if ($res['http_code'] === 401 || $res['http_code'] === 403) {
                $reason = 'Authentication failed — check DELHIVERY_API_KEY and DELHIVERY_ENV';
            } elseif ($res['http_code'] === 404) {
                $reason = 'Endpoint not found';
            } elseif ($res['http_code'] >= 500) {
                $reason = 'Delhivery server error (HTTP ' . $res['http_code'] . ')';
            } elseif (is_array($res['body'])) {
                $reason = $res['body']['error']
                    ?? $res['body']['message']
                    ?? $res['body']['rmk']
                    ?? 'Delhivery rejected the request';
            }

            return [
                'serviceable' => false,
                'error'       => $reason,
                'http_code'   => $res['http_code'],
                'raw'         => $res['body'],
            ];
        }

        $deliveryCodes = $res['body']['delivery_codes'] ?? [];

        if (empty($deliveryCodes)) {
            return ['serviceable' => false, 'error' => 'Not serviceable'];
        }

        $info = $deliveryCodes[0]['postal_code'] ?? [];

        return [
            'serviceable' => true,
            'cod'         => ($info['cod'] ?? 'N') === 'Y',
            'prepaid'     => ($info['pre_paid'] ?? 'N') === 'Y',
            'city'        => $info['city'] ?? '',
            'state'       => $info['state_code'] ?? '',
            'remark'      => $info['remarks'] ?? '',
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | 2. EXPECTED TAT (transit time in days)
    |--------------------------------------------------------------------------
    */

    public function getTAT(string $destinationPin, ?string $originPin = null): array
    {
        $originPin = $originPin ?? config('delhivery.pickup.pin');

        $res = $this->request(
            'GET',
            '/api/dc/expected_tat',
            [],
            [
                'origin_pin'      => $originPin,
                'destination_pin' => $destinationPin,
                'mot'             => 'S',
            ],
        );

        if (! $res['success']) {
            return ['success' => false, 'days' => null];
        }

        return [
            'success' => true,
            'days'    => $res['body']['data']['tat'] ?? null,
            'raw'     => $res['body'],
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | 3. CALCULATE SHIPPING COST (PUBLIC + ADMIN)
    |--------------------------------------------------------------------------
    |
    | Returns live charge from Delhivery for a given pin + weight + mode.
    |
    | Params:
    |   $destinationPin  : 6-digit customer pincode
    |   $weightGrams     : total chargeable weight (min 500g enforced)
    |   $paymentMode     : 'Prepaid' (default) | 'COD' | 'Pickup' | 'Cash'
    |   $mode            : 'S' = Surface/Road  |  'E' = Express/Air
    |
    | Returns:
    |   [
    |     'success'        => bool,
    |     'charged_weight' => int grams,
    |     'zone'           => string,
    |     'base_amount'    => float,
    |     'tax_amount'     => float,
    |     'total_amount'   => float,
    |     'currency'       => string,
    |     'mode'           => 'S'|'E',
    |     'raw'            => array,
    |   ]
    */

    public function calculateShippingCost(
        string $destinationPin,
        int $weightGrams,
        string $paymentMode = 'Prepaid',
        string $mode = 'S',
    ): array {
        if (! preg_match('/^\d{6}$/', $destinationPin)) {
            return ['success' => false, 'error' => 'Invalid destination PIN'];
        }

        // Validate mode
        $mode = strtoupper($mode);
        if (! in_array($mode, ['S', 'E'], true)) {
            $mode = 'S';
        }

        // Delhivery minimum charged weight is 500g
        if ($weightGrams < 500) {
            $weightGrams = 500;
        }

        $res = $this->request(
            'GET',
            '/api/kinko/v1/invoice/charges/.json',
            [],
            [
                'md'    => $mode,          // S = Surface, E = Express
                'ss'    => 'Delivered',
                'd_pin' => $destinationPin,
                'o_pin' => config('delhivery.pickup.pin'),
                'cgm'   => $weightGrams,   // charged weight in grams
                'pt'    => $paymentMode,
            ],
        );

        if (! $res['success']) {
            return [
                'success' => false,
                'error'   => 'Delhivery API error (HTTP ' . $res['http_code'] . ')',
                'raw'     => $res['body'],
            ];
        }

        // Response is an array of one object
        $data = is_array($res['body']) ? ($res['body'][0] ?? $res['body']) : [];

        if (empty($data) || ! isset($data['total_amount'])) {
            return [
                'success' => false,
                'error'   => 'Unexpected response from Delhivery',
                'raw'     => $res['body'],
            ];
        }

        return [
            'success'        => true,
            'charged_weight' => (int) ($data['charged_weight'] ?? $weightGrams),
            'zone'           => $data['zone'] ?? '',
            'base_amount'    => (float) ($data['amount'] ?? 0),
            'tax_amount'     => (float) ($data['tax_amount'] ?? 0),
            'total_amount'   => (float) ($data['total_amount'] ?? 0),
            'currency'       => $data['currency'] ?? 'INR',
            'mode'           => $mode,
            'raw'            => $res['body'],
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | 4. CREATE SHIPMENT
    |--------------------------------------------------------------------------
    */

    public function createShipment(Order $order): array
    {
        if ($this->env === 'live' && ! config('delhivery.allow_live', false)) {
            return [
                'success' => false,
                'error'   => 'Live shipments are disabled. Set DELHIVERY_ALLOW_LIVE=true in .env.',
            ];
        }

        if (! empty($order->waybill)) {
            return [
                'success' => false,
                'error'   => 'Shipment already exists for this order.',
                'waybill' => $order->waybill,
            ];
        }

        $order->loadMissing(['items.product', 'items.variant']);

        if ($order->items->isEmpty()) {
            return ['success' => false, 'error' => 'Order has no items'];
        }

        $products = [];
        $totalWeight = 0;

        foreach ($order->items as $item) {
            $weight = $this->resolveItemWeight($item);

            $totalWeight += $weight * (int) $item->quantity;

            $products[] = [
                'name'   => $item->product->name ?? 'Perfume',
                'sku'    => 'SKU-' . ($item->variant_id ?? $item->product_id),
                'units'  => (int) $item->quantity,
                'price'  => (float) $item->price,
                'tax'    => (float) config('delhivery.gst_percent', 18),
                'hsn'    => $item->product->hsn_code ?? config('delhivery.hsn_code'),
            ];
        }

        if ($totalWeight < 500) {
            $totalWeight = 500;
        }

        $destinationPin = $this->extractPin($order->address);

        if (! $destinationPin) {
            return ['success' => false, 'error' => 'Delivery PIN code missing in address'];
        }

        $shipment = [
            'name'           => $order->name,
            'add'            => $order->address,
            'pin'            => $destinationPin,
            'city'           => '',
            'state'          => '',
            'country'        => 'India',
            'phone'          => $order->phone,
            'order'          => $order->order_number,
            'payment_mode'   => config('delhivery.shipment.payment_mode', 'Prepaid'),
            'return_pin'     => config('delhivery.pickup.pin'),
            'return_city'    => config('delhivery.pickup.city'),
            'return_phone'   => config('delhivery.return.phone'),
            'return_add'     => config('delhivery.pickup.address'),
            'return_state'   => config('delhivery.pickup.state'),
            'return_country' => 'India',
            'products_desc'  => 'Perfume',
            'hsn_code'       => config('delhivery.hsn_code'),
            'cod_amount'     => 0,
            'order_date'     => now()->format('Y-m-d H:i:s'),
            'total_amount'   => (float) $order->total,
            'seller_add'     => config('delhivery.pickup.address'),
            'seller_name'    => config('delhivery.pickup.name'),
            'seller_inv'     => $order->order_number,
            'quantity'       => $order->items->sum('quantity'),
            'weight'         => $totalWeight / 1000,
            'shipment_width' => config('delhivery.default_dimensions.width'),
            'shipment_height'=> config('delhivery.default_dimensions.height'),
            'shipment_length'=> config('delhivery.default_dimensions.length'),
            'address_type'   => 'home',
        ];

        $payload = [
            'pickup_location' => [
                'name' => $this->pickupName,
            ],
            'shipments' => [$shipment],
        ];

        $json = json_encode($payload);

        $url = rtrim($this->baseUrl, '/') . '/api/cmu/create.json';

        $response = Http::withHeaders([
                'Authorization' => 'Token ' . $this->apiKey,
                'Content-Type'  => 'application/x-www-form-urlencoded',
                'Accept'        => 'application/json',
            ])
            ->timeout(config('delhivery.timeout', 30))
            ->asForm()
            ->post($url, [
                'format' => 'json',
                'data'   => $json,
            ]);

        $success  = $response->successful();
        $body     = $response->json() ?? [];
        $httpCode = $response->status();

        if (config('delhivery.log_requests', true)) {
            try {
                DelhiveryLog::create([
                    'order_id'         => $order->id,
                    'endpoint'         => '/api/cmu/create.json',
                    'method'           => 'POST',
                    'request_payload'  => $json,
                    'response_payload' => json_encode($body),
                    'http_code'        => $httpCode,
                    'success'          => $success,
                    'error_message'    => $success ? null : substr(json_encode($body), 0, 500),
                ]);
            } catch (\Throwable $e) {
                Log::warning('DelhiveryService log failed', ['error' => $e->getMessage()]);
            }
        }

        if (! $success) {
            return [
                'success' => false,
                'error'   => 'HTTP ' . $httpCode,
                'raw'     => $body,
            ];
        }

        $waybill = $body['packages'][0]['waybill'] ?? null;

        if (! $waybill) {
            $errMsg = $body['packages'][0]['remarks'][0] ?? ($body['rmk'] ?? 'Unknown error');

            return [
                'success' => false,
                'error'   => $errMsg,
                'raw'     => $body,
            ];
        }

        $order->update([
            'waybill'             => $waybill,
            'delhivery_order_id'  => $body['packages'][0]['refnum'] ?? null,
            'shipment_status'     => 'Created',
            'tracking_url'        => "https://www.delhivery.com/track/package/{$waybill}",
            'shipment_created_at' => now(),
            'shipment_error'      => null,
        ]);

        return [
            'success' => true,
            'waybill' => $waybill,
            'raw'     => $body,
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | 5. TRACK SHIPMENT
    |--------------------------------------------------------------------------
    */

    public function trackShipment(string $waybill): array
    {
        $res = $this->request(
            'GET',
            '/api/v1/packages/json/',
            [],
            ['waybill' => $waybill],
        );

        if (! $res['success']) {
            return ['success' => false, 'error' => 'API error', 'raw' => $res['body']];
        }

        $shipmentData = $res['body']['ShipmentData'][0]['Shipment'] ?? null;

        if (! $shipmentData) {
            return ['success' => false, 'error' => 'Shipment not found'];
        }

        $scans = $res['body']['ShipmentData'][0]['Shipment']['Scans'] ?? [];

        return [
            'success'        => true,
            'status'         => $shipmentData['Status']['Status'] ?? 'Unknown',
            'status_type'    => $shipmentData['Status']['StatusType'] ?? '',
            'status_location'=> $shipmentData['Status']['StatusLocation'] ?? '',
            'status_datetime'=> $shipmentData['Status']['StatusDateTime'] ?? '',
            'destination'    => $shipmentData['Destination'] ?? '',
            'scans'          => array_map(function ($scan) {
                return [
                    'status'     => $scan['ScanDetail']['Scan'] ?? '',
                    'instructions' => $scan['ScanDetail']['Instructions'] ?? '',
                    'location'   => $scan['ScanDetail']['ScannedLocation'] ?? '',
                    'datetime'   => $scan['ScanDetail']['StatusDateTime'] ?? '',
                ];
            }, $scans),
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | 6. CANCEL SHIPMENT
    |--------------------------------------------------------------------------
    */

    public function cancelShipment(string $waybill): array
    {
        $res = $this->request(
            'POST',
            '/api/p/edit',
            [
                'waybill' => $waybill,
                'cancellation' => 'true',
            ],
        );

        return [
            'success' => $res['success'] && (($res['body']['status'] ?? false) === true),
            'raw'     => $res['body'],
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | 7. SCHEDULE PICKUP
    |--------------------------------------------------------------------------
    */

    public function schedulePickup(?string $date = null, ?string $time = null): array
    {
        $payload = [
            'pickup_location' => $this->pickupName,
            'pickup_date'     => $date ?? now()->format('Y-m-d'),
            'pickup_time'     => $time ?? '10:00:00',
            'expected_package_count' => 1,
        ];

        $res = $this->request('POST', '/fm/request/new/', $payload);

        return [
            'success' => $res['success'],
            'raw'     => $res['body'],
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | 8. LABEL URL (fetch shipping label)
    |--------------------------------------------------------------------------
    */

    public function getLabelUrl(string $waybill): string
    {
        return rtrim($this->baseUrl, '/') . "/api/p/packing_slip?wbns={$waybill}&pdf=true";
    }

    /*
    |--------------------------------------------------------------------------
    | HELPERS
    |--------------------------------------------------------------------------
    */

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

    protected function extractPin(string $address): ?string
    {
        if (preg_match('/\b(\d{6})\b/', $address, $matches)) {
            return $matches[1];
        }
        return null;
    }
}