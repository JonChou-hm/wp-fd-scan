<?php

namespace Builderius\Bundle\BuilderBundle\Registration;

use Builderius\Bundle\ComponentBundle\Provider\BuilderiusComponentsProviderInterface;
use Builderius\Bundle\TemplateBundle\Cache\BuilderiusPersistentObjectCache;
use Builderius\Bundle\TemplateBundle\Cache\BuilderiusRuntimeObjectCache;
use Builderius\Bundle\TemplateBundle\Helper\ShortcodeUnescapeHelper;
use Builderius\Bundle\TemplateBundle\Provider\Content\Template\BuilderiusTemplateComponentsContentProvider;
use Builderius\Bundle\TemplateBundle\Provider\Content\Template\BuilderiusTemplateDataVarsContentProvider;
use Builderius\Bundle\TemplateBundle\Provider\DataVar\DataVarValueGeneratorInterface;
use Builderius\Bundle\TemplateBundle\Converter\ConfigToHierarchicalConfigConverter;
use Builderius\Bundle\VCSBundle\Model\BuilderiusVCSOwnerInterface;
use Builderius\Bundle\VCSBundle\Model\BuilderiusCommitInterface;
use Builderius\Bundle\SettingBundle\Factory\BuilderiusGlobalSettingsSetFromPostFactory;
use Builderius\Bundle\SettingBundle\Registration\BuilderiusGlobalSettingsSetPostType;
use Builderius\Bundle\GraphQLBundle\Executor\BuilderiusEntitiesGraphQLQueriesExecutorInterface;
use Builderius\Bundle\VCSBundle\Factory\BuilderiusCommitFromPostFactory;
use Builderius\Symfony\Component\ExpressionLanguage\ExpressionLanguage;

class BuilderiusInnerFrameShortcodesScriptLocalization extends AbstractBuilderiusBuilderScriptLocalization
{
    const PROPERTY_NAME = 'shortcodes';

    /**
     * How deep one component may nest inside itself before this stops descending
     * (BLDR-328). The same ten levels ComponentExtension::RECURSION_LENGTH allows, so the
     * builder canvas and the rendered page agree on where a cycle ends.
     */
    const MAX_COMPONENT_DEPTH = 10;

    /**
     * The components being expanded right now, innermost last.
     *
     * A STACK, deliberately, where the asset listeners use a visited set. The difference
     * is what each collects: an asset is registered once per page however many instances
     * there are, but a shortcode is collected per INSTANCE, with that instance's resolved
     * properties and loop context. A visited set here would silently drop the shortcodes
     * of every instance after the first. Depth is the only thing that may not grow.
     */
    private array $componentExpansionStack = [];

    public function __construct(
        private BuilderiusRuntimeObjectCache $cache,
        private DataVarValueGeneratorInterface $dataVarValueGenerator,
        private \WP_Query $wpQuery,
        private BuilderiusGlobalSettingsSetFromPostFactory $globalSettingsSetFromPostFactory,
        private ExpressionLanguage $expressionLanguage,
        private BuilderiusEntitiesGraphQLQueriesExecutorInterface $graphQLQueriesExecutor,
        private BuilderiusCommitFromPostFactory $commitFromPostFactory,
        private ?BuilderiusPersistentObjectCache $persistentCache = null,
    ) {
    }

    public function getPropertyData(): array
    {
        $shortcodes = [];

        /** @var BuilderiusVCSOwnerInterface $wrapper */
        $wrapper = $this->cache->get('builderius_builder_inner_preview_wrapper');
        /** @var BuilderiusVCSOwnerInterface $entity */
        $entity = $this->cache->get('builderius_builder_inner_preview_entity');
        
        // Build hierarchical config starting from wrapper (if exists) or entity
        $hierarchicalConfig = $this->buildHierarchicalConfig($wrapper, $entity);
        
        if ($hierarchicalConfig) {
            // Get all component data similar to BuilderiusInnerFrameComponentsScriptLocalization
            $componentsData = $this->getComponentsData();

            // Process hierarchical config to find and render all shortcodes with proper loop contexts
            $shortcodes = $this->processHierarchicalConfig($hierarchicalConfig, $componentsData);
        }

        // Process any shortcode overrides from preview cache that weren't
        // found in the committed tree (i.e., new unsaved shortcode modules)
        $shortcodes = $this->processUncommittedShortcodeOverrides($shortcodes);

        return [];
    }

