<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Exception;

class AirpayController extends Controller
{
    protected $merchant_id;
    protected $username;
    protected $password;
    protected $client_id;
    protected $client_secret;
    protected $secretKey;
    protected $secret;


    private function buildLog($message, $data = [])
    {
        $logFile = storage_path('logs/build.log');
    
        $logMessage = "\n"
            . "====================================================\n"
            . date('Y-m-d H:i:s') . "\n"
            . $message . "\n";
    
        if (!empty($data)) {
            $logMessage .= json_encode(
                $data,
                JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
            ) . "\n";
        }
    
        $logMessage .= "====================================================\n";
    
        file_put_contents(
            $logFile,
            $logMessage,
            FILE_APPEND | LOCK_EX
        );
    }
    
    private function setAirpayCredentials(Request $request): void
    {
        $mid = $request->input('mid');
        
    // --- ADD THIS FALLBACK BLOCK ---
    if (empty($mid)) {
        $this->merchant_id   = "360909";
        $this->username      = "hKpPkBq6uj";
        $this->password      = "g9QvyryE";
        $this->client_id     = "zkxsJ9";
        $this->client_secret = "c1e481dafa257757b5e48cc65bf62a67";
        $this->secretKey     = "0c9f97f825ac69bffb4d513e5b191f43";
        $this->secret        = "zR6cGGCjq998eXRK"; // Use the correct secret here
        return;
    }
    // -------------------------------

    $this->buildLog('Airpay MID received =====', ['mid' => $mid]);

    if (empty($mid)) {
        throw new Exception('Credentials are missing. Please provide mid.');
    }
        
        $this->buildLog('Airpay MID received =====', [
            'mid' => $mid
        ]);

        if (empty($mid)) {
            throw new Exception('Credentials are missing. Please provide mid.');
        }

        // mid can be JSON string or array
        if (is_string($mid)) {
            $data = json_decode($mid, true);
        } elseif (is_array($mid)) {
            $data = $mid;
        } else {
            $data = null;
        }

        if (!is_array($data)) {
            throw new Exception('Invalid credentials format in mid.');
        }

        // Required credentials
        $requiredFields = [
            'merchant_id',
            'username',
            'password',
            'client_id',
            'client_secret',
            'secretKey',
            'secret'
        ];

        foreach ($requiredFields as $field) {
            if (!isset($data[$field]) || $data[$field] === '') {
                throw new Exception(
                    "Missing credential: {$field}"
                );
            }
        }

        // Assign dynamic credentials
        $this->merchant_id   = $data['merchant_id'];
        $this->username      = $data['username'];
        $this->password      = $data['password'];
        $this->client_id     = $data['client_id'];
        $this->client_secret = $data['client_secret'];
        $this->secretKey     = $data['secretKey'];
        $this->secret        = $data['secret'];
    }


    // =========================================================
    // GET ACCESS TOKEN
    // =========================================================

