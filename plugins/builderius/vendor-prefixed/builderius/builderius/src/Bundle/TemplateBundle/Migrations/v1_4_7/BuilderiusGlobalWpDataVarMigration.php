<?php

namespace Builderius\Bundle\TemplateBundle\Migrations\v1_4_7;

use Builderius\Bundle\DeliverableBundle\Model\BuilderiusDeliverableSubModule;
use Builderius\Bundle\TemplateBundle\Converter\Version\BuilderiusTemplateConfigVersionConverterInterface;
use Builderius\Bundle\TemplateBundle\Converter\Version\CompositeBuilderiusTemplateConfigVersionConverter;
use Builderius\Bundle\TemplateBundle\Converter\Version\v1_4_7\BuilderiusGlobalSettingsWpDataVarConverter;
use Builderius\Bundle\TemplateBundle\Helper\ContentConfigHelper;
use Builderius\Bundle\TemplateBundle\Helper\DataVarsConfigHelper;
use Builderius\Bundle\TemplateBundle\Helper\GraphQLDataVarQueryMerger;
use Builderius\Bundle\VCSBundle\Model\BuilderiusCommit;
use Builderius\Swoop\Bundle\KernelBundle\Container\ContainerAwareInterface;
use Builderius\Swoop\Bundle\KernelBundle\Container\ContainerAwareTrait;
use Builderius\Swoop\Bundle\MigrationBundle\Migration\Migration;

/**
 * Moves a Global Settings Set's `wp` dataVar into the templates and components
 * that should have held it.
 *
 * `wp` is template-level: the name is reserved in both scopes, nobody can author
 * one, and the builder maintains the template's own copy from the user's
 * bindings. A `wp` reached global scope for one reason - an added, pasted or
 * imported element's config carried `wp` fields and they were written to global
 * settings instead of to the entity - and from 1.3.6-beta a merge at render time
 * tried to reconcile the two on every page view. That merge is gone; the two
 * copies have to become one, once, here.
 *
 * Every template and component gets the global query folded into its own, with
 * its own side winning any conflict: it holds the bindings the user made by
 * hand, and the global copy holds what some element contributed. Where the two
 * cannot be one valid document the entity's query stands alone, which is what
 * the render would have produced anyway.
 *
 * Everything is rewritten, not only what is active: commits, branches' uncommitted
 * configs and released sub-modules alike. Leaving history behind would mean a
 * restore or an older release bringing back a global `wp` that nothing reconciles
 * any more, and the page would quietly lose those fields.
 */
class BuilderiusGlobalWpDataVarMigration implements Migration, ContainerAwareInterface
{
    use ContainerAwareTrait;

    public const VERSION = '1.4.7';

    private const WP = BuilderiusGlobalSettingsWpDataVarConverter::WP_DATA_VAR;
    private const NOT_COMMITTED_CONFIG = 'not_committed_config';

    private GraphQLDataVarQueryMerger $merger;

    /** @var array<string, array<string, mixed>> technology => the stored `wp` dataVar */
    private array $globalWpByTechnology = [];

    private int $foldedIn = 0;
    private int $strippedFrom = 0;
    private int $converted = 0;

    public function up(\wpdb $wpdb)
    {
        $this->merger = new GraphQLDataVarQueryMerger();

        $rows = $this->collectConfigRows($wpdb);
        $this->collectGlobalWp($rows);
        foreach ($rows as $row) {
            $this->convertRow($row);
        }

        error_log(sprintf(
            'Builderius Migration v1.4.7: global `wp` found for %d technolog%s, folded into %d entity configs, '
            . 'removed from %d global settings configs, %d configs rewritten in total',
            count($this->globalWpByTechnology),
            count($this->globalWpByTechnology) === 1 ? 'y' : 'ies',
            $this->foldedIn,
            $this->strippedFrom,
            $this->converted
        ));
    }

    /**
     * Every stored content config, with what it belongs to.
     *
     * @return array<int, array{post_id:int, meta_key:string, owner:string}>
     */
    private function collectConfigRows(\wpdb $wpdb): array
    {
        $rows = [];

        // Commits: the owner is the branch's parent.
        $commits = $wpdb->get_results(
            "SELECT c.ID AS id, o.post_type AS owner
               FROM {$wpdb->posts} c
               JOIN {$wpdb->posts} b ON b.ID = c.post_parent
               JOIN {$wpdb->posts} o ON o.ID = b.post_parent
              WHERE c.post_type = 'builderius_commit'"
        );
        foreach ($commits as $commit) {
            $rows[] = [
                'post_id' => (int) $commit->id,
                'meta_key' => BuilderiusCommit::CONTENT_CONFIG_FIELD,
                'owner' => (string) $commit->owner,
            ];
        }

        // A branch's uncommitted work, which a save would otherwise commit back.
        $branches = $wpdb->get_results(
            "SELECT b.ID AS id, o.post_type AS owner
               FROM {$wpdb->posts} b
               JOIN {$wpdb->posts} o ON o.ID = b.post_parent
              WHERE b.post_type = 'builderius_branch'"
        );
        foreach ($branches as $branch) {
            $rows[] = [
                'post_id' => (int) $branch->id,
                'meta_key' => self::NOT_COMMITTED_CONFIG,
                'owner' => (string) $branch->owner,
            ];
        }

        // Released sub-modules. Their kind is in the post excerpt, not the parent.
        $subModules = $wpdb->get_results(
            "SELECT ID AS id, post_excerpt AS excerpt
               FROM {$wpdb->posts}
              WHERE post_type = 'builderius_dsm'"
        );
        foreach ($subModules as $subModule) {
            $excerpt = json_decode((string) $subModule->excerpt, true);
            $rows[] = [
                'post_id' => (int) $subModule->id,
                'meta_key' => BuilderiusDeliverableSubModule::CONTENT_CONFIG_FIELD,
                'owner' => (string) ($excerpt[BuilderiusDeliverableSubModule::ENTITY_TYPE_FIELD] ?? ''),
            ];
        }

        return $rows;
    }

