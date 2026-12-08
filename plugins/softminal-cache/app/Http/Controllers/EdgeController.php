<?php

namespace SoftminalCache\App\Http\Controllers;

use SoftminalCache\App\Edge\Edge;
use SoftminalCache\Framework\Http\Controller;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Cloudflare, Bunny and Varnish: connect, disconnect, the switches, and "Purge now". Every reply
 * carries Edge::status(), which never includes the token or the key.
 */
class EdgeController extends Controller
{
    public function connect(\WP_REST_Request $request): \WP_REST_Response
    {
        $data  = $this->validated($request, ['token' => 'present|string|max:200']);
        $reply = Edge::connect((string) $data['token']);
        if (!$reply['ok']) {
            return $this->error((string) ($reply['error'] ?? ''), 422);
        }

        return $this->success(Edge::status(), __('Connected to Cloudflare.', 'softminal-cache'));
    }

    public function disconnect(\WP_REST_Request $request): \WP_REST_Response
    {
        if (!Edge::mayManage()) {
            return $this->error(Edge::networkOnly(), 403);
        }
        Edge::disconnect();

        return $this->success(Edge::status(), __('Cloudflare disconnected.', 'softminal-cache'));
    }

    /** Connect Bunny; with several matching pull zones and none chosen, they come back to pick from. */
    public function bunnyConnect(\WP_REST_Request $request): \WP_REST_Response
    {
        $data  = $this->validated($request, ['key' => 'present|string|max:200', 'zone' => 'sometimes|integer']);
        $reply = Edge::bunnyConnect((string) $data['key'], (int) ($data['zone'] ?? 0));
        // Several pull zones use this site: not an error, the screen shows them to choose from.
        if (!$reply['ok'] && !empty($reply['zones'])) {
            return $this->success(Edge::status() + ['choose' => $reply['zones']], '');
        }
        if (!$reply['ok']) {
            return $this->error((string) ($reply['error'] ?? ''), 422);
        }

        return $this->success(Edge::status(), __('Connected to Bunny.', 'softminal-cache'));
    }

    public function bunnyDisconnect(\WP_REST_Request $request): \WP_REST_Response
    {
        if (!Edge::bunnyMayManage()) {
            return $this->error(Edge::bunnyNetworkOnly(), 403);
        }
        Edge::bunnyDisconnect();

        return $this->success(Edge::status(), __('Bunny disconnected.', 'softminal-cache'));
    }

    public function save(\WP_REST_Request $request): \WP_REST_Response
    {
        $data = $this->validated($request, [
            'cloudflare_purge' => 'sometimes|boolean',
            'bunny_purge'      => 'sometimes|boolean',
            'varnish_enabled'  => 'sometimes|boolean',
            'varnish_target'   => 'sometimes|string|max:200',
        ]);
        $reply = Edge::save($data);
        if (!$reply['ok']) {
            return $this->error((string) ($reply['error'] ?? ''), 422);
        }

        return $this->success(Edge::status(), __('Settings saved.', 'softminal-cache'));
    }

    /** Purge Cloudflare and Varnish now and report how it went. */
    public function purge(\WP_REST_Request $request): \WP_REST_Response
    {
        if (!Edge::mayManage()) {
            return $this->error(Edge::networkOnly(), 403);
        }
        Edge::queueAll();
        Edge::flush();

        return $this->success(Edge::status());
    }
}
