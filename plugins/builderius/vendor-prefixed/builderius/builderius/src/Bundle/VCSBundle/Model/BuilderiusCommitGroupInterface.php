<?php

namespace Builderius\Bundle\VCSBundle\Model;

interface BuilderiusCommitGroupInterface
{
    public function getTag(): string;

    public function getCreatedAt(): string;

    public function getDescription(): ?string;
}
