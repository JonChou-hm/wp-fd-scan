<?php

namespace SoftminalCache\App\Http\Controllers;

if (!defined('ABSPATH')) {
    exit;
}

use SoftminalCache\App\Ai\Access as AiAccess;
use SoftminalCache\App\Ai\Approvals;
use SoftminalCache\App\Ai\OAuth\Server as AiServer;
use SoftminalCache\App\Ai\Tokens as AiTokens;
use SoftminalCache\App\Admin\ReviewAsk;
use SoftminalCache\App\Cache\Config;
use SoftminalCache\App\Cache\ConfigFile;
use SoftminalCache\App\Cache\DropIn;
use SoftminalCache\App\Cache\Exclusions;
use SoftminalCache\App\Cache\LoopbackTest;
use SoftminalCache\App\Cache\PageCache;
use SoftminalCache\App\Cache\PostOptOut;
use SoftminalCache\App\Cache\Purger;
use SoftminalCache\App\Cache\Rules;
use SoftminalCache\App\Cache\ServerRules;
use SoftminalCache\App\Cache\SettingsService;
use SoftminalCache\App\Cache\Snapshots;
use SoftminalCache\App\Cache\StaticCopies;
use SoftminalCache\App\Cache\Stats;
use SoftminalCache\App\Cache\WpConfig;
use SoftminalCache\App\Check\SelfCheck;
use SoftminalCache\App\Core\Compat;
use SoftminalCache\App\Edge\Edge;
use SoftminalCache\App\Preload\HostLimits;
use SoftminalCache\App\Preload\Preloader;
use SoftminalCache\App\Core\Modules;
use SoftminalCache\App\Core\SafeMode;
use SoftminalCache\App\Images\Audit;
use SoftminalCache\App\Images\Bulk;
use SoftminalCache\App\Images\Compress;
use SoftminalCache\App\Images\CompressBulk;
use SoftminalCache\App\Images\Gravatar;
use SoftminalCache\App\Fonts\GoogleFonts;
use SoftminalCache\App\Images\Formats;
use SoftminalCache\App\Images\Stats as ImageStats;
use SoftminalCache\App\Bloat\Bloat;
use SoftminalCache\App\Cdn\Cdn;
use SoftminalCache\App\Cdn\CdnCheck;
use SoftminalCache\App\CriticalCss\CriticalCss;
use SoftminalCache\App\Hints\Hints;
use SoftminalCache\App\Fragments\FragmentCache;
use SoftminalCache\App\Fragments\Fragments;
use SoftminalCache\App\ObjectCache\ObjectCache;
use SoftminalCache\App\Images\Images;
use SoftminalCache\App\Js\Js;
use SoftminalCache\App\ScriptManager\Rules as ScriptRules;
use SoftminalCache\App\ScriptManager\Seen;
use SoftminalCache\Framework\Http\Controller;

/**
 * REST API for the admin screen. Every route requires manage_options (routes.php).
 */
class CacheController extends Controller
{
    public function status(\WP_REST_Request $request): \WP_REST_Response
    {
        return $this->success($this->payload());
    }

    public function saveSettings(\WP_REST_Request $request): \WP_REST_Response
    {
        if (ConfigFile::isManaged()) {
            return $this->error(__('These settings are managed by a config file, so they can’t be changed here.', 'softminal-cache'), 409);
        }

        $saved = SettingsService::save($this->validated($request, SettingsService::rules()));

        $payload = $this->payload();
        // A change that can break pages is followed by the self-check; it needs to know which change to undo.
        if ($saved['check'] !== null) {
            $payload['check'] = ['id' => $saved['check']];
        }

        return $this->success($payload, __('Settings saved.', 'softminal-cache'));
    }

    public function safeMode(\WP_REST_Request $request): \WP_REST_Response
    {
        $data = $this->validated($request, ['enabled' => 'required|boolean']);

        if (!SettingsService::safeMode((bool) filter_var($data['enabled'], FILTER_VALIDATE_BOOLEAN))) {
            return $this->error(__('Safe Mode is forced on in wp-config.php.', 'softminal-cache'), 409);
        }

        return $this->success(
            $this->payload(),
            Config::get()['safe_mode'] ? __('Safe Mode is on.', 'softminal-cache') : __('Safe Mode is off.', 'softminal-cache')
        );
    }

