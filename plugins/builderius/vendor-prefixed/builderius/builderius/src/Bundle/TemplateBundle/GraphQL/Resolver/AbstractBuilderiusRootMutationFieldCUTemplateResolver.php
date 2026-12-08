<?php

namespace Builderius\Bundle\TemplateBundle\GraphQL\Resolver;

use Builderius\Bundle\GraphQLBundle\Resolver\GraphQLFieldResolverInterface;
use Builderius\Bundle\TemplateBundle\Event\ConfigContainingEvent;
use Builderius\Bundle\TemplateBundle\Factory\BuilderiusTemplateFromPostFactory;
use Builderius\Bundle\TemplateBundle\Model\BuilderiusTemplate;
use Builderius\Bundle\TemplateBundle\Provider\TemplateType\BuilderiusTemplateTypesProviderInterface;
use Builderius\Bundle\TemplateBundle\Registration\BuilderiusTemplatePostType;
use Builderius\Bundle\VCSBundle\Model\AbstractBuilderiusVCSOwner;
use Builderius\GraphQL\Type\Definition\ResolveInfo;
use Builderius\Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Exception;
use WP_Post;
use WP_Query;

abstract class AbstractBuilderiusRootMutationFieldCUTemplateResolver implements GraphQLFieldResolverInterface
{
    const FORBIDDEN_HOOKS = ['wp_head', 'wp_footer', 'template_include', 'template_redirect'];

    public function __construct(
        protected EventDispatcherInterface $eventDispatcher,
        protected BuilderiusTemplateFromPostFactory $templateFactory,
        protected BuilderiusTemplateTypesProviderInterface $templateTypesProvider,
        protected WP_Query $wpQuery
    ) {
    }

    public function getTypeNames(): array
    {
        return ['BuilderiusRootMutation'];
    }

    public function getSortOrder(): int
    {
        return 10;
    }

    public function isApplicable(mixed $objectValue, array $args, $context, ResolveInfo $info): bool
    {
        return true;
    }

