<?php

namespace DaftPlug\Rankify;

require_once __DIR__ . '/meta/Meta.php';
require_once __DIR__ . '/sitemaps/Sitemaps.php';
require_once __DIR__ . '/robots/Robots.php';
require_once __DIR__ . '/llms-txt/LlmsTxt.php';
require_once __DIR__ . '/editor/Editor.php';
require_once __DIR__ . '/breadcrumbs/Breadcrumbs.php';
require_once __DIR__ . '/redirects/Redirects.php';
require_once __DIR__ . '/geo/Geo.php';
require_once __DIR__ . '/notifications/Notifications.php';
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
/**
 * Feature registry.
 *
 * Each feature lives in its own folder under includes/features/ and is a thin
 * class that wires WordPress hooks in its constructor. Registering them here
 * (rather than each file bootstrapping itself) keeps load order explicit —
 * output-side features run after the ones that build the data they render.
 *
 * Note that this constructor runs on `init` at priority 10. A feature that
 * needs to act earlier than that cannot do it by adding an `init` callback
 * here, because `init` is already firing by the time it would be registered —
 * hook something earlier in rankify.php instead, or use a later hook.
 */
class Features {
    public function __construct() {
        // The output layer goes first: sitemaps, redirects and the editor UI all
        // read the values it resolves.
        new Features\Meta();
        // Registers rewrite rules, so it has to construct during init.
        new Features\Sitemaps();
        // Robots filters robots_txt at priority 20, after Sitemaps adds its
        // reference at 10, so the served file composes in a predictable order.
        new Features\Robots();
        new Features\LlmsTxt();
        // Writes the per-object overrides that Meta's Resolver reads, so it loads
        // after it — the field list is derived from the same meta key prefix.
        new Features\Editor();
        // Renders the same trail the schema graph describes, so it constructs
        // after Meta, whose BreadcrumbTrail it calls.
        new Features\Breadcrumbs();
        // Owns two database tables and hooks template_redirect ahead of the 404
        // logger, so a redirected request is never recorded as an unresolved 404.
        new Features\Redirects();
        // Reads other plugins' data and writes Crownify's own overrides, so it
        // constructs after Editor has registered the meta it writes into.
        // Owns its own table and logs on shutdown, so nothing else depends on it —
        // but it reads AiCrawlers, so it constructs after Robots.
        new Features\Geo();
        // Reports on everything above, so it constructs last: the digest reads
        // SiteAudit, the crawler log and the 404 log, all of which exist by now.
        new Features\Notifications();
    }

}
