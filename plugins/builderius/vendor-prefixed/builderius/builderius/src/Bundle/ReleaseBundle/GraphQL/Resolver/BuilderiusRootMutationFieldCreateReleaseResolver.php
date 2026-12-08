<?php

namespace Builderius\Bundle\ReleaseBundle\GraphQL\Resolver;

use Builderius\Bundle\ComponentBundle\Provider\BuilderiusComponentsProviderInterface;
use Builderius\Bundle\DeliverableBundle\Event\BuilderiusDSMPostCreationEvent;
use Builderius\Bundle\DeliverableBundle\Model\AbstractBuilderiusDeliverable;
use Builderius\Bundle\DeliverableBundle\Model\BuilderiusDeliverableSubModule;
use Builderius\Bundle\DeliverableBundle\Registration\BulderiusDeliverableSubModulePostType;
use Builderius\Bundle\GraphQLBundle\Resolver\AbstractGraphQLFieldResolver;
use Builderius\Bundle\ReleaseBundle\Factory\BuilderiusReleaseFromPostFactory;
use Builderius\Bundle\ReleaseBundle\Model\BuilderiusRelease;
use Builderius\Bundle\ReleaseBundle\Registration\BuilderiusReleaseTagTaxonomy;
use Builderius\Bundle\ReleaseBundle\Registration\BulderiusReleasePostType;
use Builderius\Bundle\SettingBundle\Registration\BuilderiusGlobalSettingsSetPostType;
use Builderius\Bundle\TemplateBundle\Event\PostContainingEvent;
use Builderius\Bundle\TemplateBundle\Provider\Content\Template\BuilderiusTemplateComponentsContentProvider;
use Builderius\Bundle\TemplateBundle\Registration\BuilderiusTemplatePostType;
use Builderius\Bundle\VCSBundle\Factory\BuilderiusVCSOwner\BuilderiusVCSOwnerFromPostFactoryInterface;
use Builderius\Bundle\VCSBundle\Model\BuilderiusCommit;
use Builderius\Bundle\VCSBundle\Model\BuilderiusCommitInterface;
use Builderius\GraphQL\Type\Definition\ResolveInfo;
use Builderius\Symfony\Component\EventDispatcher\EventDispatcherInterface;

class BuilderiusRootMutationFieldCreateReleaseResolver extends AbstractGraphQLFieldResolver
{
    protected string $fieldName = 'createRelease';
    protected array $typeNames = ['BuilderiusRootMutation'];
    private array $processedComponents = [];

    public function __construct(
        private EventDispatcherInterface $eventDispatcher,
        private BuilderiusVCSOwnerFromPostFactoryInterface $vcsOwnerFromPostFactory,
        private BuilderiusReleaseFromPostFactory $releaseFromPostFactory,
        private \WP_Query $wpQuery,
        private BuilderiusRootMutationFieldPublishReleaseResolver $releasePublishMutation,
        private BuilderiusComponentsProviderInterface $componentsProvider
    ) {}

