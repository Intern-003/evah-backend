<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use App\Models\User;
use App\Models\Scheme;


class PhonePeController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | PhonePe Credentials
    |--------------------------------------------------------------------------
    */
    private string $clientId;
    private string $clientVersion;
    private string $clientSecret;
    private string $merchantId;
    private string $authUrl;
    private string $baseUrl;

    public function __construct()
    {
        $this->clientId = env('PHONEPE_CLIENT_ID');
        $this->clientVersion = env('PHONEPE_CLIENT_VERSION');
        $this->clientSecret = env('PHONEPE_CLIENT_SECRET');
        $this->merchantId = env('PHONEPE_MERCHANT_ID');
    
        $this->authUrl = env(
            'PHONEPE_AUTH_URL',
            'https://api.phonepe.com/apis/identity-manager'
        );
    
        $this->baseUrl = env(
            'PHONEPE_BASE_URL',
            'https://api.phonepe.com/apis/pg'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | 1. Generate Access Token
    |--------------------------------------------------------------------------
    */
    private function getAccessToken()
    {
        $cacheKey = 'phonepe_access_token_' . $this->merchantId;
        $cachedToken = Cache::get($cacheKey);
    
        if (!empty($cachedToken['access_token'])) {
            return $cachedToken['access_token'];
        }
    
        // Generate a new token
        $response = Http::asForm()
            ->timeout(30)
            ->post($this->authUrl . '/v1/oauth/token', [
                'client_id' => $this->clientId,
                'client_version' => $this->clientVersion,
                'client_secret' => $this->clientSecret,
                'grant_type' => 'client_credentials',
            ]);
   
        if (!$response->successful()) {
            Log::error('PhonePe Authorization Failed', [
                'status' => $response->status(),
                'response' => $response->json(),
            ]);
    
            throw new \RuntimeException(
                'PhonePe authorization failed.'
            );
        }
    
        $data = $response->json();
    
        if (empty($data['access_token'])) {
            throw new \RuntimeException(
                'PhonePe access token was not returned.'
            );
        }
    
        $expiresAt = (int) ($data['expires_at'] ?? 0);
    
        if ($expiresAt <= 0) {
            throw new \RuntimeException(
                'PhonePe token expiry time was not returned.'
            );
        }
    
        $cacheSeconds = max(
            $expiresAt - now()->timestamp - 300,
            1
        );
    
        Cache::put(
            $cacheKey,
            [
                'access_token' => $data['access_token'],
                'expires_at' => $expiresAt,
            ],
            now()->addSeconds($cacheSeconds)
        );
    
        return $data['access_token'];
    }

    /*
    |--------------------------------------------------------------------------
    | 2. Initiate Payment
    |--------------------------------------------------------------------------
    */
    public function initiatePayment(Request $request){
        
        $user = Auth::guard('sanctum')->user();

        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated.',
            ], 401);
        }

        $userId = $user->id;
        $request->validate([
            'amount' => [
                'required',
                'numeric',
                'min:1',
            ],

            'phone' => [
                'nullable',
                'string',
                'max:20',
            ],
            
        ]);

        try {
            
            $merchantOrderId =
                'EVAH-' .
                strtoupper(Str::random(20));

            $paymentamount = $request->amount;
            $amountInPaisa = (int) (round($paymentamount) * 100);
            $accessToken = $this->getAccessToken();
            
            /*
             * ----------------------------------------------------------
             * Payment Request Body
             * ----------------------------------------------------------
             */

            $body = [
                'merchantOrderId' =>
                    $merchantOrderId,
                'amount' =>
                    $amountInPaisa,
                'expireAfter' =>
                    1200,
                'paymentFlow' => [
                    'type' => 'PG_CHECKOUT',
                
                    'paymentModeConfig' => [
                        'enabledPaymentModes' => [
                            [
                                'type' => 'CARD',
                            ],
                        ],
                    ],
                    'merchantUrls' => [
                        'redirectUrl' => route('phonepe.callback', [
                            'merchantOrderId' => $merchantOrderId,
                        ]),
                    ],
                ],

                'disablePaymentRetry' =>
                    true,
                'metaInfo' => [
                    'udf1' =>
                        'SPAY',
                    'udf2' =>
                        $merchantOrderId,
                ],
            ];
            
             $response = Http::withHeaders([

                'Content-Type' =>
                    'application/json',

                'Authorization' =>
                    'O-Bearer ' . $accessToken,

            ])
                ->timeout(30)
                ->post(
                    $this->baseUrl .
                    '/checkout/v2/pay',

                    $body
                );
                
            
            Log::info('PhonePe Initiate Payment', [
                'merchantOrderId' =>
                    $merchantOrderId,
                'status' =>
                    $response->status(),
                'response' =>
                    $response->json(),
            ]);

            /*
             * ----------------------------------------------------------
             * Handle Failed Response
             * ----------------------------------------------------------
             */

            if (!$response->successful()) {
                return response()->json([
                    'success' =>
                        false,
                    'message' =>
                        'PhonePe payment initiation failed.',
                    'data' =>
                        $response->json(),
                ], $response->status());
            }

            /*
             * ----------------------------------------------------------
             * PhonePe Response
             * ----------------------------------------------------------
             */
            $data = $response->json();
            
            return response()->json([
                'success' => true,
                'message' => 'Payment initiated successfully.',
                'merchantOrderId' => $merchantOrderId,
                'phonepeOrderId' => $data['orderId'] ?? null,
                'state' => $data['state'] ?? null,
                'expireAt' => $data['expireAt'] ?? null,
                'redirectUrl' => $data['redirectUrl'] ?? null,
            ]);
            
        } catch (\Throwable $e) {


            /*
             * ----------------------------------------------------------
             * Exception Handling
             * ----------------------------------------------------------
             */

            Log::error('PhonePe Payment Exception', [

                'message' =>
                    $e->getMessage(),

                'file' =>
                    $e->getFile(),

                'line' =>
                    $e->getLine(),

            ]);


            return response()->json([

                'success' =>
                    false,

                'message' =>
                    'Something went wrong while initiating payment.',

            ], 500);
        }
    }

    /*public function initiatePayment(Request $request)
    {
        $user = Auth::guard('sanctum')->user();

        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated.',
            ], 401);
        }

        $userId = $user->id;
        $request->validate([
            'amount' => [
                'required',
                'numeric',
                'min:1',
            ],

            'phone' => [
                'nullable',
                'string',
                'max:20',
            ],
            
        ]);

        try {
            
            $merchantOrderId =
                'EVAH-' .
                strtoupper(Str::random(20));

            $paymentamount = $request->amount;
            $amountInPaisa = (int) (round($paymentamount) * 100);
            $accessToken = $this->getAccessToken();
            
            /*
             * ----------------------------------------------------------
             * Payment Request Body
             * ----------------------------------------------------------
             */

           /* $body = [
                'merchantOrderId' =>
                    $merchantOrderId,
                'amount' =>
                    $amountInPaisa,
                'expireAfter' =>
                    1200,
                
                'paymentFlow' => [
                    'type' => 'PG_CHECKOUT',
                
                    'paymentModeConfig' => [
                        'enabledPaymentModes' => [
                            [
                                'type' => 'CARD',
                            ],
                        ],
                    ],
                    'merchantUrls' => [
                        'redirectUrl' => route('phonepe.callback', [
                            'merchantOrderId' => $merchantOrderId,
                        ]),
                    ],
                ],

                'disablePaymentRetry' =>
                    true,
                'metaInfo' => [
                    'udf1' =>
                        'SPAY',
                    'udf2' =>
                        $merchantOrderId,
                ],
            ];

            /*
             * ----------------------------------------------------------
             * Optional Phone Number Prefill
             * ----------------------------------------------------------
             */
           /* if ($request->filled('phone')) {
                $body['prefillUserLoginDetails'] = [
                    'phoneNumber' =>
                        $request->phone,
                ];
            }
            /*
             * ----------------------------------------------------------
             * Call PhonePe Create Payment API
             * ----------------------------------------------------------
             */

          /*  $response = Http::withHeaders([
                'Content-Type' =>
                    'application/json',
                'Authorization' =>
                    'O-Bearer ' . $accessToken,

            ])
                ->timeout(30)
                ->post(
                    $this->baseUrl .
                    '/checkout/v2/pay',
                   $body
                );

            /*
             * ----------------------------------------------------------
             * Log Response
             * ----------------------------------------------------------
             */

            /*Log::info('PhonePe Initiate Payment', [
                'merchantOrderId' =>
                    $merchantOrderId,
                'status' =>
                    $response->status(),
                'response' =>
                    $response->json(),
            ]);

            /*
             * ----------------------------------------------------------
             * Handle Failed Response
             * ----------------------------------------------------------
             */
           /* if (!$response->successful()) {
                return response()->json([
                    'success' =>
                        false,
                    'message' =>
                        'PhonePe payment initiation failed.',
                    'data' =>
                        $response->json(),
                ], $response->status());
            }
            /*
             * ----------------------------------------------------------
             * PhonePe Response
             * ----------------------------------------------------------
             */
            /*$data = $response->json();
            /*
             * ----------------------------------------------------------
             * Update PhonePe Order ID in reports
             * ----------------------------------------------------------
             */
           
           /* return response()->json([
                'success' =>
                    true,
                'message' =>
                    'Payment initiated successfully.',
                'merchantOrderId' =>
                    $merchantOrderId,

                'phonepeOrderId' =>
                    $data['orderId'] ?? null,
                'state' =>
                    $data['state'] ?? null,
                'expireAt' =>
                    $data['expireAt'] ?? null,
                'redirectUrl' =>
                    $data['redirectUrl'] ?? null,
            ]);

        } catch (\Throwable $e) {
            
            Log::error('PhonePe Payment Exception', [
                'message' =>
                    $e->getMessage(),
                'file' =>
                    $e->getFile(),
                'line' =>
                    $e->getLine(),
            ]);

            return response()->json([
                'success' =>
                    false,
                'message' =>
                    'Something went wrong while initiating payment.',

            ], 500);
        }
    }*/

    /*
    |--------------------------------------------------------------------------
    | 3. PhonePe Callback
    |--------------------------------------------------------------------------
    */
  
    public function callback(Request $request)
    {
        Log::info('PhonePe Callback Received', [
            'query' => $request->query(),
            'body' => $request->all(),
        ]);
    
        return response()->view('phonepe.callback', [
            'merchantOrderId' => $request->query('merchantOrderId')
                ?? $request->input('merchantOrderId'),
        ]);
    }
    
    /*
    |--------------------------------------------------------------------------
    | 4. PhonePe Webhook
    |--------------------------------------------------------------------------
    */
    
    public function webhook(Request $request)
    {
        $callbackLogger = \Log::build([
            'driver' => 'single',
            'path' => storage_path('logs/callback/phonepe_vendorpayment.log'),
        ]);

        try {
    
            /*
            |--------------------------------------------------------------------------
            | Get PhonePe Authorization Header
            |--------------------------------------------------------------------------
            */
            $authorizationHeader = $request->header('Authorization');
            if (empty($authorizationHeader)) {
     
                $callbackLogger->warning('PhonePe Webhook: Authorization header missing');
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized',
                ], 401);
            }
    
            /*
            |--------------------------------------------------------------------------
            | Generate Expected SHA256 Authorization
            |--------------------------------------------------------------------------
            |
            | PhonePe SHA authentication:
            |
            | SHA256(username:password)
            |
            */
            $username = env('PHONEPE_WEBHOOK_USERNAME');
            $password = env('PHONEPE_WEBHOOK_PASSWORD');
    
            if (empty($username) || empty($password)) {
                $callbackLogger->error('PhonePe Webhook: Credentials not configured');
                return response()->json([
                    'success' => false,
                    'message' => 'Webhook configuration error',
                ], 500);
            }
    
            $expectedAuthorization = hash(
                'sha256',
                $username . ':' . $password
            );
    
            /*
            |--------------------------------------------------------------------------
            | Verify Authorization
            |--------------------------------------------------------------------------
            */
    
            if (!hash_equals(
                $expectedAuthorization,
                $authorizationHeader
            )) {
    
                $callbackLogger->warning('PhonePe Webhook: Invalid Authorization');
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized',
                ], 401);
            }
    
            /*
            |--------------------------------------------------------------------------
            | Get Raw Webhook Payload
            |--------------------------------------------------------------------------
            */
             $payload = $request->all();
            /*
            |--------------------------------------------------------------------------
            | Log Webhook
            |--------------------------------------------------------------------------
            */
            $callbackLogger->info('PhonePe Webhook Received', [
                'event' => $payload['event'] ?? null,
                'payload' => $payload['payload'] ?? null,
            ]);
    
            /*
            |--------------------------------------------------------------------------
            | Validate Event
            |--------------------------------------------------------------------------
            */
            $event = $payload['event'] ?? null;
            if (empty($event)) 
                {
                    $callbackLogger->warning('PhonePe Webhook: Event missing');
                    return response()->json([
                    'success' => false,
                    'message' => 'Event missing',
                ], 400);
            }
            /*
            |--------------------------------------------------------------------------
            | Get Payment Payload
            |--------------------------------------------------------------------------
            */
            $paymentPayload = $payload['payload'] ?? [];
            if (empty($paymentPayload)) {
                $callbackLogger->warning('PhonePe Webhook: Payload missing');
                return response()->json([
                    'success' => false,
                    'message' => 'Payload missing',
                ], 400);
            }
            
            $merchantOrderId = $paymentPayload['merchantOrderId'] ?? null;
            $state = strtoupper($paymentPayload['state'] ?? ''
            );
            $phonePeOrderId = $paymentPayload['orderId'] ?? null;
            $amount = $paymentPayload['amount'] ?? null;
            $transactionId =  $paymentPayload['paymentDetails'][0]['transactionId'] ?? null;
    
            /*
            |--------------------------------------------------------------------------
            | Validate Merchant Order ID
            |--------------------------------------------------------------------------
            */
    
            if (empty($merchantOrderId)) {
                $callbackLogger->warning('PhonePe Webhook: Merchant Order ID missing', [
                    'event' => $event,
                ]);
                return response()->json([
                    'success' => false,
                    'message' => 'Merchant Order ID missing',
                ], 400);
            }
    
            /*
            |--------------------------------------------------------------------------
            | Handle Completed Payment
            |--------------------------------------------------------------------------
            */
    
            // if (
            //     $event === 'checkout.order.completed' &&
            //     $state === 'COMPLETED'
            // ) {
    
            //     Log::info('PhonePe Payment Completed Webhook', [
            //         'merchantOrderId' => $merchantOrderId,
            //         'phonePeOrderId' => $phonePeOrderId,
            //         'amount' => $amount,
            //         'state' => $state,
            //     ]);
                
            // // Convert PhonePe COMPLETED state to your report status
            // $status = 'success';
        
            // // Update existing report
            // $report = Report::where('spay_txn_id', $merchantOrderId)
            //     ->first();
        
            // if ($report) {
        
            //     $report->update([
            //         'payment_ref_id' => $transactionId,
            //         'status' => $status,
            //         'remark' => 'Payment success by Webhook',
            //     ]);
        
            // } else {
        
            //     Log::warning('PhonePe Webhook: Report not found', [
            //         'merchantOrderId' => $merchantOrderId,
            //     ]);
            // }

            //     return response()->json([
            //         'success' => true,
            //         'message' => 'Webhook processed successfully',
            //     ], 200);
            // }
            
            
            /*
            |--------------------------------------------------------------------------
            | Handle Completed Payment
            |--------------------------------------------------------------------------
            */
            
            if (
                $event === 'checkout.order.completed' &&
                $state === 'COMPLETED'
            ) {
                
                $callbackLogger->info('PhonePe Payment Completed Webhook', [
                    'merchantOrderId' => $merchantOrderId,
                    'phonePeOrderId' => $phonePeOrderId,
                    'transactionId' => $transactionId,
                    'amount' => $amount,
                    'state' => $state,
                ]);
                $status = 'success';
                $paymentamount = ((float) $amount) / 100;
                return response()->json([
                    'success' => true,
                    'message' => 'Webhook processed successfully',
                ], 200);
            }
    
            /*
            |--------------------------------------------------------------------------
            | Handle Failed Payment
            |--------------------------------------------------------------------------
            */
    
           if (
                $event === 'checkout.order.failed' &&
                $state === 'FAILED'
            ) {
    
                $callbackLogger->warning('PhonePe Payment Failed Webhook', [
                    'merchantOrderId' => $merchantOrderId,
                    'phonePeOrderId' => $phonePeOrderId,
                    'amount' => $amount,
                    'state' => $state,
                ]);
                // Convert PhonePe FAILED state to your report status
                $status = 'failed';
                // Update existing report
                } else {
                    $callbackLogger->warning('PhonePe Webhook: Report not found', [
                        'merchantOrderId' => $merchantOrderId,
                    ]);
                }
               
                return response()->json([
                    'success' => true,
                    'message' => 'Webhook processed successfully',
                ], 200);
            /*
            |--------------------------------------------------------------------------
            | Handle Unknown / Other Events
            |--------------------------------------------------------------------------
            */
            $callbackLogger->info('PhonePe Webhook Event Received', [
                'event' => $event,
                'merchantOrderId' => $merchantOrderId,
                'state' => $state,
            ]);
            /*
            |--------------------------------------------------------------------------
            | Always Acknowledge Valid Webhook
            |--------------------------------------------------------------------------
            */
            return response()->json([
                'success' => true,
                'message' => 'Webhook received',
            ], 200);
    
    
        } catch (\Throwable $e) {
    
            /*
            |--------------------------------------------------------------------------
            | Exception Handling
            |--------------------------------------------------------------------------
            */
            $callbackLogger->error('PhonePe Webhook Exception', [
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Webhook processing failed',
            ], 500);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | 4. Payment Status
    |--------------------------------------------------------------------------
    */
    
   /* public function paymentStatus($merchantOrderId)
    {
        try {
            $accessToken = $this->getAccessToken();
    
            $response = Http::withHeaders([
                'Authorization' => 'O-Bearer ' . $accessToken,
                'Content-Type' => 'application/json',
            ])->get(
                $this->baseUrl .
                '/checkout/v2/order/' .
                $merchantOrderId .
                '/status'
            );
    
            $data = $response->json();
    
            Log::info('PhonePe Payment Status', [
                'merchantOrderId' => $merchantOrderId,
                'response' => $data,
            ]);
    
            if (!$response->successful()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unable to fetch payment status.',
                    'data' => $data,
                ], $response->status());
            }
    
            $state = strtoupper($data['state'] ?? '');
    
            $paymentStatus = match ($state) {
                'COMPLETED' => 'SUCCESS',
                'FAILED' => 'FAILED',
                default => 'PENDING',
            };
    
            return response()->json([
                'success' => true,
                'merchantOrderId' => $merchantOrderId,
                'payment_status' => $paymentStatus,
                'state' => $state,
                'data' => $data,
            ]);
    
        } catch (\Throwable $e) {
    
            Log::error('PhonePe Payment Status Error', [
                'merchantOrderId' => $merchantOrderId,
                'error' => $e->getMessage(),
            ]);
    
            return response()->json([
                'success' => false,
                'message' => 'Payment status check failed.',
            ], 500);
        }
    }*/
}