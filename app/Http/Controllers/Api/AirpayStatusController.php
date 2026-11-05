<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class AirpayStatusController extends Controller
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

    /**
     * ========================================
     * SET AIRPAY CREDENTIALS
     * ========================================
     */
    private function setAirpayCredentials(Request $request): void
    {
        $mid = $request->input('mid');

        $this->buildLog(
            'Airpay MID received for Status API ===========',
            [
                'mid' => $mid
            ]
        );

        // --- FALLBACK CREDENTIALS ADDED HERE ---
        if (empty($mid)) {
            $this->merchant_id   = "360909";
            $this->username      = "hKpPkBq6uj";
            $this->password      = "g9QvyryE";
            $this->client_id     = "zkxsJ9";
            $this->client_secret = "c1e481dafa257757b5e48cc65bf62a67";
            $this->secretKey     = "0c9f97f825ac69bffb4d513e5b191f43";
            $this->secret        = "zR6cGGCjq998eXRK";
            return;
        }
        // ---------------------------------------

        // mid can be JSON string or array
        if (is_string($mid)) {
            $data = json_decode($mid, true);
        } elseif (is_array($mid)) {
            $data = $mid;
        } else {
            $data = null;
        }

        if (!is_array($data)) {
            throw new \Exception('Invalid credentials format in mid.');
        }

        /**
         * Required credentials
         */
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
                throw new \Exception("Missing credential: {$field}");
            }
        }

        /**
         * Assign credentials
         */
        $this->merchant_id   = $data['merchant_id'];
        $this->username      = $data['username'];
        $this->password      = $data['password'];
        $this->client_id     = $data['client_id'];
        $this->client_secret = $data['client_secret'];
        $this->secretKey     = $data['secretKey'];
        $this->secret        = $data['secret'];
    }

    /**
     * ========================================
     * ENCRYPT
     * ========================================
     */
    private function encrypt($data, $key)
    {
        $iv = bin2hex(openssl_random_pseudo_bytes(8));
        $encrypted = openssl_encrypt($data, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv);
        return $iv . base64_encode($encrypted);
    }

    /**
     * ========================================
     * DECRYPT
     * ========================================
     */
    private function decrypt($response, $key)
    {
        if (empty($response)) { 
            return false; 
        }
        $iv = substr($response, 0, 16);
        $encryptedData = substr($response, 16);

        return openssl_decrypt(
            base64_decode($encryptedData),
            'AES-256-CBC',
            $key,
            OPENSSL_RAW_DATA,
            $iv
        );
    }

    /**
     * ========================================
     * CHECKSUM
     * ========================================
     */
    private function checksum($data)
    {
        ksort($data);
        $string = '';
        foreach ($data as $value) {
            $string .= $value;
        }
        return hash('sha256', $string . date('Y-m-d'));
    }

    /**
     * ========================================
     * STEP 1
     * GET ACCESS TOKEN
     * ========================================
     */
    public function getAccessToken()
    {
        try {
            $data = [
                'client_id'     => $this->client_id,
                'client_secret' => $this->client_secret,
                'merchant_id'   => $this->merchant_id,
                'grant_type'    => 'client_credentials'
            ];

            $payload = [
                'merchant_id' => $this->merchant_id,
                'encdata' => $this->encrypt(json_encode($data), $this->secretKey),
                'checksum' => $this->checksum($data)
            ];

            $ch = curl_init();

            curl_setopt_array($ch, [
                CURLOPT_URL => 'https://kraken.airpay.co.in/airpay/pay/v4/api/oauth2/',
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => http_build_query($payload), // Added http_build_query for safety
                CURLOPT_TIMEOUT => 30,
                CURLOPT_CONNECTTIMEOUT => 15,
            ]);

            $response = curl_exec($ch);

            if (curl_errno($ch)) {
                $error = curl_error($ch);
                curl_close($ch);
                throw new \Exception('Token API connection failed: ' . $error);
            }

            curl_close($ch);

            if (empty($response)) {
                throw new \Exception('Empty response from token API');
            }

            $resp = json_decode($response, true);

            if (!is_array($resp)) {
                throw new \Exception('Invalid JSON response from token API: ' . $response);
            }

            if (!isset($resp['response'])) {
                throw new \Exception('Token API failed: ' . $response);
            }

            $decryptedString = $this->decrypt($resp['response'], $this->secretKey);

            if ($decryptedString === false) {
                throw new \Exception('Unable to decrypt token response');
            }

            $decrypted = json_decode($decryptedString, true);

            if (!isset($decrypted['data']['access_token']) || empty($decrypted['data']['access_token'])) {
                throw new \Exception('Access token not found');
            }

            return $decrypted['data']['access_token'];

        } catch (\Exception $e) {
            throw $e;
        }
    }

    /**
     * ========================================
     * STEP 2
     * CHECK PAYMENT STATUS
     * ========================================
     */
    private function checkPaymentStatus($orderid, $ap_transactionid, $accessToken)
    {
        $privatekey = hash('sha256', $this->secret . '@' . $this->username . ':|:' . $this->password);

        $statusData = [
            'merchant_id' => $this->merchant_id,
        ];

        // 🔥 FIX: Handle both ap_transactionid and orderid
        if (!empty($ap_transactionid)) {
            $statusData['ap_transactionid'] = $ap_transactionid;
        } else {
            $statusData['orderid'] = $orderid;
        }

        $payload = [
            'merchant_id' => $this->merchant_id,
            'encdata' => $this->encrypt(json_encode($statusData), $this->secretKey),
            'checksum' => $this->checksum($statusData),
            'privatekey' => $privatekey
        ];

        $url = 'https://kraken.airpay.co.in/airpay/pay/v4/api/verify/?token=' . $accessToken;

        $ch = curl_init();

        curl_setopt_array($ch, [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query($payload), // Added http_build_query for safety
            CURLOPT_TIMEOUT => 30,
            CURLOPT_CONNECTTIMEOUT => 15,
        ]);

        $response = curl_exec($ch);

        if (curl_errno($ch)) {
            $error = curl_error($ch);
            curl_close($ch);
            throw new \Exception('Status API connection failed: ' . $error);
        }

        curl_close($ch);

        if (empty($response)) {
            throw new \Exception('Empty response from status API');
        }

        $resp = json_decode($response, true);

        if (!is_array($resp)) {
            throw new \Exception('Invalid JSON status response: ' . $response);
        }

        if (!isset($resp['response'])) {
            throw new \Exception('Status API failed: ' . $response);
        }

        $decryptedString = $this->decrypt($resp['response'], $this->secretKey);

        if ($decryptedString === false) {
            throw new \Exception('Unable to decrypt status response');
        }

        return json_decode($decryptedString, true);
    }

    /**
     * ========================================
     * MAIN API
     * ========================================
     */
    public function checkStatus(Request $request)
    {
        try {
            // 🔥 FIX: Accept both orderid and ap_transactionid
            $request->validate([
                'orderid' => 'nullable|string',
                'ap_transactionid' => 'nullable|string'
            ]);

            if (!$request->filled('orderid') && !$request->filled('ap_transactionid')) {
                return response()->json([
                    'status'  => 'error',
                    'message' => 'Either orderid or ap_transactionid is required'
                ], 422);
            }

            $this->setAirpayCredentials($request);

            $orderid = $request->input('orderid');
            $ap_transactionid = $request->input('ap_transactionid');

            $this->buildLog('Airpay Status Check Started', [
                'merchant_id' => $this->merchant_id,
                'orderid' => $orderid,
                'ap_transactionid' => $ap_transactionid
            ]);

            $accessToken = $this->getAccessToken();

            if (!is_string($accessToken)) {
                return response()->json($accessToken);
            }

            $statusResponse = $this->checkPaymentStatus($orderid, $ap_transactionid, $accessToken);

            return response()->json([
                'status'  => 'success',
                'message' => 'Payment status fetched successfully',
                'data'    => $statusResponse
            ]);

        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Validation failed',
                'errors'  => $e->errors()
            ], 422);

        } catch (\Exception $e) {
            return response()->json([
                'status'  => 'error',
                'message' => $e->getMessage()
            ], 500);
        }
    }
}