    public function getAccessToken()
    {
        try {

            $data = [
                'client_id'     => $this->client_id,
                'client_secret' => $this->client_secret,
                'merchant_id'   => $this->merchant_id,
                'grant_type'    => 'client_credentials'
            ];

            // Encrypt data
            $encdata = $this->encrypt(
                json_encode($data),
                $this->secretKey
            );

            // Generate checksum
            $checksum = $this->checksum($data);

            $payload = [
                'merchant_id' => $this->merchant_id,
                'encdata'     => $encdata,
                'checksum'    => $checksum
            ];

            $curl = curl_init();

            curl_setopt_array($curl, [
                CURLOPT_URL            => 'https://kraken.airpay.co.in/airpay/pay/v4/api/oauth2/',
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CUSTOMREQUEST  => 'POST',
                CURLOPT_POSTFIELDS     => http_build_query($payload),
                CURLOPT_HTTPHEADER     => [
                    'Content-Type: application/x-www-form-urlencoded'
                ],
                CURLOPT_TIMEOUT        => 30,
                CURLOPT_CONNECTTIMEOUT => 15,
            ]);

            $result = curl_exec($curl);

            $curlError = curl_error($curl);
            $httpCode  = curl_getinfo($curl, CURLINFO_HTTP_CODE);

            curl_close($curl);

            // CURL error
            if ($curlError) {
                return response()->json([
                    'status'      => 'error',
                    'status_code' => 500,
                    'message'     => 'Failed to connect to token API',
                    'error'       => $curlError
                ], 500);
            }

            if (!$result) {
                return response()->json([
                    'status'      => 'error',
                    'status_code' => 500,
                    'message'     => 'Empty response from token API'
                ], 500);
            }

            $responseData = json_decode($result, true);

            if (!is_array($responseData)) {
                return response()->json([
                    'status'      => 'error',
                    'status_code' => 400,
                    'message'     => 'Invalid JSON response from token API',
                    'http_code'   => $httpCode,
                    'raw_response' => $result
                ], 400);
            }

            if (!isset($responseData['response'])) {
                return response()->json([
                    'status'      => 'error',
                    'status_code' => 400,
                    'message'     => 'Token response field missing',
                    'http_code'   => $httpCode,
                    'response'    => $responseData
                ], 400);
            }

            // Decrypt Airpay response
            $accessTokenData = $this->decrypt(
                $responseData['response'],
                $this->secretKey
            );

            if ($accessTokenData === false || $accessTokenData === null) {
                return response()->json([
                    'status'      => 'error',
                    'status_code' => 400,
                    'message'     => 'Unable to decrypt token response'
                ], 400);
            }

            $resp = json_decode($accessTokenData, true);

            if (
                isset($resp['data']['access_token']) &&
                !empty($resp['data']['access_token'])
            ) {
                return $resp['data']['access_token'];
            }

            return response()->json([
                'status'      => 'error',
                'status_code' => 400,
                'message'     => 'Failed to get access token',
                'response'    => $resp
            ], 400);

        } catch (Exception $e) {

            return response()->json([
                'status'      => 'error',
                'status_code' => 500,
                'message'     => $e->getMessage()
            ], 500);
        }
    }


    // =========================================================
    // GENERATE QR
    // =========================================================