    /** Preload controls: start, pause, resume, stop, and one batch while the screen is open. */
    public function preload(\WP_REST_Request $request): \WP_REST_Response
    {
        $data = $this->validated($request, ['action' => 'required|in:start,pause,resume,stop,step']);

        switch ($data['action']) {
            case 'start':
                Preloader::start();
                break;
            case 'pause':
                Preloader::pause();
                break;
            case 'resume':
                Preloader::resume();
                break;
            case 'stop':
                Preloader::stop();
                break;
            default:
                Preloader::step();
        }

        return $this->success($this->payload());
    }

    /** Bulk conversion of existing images: start, pause, resume, stop, and one batch while the screen is open. */
    public function imagesBulk(\WP_REST_Request $request): \WP_REST_Response
    {
        $data = $this->validated($request, ['action' => 'required|in:start,pause,resume,stop,step']);

        switch ($data['action']) {
            case 'start':
                Bulk::start();
                break;
            case 'pause':
                Bulk::pause();
                break;
            case 'resume':
                Bulk::resume();
                break;
            case 'stop':
                Bulk::stop();
                break;
            default:
                Bulk::step();
        }

        return $this->success($this->payload());
    }

    /**
     * Compression of library images: compress existing images, resize huge ones (media audit), restore
     * the originals; pause, resume, stop, and one batch while the screen is open.
     */
    public function imagesCompress(\WP_REST_Request $request): \WP_REST_Response
    {
        $data = $this->validated($request, ['action' => 'required|in:compress,resize,restore,pause,resume,stop,step']);

        switch ($data['action']) {
            case 'compress':
            case 'resize':
            case 'restore':
                if (in_array(CompressBulk::state()['status'], ['running', 'paused'], true)) {
                    return $this->error(__('Another image job is still running. Stop it first.', 'softminal-cache'), 409);
                }
                CompressBulk::start((string) $data['action']);
                break;
            case 'pause':
                CompressBulk::pause();
                break;
            case 'resume':
                CompressBulk::resume();
                break;
            case 'stop':
                CompressBulk::stop();
                break;
            default:
                CompressBulk::step();
        }

        return $this->success($this->payload());
    }

    /** Media audit: start a scan, read one slice of the library, or throw the result away. */
    public function imagesAudit(\WP_REST_Request $request): \WP_REST_Response
    {
        $data = $this->validated($request, ['action' => 'required|in:start,step,stop']);

        switch ($data['action']) {
            case 'start':
                Audit::start();
                break;
            case 'stop':
                Audit::stop();
                break;
            default:
                Audit::step();
        }

        return $this->success($this->payload());
    }

    /** Self-check, step one: the server's look at the homepage and a post, and what the browser needs. */
    public function checkStart(\WP_REST_Request $request): \WP_REST_Response
    {
        return $this->success(SelfCheck::start());
    }

    /** Self-check, step two: add what the browser saw; undoes the change if the site got worse. */
    public function checkFinish(\WP_REST_Request $request): \WP_REST_Response
    {
        $data = $this->validated($request, ['id' => 'required|integer', 'token' => 'required|string|max:64', 'browser' => 'present|array']);
        $result = SelfCheck::finish((int) $data['id'], (string) $data['token'], is_array($data['browser']) ? array_values($data['browser']) : []);

        return $this->success(['result' => $result] + $this->payload());
    }

    public function undo(\WP_REST_Request $request): \WP_REST_Response
    {
        if (SettingsService::undo() === null) {
            return $this->error(__('There is nothing to undo.', 'softminal-cache'), 409);
        }

        return $this->success($this->payload(), __('Last change undone.', 'softminal-cache'));
    }

