<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * AWS Signature Version 4 for S3 and S3-compatible services (Backblaze B2, Wasabi,
 * Cloudflare R2, DigitalOcean Spaces, MinIO, …). No SDK needed.
 */
final class SWPB_S3_Signer
{
    private string $access_key;
    private string $secret_key;
    private string $region;

    public function __construct(string $access_key, string $secret_key, string $region)
    {
        $this->access_key = $access_key;
        $this->secret_key = $secret_key;
        $this->region = $region !== '' ? $region : 'us-east-1';
    }

    /**
     * Returns the headers to send (including Authorization).
     *
     * @param string $path  Already-encoded absolute path, e.g. "/bucket/my%20file.zip".
     * @param array  $query Unencoded query parameters.
     */
    public function sign(string $method, string $host, string $path, array $query, array $headers, string $payload_hash, ?int $now = null): array
    {
        $now = $now ?? time();
        $amz_date = gmdate('Ymd\THis\Z', $now);
        $date = gmdate('Ymd', $now);

        $headers['host'] = $host;
        $headers['x-amz-date'] = $amz_date;
        $headers['x-amz-content-sha256'] = $payload_hash;

        $canonical_headers = [];
        foreach ($headers as $name => $value) {
            $canonical_headers[strtolower((string)$name)] = trim(preg_replace('/\s+/', ' ', (string)$value));
        }
        ksort($canonical_headers, SORT_STRING);
        $signed_headers = implode(';', array_keys($canonical_headers));
        $header_block = '';
        foreach ($canonical_headers as $name => $value) {
            $header_block .= $name . ':' . $value . "\n";
        }

        $canonical_request = implode("\n", [
            strtoupper($method),
            $path === '' ? '/' : $path,
            self::canonical_query($query),
            $header_block,
            $signed_headers,
            $payload_hash,
        ]);

        $scope = $date . '/' . $this->region . '/s3/aws4_request';
        $string_to_sign = implode("\n", [
            'AWS4-HMAC-SHA256',
            $amz_date,
            $scope,
            hash('sha256', $canonical_request),
        ]);

        $key = hash_hmac('sha256', $date, 'AWS4' . $this->secret_key, true);
        $key = hash_hmac('sha256', $this->region, $key, true);
        $key = hash_hmac('sha256', 's3', $key, true);
        $key = hash_hmac('sha256', 'aws4_request', $key, true);
        $signature = hash_hmac('sha256', $string_to_sign, $key);

        $headers['Authorization'] = sprintf(
            'AWS4-HMAC-SHA256 Credential=%s/%s, SignedHeaders=%s, Signature=%s',
            $this->access_key,
            $scope,
            $signed_headers,
            $signature
        );
        unset($headers['host']);
        return $headers;
    }

    public static function canonical_query(array $query): string
    {
        $pairs = [];
        foreach ($query as $key => $value) {
            $pairs[rawurlencode((string)$key)] = rawurlencode((string)$value);
        }
        ksort($pairs, SORT_STRING);
        $out = [];
        foreach ($pairs as $key => $value) {
            $out[] = $key . '=' . $value;
        }
        return implode('&', $out);
    }

    /**
     * Encode an object key for use in a URL path, keeping "/" separators.
     */
    public static function encode_key(string $key): string
    {
        return implode('/', array_map('rawurlencode', explode('/', $key)));
    }
}
