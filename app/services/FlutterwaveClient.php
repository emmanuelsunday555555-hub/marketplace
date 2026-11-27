<?php
// The ONLY place the site talks to Flutterwave (v3). The secret key is used here and nowhere else,
// and always on the server, never in the browser.

class FlutterwaveClient
{
    // Looks like a real Flutterwave secret key (and not the placeholder text)?
    public static function isConfigured(): bool
    {
        return preg_match('/^FLWSECK(_TEST)?-[A-Za-z0-9._-]{10,}$/', FLW_SECRET_KEY) === 1;
    }

    // Test keys start with FLWSECK_TEST-, live keys with FLWSECK-
    public static function isTestKey(): bool
    {
        return strpos(FLW_SECRET_KEY, 'FLWSECK_TEST-') === 0;
    }

    // Sends one request. $path is like '/banks/NG'.
    // Returns ['ok' => bool, 'http' => int, 'errno' => int, 'data' => array|null, 'error' => string|null]
    public static function request(string $method, string $path, ?array $body = null): array
    {
        if (!self::isConfigured()) {
            return self::fail(0, 0, 'The Flutterwave secret key in config.php is missing or not valid.');
        }
        if (!function_exists('curl_init')) {
            return self::fail(0, 0, 'The PHP cURL extension is not enabled.');
        }

        $headers = [
            'Authorization: Bearer ' . FLW_SECRET_KEY,
            'Accept: application/json',
        ];

        $ch      = curl_init(FLW_API_BASE . $path);
        $options = [
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true, // never switch these off: they stop anyone impersonating Flutterwave
            CURLOPT_SSL_VERIFYHOST => 2,
        ];

        if ($body !== null) {
            $headers[]                   = 'Content-Type: application/json';
            $options[CURLOPT_POSTFIELDS] = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }

        $options[CURLOPT_HTTPHEADER] = $headers;
        curl_setopt_array($ch, $options);

        $raw   = curl_exec($ch);
        $http  = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $errno = curl_errno($ch);
        $error = curl_error($ch);

        if ($raw === false) {
            error_log('Flutterwave request failed (cURL ' . $errno . '): ' . $error);
            return self::fail($http, $errno, 'Could not reach Flutterwave (cURL error ' . $errno . '): ' . $error);
        }

        $data = json_decode((string) $raw, true);

        if (!is_array($data)) {
            error_log('Flutterwave returned a non-JSON answer (HTTP ' . $http . ')');
            return self::fail($http, 0, 'Flutterwave sent an unexpected answer (HTTP ' . $http . ').');
        }

        $ok = ($http >= 200 && $http < 300 && ($data['status'] ?? '') === 'success');

        return [
            'ok'    => $ok,
            'http'  => $http,
            'errno' => 0,
            'data'  => $data,
            'error' => $ok ? null : (string) ($data['message'] ?? 'The request failed (HTTP ' . $http . ').'),
        ];
    }

    private static function fail(int $http, int $errno, string $message): array
    {
        return ['ok' => false, 'http' => $http, 'errno' => $errno, 'data' => null, 'error' => $message];
    }

    // ---- Used in the next parts (not tested yet) ----

    // Creates a hosted payment page. On success, $result['data']['data']['link'] is where to send the customer.
    public static function initialize(array $payload): array
    {
        return self::request('POST', '/payments', $payload);
    }

    // Asks Flutterwave what happened to the payment we created with this reference
    public static function verifyByReference(string $txRef): array
    {
        return self::request('GET', '/transactions/verify_by_reference?tx_ref=' . rawurlencode($txRef));
    }
}