    /**
     * Build hierarchical config starting from wrapper (template) if exists, or entity (component)
     * This follows the user's instruction to create proper hierarchical config
     */
    private function buildHierarchicalConfig($wrapper, $entity): ?array
    {
        $startingConfig = null;
        
        // Start with wrapper (template) if it exists - this provides the main context
        if ($wrapper) {
            $branch = $wrapper->getActiveBranch();
            if ($branch) {
                $commit = $branch->getActiveCommit();
                if ($commit) {
                    $startingConfig = $commit->getContentConfig();
                }
            }
        }
        
        // If no wrapper config or if entity is the main target, start with entity
        if (!$startingConfig && $entity) {
            $branch = $entity->getActiveBranch();
            if ($branch) {
                $commit = $branch->getActiveCommit();
                if ($commit) {
                    $startingConfig = $commit->getContentConfig();
                }
            }
        }
        
        if (!$startingConfig || !isset($startingConfig['modules'])) {
            return null;
        }
        
        // Convert to hierarchical using the Builderius converter
        return ConfigToHierarchicalConfigConverter::convert($startingConfig);
    }
    
    /**
     * Get components data similar to BuilderiusInnerFrameComponentsScriptLocalization
     */
    private function getComponentsData(): array
    {
        $queries = [
            [
                'name' => 'components',
                'query' => 'query {
                            components(technology: html) {
                                id
                                name
                                title
                                active_branch {
                                    active_commit {
                                        id
                                        content_config
                                    }
                                }
                            }
                        }'
            ]
        ];
        $results = $this->graphQLQueriesExecutor->execute($queries);
        $data = [];
        foreach ($results['components']['data']['components'] as $component) {
            $commitPost = get_post($component['active_branch']['active_commit']['id']);
            $commit = $this->commitFromPostFactory->createCommit($commitPost);
            $data[$component['name']] = [
                'indexes' => $component['active_branch']['active_commit']['content_config']['indexes'] ?? [],
                'modules' => $component['active_branch']['active_commit']['content_config']['modules'] ?? [],
                'settings' => $component['active_branch']['active_commit']['content_config']['template']['settings'] ?? [],
                'dynamic' => $this->getDynamicData($commit)
            ];
        }

