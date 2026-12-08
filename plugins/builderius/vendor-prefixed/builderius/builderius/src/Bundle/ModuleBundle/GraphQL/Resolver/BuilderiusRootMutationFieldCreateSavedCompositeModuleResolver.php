<?php

namespace Builderius\Bundle\ModuleBundle\GraphQL\Resolver;

use Builderius\Bundle\GraphQLBundle\Resolver\AbstractGraphQLFieldResolver;
use Builderius\Bundle\ModuleBundle\Factory\BuilderiusSavedCompositeModuleFromPostFactory;
use Builderius\Bundle\ModuleBundle\Model\BuilderiusCompositeModule;
use Builderius\Bundle\ModuleBundle\Model\BuilderiusModule;
use Builderius\Bundle\ModuleBundle\Model\BuilderiusSavedCompositeModule;
use Builderius\Bundle\ModuleBundle\Provider\BuilderiusModulesProviderInterface;
use Builderius\Bundle\ModuleBundle\Registration\BuilderiusSavedCompositeModulePostType;
use Builderius\Bundle\TemplateBundle\Checker\ContentConfig\BuilderiusTemplateContentConfigCheckerInterface;
use Builderius\Bundle\TemplateBundle\Event\ConfigContainingEvent;
use Builderius\Bundle\TemplateBundle\Event\ObjectContainingEvent;
use Builderius\Bundle\TemplateBundle\Event\PostContainingEvent;
use Builderius\Bundle\TemplateBundle\Registration\BuilderiusTemplateTechnologyTaxonomy;
use Builderius\GraphQL\Type\Definition\ResolveInfo;
use Builderius\Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Exception;
use stdClass;

class BuilderiusRootMutationFieldCreateSavedCompositeModuleResolver extends AbstractGraphQLFieldResolver
{
    protected string $fieldName = 'createSavedCompositeModule';
    protected array $typeNames = ['BuilderiusRootMutation'];