    /**
     * @throws \Exception
     */
    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): mixed
    {
        // per release: the resolver lives as long as the process, and a second release made in
        // it (a CLI or batch run) skipped the components the first one had already taken
        $this->processedComponents = [];
        $input = $args['input'];
        $version = $input[AbstractBuilderiusDeliverable::VERSION_FIELD];
        // `tags` is optional in the schema, so it may simply be absent. Read
        // unguarded it produced "array_map(): Argument #2 must be of type
        // array, null given" — an internal error that says nothing about the
        // missing field.
        $tags = $input[AbstractBuilderiusDeliverable::TAGS_FIELD] ?? [];
        if (!is_array($tags)) {
            $tags = [];
        }
        if (in_array('auto', array_map('strtolower', $tags))) {
            throw new \Exception('Tag `auto` is reserved and can\'t be used.', 400);
        }
        $entitiesData = json_decode($input['serialized_entities_data'], true);
        if (empty($entitiesData)) {
            throw new \Exception('Release can\'t be empty.', 400);
        }
        $tagTerms = empty($tags) ? [] : get_terms([
            'taxonomy' => BuilderiusReleaseTagTaxonomy::NAME,
            'name' => $tags,
            'fields' => 'slugs'
        ]);
        if (empty($tagTerms) && !empty($tags)) {
            foreach ($tags as $tag) {
                $slug = sanitize_title($tag);
                if(!in_array($slug, $tagTerms)) {
                    $tagTerms[] = $slug;
                }
            }
        }
        $args = [
            'post_type' => BulderiusReleasePostType::POST_TYPE,
            'title' => $version,
            'posts_per_page' => 1,
            'no_found_rows' => true,
            'post_status' => get_post_stati(),
            'tax_query' => [
                'relation' => 'AND',
            ]
        ];

        if (!empty($tagTerms)) {
            foreach ($tagTerms as $term) {
                $args['tax_query'][] = [
                    'taxonomy' => BuilderiusReleaseTagTaxonomy::NAME,
                    'field'    => 'slug',
                    'terms'    => $term,
                    'operator' => 'IN',
                ];
            }
        } else {
            $args['tax_query'][] = [
                'taxonomy' => BuilderiusReleaseTagTaxonomy::NAME,
                'operator' => 'NOT EXISTS',
            ];
        }

        $postsWithSameVersion = $this->wpQuery->query($args);
        if (!empty($postsWithSameVersion)) {
            throw new \Exception('Release with same version already exists.', 400);
        }
        $ids = [];
        foreach ($entitiesData as $entityData) {
            $ids[] = $entityData['id'];
        }
        $globalSettingsPosts = $this->wpQuery->query([
            'post_type' => [BuilderiusGlobalSettingsSetPostType::POST_TYPE],
            'posts_per_page' => -1,
            'no_found_rows' => true,
            'post_status' => get_post_stati(),
        ]);
        $templatesPosts = $this->wpQuery->query([
            'post_type' => [BuilderiusTemplatePostType::POST_TYPE],
            'post__in' => $ids,
            'posts_per_page' => -1,
            'no_found_rows' => true,
            'post_status' => get_post_stati(),
        ]);
        $entitiesPosts = array_merge($templatesPosts, $globalSettingsPosts);
        $commits = [];
        foreach ($entitiesPosts as $post) {
            $vcsOwner = $this->vcsOwnerFromPostFactory->createOwner($post);
            $branch = $vcsOwner->getActiveBranch();
            $commit = $branch->getActiveCommit();
            if ($commit) {
                $commits[] = $commit;
                $commits = $this->fillNestedComponentsCommits($commit, $commits);
            }
        }
        $preparedPost = new \stdClass;
        $preparedPost->post_title = $version;
        $preparedPost->post_type = BulderiusReleasePostType::POST_TYPE;
        // Optional: without a default this was a null excerpt, which the insert
        // rejected as a bare "Could not insert post into the database".
        $preparedPost->post_excerpt = $input[AbstractBuilderiusDeliverable::DESCRIPTION_FIELD] ?? '';
        $preparedPost->post_status = 'draft';
        $preparedPost->post_author = apply_filters('builderius_get_current_user', wp_get_current_user())->ID;
        $preparedPost->post_date = current_time( 'mysql' );
        $preparedPost->post_date_gmt = get_gmt_from_date($preparedPost->post_date);

        $postId = wp_insert_post(wp_slash((array)$preparedPost), true);

        if (is_wp_error($postId)) {
            /** @var \WP_Error $postId */
            if ('db_insert_error' === $postId->get_error_code()) {
                throw new \Exception($postId->get_error_message(), 500);
            } else {
                throw new \Exception($postId->get_error_message(), 400);
            }
        }
        wp_set_object_terms($postId, $tags, BuilderiusReleaseTagTaxonomy::NAME);

        $post = get_post($postId);
        foreach ($commits as $commit) {
            $commitPost = get_post($commit->getId());
            $this->createDSMPost($post->ID, $version, $commit, $commitPost->post_content);
        }

        $this->eventDispatcher->dispatch(new PostContainingEvent($post), 'builderius_release_created');

        $release = $this->releaseFromPostFactory->createRelease($post);
        if (isset($input['publish']) && !$input['publish']) {
            return ['release' => $release];
        } else {
            return $this->releasePublishMutation->resolve($objectValue, ['id' => $release->getId()], $context, $info);
        }
    }

    /**
     * @param BuilderiusCommitInterface$commit
     * @param BuilderiusCommitInterface[] $commits
     * @return BuilderiusCommitInterface[]
     * @throws \Exception
     */
    private function fillNestedComponentsCommits(BuilderiusCommitInterface $commit, array $commits): array
    {
        $componentsContent = $commit->getContent(BuilderiusTemplateComponentsContentProvider::CONTENT_TYPE);
        foreach ($componentsContent as $item) {
            if (!in_array($item['name'], $this->processedComponents)) {
                $component = $this->componentsProvider->getComponent($item['name']);
                if ($component) {
                    $componentActiveCommit = $component->getActiveBranch()->getActiveCommit();
                    if ($componentActiveCommit) {
                        $commits[] = $componentActiveCommit;
                        $this->processedComponents[] = $item['name'];
                        $commits = $this->fillNestedComponentsCommits($componentActiveCommit, $commits);
                    }
                }
            }
        }

        return $commits;
    }

    private function createDSMPost(int $releaseId, string $version, BuilderiusCommit $commit, string $content): void
    {
        $commitOwner = $commit->getBranch()->getOwner();
        // A commit whose entity has been deleted has nothing to contribute to a
        // release: it has no name, type or technology to write. Skipped rather
        // than half-written, which is what `writeSubModuleForCommit` in
        // BuilderiusAutoReleaseSubModulesManager already does for the same case.
        if (!$commitOwner) {
            return;
        }
        $event = new BuilderiusDSMPostCreationEvent($commitOwner, $version);
        $this->eventDispatcher->dispatch($event, 'builderius_dsm_post_creation');
        $preparedPost = new \stdClass;
        $preparedPost->post_type = BulderiusDeliverableSubModulePostType::POST_TYPE;
        $preparedPost->post_title = $event->getTitle();
        $preparedPost->post_name = $commitOwner->getName();
        $preparedPost->post_excerpt = json_encode([
            BuilderiusDeliverableSubModule::TYPE_FIELD => $event->getType(),
            BuilderiusDeliverableSubModule::TECHNOLOGY_FIELD => $commitOwner->getTechnology(),
            BuilderiusDeliverableSubModule::ENTITY_TYPE_FIELD => $event->getEntityType()
        ]);
        $preparedPost->post_parent = $releaseId;
        $preparedPost->post_author = apply_filters('builderius_get_current_user', wp_get_current_user())->ID;
        $preparedPost->post_date = current_time( 'mysql' );
        $preparedPost->post_date_gmt = get_gmt_from_date($preparedPost->post_date);

        $postId = wp_insert_post(wp_slash((array)$preparedPost), true);

        if (is_wp_error($postId)) {
            /** @var \WP_Error $postId */
            if ('db_insert_error' === $postId->get_error_code()) {
                throw new \Exception($postId->get_error_message(), 500);
            } else {
                throw new \Exception($postId->get_error_message(), 400);
            }
        }
        $post = get_post($postId);
        $post->post_content = $content;
        remove_all_filters('content_save_pre');
        wp_update_post($post);
        update_post_meta(
            $postId,
            BuilderiusDeliverableSubModule::CONTENT_CONFIG_FIELD,
            wp_slash(json_encode($commit->getContentConfig(), JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_IGNORE))
        );
        update_post_meta(
            $postId,
            BuilderiusDeliverableSubModule::ATTRIBUTES_FIELD,
            wp_slash(json_encode($event->getAttributes(), JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_IGNORE))
        );
        // Stable identity for the entity behind this sub-module — see
        // BuilderiusAutoReleaseSubModulesManager for why the title is not enough.
        update_post_meta(
            $postId,
            BuilderiusDeliverableSubModule::OWNER_ENTITY_ID_FIELD,
            $commitOwner->getId()
        );
    }
}