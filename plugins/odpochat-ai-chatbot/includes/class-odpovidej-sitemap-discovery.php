<?php

if (!defined('ABSPATH')) {
    exit;
}

class Odpovidej_Sitemap_Discovery
{
    private const LOCAL_CONTENT_LIMIT = 50;

    public function discover(string $site_url): array
    {
        $site_url = trailingslashit($site_url);
        $candidates = [
            $site_url . 'wp-sitemap.xml',
            $site_url . 'sitemap.xml',
        ];

        foreach ($candidates as $candidate) {
            $urls = $this->fetch_sitemap_urls($candidate);
            if ($urls !== []) {
                // Neither WP core's own sitemap nor most SEO plugins list
                // the site root itself unless a static "Front page" is set
                // (a "latest posts" homepage has no post object to list) -
                // add it explicitly so it's always a selectable/re-selectable
                // resource, same as any other public page.
                return array_values(array_unique(array_merge([$site_url], $urls)));
            }
        }

        // No sitemap reachable (none generated, blocked by a security
        // plugin, or the site is fresh) - fall back to reading published
        // pages/posts straight out of WordPress itself, so onboarding
        // always has something to suggest without needing any extra
        // permissions (it's the same content that's already public).
        return array_values(array_unique(array_merge([$site_url], $this->discover_local_content())));
    }

    private function discover_local_content(): array
    {
        $urls = [];

        $pages = get_posts([
            'post_type' => 'page',
            'post_status' => 'publish',
            'posts_per_page' => self::LOCAL_CONTENT_LIMIT,
            'orderby' => 'menu_order title',
            'order' => 'ASC',
            'no_found_rows' => true,
            'fields' => 'ids',
        ]);
        foreach ($pages as $page_id) {
            $urls[] = get_permalink($page_id);
        }

        $remaining = self::LOCAL_CONTENT_LIMIT - count($urls);
        if ($remaining > 0) {
            $posts = get_posts([
                'post_type' => 'post',
                'post_status' => 'publish',
                'posts_per_page' => $remaining,
                'orderby' => 'date',
                'order' => 'DESC',
                'no_found_rows' => true,
                'fields' => 'ids',
            ]);
            foreach ($posts as $post_id) {
                $urls[] = get_permalink($post_id);
            }
        }

        return array_values(array_unique(array_filter($urls)));
    }

    private function fetch_sitemap_urls(string $sitemap_url, int $depth = 0): array
    {
        if ($depth > 2) {
            return [];
        }

        $response = wp_remote_get($sitemap_url, [
            'timeout' => 15,
        ]);
        if (is_wp_error($response)) {
            return [];
        }

        $body = (string) wp_remote_retrieve_body($response);
        if ($body === '') {
            return [];
        }

        libxml_use_internal_errors(true);
        $xml = simplexml_load_string($body);
        if (!$xml) {
            return [];
        }

        $root_name = $xml->getName();
        $urls = [];

        if ($root_name === 'urlset') {
            foreach ($xml->url as $url_node) {
                $loc = trim((string) $url_node->loc);
                if ($loc !== '') {
                    $urls[] = esc_url_raw($loc);
                }
                if (count($urls) >= 50) {
                    break;
                }
            }
        } elseif ($root_name === 'sitemapindex') {
            foreach ($xml->sitemap as $sitemap_node) {
                $loc = trim((string) $sitemap_node->loc);
                if ($loc === '') {
                    continue;
                }

                $urls = array_merge($urls, $this->fetch_sitemap_urls($loc, $depth + 1));
                if (count($urls) >= 50) {
                    $urls = array_slice($urls, 0, 50);
                    break;
                }
            }
        }

        return array_slice(array_filter($urls), 0, 50);
    }
}
