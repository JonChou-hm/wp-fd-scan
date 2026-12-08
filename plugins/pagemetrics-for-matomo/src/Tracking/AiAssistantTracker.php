<?php

declare(strict_types=1);

namespace Pagemachine\WordPress\MatomoTracking\Tracking;

use GuzzleHttp\Psr7\ServerRequest;
use Pagemachine\MatomoTracking\Tracking\Attributes\AuthToken;
use Pagemachine\MatomoTracking\Tracking\Attributes\SiteId;
use Pagemachine\MatomoTracking\Tracking\Attributes\UserAgent;
use Pagemachine\MatomoTracking\Tracking\Attributes\Url;
use Pagemachine\WordPress\MatomoTracking\Config\SettingsRepository;
use Pagemachine\WordPress\MatomoTracking\Matomo\MatomoClientFactory;
use Pagemachine\WordPress\MatomoTracking\Tracking\Attributes\HttpStatus;
use Pagemachine\WordPress\MatomoTracking\Tracking\Attributes\RecordingMode;
use Pagemachine\WordPress\MatomoTracking\Tracking\Attributes\ServerTime;
use Pagemachine\WordPress\MatomoTracking\Tracking\Attributes\Source;
use Psr\Log\LoggerInterface;
use Throwable;

use function add_filter;
use function is_admin;
use function microtime;
use function wp_doing_ajax;
use function wp_doing_cron;

final class AiAssistantTracker
{
    private bool $botDetected = false;

    public function __construct(
        private readonly SettingsRepository $settingsRepository,
        private readonly MatomoClientFactory $matomoFactory,
        private readonly AiBotDetector $botDetector,
        private readonly LoggerInterface $logger
    ) {
    }

    public function trackCurrentRequest(): void
    {
        if (is_admin() || wp_doing_ajax() || wp_doing_cron()) {
            return;
        }

        $settings = $this->settingsRepository->get();

        if (!$settings->aiAssistantTrackingEnabled()) {
            return;
        }

        $request = ServerRequest::fromGlobals();
        $userAgent = $request->getHeaderLine('User-Agent');

        if (!$this->botDetector->isAiBot($userAgent)) {
            return;
        }

        $matomo = $this->matomoFactory->getMatomo($settings);
        $actionFactory = $this->matomoFactory->getActionFactory($settings);

        if ($matomo === null || $actionFactory === null) {
            $this->logger->debug('Matomo AI bot tracking skipped: configuration incomplete');
            return;
        }

        $siteId = $settings->defaultSiteId();

        if ($siteId === null) {
            $this->logger->debug('Matomo AI bot tracking skipped: no site ID configured');
            return;
        }

        $serverTime = isset($_SERVER['REQUEST_TIME_FLOAT'])
            ? (int) ((microtime(true) - (float) $_SERVER['REQUEST_TIME_FLOAT']) * 1000)
            : 0;

        $action = $actionFactory->createAction()
            ->withAttribute(new SiteId($siteId))
            ->withAttribute(new RecordingMode(1))
            ->withAttribute(new UserAgent($userAgent))
            ->withAttribute(new Url((string) $request->getUri()))
            ->withAttribute(new HttpStatus(200))
            ->withAttribute(new Source('WordPress'));

        if ($serverTime > 0) {
            $action = $action->withAttribute(new ServerTime($serverTime));
        }

        if ($settings->authToken() !== null) {
            $action = $action->withAttribute(new AuthToken($settings->authToken()));
        }

        // Suppress regular page view tracking for this request.
        $this->botDetected = true;
        add_filter('pm_matomo_tracking_should_track_request', [$this, 'suppressPageView']);

        try {
            $matomo->track($action);
            $this->logger->debug('Matomo AI bot tracking request sent successfully');
        } catch (Throwable $exception) {
            $this->logger->warning(
                'Matomo AI bot tracking failed: {error}',
                ['error' => $exception->getMessage()]
            );
        }
    }

    public function suppressPageView(): bool
    {
        return !$this->botDetected;
    }
}