    public function generateQR(Request $request)
    {
        try {

            // =====================================================
            // STEP 1: LOAD DYNAMIC AIRPAY CREDENTIALS
            // =====================================================

            $this->setAirpayCredentials($request);


            // =====================================================
            // STEP 2: VALIDATE REQUEST DATA
            // =====================================================

            $postedData = $request->all();

            $dynamicFields = [
                'orderid',
                'amount',
                'buyer_email',
                'buyer_phone'
            ];

            foreach ($dynamicFields as $field) {

                if (
                    !isset($postedData[$field]) ||
                    $postedData[$field] === ''
                ) {
                    return response()->json([
                        'status'      => 'error',
                        'status_code' => 400,
                        'message'     => "Missing required field: {$field}"
                    ], 400);
                }
            }


            // =====================================================
            // STEP 3: GET AIRPAY ACCESS TOKEN
            // =====================================================

            $accessToken = $this->getAccessToken();

            if (!is_string($accessToken)) {
                return $accessToken;
            }


            // =====================================================
            // STEP 4: PREPARE QR DATA
            // =====================================================

            $data = [
                'orderid'          => $postedData['orderid'],
                'amount'           => $postedData['amount'],
                    // 'amount'           => '10.00',
                'buyer_email'      => $postedData['buyer_email'],
                'buyer_phone'      => $postedData['buyer_phone'],
                'call_type'        => 'upiqr',

                // Merchant domain
                'mer_dom'          => base64_encode(
                    'https://evahfragrance.com'
                ),

                'customer_consent' => 'Y'
            ];


            // =====================================================
            // STEP 5: GENERATE PRIVATE KEY
            // =====================================================

            $privatekey = hash(
                'sha256',
                $this->client_secret .
                '@' .
                $this->username .
                ':|:' .
                $this->password
            );


            // =====================================================
            // STEP 6: ENCRYPT DATA
            // =====================================================

            $encdata = $this->encrypt(
                json_encode($data),
                $this->secretKey
            );


            // =====================================================
            // STEP 7: GENERATE CHECKSUM
            // =====================================================

            $checksum = $this->checksum($data);


            // =====================================================
            // STEP 8: PREPARE AIRPAY PAYLOAD
            // =====================================================

            $payload = [
                'merchant_id' => $this->merchant_id,
                'encdata'     => $encdata,
                'checksum'    => $checksum,
                'privatekey'  => $privatekey
            ];


            // =====================================================
            // STEP 9: AIRPAY GENERATE ORDER API
            // =====================================================

            $url =
                'https://kraken.airpay.co.in/airpay/pay/v4/api/generateorder/?token='
                . $accessToken;


            $curl = curl_init();

            curl_setopt_array($curl, [
                CURLOPT_URL            => $url,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CUSTOMREQUEST  => 'POST',
                CURLOPT_POSTFIELDS     => http_build_query($payload),
                CURLOPT_HTTPHEADER     => [
                    'Content-Type: application/x-www-form-urlencoded'
                ],
                CURLOPT_TIMEOUT        => 30,
                CURLOPT_CONNECTTIMEOUT => 15,
            ]);

            $result = curl_exec($curl);

            $curlError = curl_error($curl);
            $httpCode  = curl_getinfo($curl, CURLINFO_HTTP_CODE);

            curl_close($curl);


            // =====================================================
            // STEP 10: CURL ERROR
            // =====================================================

            if ($curlError) {

                return response()->json([
                    'status'      => 'error',
                    'status_code' => 500,
                    'message'     => 'CURL Error',
                    'error'       => $curlError
                ], 500);
            }


            if (!$result) {

                return response()->json([
                    'status'      => 'error',
                    'status_code' => 500,
                    'message'     => 'Empty response from Airpay'
                ], 500);
            }


            // =====================================================
            // STEP 11: DECODE AIRPAY RESPONSE
            // =====================================================

            $response = json_decode($result, true);

            if (!is_array($response)) {

                return response()->json([
                    'status'      => 'error',
                    'status_code' => 400,
                    'message'     => 'Invalid JSON response',
                    'http_code'   => $httpCode,
                    'raw_response' => $result
                ], 400);
            }


            if (!isset($response['response'])) {

                return response()->json([
                    'status'      => 'error',
                    'status_code' => 400,
                    'message'     => 'Invalid QR response',
                    'http_code'   => $httpCode,
                    'raw_response' => $response
                ], 400);
            }


            // =====================================================
            // STEP 12: DECRYPT AIRPAY RESPONSE
            // =====================================================

            $decrypted = $this->decrypt(
                $response['response'],
                $this->secretKey
            );

            if ($decrypted === false || $decrypted === null) {

                return response()->json([
                    'status'      => 'error',
                    'status_code' => 400,
                    'message'     => 'Unable to decrypt QR response'
                ], 400);
            }


            $decodedResponse = json_decode(
                $decrypted,
                true
            );


            if (!is_array($decodedResponse)) {

                return response()->json([
                    'status'      => 'error',
                    'status_code' => 400,
                    'message'     => 'Invalid decrypted response',
                    'raw_response' => $decrypted
                ], 400);
            }


            // =====================================================
            // STEP 13: FINAL RESPONSE
            // =====================================================

            return response()->json([
                'response' => $decodedResponse
            ]);

        } catch (Exception $e) {

            return response()->json([
                'status'      => 'error',
                'status_code' => 500,
                'message'     => 'Exception: ' . $e->getMessage()
            ], 500);
        }
    }


    // =========================================================
    // CHECK TRANSACTION STATUS
    // =========================================================