    /**
     * The `wp` each technology's global settings hold, before anything is changed.
     *
     * More than one config can carry one - every commit of the Global Settings
     * Set's branch, and every release that shipped it - and they will not all be
     * the same. They are merged together, so nothing a user once had is dropped
     * because it only existed in an older commit.
     */
    private function collectGlobalWp(array $rows): void
    {
        foreach ($rows as $row) {
            $config = $this->readConfig($row['post_id'], $row['meta_key']);
            if ($config === null || !DataVarsConfigHelper::isGlobalSettingsConfig($config, $row['owner'])) {
                continue;
            }

            $wp = DataVarsConfigHelper::findDataVar($config, self::WP);
            if ($wp === null || trim((string) ($wp[DataVarsConfigHelper::VALUE_FIELD] ?? '')) === '') {
                continue;
            }

            $technology = DataVarsConfigHelper::technology($config) ?? '';
            $known = $this->globalWpByTechnology[$technology] ?? null;
            $this->globalWpByTechnology[$technology] = $known === null
                ? $wp
                : $this->mergeStoredDataVars($known, $wp);
        }
    }

    private function convertRow(array $row): void
    {
        $config = $this->readConfig($row['post_id'], $row['meta_key']);
        if ($config === null) {
            return;
        }

        $version = $config['version']['builderius'] ?? null;
        if ($version !== null && version_compare($version, self::VERSION) >= 0) {
            return;
        }

        $original = $config;

        if (!DataVarsConfigHelper::isGlobalSettingsConfig($config, $row['owner'])) {
            $config = $this->foldGlobalWpInto($config);
        } else {
            $before = DataVarsConfigHelper::findDataVar($config, self::WP);
            if ($before !== null) {
                $this->strippedFrom++;
            }
        }

        foreach ($this->getVersionConverters() as $converter) {
            $config = $converter->convert($config, $row['owner']);
        }

        $config['version']['builderius'] = self::VERSION;

        if ($config !== $original) {
            update_post_meta(
                $row['post_id'],
                $row['meta_key'],
                wp_slash(json_encode($config, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE))
            );
            $this->converted++;
        }
    }

    /**
     * Folds the global `wp` into an entity's own. The entity wins a conflict:
     * its query is the one the user's bindings were written into.
     */
    private function foldGlobalWpInto(array $config): array
    {
        $technology = DataVarsConfigHelper::technology($config) ?? '';
        $globalWp = $this->globalWpByTechnology[$technology] ?? null;
        if ($globalWp === null) {
            return $config;
        }

        $own = DataVarsConfigHelper::findDataVar($config, self::WP);
        $merged = $own === null ? $globalWp : $this->mergeStoredDataVars($globalWp, $own);

        if ($own !== null && $merged === $own) {
            return $config;
        }

        $this->foldedIn++;

        return DataVarsConfigHelper::withDataVar($config, $merged);
    }

    /** $incoming wins where the two disagree. */
    private function mergeStoredDataVars(array $existing, array $incoming): array
    {
        $merged = $this->merger->merge(
            DataVarsConfigHelper::expand($existing),
            DataVarsConfigHelper::expand($incoming)
        );

        return DataVarsConfigHelper::collapse($merged, $incoming);
    }

    private function readConfig(int $postId, string $metaKey): ?array
    {
        $raw = get_post_meta($postId, $metaKey, true);
        if (!is_string($raw) || $raw === '') {
            return null;
        }

        $config = ContentConfigHelper::formatConfig(json_decode($raw, true));

        return is_array($config) ? $config : null;
    }

    /**
     * @return BuilderiusTemplateConfigVersionConverterInterface[]
     */
    private function getVersionConverters(): array
    {
        /** @var CompositeBuilderiusTemplateConfigVersionConverter $composite */
        $composite = $this->container->get('builderius_template.version_converter.composite');

        return $composite->getConverters('builderius', self::VERSION);
    }
}
