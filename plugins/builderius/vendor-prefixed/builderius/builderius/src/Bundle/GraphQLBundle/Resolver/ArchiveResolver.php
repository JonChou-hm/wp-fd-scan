<?php

namespace Builderius\Bundle\GraphQLBundle\Resolver;

use Builderius\GraphQL\Type\Definition\ResolveInfo;

class ArchiveResolver extends AbstractGraphQLFieldResolver
{
    protected string $fieldName = 'archive';

    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): array
    {
        add_filter( 'get_the_archive_title_prefix', '__return_empty_string', 1 );
        $title = get_the_archive_title();
        $title = $title !== __( 'Archives', 'builderius') ? $title : '';
        remove_filter( 'get_the_archive_title_prefix', '__return_empty_string', 1 );

        $author = new \WP_User();
        $term = new \WP_Term((object)[]);

        $queriedObject = get_queried_object();

        if ($queriedObject instanceof \WP_User) {
            $author = $queriedObject;
        }
        if ($queriedObject instanceof \WP_Term) {
            $term = $queriedObject;
        }

        return [
            'title' => $title,
            'description' => get_the_archive_description(),
            'type' => $this->getArchiveType(),
            'author' => $author,
            'term' => $term,
            'search_keyword' => get_search_query()
        ];
    }

    private function getArchiveType(): ?string
    {
        if (is_author()) {
            return 'author';
        } elseif (is_category()) {
            return 'category';
        } elseif (is_tag()) {
            return 'tag';
        } elseif (is_tax()) {
            return 'taxonomy';
        } elseif (is_year()) {
            return 'year';
        } elseif (is_month()) {
            return 'month';
        } elseif (is_day()) {
            return 'day';
        } elseif (is_post_type_archive()) {
            return 'post_type';
        } elseif (is_home()) {
            return 'home';
        } elseif (is_search()) {
            return 'search';
        } else {
            return null;
        }
    }
}