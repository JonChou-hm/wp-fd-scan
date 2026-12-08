<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Amazon S3 and S3-compatible storage using multipart uploads.
 * Works with AWS, Backblaze B2, Wasabi, Cloudflare R2, DigitalOcean Spaces, MinIO and others.
 */
final class SWPB_Storage_S3 extends SWPB_Storage
{
    public static function type(): string
    {
        return 's3';
    }

    public static function label(): string
    {
        return __('S3 Compatible', 'seljebackup');
    }

    public static function fields(): array
    {
        return [
            'endpoint' => [
                'label' => __('Endpoint', 'seljebackup'),
                'type' => 'text',
                'placeholder' => 's3.eu-central-003.backblazeb2.com',
                'help' => __('Leave empty for Amazon S3. Examples: s3.eu-central-003.backblazeb2.com (Backblaze B2), s3.eu-central-1.wasabisys.com (Wasabi), <account-id>.r2.cloudflarestorage.com (Cloudflare R2), fra1.digitaloceanspaces.com (DigitalOcean).', 'seljebackup'),
            ],
            'region' => [
                'label' => __('Region', 'seljebackup'),
                'type' => 'text',
                'default' => 'us-east-1',
                'required' => true,
                'help' => __('For example eu-north-1 (AWS Stockholm), eu-central-003 (B2), auto (Cloudflare R2).', 'seljebackup'),
            ],
            'bucket' => [
                'label' => __('Bucket', 'seljebackup'),
                'type' => 'text',
                'required' => true,
                'help' => __('The bucket must already exist. Keep it private.', 'seljebackup'),
            ],
            'access_key' => [
                'label' => __('Access key ID', 'seljebackup'),
                'type' => 'text',
                'required' => true,
                'help' => __('Called "keyID" in Backblaze B2.', 'seljebackup'),
            ],
            'secret_key' => [
                'label' => __('Secret access key', 'seljebackup'),
                'type' => 'secret',
                'required' => true,
                'help' => __('Called "applicationKey" in Backblaze B2. Stored encrypted.', 'seljebackup'),
            ],
            'folder' => [
                'label' => __('Folder (key prefix)', 'seljebackup'),
                'type' => 'text',
                'default' => 'seljebackup/{site}',
                'help' => __('{site} is replaced with this site\'s address.', 'seljebackup'),
            ],
            'path_style' => [
                'label' => __('Use path-style URLs', 'seljebackup'),
                'type' => 'checkbox',
                'default' => false,
                'help' => __('Needed for MinIO and some self-hosted servers. Leave off for AWS, B2, Wasabi and R2.', 'seljebackup'),
            ],
        ];
    }

    public static function guide(): array
    {
        return [
            __('Create a private bucket in your provider\'s console (Amazon S3, Backblaze B2, Wasabi, Cloudflare R2, …).', 'seljebackup'),
            __('Create an access key limited to that bucket with read, write, list and delete permissions (AWS: an IAM user with a policy for s3:PutObject, s3:GetObject, s3:DeleteObject, s3:ListBucket on the bucket).', 'seljebackup'),
            __('Enter the endpoint (empty for AWS), region, bucket and keys here, save and click "Test connection".', 'seljebackup'),
            __('Tip: Backblaze B2 and Wasabi are inexpensive options for backups. Add a lifecycle rule that aborts incomplete multipart uploads after a few days.', 'seljebackup'),
        ];
    }

    public function test(): string
    {
        [$code, , $body] = $this->s3('GET', '', ['list-type' => '2', 'max-keys' => '1', 'prefix' => $this->prefix()]);
        if ($code !== 200) {
            self::throw_api_error('S3', $code, $body);
        }
        $key = $this->prefix() . '.seljebackup-test';
        [$code, , $body] = $this->s3('PUT', $key, [], 'ok');
        if ($code !== 200) {
            self::throw_api_error('S3', $code, $body);
        }
        $this->delete(['key' => $key]);
        return sprintf(
            /* translators: 1: bucket, 2: folder */
            __('Connected. Backups go to bucket "%1$s", folder "%2$s".', 'seljebackup'),
            $this->value('bucket'),
            $this->folder()
        );
    }