    public function checkStatus(Request $request)
    {
        try {

            // =====================================================
            // STEP 1: LOAD DYNAMIC AIRPAY CREDENTIALS
            // =====================================================

            $this->setAirpayCredentials($request);


            // =====================================================
            // STEP 2: VALIDATE TRANSACTION ID
            // =====================================================

            $ap_transactionid = $request->input(
                'ap_transactionid'
            );

            if (empty($ap_transactionid)) {

                return response()->json([
                    'status'      => 'error',
                    'status_code' => 400,
                    'message'     => 'ap_transactionid is required'
                ], 400);
            }


            // =====================================================
            // STEP 3: GET ACCESS TOKEN
            // =====================================================

            $accessToken = $this->getAccessToken();

            if (!is_string($accessToken)) {
                return $accessToken;
            }


            // =====================================================
            // STEP 4: GENERATE PRIVATE KEY
            // =====================================================

            $privatekey = hash(
                'sha256',
                $this->client_secret .
                '@' .
                $this->username .
                ':|:' .
                $this->password
            );


            // =====================================================
            // STEP 5: STATUS DATA
            // =====================================================

            $statusData = [
                'merchant_id'      => $this->merchant_id,
                'ap_transactionid' => $ap_transactionid
            ];


            // =====================================================
            // STEP 6: ENCRYPT STATUS DATA
            // =====================================================

            $encdata = $this->encrypt(
                json_encode($statusData),
                $this->secretKey
            );


            // =====================================================
            // STEP 7: CHECKSUM
            // =====================================================

            $checksum = $this->checksum(
                $statusData
            );


            // =====================================================
            // STEP 8: STATUS PAYLOAD
            // =====================================================

            $statusPayload = [
                'merchant_id' => $this->merchant_id,
                'encdata'     => $encdata,
                'checksum'    => $checksum,
                'privatekey'  => $privatekey
            ];


            // =====================================================
            // STEP 9: AIRPAY VERIFY API
            // =====================================================

            $url =
                'https://kraken.airpay.co.in/airpay/pay/v4/api/verify/?token='
                . $accessToken;


            $curl = curl_init();

            curl_setopt_array($curl, [
                CURLOPT_URL            => $url,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => http_build_query(
                    $statusPayload
                ),
                CURLOPT_HTTPHEADER     => [
                    'Content-Type: application/x-www-form-urlencoded'
                ],
                CURLOPT_TIMEOUT        => 30,
                CURLOPT_CONNECTTIMEOUT => 15,
            ]);


            $statusResponse = curl_exec($curl);

            $curlError = curl_error($curl);
            $httpCode  = curl_getinfo(
                $curl,
                CURLINFO_HTTP_CODE
            );

            curl_close($curl);


            // =====================================================
            // STEP 10: CURL ERROR
            // =====================================================

            if ($curlError) {

                return response()->json([
                    'status'      => 'error',
                    'status_code' => 500,
                    'message'     => 'Curl Error',
                    'error'       => $curlError
                ], 500);
            }


            // =====================================================
            // STEP 11: HTTP ERROR
            // =====================================================

            if ($httpCode != 200) {

                return response()->json([
                    'status'      => 'error',
                    'status_code' => 400,
                    'message'     => 'API failed',
                    'http_code'   => $httpCode,
                    'raw'         => $statusResponse
                ], 400);
            }


            // =====================================================
            // STEP 12: DECODE RESPONSE
            // =====================================================

            $statusArr = json_decode(
                $statusResponse,
                true
            );


            if (!is_array($statusArr)) {

                return response()->json([
                    'status'      => 'error',
                    'status_code' => 400,
                    'message'     => 'Invalid JSON status response',
                    'raw'         => $statusResponse
                ], 400);
            }


            if (!isset($statusArr['response'])) {

                return response()->json([
                    'status'      => 'error',
                    'status_code' => 400,
                    'message'     => 'Invalid status response',
                    'raw'         => $statusArr
                ], 400);
            }


            // =====================================================
            // STEP 13: DECRYPT STATUS RESPONSE
            // =====================================================

            $finalDecrypted = $this->decrypt(
                $statusArr['response'],
                $this->secretKey
            );


            if ($finalDecrypted === false || $finalDecrypted === null) {

                return response()->json([
                    'status'      => 'error',
                    'status_code' => 400,
                    'message'     => 'Unable to decrypt status response'
                ], 400);
            }


            $finalResponse = json_decode(
                $finalDecrypted,
                true
            );


            if (!is_array($finalResponse)) {

                return response()->json([
                    'status'      => 'error',
                    'status_code' => 400,
                    'message'     => 'Invalid decrypted status response',
                    'raw_response' => $finalDecrypted
                ], 400);
            }


            // =====================================================
            // STEP 14: FINAL RESPONSE
            // =====================================================

            return response()->json([
                'response' => $finalResponse
            ]);

        } catch (Exception $e) {

            return response()->json([
                'status'      => 'error',
                'status_code' => 500,
                'message'     => 'Exception: ' . $e->getMessage()
            ], 500);
        }
    }


