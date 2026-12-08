<?php

namespace Builderius\Bundle\ReleaseBundle\GraphQL\Resolver;

use Builderius\Bundle\DeliverableBundle\Model\AbstractBuilderiusDeliverable;
use Builderius\Bundle\GraphQLBundle\Resolver\AbstractGraphQLFieldResolver;
use Builderius\Bundle\ReleaseBundle\Factory\BuilderiusReleaseFromPostFactory;
use Builderius\Bundle\ReleaseBundle\Model\BuilderiusRelease;
use Builderius\Bundle\ReleaseBundle\Registration\BuilderiusReleaseTagTaxonomy;
use Builderius\Bundle\ReleaseBundle\Registration\BulderiusReleasePostType;
use Builderius\Bundle\TemplateBundle\Event\PostContainingEvent;
use Builderius\GraphQL\Type\Definition\ResolveInfo;
use Builderius\Symfony\Component\EventDispatcher\EventDispatcherInterface;

class BuilderiusRootMutationFieldConvertAutoReleaseResolver extends AbstractGraphQLFieldResolver
{
    protected string $fieldName = 'convertAutoRelease';
    protected array $typeNames = ['BuilderiusRootMutation'];

    public function __construct(
        private EventDispatcherInterface $eventDispatcher,
        private BuilderiusReleaseFromPostFactory $releaseFromPostFactory,
        private \WP_Query $wpQuery,
        private BuilderiusRootMutationFieldPublishReleaseResolver $releasePublishMutation
    ) {}

    /**
     * @throws \Exception
     */
    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): mixed
    {
        $input = $args['input'];
        $id = $input[AbstractBuilderiusDeliverable::ID_FIELD];
        $version = $input[AbstractBuilderiusDeliverable::VERSION_FIELD];
        $tags = $input[AbstractBuilderiusDeliverable::TAGS_FIELD] ?? [];
        $description = $input[AbstractBuilderiusDeliverable::DESCRIPTION_FIELD] ?? '';
        if (in_array('auto', array_map('strtolower', $tags))) {
            throw new \Exception('Tag `auto` is reserved and can\'t be used.', 400);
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
            'post__not_in' => [$id],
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
        /*
         * The `if ($releasePost)` below used to guard only the field
         * assignments: wp_update_post() was then called with that same null,
         * wp_set_object_terms() tagged an id that does not exist, and the null
         * from the second get_post() hit PostContainingEvent's non-nullable
         * \WP_Post as a TypeError. Refuse up front instead of half-converting.
         */
        $releasePost = get_post($id);
        if (empty($releasePost)) {
            throw new \Exception(sprintf('No release with ID %d exists.', $id), 400);
        }

        $releasePost->post_name = $version;
        $releasePost->post_title = $version;
        $releasePost->post_excerpt = $description;
        $releasePost->post_author = apply_filters(
            'builderius_get_current_user',
            wp_get_current_user()
        )->ID;
        $releasePost->post_date = current_time( 'mysql' );
        $releasePost->post_date_gmt = get_gmt_from_date($releasePost->post_date);

        $updated = wp_update_post($releasePost, true);
        if (is_wp_error($updated)) {
            throw new \Exception($updated->get_error_message(), 400);
        }
        wp_set_object_terms($id, $tags, BuilderiusReleaseTagTaxonomy::NAME);
        $post = get_post($id);
        if (empty($post)) {
            throw new \Exception(sprintf('Release %d could not be read back after conversion.', $id), 500);
        }

        $this->eventDispatcher->dispatch(new PostContainingEvent($post), 'builderius_auto_release_converted');

        $release = $this->releaseFromPostFactory->createRelease($post);
        if (isset($input['publish']) && $input['publish'] && $release->getStatus() !== 'publish') {
            return $this->releasePublishMutation->resolve($objectValue, ['id' => $release->getId()], $context, $info);
        }

        return ['release' => $release];
    }
}