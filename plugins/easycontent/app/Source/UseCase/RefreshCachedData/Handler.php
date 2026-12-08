<?php

namespace EasyContent\WordPress\Source\UseCase\RefreshCachedData;

use EasyContent\WordPress\Source\Entity\CategoriesStorage;
use EasyContent\WordPress\Source\Entity\EasyContentStorage;
use EasyContent\WordPress\Source\Entity\WorkflowStatusStorage;
use EasyContent\WordPress\Source\Services\CacheUpdater;

final class Handler
{
    private $remoteRepository;
    private $categories;
    private $statuses;
    private $cacheUpdater;

    public function __construct(
        EasyContentStorage $remoteRepository,
        CategoriesStorage $categories,
        WorkflowStatusStorage $statuses
    ) {
        $this->remoteRepository = $remoteRepository;
        $this->categories = $categories;
        $this->statuses = $statuses;
        $this->cacheUpdater = new CacheUpdater;
    }

    public function handle()
    {
        $categories = $this->remoteRepository->getCategories();
        $statuses = $this->remoteRepository->getStatuses();

        $this->cacheUpdater->updateCache($this->categories, $categories);
        $this->cacheUpdater->updateCache($this->statuses, $statuses);
    }
}
