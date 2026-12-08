<?php
/**
 * DominoPost SEO Suite - Link Counter & Orphan Content Detector.
 *
 * @package DominoPost
 */

if (!defined('ABSPATH') && !defined('DOMINOPOST_CLI_TEST')) {
    exit;
}

class DominoPost_SEO_Links
{
    /**
     * Parse HTML content to extract all href targets.
     *
     * @param string $content
     * @return array
     */
    public static function extract_hrefs($content)
    {
        if (empty($content) || false === strpos($content, '<a')) {
            return array();
        }

        $hrefs = array();
        if (preg_match_all('/<a\s+[^>]*?href=([\'"])(.*?)\1/is', $content, $matches)) {
            foreach ($matches[2] as $href) {
                $trimmed = trim($href);
                if ($trimmed !== '' && $trimmed !== '#' && 0 !== strpos($trimmed, 'javascript:') && 0 !== strpos($trimmed, 'mailto:')) {
                    $hrefs[] = $trimmed;
                }
            }
        }
        return $hrefs;
    }

    /**
     * Check if a URL is internal based on home_url and relative path formats.
     */
    public static function is_internal_url($url, $home_url)
    {
        if (0 === strpos($url, '/') && 0 !== strpos($url, '//')) {
            return true;
        }

        $parsed_home = parse_url($home_url);
        $parsed_url  = parse_url($url);

        if (empty($parsed_url['host'])) {
            return true;
        }

        return isset($parsed_home['host']) && strtolower($parsed_home['host']) === strtolower($parsed_url['host']);
    }

    /**
     * Normalize URL path for stable matching.
     */
    public static function normalize_path($url)
    {
        $path = parse_url($url, PHP_URL_PATH);
        if ($path === null || $path === '') {
            $path = '/';
        }
        return '/' . trim($path, '/') . '/';
    }

    /**
     * Analyze post link distribution, count inbound/outbound links, and detect orphan posts.
     */
    public static function analyze_post_links($posts, $home_url = '', $permalink_map = array())
    {
        if (empty($home_url) && function_exists('home_url')) {
            $home_url = home_url();
        }

        $inbound_counts  = array();
        $outbound_counts = array();
        $post_map        = array();
        $url_to_id       = array();

        // Pass 1: Initialize counters and map permalink paths
        foreach ($posts as $post) {
            $pid = is_object($post) ? (int) $post->ID : (int) $post['ID'];
            $inbound_counts[$pid]  = 0;
            $outbound_counts[$pid] = array('internal' => 0, 'external' => 0);
            $post_map[$pid]        = $post;

            $permalink = isset($permalink_map[$pid]) ? $permalink_map[$pid] : (function_exists('get_permalink') ? get_permalink($pid) : '');
            if ($permalink) {
                $norm_path = self::normalize_path($permalink);
                $url_to_id[$norm_path] = $pid;
            }
        }

        // Pass 2: Extract outbound links and accumulate inbound links
        foreach ($posts as $post) {
            $pid     = is_object($post) ? (int) $post->ID : (int) $post['ID'];
            $content = is_object($post) ? (string) $post->post_content : (string) $post['post_content'];
            $hrefs   = self::extract_hrefs($content);

            foreach ($hrefs as $href) {
                if (self::is_internal_url($href, $home_url)) {
                    $outbound_counts[$pid]['internal']++;
                    $target_path = self::normalize_path($href);
                    if (isset($url_to_id[$target_path])) {
                        $target_id = $url_to_id[$target_path];
                        if ($target_id !== $pid) { // do not count self-links as inbound
                            $inbound_counts[$target_id]++;
                        }
                    }
                } else {
                    $outbound_counts[$pid]['external']++;
                }
            }
        }

        // Pass 3: Identify orphans and calculate summary metrics
        $orphans        = array();
        $total_posts    = count($posts);
        $total_inbound  = 0;
        $total_outbound = 0;

        foreach ($posts as $post) {
            $pid      = is_object($post) ? (int) $post->ID : (int) $post['ID'];
            $title    = is_object($post) ? $post->post_title : $post['post_title'];
            $slug     = is_object($post) ? ($post->post_name ?? '') : ($post['post_name'] ?? '');
            $date     = is_object($post) ? ($post->post_date ?? '') : ($post['post_date'] ?? '');
            $inbound  = $inbound_counts[$pid];
            $outbound = $outbound_counts[$pid]['internal'];

            $total_inbound  += $inbound;
            $total_outbound += $outbound;

            if ($inbound === 0) {
                $url = isset($permalink_map[$pid]) ? $permalink_map[$pid] : (function_exists('get_permalink') ? get_permalink($pid) : '');
                $edit_url = function_exists('get_edit_post_link') ? get_edit_post_link($pid, 'raw') : '';
                $orphans[] = array(
                    'id'                => $pid,
                    'title'             => $title ? $title : ('#' . $pid),
                    'slug'              => $slug,
                    'url'               => $url,
                    'edit_url'          => $edit_url,
                    'date'              => $date,
                    'outbound_internal' => $outbound,
                    'outbound_external' => $outbound_counts[$pid]['external'],
                );
            }
        }

        $orphan_count     = count($orphans);
        $average_inbound  = $total_posts > 0 ? round($total_inbound / $total_posts, 2) : 0;
        $average_outbound = $total_posts > 0 ? round($total_outbound / $total_posts, 2) : 0;

        return array(
            'total_posts'      => $total_posts,
            'orphan_count'     => $orphan_count,
            'healthy_count'    => $total_posts - $orphan_count,
            'average_inbound'  => $average_inbound,
            'average_outbound' => $average_outbound,
            'inbound_counts'   => $inbound_counts,
            'outbound_counts'  => $outbound_counts,
            'orphans'          => $orphans,
        );
    }