    // =========================================================
    // ENCRYPT
    // =========================================================

    private function encrypt($data, $encryptionkey)
    {

        $iv = bin2hex(
            openssl_random_pseudo_bytes(8)
        );

        $raw = openssl_encrypt(
            $data,
            'AES-256-CBC',
            $encryptionkey,
            OPENSSL_RAW_DATA,
            $iv
        );

        return $iv . base64_encode($raw);
    }


    // =========================================================
    // DECRYPT
    // =========================================================

    private function decrypt($response, $encryptionkey)
    {
        if (empty($response)) {
            return false;
        }

        // First 16 characters are IV
        $iv = substr(
            $response,
            0,
            16
        );

        // Remaining characters are encrypted data
        $encryptedData = substr(
            $response,
            16
        );

        return openssl_decrypt(
            base64_decode($encryptedData),
            'AES-256-CBC',
            $encryptionkey,
            OPENSSL_RAW_DATA,
            $iv
        );
    }


    // =========================================================
    // CHECKSUM
    // =========================================================

    private function checksum($data)
    {
        ksort($data);

        $checksumdata = '';

        foreach ($data as $value) {
            $checksumdata .= $value;
        }

        return hash(
            'sha256',
            $checksumdata . date('Y-m-d')
        );
    }
    
    
    
    
}



// class AirpayController extends Controller
    
// {
//     // protected $merchant_id;
//     // protected $username;
//     // protected $password;
//     // protected $client_id;
//     // protected $client_secret;
//     // protected $secretKey;
//     // protected $secret;
    
//     // yes bank
//     protected $merchant_id   = "360909";
//     protected $username      = "hKpPkBq6uj";
//     protected $password      = "g9QvyryE";
//     protected $client_id     = "zkxsJ9";
//     protected $client_secret = "c1e481dafa257757b5e48cc65bf62a67";
//     protected $secretKey     = "0c9f97f825ac69bffb4d513e5b191f43";
//     protected $secret        = "c1e481dafa257757b5e48cc65bf62a67";
    


    
    
//     public function __construct(Request $request)
//     {
//         $individualIdentifier = $request->input('individualIdentifier');

//         if ($individualIdentifier) {
            
//             $data = json_decode($individualIdentifier, true);

//             $this->merchant_id   = $data['merchant_id'] ?? null;
//             $this->username      = $data['username'] ?? null;
//             $this->password      = $data['password'] ?? null;
//             $this->client_id     = $data['client_id'] ?? null;
//             $this->client_secret = $data['client_secret'] ?? null;
//             $this->secretKey     = $data['secretKey'] ?? null;
//             $this->secret        = $data['secret'] ?? null;
//         }
//     }

//     // =========================
//     // GET ACCESS TOKEN
//     // =========================
//     public function getAccessToken()
//     {
//         $data = [
//             'client_id'     => $this->client_id,
//             'client_secret' => $this->client_secret,
//             'merchant_id'   => $this->merchant_id,
//             'grant_type'    => 'client_credentials'
//         ];

//         $encdata  = $this->encrypt(json_encode($data), $this->secretKey);
//         $checksum = $this->checksum($data);

