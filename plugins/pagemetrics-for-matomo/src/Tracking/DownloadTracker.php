<?php

declare(strict_types=1);

namespace Pagemachine\WordPress\MatomoTracking\Tracking;

use DOMDocument;
use DOMElement;
use GuzzleHttp\Psr7\ServerRequest;
use Pagemachine\MatomoTracking\Tracking\Attributes\ActionName;
use Pagemachine\MatomoTracking\Tracking\Attributes\AuthToken;
use Pagemachine\MatomoTracking\Tracking\Attributes\Download;
use Pagemachine\MatomoTracking\Tracking\Attributes\SiteId;
use Pagemachine\MatomoTracking\Tracking\Attributes\VisitorIpAddress;
use Pagemachine\WordPress\MatomoTracking\Config\SettingsRepository;
use Pagemachine\WordPress\MatomoTracking\Matomo\MatomoClientFactory;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use Throwable;

use function add_action;
use function add_filter;
use function add_query_arg;
use function apply_filters;
use function base64_decode;
use function base64_encode;
use function esc_url_raw;
use function filter_var;
use function home_url;
use function in_array;
use function in_the_loop;
use function is_main_query;
use function is_string;
use function libxml_clear_errors;
use function libxml_use_internal_errors;
use function preg_match;
use function wp_parse_url;
use function pathinfo;
use function rawurldecode;
use function rawurlencode;
use function sanitize_text_field;
use function strtolower;
use function trim;
use function wp_http_validate_url;
use function wp_safe_redirect;
use function wp_unslash;
use const FILTER_VALIDATE_IP;
use const LIBXML_HTML_NOIMPLIED;
use const LIBXML_HTML_NODEFDTD;
use const PATHINFO_EXTENSION;
use const PHP_URL_PATH;

final class DownloadTracker
{
    private const QUERY_KEY = 'pm_matomo_download';

    private const LABEL_KEY = 'pm_matomo_label';

    /**
     * @var string[]
     */
    private array $fileExtensions = [
        'pdf',
        'zip',
        'rar',
        '7z',
        'doc',
        'docx',
        'xls',
        'xlsx',
        'ppt',
        'pptx',
        'mp3',
        'mp4',
        'mov',
        'avi',
        'csv',
        'txt',
    ];

    public function __construct(
        private readonly SettingsRepository $settingsRepository,
        private readonly MatomoClientFactory $matomoFactory,
        private readonly LoggerInterface $logger
    ) {
    }

    public function init(): void
    {
        add_filter('query_vars', function (array $vars): array {
            $vars[] = self::QUERY_KEY;
            $vars[] = self::LABEL_KEY;

            return $vars;
        });

        add_filter('the_content', [$this, 'filterContent'], 99);
        add_filter('render_block', [$this, 'filterBlock'], 99, 2);

        add_action('template_redirect', [$this, 'handleRedirect'], 1);
    }

    public function filterContent(string $content): string
    {
        $settings = $this->settingsRepository->get();

        if (!$settings->downloadTrackingEnabled()) {
            return $content;
        }

        if (!is_main_query() || !in_the_loop()) {
            return $content;
        }

        $shouldRewrite = apply_filters(
            'pm_matomo_tracking_should_rewrite_downloads',
            true,
            $content
        );

        if ($shouldRewrite !== true) {
            return $content;
        }

        return $this->rewriteHtml($content);
    }

    public function filterBlock(string $blockContent, array $block): string
    {
        $blockName = $block['blockName'] ?? '';

        if ($blockName !== 'core/file') {
            return $blockContent;
        }

        $settings = $this->settingsRepository->get();

        if (!$settings->downloadTrackingEnabled()) {
            return $blockContent;
        }

        $shouldRewrite = apply_filters(
            'pm_matomo_tracking_should_rewrite_downloads',
            true,
            $blockContent
        );

        if ($shouldRewrite !== true) {
            return $blockContent;
        }

        return $this->rewriteHtml($blockContent);
    }

    private function rewriteHtml(string $html): string
    {
        $libxmlState = libxml_use_internal_errors(true);

        $dom = new DOMDocument();
        $loaded = $dom->loadHTML(
            '<meta http-equiv="Content-Type" content="text/html; charset=utf-8"><body>' . $html . '</body>',
            LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
        );

        if (!$loaded) {
            libxml_clear_errors();
            libxml_use_internal_errors($libxmlState);

            return $html;
        }

        $rewrittenCount = 0;

        foreach ($dom->getElementsByTagName('a') as $link) {
            if (!$link instanceof DOMElement) {
                continue;
            }

            $href = $link->getAttribute('href');
            if ($href === '') {
                continue;
            }

            if (!$this->shouldRewriteUrl($href)) {
                continue;
            }

            $targetUrl = $this->buildTrackingUrl($href, trim($link->textContent));
            $link->setAttribute('href', $targetUrl);
            $link->setAttribute('data-pm-matomo-download', '1');
            ++$rewrittenCount;
        }

        $body = $dom->getElementsByTagName('body')->item(0);
        $rewritten = '';

        if ($body instanceof DOMElement) {
            foreach ($body->childNodes as $child) {
                $rewritten .= $dom->saveHTML($child);
            }
        } else {
            $rewritten = $dom->saveHTML();
        }

        libxml_clear_errors();
        libxml_use_internal_errors($libxmlState);

        return is_string($rewritten) ? $rewritten : $html;
    }