    /**
     * @throws Exception
     */
    protected function getPreparedPost(array $args): WP_Post
    {
        // Post ID
        if (isset($args['id'])) {
            $preparedPost = BuilderiusTemplatePostType::requireTemplatePost($args['id']);
        } else {
            // Create a new \WP_Post object if no ID is provided
            $preparedPost = new WP_Post((object)['post_type' => BuilderiusTemplatePostType::POST_TYPE]);
        }

        // Title
        if (isset($args[AbstractBuilderiusVCSOwner::TITLE_FIELD])) {
            $preparedPost->post_title = $args[AbstractBuilderiusVCSOwner::TITLE_FIELD];
            /*
             * The slug follows the title only while the template is being
             * CREATED. A rename sends a title and no name - see renameTemplate in
             * adminScenes/store/templates/actions.js - so deriving it on every
             * update silently renamed the slug too, and the slug is the template's
             * address: it is what `?builderius_template=` takes, what a component
             * is referenced by, and what identifies an entity to anything holding
             * a record of it from before the rename.
             */
            if (!isset($args['id'])) {
                $preparedPost->post_name = $args[AbstractBuilderiusVCSOwner::TITLE_FIELD];
            }
        } elseif (empty($preparedPost->post_title)) {
            throw new Exception('Template title missing.', 400);
        }
        // Name
        if (isset($args[AbstractBuilderiusVCSOwner::NAME_FIELD])) {
            $preparedPost->post_name = $args[AbstractBuilderiusVCSOwner::NAME_FIELD];
        }
        if (!property_exists($preparedPost, 'ID') || !$preparedPost->ID) {
            // Type
            if (!isset($args[BuilderiusTemplate::TYPE_FIELD])) {
                throw new Exception('Template type missing.', 400);
            } else {
                if (!in_array($args[BuilderiusTemplate::TYPE_FIELD], array_keys($this->templateTypesProvider->getTypes()))) {
                    throw new Exception('Wrong Template type.', 400);
                } else {
                    $preparedPost->{BuilderiusTemplate::TYPE_FIELD} = $args[BuilderiusTemplate::TYPE_FIELD];
                    if ($args[BuilderiusTemplate::TYPE_FIELD] === 'hook') {
                        if (!isset($args[BuilderiusTemplate::HOOK_FIELD])) {
                            throw new Exception('Argument "hook" is required for Hook Template', 400);
                        }
                        if (!isset($args[BuilderiusTemplate::HOOK_TYPE_FIELD])) {
                            throw new Exception('Argument "hook_type" is required for Hook Template', 400);
                        }
                        if (in_array($args[BuilderiusTemplate::HOOK_FIELD], static::FORBIDDEN_HOOKS)) {
                            throw new Exception(sprintf('You cannot create Hook Template for hook "%s"', $args[BuilderiusTemplate::HOOK_FIELD]), 400);
                        }
                        $preparedPost->{BuilderiusTemplate::HOOK_FIELD} = $args[BuilderiusTemplate::HOOK_FIELD];
                        $preparedPost->{BuilderiusTemplate::HOOK_TYPE_FIELD} = $args[BuilderiusTemplate::HOOK_TYPE_FIELD];
                        $preparedPost->{BuilderiusTemplate::HOOK_ACCEPTED_ARGS_FIELD} = $args[BuilderiusTemplate::HOOK_ACCEPTED_ARGS_FIELD] ?? 1;
                        $preparedPost->{BuilderiusTemplate::CLEAR_EXISTING_HOOKS_FIELD} = isset($args[BuilderiusTemplate::CLEAR_EXISTING_HOOKS_FIELD]) && true === $args[BuilderiusTemplate::CLEAR_EXISTING_HOOKS_FIELD] ? 'true' : 'false';
                    }
                }
            }
            // Technology
            if (!isset($args[AbstractBuilderiusVCSOwner::TECHNOLOGY_FIELD])) {
                throw new Exception('Template technology missing.', 400);
            } else {
                $type = $this->templateTypesProvider->getType($args[BuilderiusTemplate::TYPE_FIELD]);
                if (!in_array($args[AbstractBuilderiusVCSOwner::TECHNOLOGY_FIELD], array_keys($type->getTechnologies()))) {
                    throw new Exception('Wrong Template technology.', 400);
                } else {
                    $preparedPost->{AbstractBuilderiusVCSOwner::TECHNOLOGY_FIELD} = $args[AbstractBuilderiusVCSOwner::TECHNOLOGY_FIELD];
                }
            }
        }
        $preparedPost->post_type = BuilderiusTemplatePostType::POST_TYPE;

        // Post status.
        if (isset($args[BuilderiusTemplate::ENABLED_FIELD])) {
            if ($args[BuilderiusTemplate::ENABLED_FIELD] === true) {
                $preparedPost->post_status = 'publish';
            } else {
                $preparedPost->post_status = 'draft';
            }
        } else {
            if (!isset($args['id'])) {
                $preparedPost->post_status = 'publish';
            }
        }

        // Sort Order.
        if (isset($args[BuilderiusTemplate::SORT_ORDER_FIELD])) {
            $preparedPost->{BuilderiusTemplate::SORT_ORDER_FIELD} = $args[BuilderiusTemplate::SORT_ORDER_FIELD];
        } elseif (empty($preparedPost->{BuilderiusTemplate::SORT_ORDER_FIELD})) {
            $preparedPost->{BuilderiusTemplate::SORT_ORDER_FIELD} = 10;
        }

        // Apply rule config.
        if (array_key_exists(BuilderiusTemplate::SERIALIZED_APPLY_RULES_CONFIG_GRAPHQL, $args)) {
            if (!empty($args[BuilderiusTemplate::SERIALIZED_APPLY_RULES_CONFIG_GRAPHQL])) {
                // json_decode does not throw — malformed JSON yields null, and a
                // structurally wrong config would previously be stored as-is,
                // later crashing the applicants providers (typed string/array
                // parameters). Reject it here instead.
                $applyRulesConfig = json_decode($args[BuilderiusTemplate::SERIALIZED_APPLY_RULES_CONFIG_GRAPHQL], true);
                if (!is_array($applyRulesConfig)) {
                    throw new Exception('Apply Rules Config is not correct: it must be a JSON object.', 400);
                }
                $location = $applyRulesConfig['location'] ?? null;
                if (!is_string($location) || $location === '') {
                    throw new Exception('Apply Rules Config is not correct: "location" must be a non-empty string.', 400);
                }
                if (isset($applyRulesConfig['conditions']) && !is_array($applyRulesConfig['conditions'])) {
                    throw new Exception('Apply Rules Config is not correct: "conditions" must be an array.', 400);
                }
                $event = new ConfigContainingEvent($applyRulesConfig);
                $this->eventDispatcher->dispatch($event, 'builderius_template_locations_config_before_save');
                if (property_exists($preparedPost, BuilderiusTemplate::APPLY_RULES_CONFIG_FIELD)) {
                    $savedConfig = json_decode($preparedPost->{BuilderiusTemplate::APPLY_RULES_CONFIG_FIELD}, true);
                    if (!isset($savedConfig['version'])) {
                        $preparedPost->{BuilderiusTemplate::APPLY_RULES_CONFIG_FIELD} =
                            json_encode($event->getConfig(), JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_IGNORE);
                    } else {
                        $newConfig = $event->getConfig();
                        unset($newConfig['version']);
                        unset($savedConfig['version']);
                        if ($savedConfig !== $newConfig) {
                            $preparedPost->{BuilderiusTemplate::APPLY_RULES_CONFIG_FIELD} =
                                json_encode($event->getConfig(), JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_IGNORE);
                        }
                    }
                } else {
                    $preparedPost->{BuilderiusTemplate::APPLY_RULES_CONFIG_FIELD} =
                        json_encode($event->getConfig(), JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_IGNORE);
                }
            } else {
                $preparedPost->{BuilderiusTemplate::APPLY_RULES_CONFIG_FIELD} = null;
            }
        }
        // Active branch.
        if (!empty($args[AbstractBuilderiusVCSOwner::ACTIVE_BRANCH_NAME_GRAPHQL])) {
            $preparedPost->{AbstractBuilderiusVCSOwner::ACTIVE_BRANCH_NAME_FIELD} =
                $args[AbstractBuilderiusVCSOwner::ACTIVE_BRANCH_NAME_GRAPHQL];
        }
        // Author.
        if (!empty($args['author_id'])) {
            $postAuthorId = $args['author_id'];

            if (apply_filters('builderius_get_current_user', wp_get_current_user())->ID !== $postAuthorId) {
                $user_obj = get_userdata($postAuthorId);

                if (!$user_obj) {
                    throw new Exception('Invalid author ID.', 400);
                }
            }

            $preparedPost->post_author = $postAuthorId;
        } elseif (!property_exists($preparedPost, 'post_author') || !$preparedPost->post_author) {
            $preparedPost->post_author = apply_filters('builderius_get_current_user', wp_get_current_user())->ID;
        }

        return $preparedPost;
    }

    protected function handleTerms(int $post_id, string $value, string $taxonomyName): mixed
    {
        $result = wp_set_object_terms($post_id, $value, $taxonomyName);

        if (is_wp_error($result)) {
            return $result;
        }

        return null;
    }
}