//         $payload = [
//             'merchant_id' => $this->merchant_id,
//             'encdata'     => $encdata,
//             'checksum'    => $checksum
//         ];
        

//         $curl = curl_init();
//         curl_setopt_array($curl, [
//             CURLOPT_URL => 'https://kraken.airpay.co.in/airpay/pay/v4/api/oauth2/',
//             CURLOPT_RETURNTRANSFER => true,
//             CURLOPT_CUSTOMREQUEST  => 'POST',
//             CURLOPT_POSTFIELDS     => $payload
//         ]);

//         $result = curl_exec($curl);
//         curl_close($curl);

//         if (!$result) {
//             return response()->json([
//                 'status' => 'error',
//                 'message' => 'Failed to connect to Airpay token API'
//             ], 500);
//         }

//         $response = json_decode($result)->response ?? null;

//         $access_token_data = $this->decrypt($response, $this->secretKey);
//         $resp = json_decode($access_token_data, true);

//         if (isset($resp['data']['access_token'])) {
//             return $resp['data']['access_token'];
//         }

//         return response()->json([
//             'status' => 'error',
//             'message' => 'Failed to get token',
//             'response' => $resp
//         ], 400);
//     }

//     // =========================
//     // GENERATE QR
//     // =========================
//     public function generateQR(Request $request)
//     {
//         // dd('hello');
//         try {
  
//             $postedData = $request->all();

//             $dynamicFields = ['orderid', 'amount', 'buyer_email', 'buyer_phone'];

//             foreach ($dynamicFields as $field) {
//                 if (empty($postedData[$field])) {
//                     return response()->json([
//                         'status' => 'error',
//                         'status_code' => 400,
//                         'message' => "Missing required field: $field"
//                     ], 400);
//                 }
//             }

//             $access_token = $this->getAccessToken();

//             if (!is_string($access_token)) {
//                 return $access_token;
//             }

//             $data = [
//                 'orderid' => $postedData['orderid'],
//                 'amount' => $postedData['amount'],
//                 'buyer_email' => $postedData['buyer_email'],
//                 'buyer_phone' => $postedData['buyer_phone'],
//                 'call_type' => 'upiqr',
//                 // 'mer_dom' => base64_encode("https://omishajewels.com"),
//                 'mer_dom' => base64_encode("https://evahfragrance.com"),
//                 'customer_consent' => 'Y'
//             ];

//             $privatekey = hash('sha256', $this->secret . '@' . $this->username . ':|:' . $this->password);

//             $encdata  = $this->encrypt(json_encode($data), $this->secretKey);
//             $checksum = $this->checksum($data);

//             $payload = [
//                 'merchant_id' => $this->merchant_id,
//                 'encdata'     => $encdata,
//                 'checksum'    => $checksum,
//                 'privatekey'  => $privatekey
//             ];

//             $url = "https://kraken.airpay.co.in/airpay/pay/v4/api/generateorder/?token=" . $access_token;

//             $curl = curl_init();
//             curl_setopt_array($curl, [
//                 CURLOPT_URL => $url,
//                 CURLOPT_RETURNTRANSFER => true,
//                 CURLOPT_CUSTOMREQUEST => 'POST',
//                 CURLOPT_POSTFIELDS => $payload,
//                 CURLOPT_TIMEOUT => 30
//             ]);

//             $result = curl_exec($curl);
//             $curlError = curl_error($curl);
//             curl_close($curl);

//             if ($curlError) {
//                 return response()->json([
//                     'status' => 'error',
//                     'status_code' => 500,
//                     'message' => 'CURL Error: ' . $curlError
//                 ], 500);
//             }

//             $response = json_decode($result, true);

//             if (!isset($response['response'])) {
//                 return response()->json([
//                     'status' => 'error',
//                     'status_code' => 400,
//                     'message' => 'Invalid QR response from Airpay',
//                     'raw_response' => $result
//                 ], 400);
//             }

//             $decrypted = $this->decrypt($response['response'], $this->secretKey);
//             $decodedResponse = json_decode($decrypted, true);

