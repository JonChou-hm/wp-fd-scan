<?php

namespace Builderius\Bundle\TemplateBundle\RestApi;

/**
 * Where a template-applicant request is allowed to go.
 *
 * The applicant endpoint asks the site to POST to one of ITS OWN pages so the
 * template's data can be collected out of the persistent cache on the way back.
 * The address is therefore always this site's, and was nonetheless taken from
 * the request body and used as given - which made the endpoint a general-purpose
 * way to make this server issue requests anywhere, including to hosts only it can
 * reach (Patchstack 22017, CVSS 7.2).
 *
 * So the caller no longer supplies an address. It supplies a PATH AND QUERY, in
 * the shape of a URL, and everything that decides where the request actually
 * goes - scheme, host, port - is taken from the site's own. A URL naming any
 * other host is refused outright rather than quietly rewritten, because a caller
 * aiming somewhere else is asking for something this endpoint does not do, and a
 * silent rewrite would hide that.
 *
 * Two forms are accepted as "this site": `home_url()` and `site_url()`. They
 * differ on an installation in a subdirectory, and both are legitimately how a
 * page of this site is addressed.
 */
final class ApplicantUrl
{
    /**
     * The address to request, or null if the URL does not name this site.
     *
     * @return string|null
     */
    public static function resolve(string $url): ?string
    {
        $url = trim($url);
        if ('' === $url) {
            return null;
        }

        $parts = wp_parse_url($url);
        if (!is_array($parts) || empty($parts['host'])) {
            return null;
        }

        /*
         * Userinfo is never a legitimate part of this address, and it is the
         * oldest way to write a URL that READS as one host and RESOLVES as
         * another - `http://this-site.test@attacker.example/`. Refused rather
         * than stripped: a caller that sent it did not mean this endpoint.
         */
        if (isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }

        $scheme = isset($parts['scheme']) ? strtolower((string) $parts['scheme']) : '';
        if (!in_array($scheme, ['http', 'https'], true)) {
            return null;
        }

        $host = strtolower((string) $parts['host']);
        foreach (self::bases() as $base) {
            if ($host !== $base['host']) {
                continue;
            }

            /*
             * Rebuilt from the SITE's scheme, host and port rather than from
             * what arrived. Only the path and the query survive the trip, so
             * there is no spelling of a port or an IP that reaches anything
             * else - `127.0.0.1`, `169.254.169.254` and the rest are simply not
             * this host and never get here.
             */
            $resolved = $base['scheme'] . '://' . $base['host'];
            if (null !== $base['port']) {
                $resolved .= ':' . $base['port'];
            }
            $resolved .= self::path($parts);

            if (isset($parts['query']) && '' !== $parts['query']) {
                $resolved .= '?' . $parts['query'];
            }

            return $resolved;
        }

        return null;
    }

    /**
     * The addresses this site answers to, as scheme/host/port.
     *
     * @return array<int, array{scheme: string, host: string, port: int|null}>
     */
    private static function bases(): array
    {
        $bases = [];
        foreach ([home_url('/'), site_url('/')] as $siteUrl) {
            $parts = wp_parse_url((string) $siteUrl);
            if (!is_array($parts) || empty($parts['host'])) {
                continue;
            }

            $bases[] = [
                'scheme' => isset($parts['scheme']) ? strtolower((string) $parts['scheme']) : 'http',
                'host' => strtolower((string) $parts['host']),
                'port' => isset($parts['port']) ? (int) $parts['port'] : null,
            ];
        }

        return $bases;
    }

    /**
     * The requested path, always absolute and always starting at the root.
     *
     * @param array<string, mixed> $parts
     */
    private static function path(array $parts): string
    {
        $path = isset($parts['path']) ? (string) $parts['path'] : '';
        if ('' === $path) {
            return '/';
        }

        return '/' . ltrim($path, '/');
    }
}