    /**
     * WordPress runtime: Query published posts and perform link analysis.
     */
    public static function get_site_link_analytics()
    {
        $posts = get_posts(array(
            'post_type'      => array('post', 'page'),
            'post_status'    => 'publish',
            'posts_per_page' => 250,
            'orderby'        => 'date',
            'order'          => 'DESC',
        ));

        return self::analyze_post_links($posts, home_url());
    }

    /**
     * Contextual bidirectional link finder.
     * Identifies inbound and outbound link targets with context and recommended anchor texts.
     */
    public static function find_bidirectional_opportunities($target, $candidates)
    {
        $target_id    = is_object($target) ? (int) $target->ID : (int) $target['ID'];
        $target_title = is_object($target) ? $target->post_title : $target['post_title'];
        $target_kw    = strtolower(trim((string) (is_object($target) ? ($target->focus_kw ?? '') : ($target['focus_kw'] ?? ''))));
        if ($target_kw === '') {
            $target_kw = strtolower($target_title);
        }
        $target_content = is_object($target) ? $target->post_content : $target['post_content'];

        $inbound  = array();
        $outbound = array();

        foreach ($candidates as $cand) {
            $cid = is_object($cand) ? (int) $cand->ID : (int) $cand['ID'];
            if ($cid === $target_id) {
                continue;
            }

            $ctitle   = is_object($cand) ? $cand->post_title : $cand['post_title'];
            $ckw      = strtolower(trim((string) (is_object($cand) ? ($cand->focus_kw ?? '') : ($cand['focus_kw'] ?? ''))));
            $ccontent = is_object($cand) ? $cand->post_content : $cand['post_content'];

            // Inbound check: Candidate mentions target keyword
            if ($target_kw !== '' && false !== stripos(strip_tags($ccontent), $target_kw)) {
                $inbound[] = array(
                    'from_id'          => $cid,
                    'from_title'       => $ctitle,
                    'target_id'        => $target_id,
                    'suggested_anchor' => $target_kw,
                );
            }

            // Outbound check: Target mentions candidate keyword or title
            $search_kw = $ckw !== '' ? $ckw : strtolower($ctitle);
            if ($search_kw !== '' && false !== stripos(strip_tags($target_content), $search_kw)) {
                $outbound[] = array(
                    'from_id'          => $target_id,
                    'target_id'        => $cid,
                    'target_title'     => $ctitle,
                    'suggested_anchor' => $search_kw,
                );
            }
        }

        return array(
            'inbound'  => array_slice($inbound, 0, 3),
            'outbound' => array_slice($outbound, 0, 3),
        );
    }
}