//             return response()->json([
//                 'response' => $decodedResponse
//             ]);

//         } catch (Exception $e) {

//             return response()->json([
//                 'status' => 'error',
//                 'status_code' => 500,
//                 'message' => 'Exception: ' . $e->getMessage()
//             ], 500);
//         }
//     }

//     // =========================
//     // HELPER FUNCTIONS
//     // =========================

//     private function encrypt($data, $encryptionkey)
//     {
//         $iv = bin2hex(openssl_random_pseudo_bytes(8));
//         $raw = openssl_encrypt($data, 'AES-256-CBC', $encryptionkey, OPENSSL_RAW_DATA, $iv);
//         return $iv . base64_encode($raw);
//     }

//     private function decrypt($response, $encryptionkey)
//     {
//         $iv = substr($response, 0, 16);
//         $encryptedData = substr($response, 16);
//         return openssl_decrypt(base64_decode($encryptedData), 'AES-256-CBC', $encryptionkey, OPENSSL_RAW_DATA, $iv);
//     }

//     private function checksum($data)
//     {
//         ksort($data);
//         $checksumdata = '';
//         foreach ($data as $value) {
//             $checksumdata .= $value;
//         }
//         return hash('SHA256', $checksumdata . date('Y-m-d'));
//     }
    
//     public function checkStatus(Request $request)
//     {
//         // STEP 1: Get Token
//         // dd($request->all());
//         $accessToken = $this->getAccessToken();
//       dump($accessToken);
//         if (!is_string($accessToken)) {
//             return $accessToken;
//         }
    
//         // STEP 2: Generate private key
//         $privatekey = hash(
//             'SHA256',
//             $this->secret . '@' . $this->username . ':|:' . $this->password
//         );
    
//         $ap_transactionid = $request->ap_transactionid;
//     dump($ap_transactionid);
//         $statusData = [
//             'merchant_id'      => $this->merchant_id,
//             'ap_transactionid' => $ap_transactionid,
//         ];
    
//         $statusPayload = [
//             'merchant_id' => $this->merchant_id,
//             'encdata'     => $this->encrypt(json_encode($statusData), $this->secretKey),
//             'checksum'    => $this->checksum($statusData),
//             'privatekey'  => $privatekey
//         ];
    
//         $url = "https://kraken.airpay.co.in/airpay/pay/v4/api/verify/?token=" . $accessToken;
    
//         $ch = curl_init();
    
//         curl_setopt_array($ch, [
//             CURLOPT_URL => $url,
//             CURLOPT_RETURNTRANSFER => true,
//             CURLOPT_POST => true,
//             CURLOPT_POSTFIELDS => http_build_query($statusPayload),
//             CURLOPT_HTTPHEADER => [
//                 "Content-Type: application/x-www-form-urlencoded"
//             ],
//             CURLOPT_TIMEOUT => 30,
//         ]);
    
//         $statusResponse = curl_exec($ch);
    
//         if (curl_errno($ch)) {
//             $error = curl_error($ch);
//             curl_close($ch);
    
//             return response()->json([
//                 'status' => 'error',
//                 'message' => 'Curl Error',
//                 'error' => $error
//             ], 500);
//         }
    
//         $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
//         curl_close($ch);
    
//         if ($httpCode != 200) {
//             return response()->json([
//                 'status' => 'error',
//                 'message' => 'Airpay API failed',
//                 'http_code' => $httpCode,
//                 'raw' => $statusResponse
//             ], 400);
//         }
    
//         $statusArr = json_decode($statusResponse, true);
    
//         if (!isset($statusArr['response'])) {
//             return response()->json([
//                 'status' => 'error',
//                 'message' => 'Invalid status response',
//                 'raw' => $statusResponse
//             ], 400);
//         }
    
//         $finalDecrypted = $this->decrypt($statusArr['response'], $this->secretKey);
//         $finalResponse  = json_decode($finalDecrypted, true);
    
//         return response()->json([
//             'response' => $finalResponse
//         ]);
//     }

// }


