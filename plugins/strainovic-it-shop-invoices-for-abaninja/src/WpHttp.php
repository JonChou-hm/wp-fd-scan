<?php
declare(strict_types=1);

namespace StrainovicIT\AbaNinjaShop;

/** HTTP über die WordPress-HTTP-API. */
final class WpHttp
{
    /**
     * @param array<string, string> $headers
     * @return array{status: int, body: string}
     */
    public function __invoke(string $method, string $url, array $headers, string $body): array
    {
        $args = ['method' => $method, 'headers' => $headers, 'timeout' => 20];
        if ($body !== '') {
            $args['body'] = $body;
        }
        $antwort = wp_remote_request($url, $args);
        if (is_wp_error($antwort)) {
            return ['status' => 0, 'body' => ''];
        }

        return ['status' => (int) wp_remote_retrieve_response_code($antwort), 'body' => (string) wp_remote_retrieve_body($antwort)];
    }
}
