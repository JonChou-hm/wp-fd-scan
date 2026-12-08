<?php

namespace Builderius\Swoop\Bundle\AssetBundle\Model;

interface ScriptLocalizationInterface
{
    public function getObjectName(): string;
    public function getPropertyName(): string;
    public function getPropertyData();
    public function getSortOrder(): int;
}
