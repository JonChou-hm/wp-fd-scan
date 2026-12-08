<?php

namespace Plainwork\HttpWordPress;

use Plainwork\Http\Request;
use Plainwork\Http\RequestFactory;
use Plainwork\Http\Response;
use Plainwork\Http\Server;

class WordPressServer
{
    public $server = Server::class;
    public $requestFactory = RequestFactory::class;

    public function handleWpRestRequest(
        \WP_REST_Request $wpRestRequest,
        string $wpRouteNamespace,
        string $ourRouteNamespace
    ) {
        $request = $this->buildRequest($wpRestRequest, $wpRouteNamespace, $ourRouteNamespace);

        $ret = $this->server->handle($request);
        if ($ret instanceof Response) {
            $ret = new \WP_REST_Response($ret->getBody(), $ret->getStatusCode());
        }

        return $ret;
    }

    private function buildRequest(
        \WP_REST_Request $wpRestRequest,
        string $wpRouteNamespace,
        string $ourRouteNamespace
    ): Request {

        $wpRoute = $wpRestRequest->get_route();
        $wpRoute = ltrim($wpRoute, '/');
        $ourPath = $ourRouteNamespace . substr($wpRoute, strlen($wpRouteNamespace));
        $ourPath = ltrim($ourPath, '/');

        $queryParams = $wpRestRequest->get_query_params();

        $request = $this->requestFactory->make($ourPath, $queryParams);
        // $request->setPath($ourPath);
        // $request->setQueryParams($queryParams);

        // $request = new Request();
        $request->setRequestMethod($wpRestRequest->get_method());

        $routeParams = $wpRestRequest->get_url_params();
        foreach ($routeParams as $k => $v) {
            $request->setRouteParam($k, $v);
        }

        $headers = $wpRestRequest->get_headers();
        $request->setHeaders($headers);

    // try body params
        $isJson = wp_is_json_request();
        $values = $isJson ? $wpRestRequest->get_json_params() : $wpRestRequest->get_body_params();
        if (!$values) {
            $body = $wpRestRequest->get_body();
            parse_str($body, $values);
        }

        if (is_array($values)) {
            $request->setParsedBody($values);
        }

        return $request;
    }
}
