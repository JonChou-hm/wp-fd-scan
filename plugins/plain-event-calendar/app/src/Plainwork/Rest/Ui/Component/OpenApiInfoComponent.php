<?php

namespace Plainwork\Rest\Ui\Component;

class OpenApiInfoComponent
{
    private string $yamlFile;
    private string $rootUri = '';

    public function __construct(string $yamlFile, string $rootUri = '')
    {
        $this->yamlFile = $yamlFile;
        $this->rootUri = $rootUri;
    }

    public function getYamlFile(): string
    {
        return $this->yamlFile;
    }

    public function getRootUri(): string
    {
        return $this->rootUri;
    }
}
