<?php

namespace Builderius\Bundle\TemplateBundle\RestApi\Endpoint;

use Builderius\Bundle\BuilderBundle\Condition\UserIsBuilderiusDeveloper;
use Builderius\Bundle\TemplateBundle\Cache\BuilderiusPersistentObjectCache;
use Builderius\Bundle\TemplateBundle\RestApi\ApplicantUrl;
use Builderius\Swoop\Bundle\RestApiBundle\Endpoint\RestApiEndpointInterface;
use Builderius\Symfony\Component\Cache\CacheItem;

class BuilderiusTemplateApplicantDataEndpoint implements RestApiEndpointInterface
{
    const NAMESPACE = 'wp/v2';
    const REST_BASE = 'builderius-template-applicant-data';

    /**
     * How long the applicant page gets to render, in seconds.
     *
     * It used to be -1, which is not an unlimited timeout so much as a value
     * curl was never given a meaning for. A page render is the whole of what is
     * being waited on here, so a real number that is generous for one is the
     * right shape.
     */
    private const TIMEOUT = 30;

    public function __construct(
        private BuilderiusPersistentObjectCache $persistentCache,
        private UserIsBuilderiusDeveloper $userIsBuilderiusDeveloperCondition
    ) {
    }

    /**
     * @inheritDoc
     */
    public function registerRoutes(): void
    {
        register_rest_route(self::NAMESPACE, '/' . self::REST_BASE, [
            [
                'methods' => \WP_REST_Server::CREATABLE,
                'callback' => [$this, 'getApplicantData'],
                'permission_callback' => [$this, 'permissionCheck'],
                'args' => [],
            ],
            'schema' => [],
        ]);
    }

    /**
     * This route makes the server fetch a page and hands back what that render
     * put in the cache. That is a development tool, and it was open to anyone:
     * the callback returned a bare `true`.
     *
     * Gated like every other Builderius route now - the condition asks
     * WordPress's own verdict on the request first, so a cookie without a nonce
     * does not count (see RestRequestAuthentication).
     */
    public function permissionCheck(): bool
    {
        return $this->userIsBuilderiusDeveloperCondition->evaluate() === true;
    }

    public function getApplicantData(\WP_REST_Request $request): \WP_Error|\WP_REST_Response
    {
        $data = $request->get_json_params();
        if (!isset($data['url']) || !is_string($data['url'])) {
            return rest_ensure_response([]);
        }

        /*
         * Where the request goes is decided here and nowhere else. Everything
         * below - the cookies, the Authorization header, SSL verification -
         * reads differently depending on this one answer, and all of it is safe
         * only because the answer can only ever be this site.
         */
        $url = ApplicantUrl::resolve($data['url']);
        if (null === $url) {
            return new \WP_Error(
                'builderius_applicant_data_foreign_url',
                __('A template applicant has to be a page on this site.', 'builderius'),
                ['status' => 400]
            );
        }

        $queryString = '';
        if (isset($data['params']['GET']) && is_array($data['params']['GET'])) {
            $params = [];
            if (isset($data['params']['GET'][0])) {
                foreach ($data['params']['GET'] as $value) {
                    $params[$value['key']] = $value['value'] ?? 0;
                }
            } else {
                $params = $data['params']['GET'];
            }
            $queryString = http_build_query($params);
        }
        if (!empty($queryString)) {
            if (!str_contains($url, '?')) {
                $url = sprintf('%s?%s', $url, $queryString);
            } else {
                $url = sprintf('%s&%s', $url, $queryString);
            }
        }
        $uniqid = uniqid();
        $wpCurl = new \WP_Http_Curl();

        /*
         * A request to ourselves, so core's own treatment of one applies: the
         * `https_local_ssl_verify` filter, which is false by default because a
         * site talking to itself routinely does so over a certificate it signed.
         * It was hardcoded off before, which mattered when the address could be
         * anywhere; it cannot now, and a site that does verify its own
         * certificate can say so through the filter.
         */
        $sslVerify = (bool) apply_filters('https_local_ssl_verify', false, $url);

        $args = [
            'method' => 'POST',
            'body' => [
                'builderius-applicant-data' => true,
                'disable_theme' => (isset($data['type']) && isset($data['sub_type']) && $data['type'] === 'template' && $data['sub_type'] === 'hook') ? "false" : "true",
                'uniqid' => $uniqid
            ],
            'timeout' => self::TIMEOUT,
            /*
             * WP_Http_Curl never follows a redirect - it sets
             * CURLOPT_FOLLOWLOCATION false and leaves that to WP_Http. Said out
             * loud because it is load-bearing: a followed redirect would take
             * this request off this host again, undoing the check above.
             */
            'redirection' => 0,
            /*
             * The caller's own cookies and Authorization header, so the page
             * renders as the developer who asked for it. Safe only because the
             * address is this site's: sent anywhere else, this is session
             * material handed to a stranger.
             */
            'cookies' => $_COOKIE,
            'user-agent' => $_SERVER['HTTP_USER_AGENT'] ?? '',
            'stream' => false,
            'filename' => false,
            'decompress' => false,
            'verify' => $sslVerify,
            'verifyName' => $sslVerify,
            'sslverify' => $sslVerify
        ];
        $authHeader = $request->get_header('Authorization');
        if (null !== $authHeader) {
            $args['headers'] = ['Authorization' => $authHeader];
        }
        $response = $wpCurl->request(
            $url,
            $args
        );
        if ($response instanceof \WP_Error) {
            return rest_ensure_response(
                $response->get_error_message()
            );
        }
        $key = sprintf('applicant_data_%s', $uniqid);
        /** @var CacheItem $dataCacheItem */
        $dataCacheItem = $this->persistentCache->getItem($key);
        $data = $dataCacheItem->get();
        $this->persistentCache->delete($key);

        return rest_ensure_response(
            $data
        );
    }
}
