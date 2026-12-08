<?php

namespace Builderius\Bundle\SettingBundle\Converter\Setting\Migration;

interface BuilderiusSettingMigrationConverterInterface
{
    public function getSourceVersion(): string;

    public function getTargetVersion(): string;

    public function getSourceName(): string;

    public function getTargetName(): string;

    public function convert(array $config): array;
}