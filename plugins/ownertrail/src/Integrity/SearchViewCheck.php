<?php
namespace OwnerTrail\Integrity;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

use OwnerTrail\Http\HttpClientInterface;
use OwnerTrail\Http\HttpResponse;
use OwnerTrail\Model\Event;
use OwnerTrail\Plugin;

/**
 * R11: what a search engine sees, against what a visitor sees.
 *
 * SEO spam hides from the people who could notice it. In the October 2026
 * case Googlebot got Japanese shop listings on every address while a
 * browser got the real site; /item/<ten digits> was a 404 to a browser and
 * a 200 to Googlebot; the sitemaps were replaced with 2,505 spam pages;
 * robots.txt pointed crawlers at the attacker's sitemap; and a visitor who
 * arrived from a Google search was sent to a scam shop. The owner saw
 * nothing wrong in a browser.
 *
 * Once a day, and when an owner presses Test now, this site asks itself
 * for its front page, its newest post and a page that does not exist,
 * three times each: as a browser, as Googlebot, and as a browser arriving
 * from a Google search. The crawler files (both sitemaps and robots.txt)
 * are asked for as a browser and as Googlebot. The answers are compared:
 * status, title, language, size, the links on the page, the hosts a
 * sitemap lists, and where a redirect goes. Only this site's own address
 * is ever requested, and no page content is stored.
 *
 * What it cannot see: spam keyed to Google's own IP addresses (a request
 * from the server's address is not one), and pages a cache answers the
 * same way for everyone. A firewall that refuses a crawler claiming to be
 * Google from a server address makes the result inconclusive, never a
 * finding.
 */
final class SearchViewCheck
{
    const RULE = 'R11';
    const SLUG = 'search-view';
    const RESULT_OPTION = 'ownertrail_search_view';
    const DAILY_HOOK = 'ownertrail_search_view_daily';