    public function handleRedirect(): void
    {
        $encodedTargetRaw = filter_input(INPUT_GET, self::QUERY_KEY, FILTER_DEFAULT);

        if ($encodedTargetRaw === null) {
            return;
        }

        $settings = $this->settingsRepository->get();

        if (!$settings->downloadTrackingEnabled()) {
            return;
        }

        $encodedTargetCandidate = sanitize_text_field(wp_unslash((string) $encodedTargetRaw));
        if ($encodedTargetCandidate === '' || !preg_match('/^[A-Za-z0-9=+\\/%_-]+$/', $encodedTargetCandidate)) {
            return;
        }

        $encodedTarget = $encodedTargetCandidate;

        $target = $encodedTarget !== '' ? base64_decode(rawurldecode($encodedTarget), true) : false;
        if (!is_string($target) || $target === '') {
            return;
        }

        $target = esc_url_raw($target);
        if ($target === '' || !wp_http_validate_url($target)) {
            return;
        }

        $label = '';
        $encodedLabelRaw = filter_input(INPUT_GET, self::LABEL_KEY, FILTER_DEFAULT);
        if ($encodedLabelRaw !== null) {
            $encodedLabelCandidate = sanitize_text_field(wp_unslash((string) $encodedLabelRaw));
            if ($encodedLabelCandidate !== '' && preg_match('/^[A-Za-z0-9=+\\/%_-]+$/', $encodedLabelCandidate)) {
                $encodedLabel = $encodedLabelCandidate;
                $decodedLabel = base64_decode(rawurldecode($encodedLabel), true);
                if (is_string($decodedLabel)) {
                    $label = sanitize_text_field(trim($decodedLabel));
                }
            }
        }

        $matomo = $this->matomoFactory->getMatomo($settings);
        $actionFactory = $this->matomoFactory->getActionFactory($settings);

        if ($matomo === null || $actionFactory === null) {
            $this->logger->debug('Matomo download tracking skipped: configuration incomplete');
            return;
        }

        $siteId = $settings->defaultSiteId();
        if ($siteId === null) {
            $this->logger->debug('Matomo download tracking skipped: no site ID configured');
            return;
        }

        $request = ServerRequest::fromGlobals();

        $action = $actionFactory->createActionFromRequest($request)
            ->withAttribute(new SiteId($siteId))
            ->withAttribute(new Download($target));

        if ($label !== '') {
            $action = $action->withAttribute(new ActionName($label));
        }

        if ($settings->authToken() !== null) {
            $action = $action->withAttribute(new AuthToken($settings->authToken()));
            $this->logger->debug('Matomo tracking: auth token applied (download)');

            $visitorIp = $this->resolveVisitorIp($request);
            if ($visitorIp !== '') {
                $action = $action->withAttribute(new VisitorIpAddress($visitorIp));
                $this->logger->debug('Matomo tracking: visitor IP applied (download)');
            }
        }

        try {
            $matomo->track($action);
            $this->logger->debug('Matomo download tracking request sent successfully');
        } catch (Throwable $exception) {
            $this->logger->warning(
                'Matomo download tracking failed: {error}',
                [
                    'error' => $exception->getMessage(),
                ]
            );
        }

        $status = (int) apply_filters('pm_matomo_tracking_download_redirect_status', 302, $target);
        wp_safe_redirect($target, $status);
        exit;
    }

    private function resolveVisitorIp(ServerRequestInterface $request): string
    {
        $remoteAddr = $request->getServerParams()['REMOTE_ADDR'] ?? '';

        /**
         * Filters the visitor IP forwarded to Matomo as the `cip` parameter.
         *
         * Defaults to REMOTE_ADDR. Sites behind a reverse proxy or CDN can
         * return the real client IP (e.g. from a trusted forwarded header).
         * Return an empty string to skip IP forwarding for the request.
         */
        $visitorIp = (string) apply_filters('pm_matomo_tracking_visitor_ip', $remoteAddr, $request);

        if ($visitorIp === '' || filter_var($visitorIp, FILTER_VALIDATE_IP) === false) {
            return '';
        }

        return $visitorIp;
    }

    private function shouldRewriteUrl(string $url): bool
    {
        $url = trim($url);

        if ($url === '') {
            return false;
        }

        // Allow developers to completely bypass rewriting through a filter.
        $shouldRewrite = apply_filters(
            'pm_matomo_tracking_is_download_url',
            null,
            $url,
            $this->fileExtensions
        );

        if ($shouldRewrite !== null) {
            return (bool) $shouldRewrite;
        }

        $validatedUrl = wp_http_validate_url($url);
        if ($validatedUrl === false) {
            return false;
        }

        $path = wp_parse_url($validatedUrl, PHP_URL_PATH);
        if (!is_string($path)) {
            return false;
        }

        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        return in_array($extension, apply_filters('pm_matomo_tracking_download_extensions', $this->fileExtensions, $url), true);
    }

    private function buildTrackingUrl(string $target, string $label): string
    {
        $args = [
            self::QUERY_KEY => rawurlencode(base64_encode($target)),
        ];

        if ($label !== '') {
            $args[self::LABEL_KEY] = rawurlencode(base64_encode($label));
        }

        $trackingUrl = add_query_arg($args, home_url('/'));

        return apply_filters('pm_matomo_tracking_download_url', $trackingUrl, $target, $label);
    }
}
