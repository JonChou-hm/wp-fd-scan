<?php

namespace Builderius\Bundle\ImportExportBundle\Event;

use Builderius\Symfony\Contracts\EventDispatcher\Event;

class ConfigImportEvent extends Event
{
    public function __construct(
        private array $config,
        private \WP_Post $importEntityPost
    ) {
    }

    public function getImportEntityPost(): \WP_Post
    {
        return $this->importEntityPost;
    }

    public function getConfig(): array
    {
        return $this->config;
    }

    public function setConfig(array $config): static
    {
        $this->config = $config;

        return $this;
    }
}