    const BROWSER = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Safari/537.36';
    const GOOGLEBOT = 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)';
    /** Sent only as the Referer header value; nothing is ever requested from it. */
    const SEARCH_REFERER = 'https://www.google.com/';

    /** The three ways of asking. */
    const PROFILES = array('browser', 'googlebot', 'from_google');

    /** The made-up page, as stored: the digits change on every run, the finding must not. */
    const MADE_UP = '/item/<ten digits>';
    /** The newest post, as stored: a new post must not make a new finding. */
    const RECENT = 'recent post';
    /** Files crawlers read: asked for as a browser and as Googlebot only, and never compared by size or title. */
    const CRAWLER_FILES = array('/sitemap.xml', '/wp-sitemap.xml', '/robots.txt');

    /** Han, hiragana and katakana: the spam is usually Japanese or Chinese. */
    const CJK = '/[\x{3040}-\x{30FF}\x{4E00}-\x{9FAF}]/u';
    /** Characters of those scripts in a crawler-only page that make it a finding. */
    const CJK_MIN = 50;
    /**
     * Two answers to the same page differing by more than this share of the
     * larger one are different pages. A busy page (a rotating banner, a
     * "latest posts" box, a nonce) moves by a few per cent between two
     * requests seconds apart; spam swapped in for the real page moves by far
     * more.
     */
    const SIZE_RATIO = 0.30;
    /** Below this, a few hundred bytes of difference is a large share of nothing: no size comparison. */
    const SIZE_FLOOR = 4096;
    /**
     * Same-site links only the crawler is shown. A link farm adds hundreds
     * (the spam pages link to each other so Google finds all of them); a
     * page that rotates a few related-post links adds a handful.
     */
    const LINK_FARM_MIN = 20;
    /** Distinct links read from one page at most: enough to see a farm, small enough for memory. */
    const MAX_LINKS = 2000;
    /** Seconds one run may take, so Test now finishes inside a 30-second host limit. */
    const TIME_BUDGET = 20;

    /**
     * Each of these alone is a serious finding. title_differs, lang_differs
     * and size_differs alone are medium: a page can legitimately vary for a
     * crawler (a cookie notice, a test of a new title). Two of them on the
     * same page are serious.
     */
    const HIGH = array('status_split', 'cjk_only_bot', 'bot_redirect', 'search_redirect', 'search_visitor_page', 'foreign_urls', 'foreign_robots', 'link_farm');
    const MEDIUM = array('title_differs', 'lang_differs', 'size_differs');

    /** @var Plugin */
    private $plugin;
    /** @var HttpClientInterface */
    private $http;
    /** @var string */
    private $home;
    /** @var callable(): string */
    private $digits;
    /** @var callable(): ?string */
    private $recentPost;

    /**
     * @param string                   $home       this site's home URL, with a trailing slash
     * @param callable(): string|null  $digits     ten digits for the made-up page; random by default
     * @param callable(): ?string|null $recentPost the newest published post's path relative to $home, or null when there is none
     */
    public function __construct(Plugin $plugin, HttpClientInterface $http, string $home, ?callable $digits = null, ?callable $recentPost = null)
    {
        $this->plugin = $plugin;
        $this->http = $http;
        $this->home = rtrim($home, '/') . '/';
        $this->digits = $digits ?: static function (): string {
            return (string) wp_rand(1000000000, 1999999999);
        };
        $this->recentPost = $recentPost ?: static function (): ?string {
            return null;
        };
    }

    /**
     * What is asked for: stored key => array(path, profiles).
     *
     * @return array<string, array{0: string, 1: string[]}>
     */
    public function pages(): array
    {
        $all = self::PROFILES;
        $crawler = array('browser', 'googlebot');
        $pages = array('/' => array('/', $all));
        $recent = ($this->recentPost)();
        if (is_string($recent) && $recent !== '' && $recent !== '/') {
            $pages[self::RECENT] = array('/' . ltrim($recent, '/'), $all);
        }
        // Spam kits answer made-up product pages; /item/<ten digits> is the
        // shape seen in the wild, and any real site 404s it.
        $pages[self::MADE_UP] = array('/item/' . ($this->digits)(), $all);
        foreach (self::CRAWLER_FILES as $file) {
            $pages[$file] = array($file, $crawler);
        }

        return $pages;
    }

    /**
     * @return array{checked: int, verdict: string, pages: array<string, array>, signals: array<string, array<string, int[]>>}
     */
    public function run(int $now): array
    {
        $pages = array();
        $signals = array();
        $reached = false;
        $incomplete = false;
        $started = microtime(true);
        foreach ($this->pages() as $key => $page) {
            [$path, $profiles] = $page;
            $seen = array('browser' => null, 'googlebot' => null, 'from_google' => null);
            $links = array('browser' => array(), 'googlebot' => array(), 'from_google' => array());
            foreach ($profiles as $profile) {
                if (microtime(true) - $started > self::TIME_BUDGET) {
                    // Not every page was asked for: say so rather than call it clean.
                    $incomplete = true;
                    break 2;
                }
                [$seen[$profile], $links[$profile]] = $this->fetch($path, $profile);
                $reached = $reached || $seen[$profile]['status'] > 0;
                // One view that never arrived cannot be compared: not clean.
                $incomplete = $incomplete || $seen[$profile]['status'] === 0;
            }
            $html = !in_array($key, self::CRAWLER_FILES, true);
            $found = $this->compare($seen['browser'], $seen['googlebot'], $links['browser'], $links['googlebot'], $html);
            if ($seen['from_google'] !== null) {
                $found += $this->compareVisitor($seen['browser'], $seen['from_google']);
            }
            if (isset($found['blocked'])) {
                $incomplete = true;
                unset($found['blocked']);
            }
            if ($found !== array()) {
                ksort($found);
                $signals[$key] = $found;
            }
            $pages[$key] = $seen;
        }

        $verdict = !$reached ? 'unavailable' : ($signals !== array() ? 'cloaking' : ($incomplete ? 'inconclusive' : 'clean'));
        $result = array('checked' => $now, 'verdict' => $verdict, 'pages' => $pages, 'signals' => $signals);
        update_option(self::RESULT_OPTION, $result, false);
        if ($verdict !== 'unavailable') {
            $this->record($signals, $now, $verdict === 'clean');
        }

        return $result;
    }

    /** @return array{0: array, 1: array<string, bool>} the stored summary, and the page's same-site links (kept in memory only) */
    private function fetch(string $path, string $profile): array
    {
        $headers = array('User-Agent' => $profile === 'googlebot' ? self::GOOGLEBOT : self::BROWSER, 'Accept' => 'text/html,application/xml;q=0.9,*/*;q=0.8', 'Cache-Control' => 'no-cache', 'Pragma' => 'no-cache');
        if ($profile === 'from_google') {
            $headers['Referer'] = self::SEARCH_REFERER;
        }
        $response = $this->http->get($this->home . ltrim($path, '/'), $headers);
        $links = $this->links((string) $response->body);
        $summary = self::summarise($response);
        $summary['links'] = count($links);

        return array($summary, $links);
    }

    /**
     * What is kept of a response: never its body.
     *
     * @return array{status: int, bytes: int, title: string, lang: string, cjk: int, redirect: string, error: string, hosts: string[], sitemaps: string[], links: int}
     */
    public static function summarise(HttpResponse $response): array
    {
        $body = (string) $response->body;
        $title = '';
        if (preg_match('#<title[^>]*>(.*?)</title>#is', $body, $m)) {
            $title = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(wp_strip_all_tags($m[1]), ENT_QUOTES, 'UTF-8')));
            $title = function_exists('mb_substr') ? mb_substr($title, 0, 120) : substr($title, 0, 120);
        }
        $lang = '';
        if (preg_match('#<html\b[^>]*?\slang\s*=\s*["\']?([A-Za-z0-9_-]{1,35})#i', $body, $m)) {
            $lang = strtolower($m[1]);
        }
        $cjk = preg_match_all(self::CJK, $body);
        $locations = array();
        if (preg_match_all('#<loc>\s*([^<\s]+)\s*</loc>#i', $body, $m)) {
            $locations = array_slice($m[1], 0, 2000);
        }
        // Sitemap: lines, as robots.txt has them. Only the start of a line
        // counts, so a page that merely mentions the word is not one.
        $sitemaps = array();
        if (preg_match_all('/^\s*sitemap\s*:\s*(\S+)/im', $body, $m)) {
            $sitemaps = array_slice($m[1], 0, 50);
        }

        return array(
            'status' => $response->status !== null ? (int) $response->status : 0,
            'bytes' => strlen($body),
            'title' => $title,
            'lang' => $lang,
            'cjk' => is_int($cjk) ? $cjk : 0,
            'redirect' => isset($response->headers['location']) ? (string) $response->headers['location'] : '',
            'error' => $response->error !== null ? (string) $response->error : '',
            'hosts' => self::hosts($locations),
            'sitemaps' => self::hosts($sitemaps),
            'links' => 0,
        );
    }

    /** @param string[] $urls @return string[] the distinct hosts, www. dropped */
    private static function hosts(array $urls): array
    {
        $hosts = array();
        foreach ($urls as $url) {
            $host = self::bareHost((string) wp_parse_url(html_entity_decode((string) $url, ENT_QUOTES | ENT_XML1, 'UTF-8'), PHP_URL_HOST));
            if ($host !== '') {
                $hosts[$host] = true;
            }
        }

        return array_slice(array_keys($hosts), 0, 10);
    }

    /** @return array<string, bool> the distinct same-site addresses a page links to, path and query only */
    private function links(string $body): array
    {
        $links = array();
        if (!preg_match_all('#<a\s[^>]*?href\s*=\s*["\']?([^"\'\s>]+)#i', $body, $m)) {
            return $links;
        }
        $mine = self::bareHost((string) wp_parse_url($this->home, PHP_URL_HOST));
        foreach ($m[1] as $href) {
            $href = html_entity_decode((string) $href, ENT_QUOTES, 'UTF-8');
            if ($href === '' || $href[0] === '#' || preg_match('#^(mailto|tel|javascript|data):#i', $href)) {
                continue;
            }
            if (preg_match('#^(https?:)?//#i', $href)) {
                $host = self::bareHost((string) wp_parse_url((strpos($href, '//') === 0 ? 'https:' : '') . $href, PHP_URL_HOST));
                if ($host === '' || $host !== $mine) {
                    continue;
                }
            }
            $path = (string) wp_parse_url($href, PHP_URL_PATH);
            $query = self::stableQuery((string) wp_parse_url($href, PHP_URL_QUERY));
            $links[($path !== '' ? $path : '/') . ($query !== '' ? '?' . $query : '')] = true;
            if (count($links) >= self::MAX_LINKS) {
                break;
            }
        }

        return $links;
    }

    /**
     * Googlebot's answer against a browser's.
     *
     * @param array<string, bool> $browserLinks
     * @param array<string, bool> $botLinks
     *
     * @return array<string, int[]> signal => (no lines for pages)
     */
    public function compare(array $browser, array $bot, array $browserLinks = array(), array $botLinks = array(), bool $html = true): array
    {
        $signals = array();
        $ok = static function (int $status): bool {
            return $status >= 200 && $status < 300;
        };

        if ($ok($bot['status']) && $browser['status'] >= 300) {
            $signals['status_split'] = array();
        }
        if ($ok($browser['status']) && in_array($bot['status'], array(401, 403, 406, 429, 503), true)) {
            // A firewall refusing a "Googlebot" that is not from Google: not cloaking.
            $signals['blocked'] = array();
        }
        if ($bot['redirect'] !== '' && $this->foreign($bot['redirect']) && !($browser['redirect'] !== '' && $this->foreign($browser['redirect']))) {
            $signals['bot_redirect'] = array();
        }
        if ($ok($bot['status']) && $bot['cjk'] >= self::CJK_MIN && $bot['cjk'] > 10 * $browser['cjk'] && !isset($signals['status_split'])) {
            $signals['cjk_only_bot'] = array();
        }
        if ($html && $ok($bot['status']) && $ok($browser['status'])) {
            if (self::titleOf($bot) !== self::titleOf($browser)) {
                $signals['title_differs'] = array();
            }
            if (self::langOf($bot) !== self::langOf($browser)) {
                $signals['lang_differs'] = array();
            }
            if (self::sizesDiffer($browser['bytes'], $bot['bytes'])) {
                $signals['size_differs'] = array();
            }
            $extra = count(array_diff_key($botLinks, $browserLinks));
            if ($extra >= self::LINK_FARM_MIN && count($botLinks) > 2 * count($browserLinks)) {
                $signals['link_farm'] = array();
            }
        }
        foreach (array($browser, $bot) as $seen) {
            foreach ($seen['hosts'] as $host) {
                if ($this->foreign('https://' . $host . '/')) {
                    $signals['foreign_urls'] = array();
                    break 2;
                }
            }
        }
        // "Allow: /" on its own is ordinary; a sitemap on another host is not.
        foreach (array($browser, $bot) as $seen) {
            foreach (isset($seen['sitemaps']) ? $seen['sitemaps'] : array() as $host) {
                if ($this->foreign('https://' . $host . '/')) {
                    $signals['foreign_robots'] = array();
                    break 2;
                }
            }
        }

        return $signals;
    }

    /** A visitor arriving from a Google search, against a visitor who typed the address. */
    public function compareVisitor(array $browser, array $fromGoogle): array
    {
        $signals = array();
        $ok = static function (int $status): bool {
            return $status >= 200 && $status < 300;
        };
        if ($fromGoogle['redirect'] !== '' && $fromGoogle['redirect'] !== $browser['redirect'] && $this->foreign($fromGoogle['redirect'])) {
            $signals['search_redirect'] = array();
        }
        if ($ok($fromGoogle['status']) && $browser['status'] >= 300 && !isset($signals['search_redirect'])) {
            $signals['search_visitor_page'] = array();
        } elseif ($ok($fromGoogle['status']) && $ok($browser['status'])
            && (self::titleOf($fromGoogle) !== self::titleOf($browser) || self::langOf($fromGoogle) !== self::langOf($browser)
                || self::sizesDiffer($browser['bytes'], $fromGoogle['bytes'])
                || ($fromGoogle['cjk'] >= self::CJK_MIN && $fromGoogle['cjk'] > 10 * $browser['cjk']))) {
            $signals['search_visitor_page'] = array();
        }

        return $signals;
    }

    /** Titles compared without case or spacing: a theme reformatting one is not a different page. */
    private static function titleOf(array $seen): string
    {
        $title = (string) $seen['title'];

        return (string) preg_replace('/\s+/u', ' ', function_exists('mb_strtolower') ? mb_strtolower($title) : strtolower($title));
    }

    /** The language without its region: en-GB and en are the same language. */
    private static function langOf(array $seen): string
    {
        $lang = isset($seen['lang']) ? (string) $seen['lang'] : '';
        $parts = explode('-', str_replace('_', '-', $lang));

        return (string) $parts[0];
    }

    /**
     * The query string without what changes on every request: nonces,
     * cache-busters, timestamps and tracking tags. Two fetches of the same
     * page then list the same links, so only links shown to one visitor and
     * not the other count.
     */
    public static function stableQuery(string $query): string
    {
        if ($query === '') {
            return '';
        }
        parse_str($query, $params);
        $keep = array();
        foreach ($params as $name => $value) {
            $lower = strtolower((string) $name);
            if (preg_match('/^(_?wpnonce|nonce|_wp_http_referer|ver|v|t|ts|time|timestamp|cb|cache|nocache|rand|_|token|csrf|fbclid|gclid|msclkid|utm_[a-z]+)$/', $lower)) {
                continue;
            }
            $keep[$lower] = $value;
        }
        ksort($keep);

        return http_build_query($keep);
    }

    private static function sizesDiffer(int $a, int $b): bool
    {
        $larger = max($a, $b);

        return $larger >= self::SIZE_FLOOR && abs($a - $b) > self::SIZE_RATIO * $larger;
    }

    /** How serious one page's signals are together. */
    public static function pageSeverity(array $found): string
    {
        $codes = array_keys($found);
        if (array_intersect($codes, self::HIGH) !== array()) {
            return Event::SEVERITY_HIGH;
        }
        $medium = array_intersect($codes, self::MEDIUM);
        if (count($medium) >= 2) {
            return Event::SEVERITY_HIGH;
        }

        return $medium !== array() ? Event::SEVERITY_MEDIUM : Event::SEVERITY_LOW;
    }

    private function foreign(string $url): bool
    {
        $mine = self::bareHost((string) wp_parse_url($this->home, PHP_URL_HOST));
        $host = self::bareHost((string) wp_parse_url($url, PHP_URL_HOST));

        // A relative redirect stays on this site.
        return $host !== '' && $mine !== '' && $host !== $mine;
    }

    private static function bareHost(string $host): string
    {
        $host = strtolower(trim($host));

        return strpos($host, 'www.') === 0 ? substr($host, 4) : $host;
    }

    /** One finding per new set of signals; a note on the open one once it is all clean. */
    private function record(array $signals, int $now, bool $clean = true): void
    {
        $events = $this->plugin->events();
        $open = array_values(array_filter($events->forSlugSince(self::SLUG, 0), static function (Event $event): bool {
            return $event->ruleId === self::RULE && $event->acknowledgedAt === null && $event->id !== null;
        }));
        if ($signals === array()) {
            if (!$clean) {
                return; // nothing seen, but not everything was looked at
            }
            foreach ($open as $event) {
                if (!isset($event->detail['restored_at'])) {
                    $events->markRestored((int) $event->id, $now);
                }
            }

            return;
        }
        $severity = Event::SEVERITY_LOW;
        $flat = array();
        foreach ($signals as $page => $found) {
            ksort($found);
            $flat[] = $page . ':' . implode(',', array_keys($found));
            $rank = self::pageSeverity($found);
            if (Event::severityRank($rank) > Event::severityRank($severity)) {
                $severity = $rank;
            }
        }
        sort($flat);
        $fingerprint = md5(implode("\n", $flat));
        $summary = __('Search engines are shown something visitors are not. This is how SEO spam hides from the site\'s owner.', 'ownertrail');
        $event = new Event(self::SLUG, self::RULE, $severity, $summary, array('signals' => $signals, 'fingerprint' => $fingerprint), $now);
        if (\OwnerTrail\Storage\Findings::record($events, $event) === null) {
            return;
        }
        \OwnerTrail\Notify\UrgentAlert::take($event, false);
    }

    /** What a signal means, for the Code screen and the history. */
    public static function label(string $signal): string
    {
        $labels = array(
            'status_split' => __('visitors get an error, Googlebot gets a page', 'ownertrail'),
            'cjk_only_bot' => __('Googlebot gets a page full of Chinese or Japanese text that visitors never see', 'ownertrail'),
            'title_differs' => __('Googlebot gets a page with a different title', 'ownertrail'),
            'lang_differs' => __('Googlebot gets a page in a different language', 'ownertrail'),
            'size_differs' => __('Googlebot gets a page of a very different size', 'ownertrail'),
            'link_farm' => __('Googlebot gets a page full of links to this site that visitors never see', 'ownertrail'),
            'bot_redirect' => __('Googlebot is sent to another site', 'ownertrail'),
            'search_redirect' => __('visitors arriving from a Google search are sent to another site', 'ownertrail'),
            'search_visitor_page' => __('visitors arriving from a Google search get a different page', 'ownertrail'),
            'foreign_urls' => __('the sitemap lists pages on another site', 'ownertrail'),
            'foreign_robots' => __('robots.txt points search engines at a sitemap on another site', 'ownertrail'),
            // Findings recorded before 1.3.0 still name this one.
            'different_page' => __('Googlebot gets a much larger page with a different title', 'ownertrail'),
        );

        return isset($labels[$signal]) ? $labels[$signal] : $signal;
    }

    /** How a stored page key reads on screen. */
    public static function pageLabel(string $key): string
    {
        return $key === self::RECENT ? __('The newest post', 'ownertrail') : $key;
    }

    public static function fromWordPress(Plugin $plugin): self
    {
        return new self($plugin, new \OwnerTrail\Http\LoopbackClient(), home_url('/'), null, static function (): ?string {
            $posts = get_posts(array('numberposts' => 1, 'post_status' => 'publish', 'post_type' => 'post', 'orderby' => 'date', 'order' => 'DESC'));
            if (!is_array($posts) || $posts === array()) {
                return null;
            }
            $url = get_permalink($posts[0]);
            $home = home_url('/');
            // Only a post at this site's own address: a mapped domain is not asked for.
            if (!is_string($url) || strpos($url, $home) !== 0) {
                return null;
            }

            return '/' . ltrim(substr($url, strlen($home)), '/');
        });
    }
}
