<?php

declare(strict_types=1);

namespace Pagemachine\WordPress\MatomoTracking\Matomo;

use GuzzleHttp\Client;
use GuzzleHttp\Psr7\HttpFactory;
use GuzzleHttp\RequestOptions;
use Pagemachine\MatomoTracking\Matomo;
use Pagemachine\MatomoTracking\Tracking\ActionFactory;
use Pagemachine\MatomoTracking\Tracking\ActionFactoryInterface;
use Pagemachine\MatomoTracking\Tracking\ActionTracker;
use Pagemachine\WordPress\MatomoTracking\Config\Settings;
use Psr\Http\Client\ClientInterface;
use Psr\Log\LoggerInterface;

final class MatomoClientFactory
{
    private ?Matomo $matomo = null;

    private ?Settings $lastSettings = null;

    private ?ActionFactoryInterface $actionFactory = null;

    public function __construct(
        private readonly LoggerInterface $logger
    ) {
    }

    public function getMatomo(Settings $settings): ?Matomo
    {
        if (!$settings->isReadyForTracking()) {
            return null;
        }

        if (
            $this->matomo instanceof Matomo
            && $this->lastSettings instanceof Settings
            && $this->lastSettings->matomoUrl() === $settings->matomoUrl()
            && $this->lastSettings->httpTimeout() === $settings->httpTimeout()
        ) {
            return $this->matomo;
        }

        $httpFactory = new HttpFactory();
        $this->actionFactory = new ActionFactory();
        $actionTracker = new ActionTracker(
            $httpFactory,
            $httpFactory,
            $this->createHttpClient($settings->httpTimeout()),
            $this->logger
        );

        $this->matomo = new Matomo(
            $settings->matomoUrl(),
            $this->actionFactory,
            $actionTracker,
            $this->logger
        );

        $this->lastSettings = Settings::fromArray($settings->toArray());

        return $this->matomo;
    }

    public function getActionFactory(Settings $settings): ?ActionFactoryInterface
    {
        if (!$settings->isReadyForTracking()) {
            return null;
        }

        if (!$this->actionFactory instanceof ActionFactoryInterface) {
            $this->getMatomo($settings);
        }

        return $this->actionFactory;
    }

    private function createHttpClient(int $timeout): ClientInterface
    {
        return new Client([
            RequestOptions::TIMEOUT => $timeout,
        ]);
    }
}