    public function upload(string $path, string $name, array &$session, float $deadline): ?array
    {
        $size = self::file_size($path);
        $key = $this->prefix() . $name;
        unset($session['new_tick']);

        if ($size <= self::CHUNK) {
            [$code, , $body] = $this->s3('PUT', $key, [], self::read_chunk($path, 0, $size), ['content-type' => 'application/octet-stream']);
            if ($code !== 200) {
                self::throw_api_error('S3', $code, $body);
            }
            return ['key' => $key];
        }

        if (empty($session['upload_id'])) {
            [$code, , $body] = $this->s3('POST', $key, ['uploads' => ''], '', ['content-type' => 'application/octet-stream']);
            if ($code !== 200 || !preg_match('#<UploadId>(.*?)</UploadId>#s', $body, $m)) {
                self::throw_api_error('S3', $code, $body);
            }
            $session = ['upload_id' => html_entity_decode($m[1], ENT_QUOTES | ENT_XML1), 'parts' => []];
        }

        $parts_total = (int)ceil($size / self::CHUNK);
        while (microtime(true) < $deadline) {
            $part = count($session['parts']) + 1;
            if ($part > $parts_total) {
                break;
            }
            $chunk = self::read_chunk($path, ($part - 1) * self::CHUNK, self::CHUNK);
            [$code, $headers, $body] = $this->s3('PUT', $key, ['partNumber' => (string)$part, 'uploadId' => $session['upload_id']], $chunk);
            if ($code !== 200 || empty($headers['etag'])) {
                if ($code === 404) {
                    $session = [];
                }
                self::throw_api_error('S3', $code, $body);
            }
            $session['parts'][$part] = $headers['etag'];
        }

        if (count($session['parts']) < $parts_total) {
            return null;
        }

        $xml = '<CompleteMultipartUpload>';
        foreach ($session['parts'] as $number => $etag) {
            $xml .= '<Part><PartNumber>' . (int)$number . '</PartNumber><ETag>' . esc_xml((string)$etag) . '</ETag></Part>';
        }
        $xml .= '</CompleteMultipartUpload>';

        [$code, , $body] = $this->s3('POST', $key, ['uploadId' => $session['upload_id']], $xml, ['content-type' => 'application/xml']);
        // S3 can answer 200 with an <Error> body for this call.
        if ($code !== 200 || strpos($body, '<Error>') !== false) {
            self::throw_api_error('S3', $code, $body);
        }
        return ['key' => $key];
    }

    public function delete(array $ref): void
    {
        if (empty($ref['key'])) {
            return;
        }
        [$code, , $body] = $this->s3('DELETE', (string)$ref['key']);
        if ($code !== 204 && $code !== 200 && $code !== 404) {
            self::throw_api_error('S3', $code, $body);
        }
    }

    private function prefix(): string
    {
        $folder = $this->folder();
        return $folder === '' ? '' : $folder . '/';
    }

    /**
     * Signed request against the bucket. $key '' targets the bucket itself.
     */
    private function s3(string $method, string $key, array $query = [], string $body = '', array $headers = []): array
    {
        $endpoint = $this->value('endpoint');
        $region = $this->value('region');
        $bucket = $this->value('bucket');
        if ($endpoint === '') {
            // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- uploads backups to the user's own bucket; nothing is loaded into pages.
            $endpoint = 's3.' . ($region !== '' ? $region : 'us-east-1') . '.amazonaws.com';
        }
        $endpoint = preg_replace('#^https?://#i', '', rtrim($endpoint, '/'));

        $encoded_key = $key === '' ? '' : SWPB_S3_Signer::encode_key($key);
        if ($this->flag('path_style')) {
            $host = $endpoint;
            $path = '/' . rawurlencode($bucket) . ($encoded_key === '' ? '/' : '/' . $encoded_key);
        } else {
            $host = $bucket . '.' . $endpoint;
            $path = '/' . $encoded_key;
        }

        $signer = new SWPB_S3_Signer($this->value('access_key'), $this->value('secret_key'), $region);
        $signed = $signer->sign($method, $host, $path, $query, $headers, hash('sha256', $body));

        $url = 'https://' . $host . $path;
        $qs = SWPB_S3_Signer::canonical_query($query);
        if ($qs !== '') {
            $url .= '?' . $qs;
        }

        return $this->request($method, $url, [
            'headers' => $signed,
            'body' => $body,
        ]);
    }
}