    public function __construct(
        private EventDispatcherInterface $eventDispatcher,
        private BuilderiusTemplateContentConfigCheckerInterface $configChecker,
        private BuilderiusModulesProviderInterface $modulesProvider,
        private BuilderiusModulesProviderInterface $compositeModulesProvider
    ) {
    }

    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): mixed
    {
        $input = $args['input'];
        $preparedPost = $this->getPreparedPost($input);

        $time = current_time( 'mysql' );
        $preparedPost->post_date = $time;
        $preparedPost->post_date_gmt = get_gmt_from_date($time);
        $event = new ObjectContainingEvent($preparedPost);
        $this->eventDispatcher->dispatch(
            $event,
            'builderius_saved_composite_module_before_create'
        );

        if ($event->getError() && is_wp_error($event->getError())) {
            throw new Exception($event->getError()->get_error_message(), 400);
        }
        $preparedPost = $event->getObject();
        if (!property_exists($preparedPost, 'ID')) {
            $postId = wp_insert_post(wp_slash((array)$preparedPost), true);
        } else {
            $postId = wp_update_post(wp_slash((array)$preparedPost), true);
        }
        if (is_wp_error($postId)) {
            /** @var \WP_Error $postId */
            if ('db_insert_error' === $postId->get_error_code()) {
                throw new Exception($postId->get_error_message(), 500);
            } else {
                throw new Exception($postId->get_error_message(), 400);
            }
        }
        $post = get_post($postId);
        if (property_exists($preparedPost, BuilderiusCompositeModule::CONFIG_FIELD)) {
            update_post_meta(
                $postId,
                BuilderiusCompositeModule::CONFIG_FIELD,
                wp_slash($preparedPost->{BuilderiusCompositeModule::CONFIG_FIELD})
            );
        }
        if (property_exists($preparedPost, BuilderiusModule::ICON_FIELD)) {
            update_post_meta(
                $postId,
                BuilderiusModule::ICON_FIELD,
                $preparedPost->{BuilderiusModule::ICON_FIELD}
            );
        }
        if (property_exists($preparedPost, BuilderiusModule::CATEGORY_FIELD)) {
            update_post_meta(
                $postId,
                BuilderiusModule::CATEGORY_FIELD,
                $preparedPost->{BuilderiusModule::CATEGORY_FIELD}
            );
        }
        if (property_exists($preparedPost, BuilderiusModule::TAGS_FIELD)) {
            update_post_meta(
                $postId,
                BuilderiusModule::TAGS_FIELD,
                $preparedPost->{BuilderiusModule::TAGS_FIELD}
            );
        }
        $technologyTermsUpdate = $this->handleTerms(
            $post->ID,
            [$preparedPost->technology],
            BuilderiusTemplateTechnologyTaxonomy::NAME
        );

        if (is_wp_error($technologyTermsUpdate)) {
            throw new Exception($technologyTermsUpdate->get_error_message(), 400);
        }

        $this->eventDispatcher->dispatch(
            new PostContainingEvent($post),
            'builderius_saved_composite_module_created'
        );

        return new \ArrayObject(['saved_composite_module' =>
            BuilderiusSavedCompositeModuleFromPostFactory::createSavedCompositeModule($post)]);
    }

    /**
     * @throws Exception
     */
    protected function getPreparedPost(array $args): mixed
    {
        $prepared_post = new stdClass;
        if (array_key_exists(BuilderiusModule::LABEL_FIELD, $args)) {
            foreach ($this->modulesProvider->getModules($args['technology'], false) as $module) {
                if ($module->getLabel() === $args[BuilderiusModule::LABEL_FIELD]) {
                    throw new Exception('Module with same label already exists.', 400);
                }
            }
            foreach ($this->compositeModulesProvider->getModules($args['technology'], false) as $module) {
                if ($module->getLabel() === $args[BuilderiusModule::LABEL_FIELD]) {
                    if (!$module instanceof BuilderiusSavedCompositeModule) {
                        throw new Exception('Module with same label already exists.', 400);
                    } else {
                        if (!isset($args['replace']) || $args['replace'] === false) {
                            throw new Exception('Module with same label already exists.', 400);
                        } else {
                            $prepared_post->ID = $module->getId();
                        }
                    }
                }
            }

            $prepared_post->post_title = $args[BuilderiusModule::LABEL_FIELD];
            $prepared_post->post_name = str_replace(
                ' ',
                '',
                $args[BuilderiusModule::LABEL_FIELD]
            );
        }
        //Icon
        if (array_key_exists(BuilderiusModule::ICON_FIELD, $args)) {
            $prepared_post->{BuilderiusModule::ICON_FIELD} =
                $args[BuilderiusModule::ICON_FIELD];
        }
        //Category
        if (array_key_exists(BuilderiusModule::CATEGORY_FIELD, $args)) {
            $prepared_post->{BuilderiusModule::CATEGORY_FIELD} =
                $args[BuilderiusModule::CATEGORY_FIELD];
        }
        //Tags
        if (array_key_exists(BuilderiusModule::TAGS_FIELD, $args)) {
            $prepared_post->{BuilderiusModule::TAGS_FIELD} =
                $args[BuilderiusModule::TAGS_FIELD];
        }
        //Config
        if (array_key_exists('serialized_config', $args)) {
            $config = json_decode($args['serialized_config'], true);
            if ($config !== null) {
                $config['template']['type'] = 'template';
                $config['template']['technology'] = $args['technology'];
                try {
                    $this->configChecker->check($config);
                } catch (Exception $e) {
                    throw new Exception(sprintf('Config is not valid. %s', $e->getMessage()), 400);
                }
            } else {
                throw new Exception('Config is not valid.', 400);
            }
            $event = new ConfigContainingEvent($config);
            $this->eventDispatcher->dispatch($event, 'builderius_saved_composite_module_config_before_save');
            $config = $event->getConfig();
            //unset($config['template']);
            $prepared_post->{BuilderiusCompositeModule::CONFIG_FIELD} = $config ?
                json_encode($config, JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_IGNORE) : null;
        }
        // Technology.
        if (isset($args['technology'])) {
            $prepared_post->technology = $args['technology'];
        } else {
            throw new Exception('Missing required parameter "technology".', 400);
        }
        // Tags.
        if (isset($args['tags'])) {
            $prepared_post->tags = json_encode($args['tags'], JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_IGNORE);
        } else {
            $prepared_post->tags = json_encode([], JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_IGNORE);
        }
        $prepared_post->post_type = BuilderiusSavedCompositeModulePostType::POST_TYPE;

        // Post status.
        $prepared_post->post_status = 'draft';

        // Author.
        if (!empty($args['author_id'])) {
            $post_author = (int)$args['author_id'];

            if (apply_filters('builderius_get_current_user', wp_get_current_user())->ID !== $post_author) {
                $user_obj = get_userdata($post_author);

                if (!$user_obj) {
                    throw new Exception('Invalid author ID.', 400);
                }
            }

            $prepared_post->post_author = $post_author;
        } elseif (!property_exists($prepared_post, 'post_author')) {
            $prepared_post->post_author = apply_filters(
                'builderius_get_current_user',
                wp_get_current_user()
            )->ID;
        }

        return $prepared_post;
    }

    protected function handleTerms(int $post_id, array $values, string $taxonomyName): array|\WP_Error|int|bool|null
    {
        $result = wp_set_object_terms($post_id, $values, $taxonomyName);

        if (is_wp_error($result)) {
            return $result;
        }

        return null;
    }
}