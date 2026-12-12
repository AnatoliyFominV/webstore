<?php
declare(strict_types=1);

if (!defined('ABSPATH') && !defined('WEBSTORE_STANDALONE_TEST')) {
    exit;
}

/**
 * Strict RS256-only JWT signer and verifier using PHP OpenSSL.
 */
final class WTP_JWT
{
    public static function base64url_encode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    public static function base64url_decode(string $data): ?string
    {
        $remainder = strlen($data) % 4;
        if ($remainder > 0) {
            $data .= str_repeat('=', 4 - $remainder);
        }
        $decoded = base64_decode(strtr($data, '-_', '+/'), true);
        return $decoded === false ? null : $decoded;
    }

    /**
     * Sign a payload array into an RS256 JWT string.
     *
     * @param array<string, mixed> $payload
     */
    public static function sign_rs256(array $payload, string $private_key_pem): string
    {
        $header = [
            'alg' => 'RS256',
            'typ' => 'JWT',
        ];

        $header_b64  = self::base64url_encode((string) json_encode($header, JSON_UNESCAPED_SLASHES));
        $payload_b64 = self::base64url_encode((string) json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        $signing_input = $header_b64 . '.' . $payload_b64;

        $signature = '';
        $ok = openssl_sign($signing_input, $signature, $private_key_pem, OPENSSL_ALGO_SHA256);
        if (!$ok) {
            throw new RuntimeException('Failed to sign JWT with RS256 private key.');
        }

        return $signing_input . '.' . self::base64url_encode($signature);
    }

    /**
     * Strictly verify an RS256 JWT against a PEM public key.
     *
     * Returns ['ok' => true, 'header' => array, 'payload' => array] on success,
     * or ['ok' => false, 'code' => string, 'status' => int, 'message' => string] on failure.
     *
     * @return array<string, mixed>
     */
    public static function verify_rs256(string $jwt, string $public_key_pem): array
    {
        $jwt = trim($jwt);
        if ($jwt === '') {
            return [
                'ok'      => false,
                'code'    => 'empty_jwt',
                'status'  => 400,
                'message' => 'Empty JWT payload.',
            ];
        }

        $parts = explode('.', $jwt);
        if (count($parts) !== 3) {
            return [
                'ok'      => false,
                'code'    => 'malformed_jwt',
                'status'  => 400,
                'message' => 'Malformed JWT structure.',
            ];
        }

        [$header_b64, $payload_b64, $sig_b64] = $parts;

        $header_json  = self::base64url_decode($header_b64);
        $payload_json = self::base64url_decode($payload_b64);
        $signature    = self::base64url_decode($sig_b64);

        if ($header_json === null || $payload_json === null || $signature === null) {
            return [
                'ok'      => false,
                'code'    => 'invalid_base64',
                'status'  => 400,
                'message' => 'Invalid base64url encoding in JWT.',
            ];
        }

        $header  = json_decode($header_json, true);
        $payload = json_decode($payload_json, true);

        if (!is_array($header) || !is_array($payload)) {
            return [
                'ok'      => false,
                'code'    => 'invalid_json',
                'status'  => 400,
                'message' => 'Invalid JSON in JWT header or payload.',
            ];
        }

        // Strict algorithm check: ONLY RS256 is permitted (reject none, HS256, etc.)
        $alg = $header['alg'] ?? null;
        if (!is_string($alg) || $alg !== 'RS256') {
            return [
                'ok'      => false,
                'code'    => 'unsupported_alg',
                'status'  => 401,
                'message' => 'JWT algorithm must be RS256.',
            ];
        }

        if (trim($public_key_pem) === '') {
            return [
                'ok'      => false,
                'code'    => 'missing_public_key',
                'status'  => 500,
                'message' => 'Webhook verification public key is not configured.',
            ];
        }

        $pub_key = openssl_pkey_get_public($public_key_pem);
        if ($pub_key === false) {
            return [
                'ok'      => false,
                'code'    => 'invalid_public_key',
                'status'  => 500,
                'message' => 'Configured webhook public key is invalid.',
            ];
        }

        $signing_input = $header_b64 . '.' . $payload_b64;
        $verified = openssl_verify($signing_input, $signature, $pub_key, OPENSSL_ALGO_SHA256);

        if ($verified !== 1) {
            return [
                'ok'      => false,
                'code'    => 'invalid_signature',
                'status'  => 401,
                'message' => 'JWT RS256 signature verification failed.',
            ];
        }

        return [
            'ok'      => true,
            'header'  => $header,
            'payload' => $payload,
        ];
    }

    /**
     * Generate a fresh 2048-bit RSA keypair (PEM strings).
     *
     * @return array{private: string, public: string}
     */
    public static function generate_rsa_keypair(): array
    {
        $config = [
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ];
        if (is_readable('/etc/ssl/openssl.cnf')) {
            $config['config'] = '/etc/ssl/openssl.cnf';
        }

        $res = openssl_pkey_new($config);

        if ($res === false) {
            throw new RuntimeException('Failed to generate RSA keypair via OpenSSL.');
        }

        $private_pem = '';
        if (!openssl_pkey_export($res, $private_pem, null, $config)) {
            throw new RuntimeException('Failed to export RSA private key.');
        }

        $details = openssl_pkey_get_details($res);
        if (!is_array($details) || empty($details['key'])) {
            throw new RuntimeException('Failed to extract RSA public key.');
        }

        return [
            'private' => $private_pem,
            'public'  => (string) $details['key'],
        ];
    }
}