    public function previewExclusions(\WP_REST_Request $request): \WP_REST_Response
    {
        $data = $this->validated($request, ['exclusions' => 'present|string|max:20000']);
        $lines = array_filter(array_map('trim', preg_split('/\R/', $data['exclusions']) ?: []), static fn(string $line): bool => $line !== '');
        $valid = Config::sanitizeExclusions($lines);

        return $this->success(Exclusions::preview($valid) + ['ignored' => count($lines) - count($valid)]);
    }

    public function purge(\WP_REST_Request $request): \WP_REST_Response
    {
        Purger::all();

        return $this->success($this->payload(), __('Cache cleared.', 'softminal-cache'));
    }

    /** The review card: "later" asks again in two weeks, "done" never again. */
    public function review(\WP_REST_Request $request): \WP_REST_Response
    {
        $data = $this->validated($request, ['answer' => 'required|in:later,done']);
        ReviewAsk::answer(get_current_user_id(), $data['answer'] === 'done' ? 'done' : 'later');

        return $this->success(ReviewAsk::status(get_current_user_id()));
    }

    /** Fetch one core file through a CDN address, to check its origin before it is used. */
    public function cdnTest(\WP_REST_Request $request): \WP_REST_Response
    {
        $data = $this->validated($request, ['url' => 'required|string|max:200']);

        return $this->success(CdnCheck::run((string) $data['url']));
    }

    public function test(\WP_REST_Request $request): \WP_REST_Response
    {
        return $this->success(LoopbackTest::run());
    }

    /** Prove that this server sends a file from the public folder; the rules stay only when it does. */
    public function staticCheck(\WP_REST_Request $request): \WP_REST_Response
    {
        StaticCopies::check();

        return $this->success($this->payload());
    }

