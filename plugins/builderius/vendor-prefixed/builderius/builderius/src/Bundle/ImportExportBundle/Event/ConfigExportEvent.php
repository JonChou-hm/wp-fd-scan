<?php

namespace Builderius\Bundle\ImportExportBundle\Event;

use Builderius\Bundle\VCSBundle\Model\BuilderiusBranchInterface;
use Builderius\Bundle\VCSBundle\Model\BuilderiusCommitInterface;
use Builderius\Symfony\Contracts\EventDispatcher\Event;

class ConfigExportEvent extends Event
{
    const OWNER_TYPE = 'owner_type';

    public function __construct(
        private array $config,
        private BuilderiusBranchInterface $branch,
        private ?BuilderiusCommitInterface $commit = null
    ) {
    }

    public function getBranch(): BuilderiusBranchInterface
    {
        return $this->branch;
    }

    public function getCommit(): ?BuilderiusCommitInterface
    {
        return $this->commit;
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