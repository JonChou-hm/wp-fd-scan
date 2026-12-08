<?php

namespace Builderius\Bundle\VCSBundle\Model;

use Builderius\Swoop\Bundle\KernelBundle\ParameterBag\ParameterBag;

class BuilderiusCommitGroup extends ParameterBag implements BuilderiusCommitGroupInterface
{
    const TAG_FIELD = 'tag';
    const CREATED_AT_FIELD = 'created_at';
    const DESCRIPTION_FIELD = 'description';

    public function getTag(): string
    {
        return $this->get(self::TAG_FIELD);
    }

    public function getCreatedAt(): string
    {
        return $this->get(self::CREATED_AT_FIELD);
    }

    public function getDescription(): ?string
    {
        return $this->get(self::DESCRIPTION_FIELD);
    }
}
