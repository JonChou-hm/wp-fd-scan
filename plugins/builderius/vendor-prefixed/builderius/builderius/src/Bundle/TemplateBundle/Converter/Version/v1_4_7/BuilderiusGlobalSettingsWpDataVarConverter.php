<?php

namespace Builderius\Bundle\TemplateBundle\Converter\Version\v1_4_7;

use Builderius\Bundle\TemplateBundle\Converter\Version\BuilderiusTemplateConfigVersionConverterInterface;
use Builderius\Bundle\TemplateBundle\Converter\Version\BuilderiusTemplateConfigVersionOrderedConverterInterface;
use Builderius\Bundle\TemplateBundle\Helper\DataVarsConfigHelper;

/**
 * Takes the `wp` dataVar out of a Global Settings Set config.
 *
 * `wp` is template-level. The name is reserved in both scopes, so nobody can
 * author one, and the builder maintains the template's own copy from the user's
 * bindings. A `wp` reached global scope for exactly one reason: an added, pasted
 * or imported element's config carried `wp` fields and they were written to
 * global settings instead of to the entity. That is fixed where it happened, and
 * the v1.4.7 migration folds the ones already stored into the templates and
 * components that should have held them.
 *
 * This is the other half of that, and the reason it is a converter rather than
 * part of the migration: a config can arrive long after the migration has run -
 * a release exported from a site that still had one, a starter, a pasted
 * config - and it must not put a global `wp` back. Stripping it here costs
 * nothing when there is none, which is every config on a site that never had
 * the problem.
 *
 * It only ever REMOVES. Folding the query into the templates needs to see those
 * templates, and a converter sees one config; that belongs to the migration.
 */
class BuilderiusGlobalSettingsWpDataVarConverter implements
    BuilderiusTemplateConfigVersionConverterInterface,
    BuilderiusTemplateConfigVersionOrderedConverterInterface
{
    public const WP_DATA_VAR = 'wp';

    public function getVersion(): ?string
    {
        return '1.4.7';
    }

    public function getOrder(): int
    {
        return 10;
    }

    public function convert(array $config, ?string $ownerPostType = null): array
    {
        if (!DataVarsConfigHelper::isGlobalSettingsConfig($config, $ownerPostType)) {
            return $config;
        }

        return DataVarsConfigHelper::withoutDataVar($config, self::WP_DATA_VAR);
    }
}
