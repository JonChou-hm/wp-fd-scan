<?php

namespace EasyContent\WordPress\Source\Api\Entity;

interface EntityInterface
{
    public function getId();
    public function fullyEquals($item);
}
