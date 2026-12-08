<?php
namespace OwnerTrail\Http;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

interface HttpClientInterface
{
    public function get(string $url, array $headers = array()): HttpResponse;

    public function request(string $method, string $url, array $headers = array(), ?string $body = null): HttpResponse;
}
