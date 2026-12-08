<?php

namespace SoftminalCache\App\Ai\OAuth;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * The two discovery documents: protected resource metadata (RFC 9728) for the MCP endpoint, and
 * authorization server metadata (RFC 8414) for our issuer. No scopes are advertised: the owner picks
 * the level ("Only look" or "Look and make changes") on the consent page.
 */
final class Metadata
{
    /** @return array<string, mixed> */
    public static function protectedResource(): array
    {
        return [
            'resource'                 => Urls::resource(),
            'authorization_servers'    => [Urls::issuer()],
            'bearer_methods_supported' => ['header'],
            'resource_name'            => 'Softminal Cache',
        ];
    }

    /**
     * @param bool $openId For the openid-configuration addresses: adds the fields OpenID Connect
     *                     Discovery makes required, so clients that check them accept the document.
     *                     No ID tokens are issued (the `openid` scope is not offered) and the key set is empty.
     * @return array<string, mixed>
     */
    public static function authorizationServer(bool $openId = false): array
    {
        $methods = ['none', 'client_secret_post'];
        $doc     = [
            'issuer'                                         => Urls::issuer(),
            'authorization_endpoint'                         => Urls::authorize(),
            'token_endpoint'                                 => Urls::token(),
            'registration_endpoint'                          => Urls::register(),
            'revocation_endpoint'                            => Urls::revoke(),
            'response_types_supported'                       => ['code'],
            'response_modes_supported'                       => ['query'],
            'grant_types_supported'                          => Server::GRANT_TYPES,
            'code_challenge_methods_supported'               => ['S256'],
            'token_endpoint_auth_methods_supported'          => $methods,
            'revocation_endpoint_auth_methods_supported'     => $methods,
            'authorization_response_iss_parameter_supported' => true,
            'service_documentation'                          => 'https://softminalcache.com/docs/',
        ];
        if ($openId) {
            $doc['jwks_uri']                              = Urls::issuer() . '/jwks';
            $doc['subject_types_supported']               = ['public'];
            $doc['id_token_signing_alg_values_supported'] = ['RS256'];
        }

        return $doc;
    }
}
