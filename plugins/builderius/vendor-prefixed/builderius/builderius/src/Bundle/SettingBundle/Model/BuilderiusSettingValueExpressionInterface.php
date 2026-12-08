<?php

namespace Builderius\Bundle\SettingBundle\Model;

interface BuilderiusSettingValueExpressionInterface
{
    public function setName(string $name): static;

    public function getName(): ?string;

    public function setConditionExpression(string $conditionExpression): static;

    public function getConditionExpression(): string;

    public function setFormatExpression(string $formatExpression): static;

    public function getFormatExpression(): string;
}
