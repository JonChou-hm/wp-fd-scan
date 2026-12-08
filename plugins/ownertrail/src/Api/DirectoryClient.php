<?php
namespace OwnerTrail\Api;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

use OwnerTrail\Http\HttpClientInterface;
use OwnerTrail\Model\PluginInfo;

final class DirectoryClient
{
    const ENDPOINT = 'https://api.wordpress.org/plugins/info/1.2/';

    /** @var HttpClientInterface */
    private $http;

    public function __construct(HttpClientInterface $http)
    {
        $this->http = $http;
    }

    public static function buildUrl(string $slug): string
    {
        $query = array(
            'action' => 'plugin_information',
            'request[slug]' => $slug,
            'request[fields][sections]' => '0',
            'request[fields][screenshots]' => '0',
            'request[fields][contributors]' => '1',
            'request[fields][versions]' => '1',
        );

        $pairs = array();
        foreach ($query as $key => $value) {
            $pairs[] = rawurlencode($key) . '=' . rawurlencode($value);
        }

        return self::ENDPOINT . '?' . implode('&', $pairs);
    }

    public function fetch(string $slug): ?PluginInfo
    {
        if (!SvnLogClient::isValidSlug($slug)) {
            return null;
        }

        $response = $this->http->get(self::buildUrl($slug));

        if ($response->isNotFound()) {
            return $this->notFound($slug, $response->body);
        }

        if (!$response->isOk()) {
            return null;
        }

        $decoded = json_decode($response->body, true);
        if (!is_array($decoded)) {
            return null;
        }

        return $this->map($slug, $decoded);
    }

    /**
     * A closed plugin also answers 404, but says so: {"error":"closed",
     * "closed_date":"2026-04-07","reason_text":"Security Issue", ...}.
     */
    private function notFound(string $slug, string $body): PluginInfo
    {
        $info = PluginInfo::notFound($slug);
        $data = json_decode($body, true);
        if (!is_array($data) || ($this->str($data, 'error') !== 'closed' && empty($data['closed']))) {
            return $info;
        }
        $info->closed = true;
        $info->name = $this->stripMarkup($this->str($data, 'name'));
        $date = (string) $this->str($data, 'closed_date');
        $info->closedDate = preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1 ? $date : null;
        $reason = $this->stripMarkup($this->str($data, 'reason_text'));
        $info->closedReason = $reason !== null && $reason !== '' ? mb_substr($reason, 0, 60) : null;

        return $info;
    }

    private function map(string $slug, array $data): PluginInfo
    {
        $info = new PluginInfo($slug);
        $info->name = $this->str($data, 'name');
        $info->version = $this->str($data, 'version');
        $info->author = $this->stripMarkup($this->str($data, 'author'));
        $info->contributors = $this->contributors($data);
        $info->lastUpdated = $this->toUtc($this->str($data, 'last_updated'));
        $info->added = $this->str($data, 'added');
        $info->activeInstalls = $this->int($data, 'active_installs');
        $info->testedUpTo = $this->str($data, 'tested');
        $info->supportThreads = $this->int($data, 'support_threads');
        $info->supportThreadsResolved = $this->int($data, 'support_threads_resolved');

        return $info;
    }

    /** @return string[] */
    private function contributors(array $data): array
    {
        if (!isset($data['contributors']) || !is_array($data['contributors'])) {
            return array();
        }

        $usernames = array();
        foreach ($data['contributors'] as $key => $value) {
            $username = is_string($key) ? $key : (is_string($value) ? $value : null);
            if ($username !== null && $username !== '') {
                $usernames[] = $username;
            }
        }

        sort($usernames);

        return array_values(array_unique($usernames));
    }

    private function str(array $data, string $key): ?string
    {
        return isset($data[$key]) && is_scalar($data[$key]) ? (string) $data[$key] : null;
    }

    private function int(array $data, string $key): ?int
    {
        if (!isset($data[$key]) || !is_numeric($data[$key])) {
            return null;
        }

        return (int) $data[$key];
    }

    private function stripMarkup(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        return trim(wp_strip_all_tags($value));
    }

    private function toUtc(?string $raw): ?string
    {
        if ($raw === null || $raw === '') {
            return null;
        }

        $timestamp = strtotime($raw);

        return $timestamp === false ? null : gmdate('Y-m-d H:i:s', $timestamp);
    }
}