        return $data;
    }
    
    /**
     * Process hierarchical config to find shortcodes and render them with proper loop contexts
     */
    private function processHierarchicalConfig(array $hierarchicalConfig, array $componentsData): array
    {
        $shortcodes = [];
        
        // Process modules to find and render shortcodes
        foreach ($hierarchicalConfig as $module) {
            $shortcodes = $this->processModuleForShortcodes($module, $componentsData, $shortcodes);
        }
        
        return $shortcodes;
    }
    
    /**
     * Recursively process module and its children to find shortcodes
     */
    private function processModuleForShortcodes(
        array $module,
        array $componentsData,
        array $shortcodes,
        mixed $loopContext = null,
        ?array $componentProps = null
    ): array {
        // Check if this is a Collection module providing loop data
        if ($module['name'] === 'Collection') {
            $loopData = $this->extractLoopDataFromModule($module);
            if ($loopData) {
                foreach ($loopData as $index => $loopItem) {
                    // Add index to loop context
                    $loopItemWithIndex = $this->addIndexToLoopItem($loopItem, $index);
                    $shortcodes = $this->processModuleChildren(
                        $module,
                        $componentsData,
                        $shortcodes,
                        $loopItemWithIndex,
                        $componentProps
                    );
                }
            } else {
                $shortcodes = $this->processModuleChildren(
                    $module,
                    $componentsData,
                    $shortcodes,
                    $loopContext,
                    $componentProps
                );
            }
        } elseif ($module['name'] === 'Component') {
            // Handle component with its properties
            $componentName = null;
            $properties = [];
            
            foreach ($module['settings'] ?? [] as $setting) {
                if ($setting['name'] === 'componentName') {
                    $componentName = $setting['value'];
                } elseif ($setting['name'] === 'componentProperties') {
                    $properties = $setting['value'] ?? [];
                }
            }
            
            /*
             * A component may contain itself, and nothing upstream refuses to save one
             * (BLDR-328). Unbounded, this descent ran until the request died: the canvas
             * served a PHP fatal instead of a page, which is the builder half of the
             * reported infinite load. Bounded by depth, pushed before descending and
             * popped in a `finally` so every exit path - including a throw from inside -
             * gives the depth back. Siblings cost nothing.
             */
            $alreadyOpen = count(array_keys($this->componentExpansionStack, $componentName, true));

            if ($componentName
                && isset($componentsData[$componentName])
                && $alreadyOpen < self::MAX_COMPONENT_DEPTH
            ) {
                $componentData = $componentsData[$componentName];
                $componentHierarchicalConfig = ConfigToHierarchicalConfigConverter::convert($componentData);
                
                // Resolve component properties with current loop context
                $resolvedProps = $this->resolveComponentProperties($properties, $loopContext);

                $this->componentExpansionStack[] = $componentName;

                try {
                    // Process component modules - this is where shortcodes might be hiding!
                    foreach ($componentHierarchicalConfig as $componentModule) {
                        $shortcodes = $this->processModuleForShortcodes(
                            $componentModule,
                            $componentsData,
                            $shortcodes,
                            $loopContext,
                            $resolvedProps
                        );
                    }
                } finally {
                    array_pop($this->componentExpansionStack);
                }
            }
            // Still process any direct children of the Component module
            $shortcodes = $this->processModuleChildren(
                $module,
                $componentsData,
                $shortcodes,
                $loopContext,
                $componentProps
            );
        } elseif ($module['name'] === 'Shortcode') {
            $moduleId = $module['id'] ?? null;
            $previewData = $this->getPreviewData();

            if ($previewData && array_key_exists('shortcodes', $previewData)) {
                // Preview cache exists — only render shortcodes present in the overrides map.
                // A committed shortcode module absent from the map was deleted in the builder.
                $overrideContent = $previewData['shortcodes'][$moduleId] ?? null;
                if ($overrideContent !== null) {
                    $shortcodes = $this->renderShortcodeWithContext(
                        $overrideContent,
                        $loopContext,
                        $shortcodes,
                        $componentProps
                    );
                }
                // else: module was deleted — skip it
            } else {
                // No preview cache — use committed content
                foreach ($module['settings'] ?? [] as $setting) {
                    if ($setting['name'] === 'content') {
                        $shortcodes = $this->renderShortcodeWithContext(
                            $setting['value'],
                            $loopContext,
                            $shortcodes,
                            $componentProps
                        );
                    }
                }
            }
            // Process children of shortcode module as well
            $shortcodes = $this->processModuleChildren(
                $module,
                $componentsData,
                $shortcodes,
                $loopContext,
                $componentProps
            );
        } else {
            // For all other module types, process children
            $shortcodes = $this->processModuleChildren(
                $module,
                $componentsData,
                $shortcodes,
                $loopContext,
                $componentProps
            );
        }
        
        return $shortcodes;
    }
    
    /**
     * Add index to loop item for {{index}} access in Mustache
     */
    private function addIndexToLoopItem(mixed $loopItem, int $index): mixed
    {
        // For scalar values (like [1,2,3]), wrap in array with value and index
        if (is_scalar($loopItem)) {
            return [
                '.' => $loopItem,  // For {{.}} access
                'index' => $index  // For {{index}} access
            ];
        }
        
        // For array/object values, add index property
        if (is_array($loopItem)) {
            $loopItem['index'] = $index;
            return $loopItem;
        }
        
        // For other types, try to convert to array and add index
        return [
            'value' => $loopItem,
            'index' => $index
        ];
    }
    
    /**
     * Process children of a module
     */
    private function processModuleChildren(
        array $module,
        array $componentsData,
        array $shortcodes,
        mixed $loopContext = null,
        ?array $componentProps = null
    ): array {
        if (isset($module['children'])) {
            foreach ($module['children'] as $child) {
                $shortcodes = $this->processModuleForShortcodes(
                    $child,
                    $componentsData,
                    $shortcodes,
                    $loopContext,
                    $componentProps
                );
            }
        }
        
        return $shortcodes;
    }
    
    /**
     * Process shortcode overrides from preview cache that weren't found in
     * the committed module tree (new, unsaved shortcode modules).
     */
    private function processUncommittedShortcodeOverrides(array $shortcodes): array
    {
        $data = $this->getPreviewData();
        if (!$data || empty($data['shortcodes'])) {
            return $shortcodes;
        }

        foreach ($data['shortcodes'] as $moduleId => $content) {
            if (!$content || !is_string($content)) {
                continue;
            }

            // Process variables — no loop context or component props for new modules
            $processedCode = $this->processAllVariablesInShortcode($content);

            // Skip if already rendered (module existed in committed tree)
            if (!isset($shortcodes[$processedCode])) {
                $rendered = ShortcodeUnescapeHelper::doShortcode($processedCode);
                echo '<div style="display:none" data-builderius-shortcode="' . esc_attr($processedCode) . '">' . $rendered . '</div>';
                $shortcodes[$processedCode] = $rendered;
            }
        }

        return $shortcodes;
    }

    /**
     * Get preview data from cache, verified against current entity ID.
     */
    private function getPreviewData(): ?array
    {
        if (!$this->persistentCache) {
            return null;
        }

        $cacheItem = $this->persistentCache->getItem('builder_preview');
        $data = $cacheItem->get();

        if (empty($data)) {
            return null;
        }

        if (($data['entityId'] ?? 0) !== (int)($_GET['entity_id'] ?? 0)) {
            return null;
        }

        return $data;
    }

    /**
     * Resolve component properties by processing Mustache variables with loop context
     */
    private function resolveComponentProperties(mixed $properties, mixed $loopContext): array
    {
        $resolved = [];
        
        // Handle different property formats
        if (is_string($properties)) {
            // If properties is a JSON string, decode it
            $decodedProps = json_decode($properties, true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decodedProps)) {
                $properties = $decodedProps;
            } else {
                return [];
            }
        }
        
        if (!is_array($properties)) {
            return [];
        }
        
        foreach ($properties as $prop) {
            if (isset($prop['name'])) {
                $value = $prop['value'] ?? '';
                
                // Process Mustache variables in property values
                if (is_string($value) && $loopContext !== null) {
                    $value = $this->resolveMustacheInString($value, $loopContext);
                }
                
                $resolved[] = [
                    'name' => $prop['name'],
                    'value' => $value
                ];
            }
        }
        
        return $resolved;
    }
    
    /**
     * Render shortcode with a specific context
     */
    private function renderShortcodeWithContext(
        string $code,
        mixed $loopContext,
        array $shortcodes,
        ?array $componentProps = null
    ): array {
        // Process variables in shortcode
        $processedCode = $this->processAllVariablesInShortcode($code, $loopContext, $componentProps);
        
        if (!isset($shortcodes[$processedCode])) {
            $content = ShortcodeUnescapeHelper::doShortcode($processedCode);
            echo '<div style="display:none" data-builderius-shortcode="' . esc_attr($processedCode) . '">' . $content . '</div>';
            $shortcodes[$processedCode] = $content;
        }
        
        return $shortcodes;
    }
    
    /**
     * Process all variable types in shortcode content with improved resolution
     */
    private function processAllVariablesInShortcode(
        string $code,
        mixed $loopContext = null,
        ?array $componentProps = null
    ): string {

        // Process [[[expression]]] (triple bracket for unescaped)
        $code = preg_replace_callback(
            '/\[\[\[([^\]]+)\]\]\]/',
            function ($matches) use ($componentProps) {
                $expression = $matches[1];

                // Handle props.propertyName syntax (component properties)
                if (strpos($expression, 'props.') === 0 && $componentProps) {
                    $propName = substr($expression, 6);
                    foreach ($componentProps as $prop) {
                        if (isset($prop['name']) && $prop['name'] === $propName) {
                            return $prop['value'] ?? '';
                        }
                    }
                    return $matches[0]; // Keep original if not found
                }

                // Handle data variables - unescaped
                try {
                    return $this->resolveDataVariable($expression);
                } catch (\Exception) {
                    // If evaluation fails, keep original
                    return $matches[0];
                }
            },
            $code
        );
        // Process [[expression]] (double bracket) - both component properties and data variables
        $code = preg_replace_callback(
            '/\[\[([^\]]+)\]\]/',
            function ($matches) use ($componentProps) {
                $expression = $matches[1];
                
                // Handle props.propertyName syntax (component properties)
                if (strpos($expression, 'props.') === 0 && $componentProps) {
                    $propName = substr($expression, 6);
                    foreach ($componentProps as $prop) {
                        if (isset($prop['name']) && $prop['name'] === $propName) {
                            return $prop['value'] ?? '';
                        }
                    }
                    return $matches[0]; // Keep original if not found
                }
                
                // Handle data variables using the same pattern as TemplateDataVarsExtension
                try {
                    return $this->resolveDataVariable($expression);
                } catch (\Exception) {
                    // If evaluation fails, keep original
                    return $matches[0];
                }
            },
            $code
        );
        
        // Process Mustache variables {{variable}} with loop context
        $code = preg_replace_callback(
            '/\{\{([^}]+)\}\}/',
            function ($matches) use ($loopContext) {
                $variable = trim($matches[1]);
                
                // Handle {{.}} for scalar values or direct access
                if ($variable === '.' && $loopContext !== null) {
                    if (is_scalar($loopContext)) {
                        return (string)$loopContext;
                    }
                    if (is_array($loopContext) && isset($loopContext['.'])) {
                        return (string)$loopContext['.'];
                    }
                }
                
                // Handle {{index}} and other property access
                if ($loopContext && is_array($loopContext) && isset($loopContext[$variable])) {
                    $value = $loopContext[$variable];
                    return is_scalar($value) ? (string)$value : '';
                }
                
                // In builder mode, return resolved value or empty string for clean preview
                return '';
            },
            $code
        );
        
        return $code;
    }
    
    /**
     * Resolve data variable using proper context from getDynamicData
     * Similar to TemplateDataVarsExtension::getDataVarValue
     */
    private function resolveDataVariable(string $expression): string
    {
        $expression = str_replace(
            ["&quot;", "&#039;"],
            ['"', "'"],
            $expression
        );
        $expression = htmlspecialchars_decode($expression, ENT_NOQUOTES);
        
        try {
            // Get the proper context from current commit (template or component)
            $wrapper = $this->cache->get('builderius_builder_inner_preview_wrapper');
            $entity = $this->cache->get('builderius_builder_inner_preview_entity');
            
            $context = [];
            
            // Get context from entity (component) first
            if ($entity) {
                $branch = $entity->getActiveBranch();
                if ($branch && $commit = $branch->getActiveCommit()) {
                    $context = array_merge($context, $this->getDynamicData($commit));
                }
            }
            
            // Get context from wrapper (template) - may override component context
            if ($wrapper) {
                $branch = $wrapper->getActiveBranch();
                if ($branch && $commit = $branch->getActiveCommit()) {
                    $context = array_merge($context, $this->getDynamicData($commit));
                }
            }
            
            $value = $this->expressionLanguage->evaluate($expression, $context);
            return is_scalar($value) ? (string)$value : '';
        } catch (\Exception) {
            return '';
        }
    }
    
    /**
     * Resolve Mustache variables in a string (for component properties)
     */
    private function resolveMustacheInString(string $text, mixed $loopContext): string
    {
        return preg_replace_callback(
            '/\{\{([^}]+)\}\}/',
            function ($matches) use ($loopContext) {
                $variable = trim($matches[1]);
                
                // Handle {{.}} for scalar values or direct access
                if ($variable === '.' && $loopContext !== null) {
                    if (is_scalar($loopContext)) {
                        return (string)$loopContext;
                    }
                    if (is_array($loopContext) && isset($loopContext['.'])) {
                        return (string)$loopContext['.'];
                    }
                }
                
                // Handle {{index}} and other property access
                if (is_array($loopContext) && isset($loopContext[$variable])) {
                    $value = $loopContext[$variable];
                    return is_scalar($value) ? (string)$value : $matches[0];
                }
                
                return $matches[0]; // Keep original if can't resolve
            },
            $text
        );
    }

    private function getDynamicData(BuilderiusCommitInterface $commit): array
    {
        $dataVarsValues = [];
        $dataVarsConfigs = $this->getDataVarsFinalConfigs($commit);
        foreach (array_keys($dataVarsConfigs) as $name) {
            $dataVarsValues = $this->dataVarValueGenerator->generateValue(
                $name,
                $dataVarsConfigs,
                $dataVarsValues
            );
        }

        return $dataVarsValues;
    }

    private function getDataVarsFinalConfigs(BuilderiusCommitInterface $commit): mixed
    {
        $dataVarsConfigs = $this->cache->get(sprintf('builderius_data_vars_final_configs_%s', $commit->getId()));
        if (false === $dataVarsConfigs) {
            $technologyName = 'html';
            $posts = $this->cache->get(sprintf('builderius_gss_posts_%s', $technologyName));
            if (!$posts) {
                $queryArgs = [
                    'post_type' => BuilderiusGlobalSettingsSetPostType::POST_TYPE,
                    'post_status' => get_post_stati(),
                    'name' => $technologyName,
                    'posts_per_page' => -1,
                    'no_found_rows' => true,
                    'orderby' => 'name',
                    'order' => 'ASC'
                ];
                $posts = $this->wpQuery->query($queryArgs);
                $this->cache->set(sprintf('builderius_gss_posts_%s', $technologyName), $posts);
            }
            foreach ($posts as $post) {
                $globalSettingsSet = $this->globalSettingsSetFromPostFactory->createGlobalSettingsSet($post);
                $branch = $globalSettingsSet->getActiveBranch();
                $dataVarsContent = [];
                if ($branch) {
                    if ($branch->getContent(BuilderiusTemplateDataVarsContentProvider::CONTENT_TYPE)) {
                        $dataVarsContent = $branch->getContent(
                            BuilderiusTemplateDataVarsContentProvider::CONTENT_TYPE
                        );
                    } else {
                        $gcommit = $branch->getActiveCommit();
                        if ($gcommit) {
                            if ($gcommit->getContent(BuilderiusTemplateDataVarsContentProvider::CONTENT_TYPE)) {
                                $dataVarsContent = $gcommit->getContent(
                                    BuilderiusTemplateDataVarsContentProvider::CONTENT_TYPE
                                );
                            }
                        }
                    }
                }
                if (is_array($dataVarsContent)) {
                    if (!is_array($dataVarsConfigs)) {
                        $dataVarsConfigs = [];
                    }
                    foreach ($dataVarsContent as $dataVarsContentItem) {
                        $dataVarsConfigs[$dataVarsContentItem['name']] = $dataVarsContentItem;
                    }
                }
            }
            $templateDataVars = $commit->getContent(BuilderiusTemplateDataVarsContentProvider::CONTENT_TYPE);
            if (is_array($templateDataVars)) {
                foreach ($templateDataVars as $templateDataVarsItem) {
                    $dataVarsConfigs[$templateDataVarsItem['name']] = $templateDataVarsItem;
                }
            }
        }
        $this->cache->set(sprintf('builderius_data_vars_final_configs_%s', $commit->getId()), $dataVarsConfigs);

        return $dataVarsConfigs;
    }

    /**
     * Extract loop data from a module's settings (data-content, data-b-context, etc.)
     */
    private function extractLoopDataFromModule(array $module): ?array
    {
        foreach ($module['settings'] as $setting) {
            if ($setting['name'] === 'htmlAttribute' && is_array($setting['value'])) {
                foreach ($setting['value'] as $attr) {
                    if (isset($attr['name']) && in_array($attr['name'], ['data-content', 'data-b-context']) && isset($attr['value'])) {
                        $decoded = json_decode($attr['value'], true);
                        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                            return $decoded;
                        }
                    }
                }
            }
        }
        
        return null;
    }
}
