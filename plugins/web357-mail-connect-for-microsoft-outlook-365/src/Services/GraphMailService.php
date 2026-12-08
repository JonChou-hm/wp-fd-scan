<?php

/* ======================================================
 # Web357 Mail Connect for Microsoft Outlook 365 for WordPress - v1.0.4 (free version)
 # -------------------------------------------------------
 # Author: Web357
 # Copyright © 2014-2026 Web357. All rights reserved.
 # License: GNU/GPLv3, http://www.gnu.org/licenses/gpl-3.0.html
 # Website: https://www.web357.com/microsoft-outlook-365-mail-connect-wordpress-plugin
 # Demo: 
 # Support: https://www.web357.com/support
 # Last modified: Monday 07 December 2026, 09:29:01 PM
 ========================================================= */

declare(strict_types=1);

namespace Web357\WP\MicrosoftOutlook365MailConnect\Services;

defined('ABSPATH') || exit;

use Web357\WP\MicrosoftOutlook365MailConnect\MO365MCEngine;

class GraphMailService
{
    private const SEND_MAIL_URL = 'https://graph.microsoft.com/v1.0/me/sendMail';
    private const SEND_DELEGATED_URL = 'https://graph.microsoft.com/v1.0/users/%s/sendMail';

    /** @var string Detail of the most recent send() failure (empty on success). */
    private string $lastError = '';

    /**
     * Human-readable detail of the most recent send() failure.
     * Empty string when the last send succeeded.
     */
    public function getLastError(): string
    {
        return $this->lastError;
    }

    public function buildPayload(array $args): array
    {
        $headers = $this->normalizeHeaders($args['headers'] ?? []);
        $contentType = $this->detectContentType($headers, $args['message'] ?? '');
        $recipients = $this->parseRecipients($this->splitAddressList($args['to'] ?? []));
        $cc = $this->parseRecipients($this->extractHeader($headers, 'cc'));
        $bcc = $this->parseRecipients($this->extractHeader($headers, 'bcc'));
        $replyTo = $this->parseRecipients($this->extractHeader($headers, 'reply-to'));
        $attachments = $this->buildAttachments($this->normalizeAttachments($args['attachments'] ?? []));

        

        $message = [
            'subject' => $args['subject'] ?? '',
            'body' => [
                'contentType' => $contentType,
                'content' => $args['message'] ?? '',
            ],
            'toRecipients' => $recipients,
            'ccRecipients' => $cc,
            'bccRecipients' => $bcc,
            'replyTo' => $replyTo,
        ];

        if (!empty($attachments)) {
            $message['attachments'] = $attachments;
        }

        $fromEmail = $this->resolveFromAddress($args['headers'] ?? []);
        if (!empty($fromEmail) && is_email($fromEmail)) {
            $message['from'] = ['emailAddress' => ['address' => $fromEmail]];
        }

        return ['message' => $message, 'saveToSentItems' => true];
    }

    public function send(array $payload, string $accessToken): bool
    {
        $this->lastError = '';

        $fromEmail = $payload['message']['from']['emailAddress']['address'] ?? '';
        $url = (!empty($fromEmail) && is_email($fromEmail))
            ? sprintf(self::SEND_DELEGATED_URL, rawurlencode($fromEmail))
            : self::SEND_MAIL_URL;

        $response = wp_remote_post($url, [
            'headers' => [
                'Authorization' => 'Bearer ' . $accessToken,
                'Content-Type' => 'application/json',
            ],
            'body' => wp_json_encode($payload),
            'timeout' => 30,
        ]);

        if (is_wp_error($response)) {
            $this->lastError = $response->get_error_message();
            return false;
        }

        $statusCode = wp_remote_retrieve_response_code($response);
        if ($statusCode !== 202) {
            $this->lastError = $this->extractError($response, (int)$statusCode);
            return false;
        }

        return true;
    }

    /**
     * Build a concise, human-readable error string from a non-202 Graph response.
     *
     * Microsoft Graph returns errors as {"error":{"code":..,"message":..}}; some
     * endpoints return a plain string. Falls back to the HTTP status line.
     *
     * @param array|\WP_Error $response Response array from wp_remote_post().
     */
    private function extractError($response, int $statusCode): string
    {
        $detail = '';
        $body = json_decode(wp_remote_retrieve_body($response), true);

        if (is_array($body) && isset($body['error'])) {
            $error = $body['error'];
            if (is_array($error)) {
                $code = (string)($error['code'] ?? '');
                $message = (string)($error['message'] ?? '');
                $detail = trim($code . ($code !== '' && $message !== '' ? ': ' : '') . $message);
            } elseif (is_string($error)) {
                $detail = $error;
            }
        }

        if ($detail === '') {
            $detail = (string)wp_remote_retrieve_response_message($response);
        }

        return trim(sprintf('HTTP %d: %s', $statusCode, $detail));
    }

