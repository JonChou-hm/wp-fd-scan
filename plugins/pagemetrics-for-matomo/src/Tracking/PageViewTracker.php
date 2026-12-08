<?php

declare(strict_types=1);

namespace Pagemachine\WordPress\MatomoTracking\Tracking;

use GuzzleHttp\Psr7\ServerRequest;
use Pagemachine\MatomoTracking\Tracking\Attributes\ActionName;
use Pagemachine\MatomoTracking\Tracking\Attributes\AuthToken;
use Pagemachine\MatomoTracking\Tracking\Attributes\ReferrerUrl;
use Pagemachine\MatomoTracking\Tracking\Attributes\SiteId;
use Pagemachine\MatomoTracking\Tracking\Attributes\VisitorIpAddress;
use Pagemachine\WordPress\MatomoTracking\Config\SettingsRepository;
use Pagemachine\WordPress\MatomoTracking\Matomo\MatomoClientFactory;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use Throwable;

use function apply_filters;
use function esc_url_raw;
use function filter_var;
use function is_admin;
use function wp_doing_ajax;
use function wp_doing_cron;
use function wp_get_document_title;
use function wp_get_raw_referer;
use const FILTER_VALIDATE_IP;

final class PageViewTracker
{
    public function __construct(
        private readonly SettingsRepository $settingsRepository,
        private readonly MatomoClientFactory $matomoFactory,
        private readonly LoggerInterface $logger
    ) {
    }

    public function trackCurrentRequest(): void
    {
        if (is_admin() || wp_doing_ajax() || wp_doing_cron()) {
            return;
        }

        $settings = $this->settingsRepository->get();
        $matomo = $this->matomoFactory->getMatomo($settings);
        $actionFactory = $this->matomoFactory->getActionFactory($settings);

        if ($matomo === null || $actionFactory === null) {
            $this->logger->debug('Matomo tracking skipped: configuration incomplete');
            return;
        }

        $shouldTrack = apply_filters(
            'pm_matomo_tracking_should_track_request',
            true,
            $settings
        );

        if ($shouldTrack !== true) {
            $this->logger->debug('Matomo tracking skipped by filter for current request');
            return;
        }

        $request = ServerRequest::fromGlobals();

        $siteId = $settings->defaultSiteId();
        if ($siteId === null) {
            $this->logger->debug('Matomo tracking skipped: no site ID configured');
            return;
        }

        $action = $actionFactory
            ->createActionFromRequest($request)
            ->withAttribute(new SiteId($siteId));

        $title = wp_get_document_title();
        if ($title !== '') {
            $action = $action->withAttribute(new ActionName($title));
        }

        $referrer = wp_get_raw_referer();
        if (is_string($referrer) && $referrer !== '') {
            $action = $action->withAttribute(new ReferrerUrl(esc_url_raw($referrer)));
        }

        if ($settings->authToken() !== null) {
            $action = $action->withAttribute(new AuthToken($settings->authToken()));
            $this->logger->debug('Matomo tracking: auth token applied (page view)');

            $visitorIp = $this->resolveVisitorIp($request);
            if ($visitorIp !== '') {
                $action = $action->withAttribute(new VisitorIpAddress($visitorIp));
                $this->logger->debug('Matomo tracking: visitor IP applied (page view)');
            }
        }

        try {
            $matomo->track($action);
            $this->logger->debug('Matomo tracking request sent successfully');
        } catch (Throwable $exception) {
            $this->logger->warning(
                'Matomo tracking failed: {error}',
                [
                    'error' => $exception->getMessage(),
                ]
            );
        }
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
}
