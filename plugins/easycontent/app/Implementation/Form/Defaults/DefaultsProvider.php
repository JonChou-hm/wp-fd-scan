<?php

namespace EasyContent\WordPress\Implementation\Form\Defaults;

interface DefaultsProvider
{
    /**
     * @param string $fieldName
     * @return mixed
     */
    public function get($fieldName);
}