    /**
     * Resolves the "From" address for an outgoing message.
     *
     * The configured From Email is the default. In PRO, a requested address taken
     * from the message headers is honored instead when it is in the allow list.
     *
     * @param string|array $headers
     */
    private function resolveFromAddress($headers): string
    {
        $default = trim((string)(MO365MCEngine::$pluginSettings->settings['oauth_from_email'] ?? ''));

        

        return $default;
    }

    

    private function normalizeHeaders($headers): array
    {
        if (is_string($headers)) {
            $headers = explode("\n", str_replace("\r\n", "\n", $headers));
        }
        return array_filter(array_map('trim', (array)$headers));
    }

    /**
     * Graph body type. Mirrors wp_mail(): the Content-Type header (or text/plain)
     * is passed through the core `wp_mail_content_type` filter, which wp_mail()
     * itself never reaches once pre_wp_mail has taken over.
     */
    private function detectContentType(array $headers, string $message = ''): string
    {
        $type = '';
        foreach ($headers as $header) {
            if (stripos($header, 'content-type:') === 0) {
                $value = trim(substr($header, strlen('content-type:')));
                $type = strtolower(trim(explode(';', $value)[0]));
            }
        }

        if ($type === '') {
            $looksHtml = $message !== '' && (stripos($message, '<html') !== false || stripos($message, '<!doctype') !== false);
            $type = $looksHtml ? 'text/html' : 'text/plain';
        }

        $type = (string)apply_filters('wp_mail_content_type', $type);

        return stripos($type, 'text/html') !== false ? 'HTML' : 'Text';
    }

    private function extractHeader(array $headers, string $name): array
    {
        $values = [];
        foreach ($headers as $header) {
            if (stripos($header, $name . ':') === 0) {
                $values = array_merge($values, $this->splitAddressList(substr($header, strlen($name) + 1)));
            }
        }
        return $values;
    }

    /**
     * Splits an address list the way wp_mail() accepts it: a comma-separated
     * string or an array whose items may themselves be comma-separated.
     * Commas inside a quoted display name ("Doe, John" <j@example.com>) are kept.
     *
     * @param string|array $list
     * @return string[]
     */
    private function splitAddressList($list): array
    {
        $values = [];
        foreach ((array)$list as $item) {
            if (!is_string($item)) {
                continue;
            }
            $parts = preg_split('/,(?=(?:[^"]*"[^"]*")*[^"]*$)/', $item) ?: [];
            foreach ($parts as $addr) {
                $addr = trim($addr);
                if ($addr !== '') {
                    $values[] = $addr;
                }
            }
        }
        return $values;
    }

    /**
     * Accepts the attachment shapes wp_mail() supports: an array (string keys are
     * custom file names, WordPress 6.2+) or a newline-separated string.
     *
     * @param string|array $attachments
     * @return array<int|string, string>
     */
    private function normalizeAttachments($attachments): array
    {
        if (is_string($attachments)) {
            $attachments = explode("\n", str_replace("\r\n", "\n", $attachments));
        }
        $list = [];
        foreach ((array)$attachments as $name => $path) {
            if (!is_string($path) || trim($path) === '') {
                continue;
            }
            if (is_string($name) && $name !== '') {
                $list[$name] = trim($path);
            } else {
                $list[] = trim($path);
            }
        }
        return $list;
    }

    /**
     * Only plain local files are attached: no stream wrappers (phar://, php://,
     * http://) and no NUL bytes.
     */
    private function isLocalFile(string $path): bool
    {
        return strpos($path, "\0") === false && strpos($path, '://') === false && is_file($path) && is_readable($path);
    }

    private function parseRecipients(array $addresses): array
    {
        $recipients = [];
        foreach ($addresses as $addr) {
            $addr = trim($addr);
            if (preg_match('/<([^>]+)>/', $addr, $m)) {
                $addr = $m[1];
            }
            if (is_email($addr)) {
                $recipients[] = ['emailAddress' => ['address' => $addr]];
            }
        }
        return $recipients;
    }

    private function buildAttachments(array $filePaths): array
    {
        $attachments = [];
        foreach ($filePaths as $name => $path) {
            if (!$this->isLocalFile($path)) {
                continue;
            }
            $attachments[] = [
                '@odata.type' => '#microsoft.graph.fileAttachment',
                'name' => is_string($name) ? $name : basename($path),
                'contentType' => $this->detectMimeType($path),
                'contentBytes' => base64_encode(file_get_contents($path)),
            ];
        }
        return $attachments;
    }

    /**
     * MIME type of an attachment; works without the fileinfo extension.
     */
    private function detectMimeType(string $path): string
    {
        if (function_exists('mime_content_type')) {
            $type = mime_content_type($path);
            if (is_string($type) && $type !== '') {
                return $type;
            }
        }
        $check = wp_check_filetype($path);
        return !empty($check['type']) ? (string)$check['type'] : 'application/octet-stream';
    }
}