    /** @return array<string, mixed> */
    private function payload(): array
    {
        $settings = Config::get();
        $state = Config::state();

        return [
            'settings'   => [
                'enabled'  => $settings['enabled'],
                'lifetime' => $settings['lifetime'],
                'mobile_cache' => $settings['mobile_cache'],
                'browser_cache' => $settings['browser_cache'],
                'compression' => $settings['compression'],
                'static_serving' => $settings['static_serving'],
                'status_header' => $settings['status_header'],
                'preload_after_purge' => $settings['preload_after_purge'],
                'preload_speed' => $settings['preload_speed'],
                'modules' => $settings['modules'],
                'logged_in_cache' => $settings['logged_in_cache'],
                'cache_404_feeds' => $settings['cache_404_feeds'],
                'stale_while_revalidate' => $settings['stale_while_revalidate'],
                'exclusions'  => implode("\n", $settings['exclusions']),
                'cookies'  => implode("\n", $settings['cookies']),
                'ignored_params' => implode("\n", $settings['ignored_params']),
                'user_agents' => implode("\n", $settings['user_agents']),
                'purge_urls' => implode("\n", $settings['purge_urls']),
                'lifetime_rules' => $settings['lifetime_rules'],
            ],
            'lifetimes'  => Config::LIFETIMES,
            'ruleLifetimes' => Config::RULE_LIFETIMES,
            'notCached' => PostOptOut::listed(),
            'builtinCookies' => Rules::BYPASS_COOKIES,
            'defaultParams' => Rules::IGNORED_QUERY,
            'mode'       => PageCache::mode(),
            'dropin'     => DropIn::status(),
            'wpCache'    => WpConfig::isOn(),
            'server'     => [
                'software'    => ServerRules::software(),
                'canWrite'    => ServerRules::canWrite(),
                'multisite'   => is_multisite(),
                'rulesActive' => ServerRules::hasBlock(),
                'apacheRules' => implode("\n", ServerRules::apacheLines($settings)),
                'nginxRules'  => ServerRules::nginxRules($settings + ['browser_cache' => true, 'compression' => true], ServerRules::cacheUrlPath()),
                'static'      => StaticCopies::status(),
            ],
            'preload'    => Preloader::status(),
            'imagesBulk' => Bulk::status(),
            'imagesCompress' => CompressBulk::status(),
            'configFile' => ConfigFile::summary(),
            'imageAudit' => Audit::status(),
            'imageStats' => ImageStats::summary(),
            'lastCheck'  => SelfCheck::last(),
            'moduleInfo' => [
                'bloat' => ['overlap' => Compat::overlaps('bloat'), 'heartbeat' => Bloat::HEARTBEAT, 'revisions' => Bloat::REVISIONS],
                'css'   => ['overlap' => Compat::overlaps('css'), 'generated' => CriticalCss::status()],
                'html'  => ['overlap' => Compat::overlaps('html')],
                'cdn'   => ['overlap' => Compat::overlaps('cdn'), 'canEditUrls' => Cdn::mayChangeUrls(), 'hosts' => Config::hosts(), 'types' => array_keys(Cdn::TYPES), 'max' => Cdn::MAX_URLS],
                'script-manager' => ['overlap' => Compat::overlaps('script-manager'), 'seen' => Seen::all(), 'protected' => ScriptRules::PROTECTED, 'homeUrl' => home_url('/'), 'maxPages' => ScriptRules::MAX_PAGES],
                'fonts' => ['overlap' => Compat::overlaps('fonts')] + GoogleFonts::status(),
                'images' => ['overlap' => Compat::overlaps('images'), 'first' => Images::FIRST, 'formatsOverlap' => Compat::overlaps('image-formats'), 'formats' => Formats::supported(), 'qualities' => Formats::QUALITIES,
                    'compressOverlap' => Compat::overlaps('image-compress'), 'canCompress' => Compress::supported(), 'maxSides' => Compress::MAX_SIDES, 'gravatar' => Gravatar::status()],
                'js'    => ['overlap' => Compat::overlaps('js'), 'deferSupported' => Js::deferSupported()],
                'hints' => ['overlap' => Compat::overlaps('hints'), 'speculationOverlap' => Compat::overlaps('speculation'), 'coreSpeculation' => Hints::coreSpeculation(), 'suggested' => Hints::suggested(), 'max' => Hints::MAX],
                'fragments' => FragmentCache::info() + ['lifetimes' => Fragments::LIFETIMES, 'personalContent' => Compat::personalContentPlugin()],
            ],
            'canRevalidate' => function_exists('fastcgi_finish_request') || function_exists('litespeed_finish_request'),
            'wpCacheLine' => "define( 'WP_CACHE', true );",
            'multisite'  => is_multisite(),
            'stats'      => Stats::collect(),
            'visits'     => Stats::visits(),
            'lastPurge'  => isset($state['last_purge']) ? (int) $state['last_purge'] : null,
            'safeMode'   => ['on' => SafeMode::active(), 'source' => SafeMode::source()],
            'review'     => ReviewAsk::status(get_current_user_id()),
            'objectCache' => ObjectCache::status(),
            // AI requests waiting for the owner's OK: a count on the AI tab.
            'aiWaiting'  => AiAccess::enabled() ? Approvals::instance()->waitingCount() : 0,
            // AI access on the sidebar and the Overview (redesign 2026-11-14): on/off, switched off in
            // wp-config.php, and how many apps (tokens and sign-ins) can use the site.
            'ai'         => [
                'enabled' => AiAccess::enabled(),
                'killed'  => AiAccess::killed(),
                'apps'    => count(AiTokens::all()) + count(AiServer::instance()->connections()),
            ],
            'edge'       => Edge::status() + ['overlaps' => ['cloudflare' => Compat::overlaps('cloudflare'), 'bunny' => Compat::overlaps('bunny'), 'varnish' => Compat::overlaps('varnish')]],
            'compat'     => Compat::summary() + ['moduleErrors' => Modules::errors()],
            'undo'       => $this->undoPayload(),
            'now'        => time(),
        ];
    }

    /** @return array{label: string, at: int}|null */
    private function undoPayload(): ?array
    {
        $change = Snapshots::undoable();

        return $change === null ? null : ['id' => $change['id'], 'label' => $change['label'], 'at' => $change['at']];
    }
}
