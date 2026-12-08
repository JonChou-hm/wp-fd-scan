<?php

namespace Builderius\Bundle\TemplateBundle\Version;

/**
 * Declares a package that adds nothing to entity configs: no modules, no settings, nothing
 * a saved template could depend on.
 *
 * Registered by the package itself, as a service tagged `builderius_config_neutral_package`.
 * A save still records the package and its version in the config's `version` map, and
 * lists it under ConfigVersions::OPTIONAL_KEY, so a stored map does not require it — not
 * even where the package is absent and nothing could declare it.
 */
final class ConfigNeutralPackage
{
    public function __construct(private string $name)
    {
    }

    public function getName(): string
    {
        return $this->name;
    }
}
