<?php

namespace Builderius\Bundle\GraphQLBundle\Provider\RootData;

class GraphQLRootDataProvider implements BuilderiusGraphQLRootDataProviderInterface
{
    public function getRootData(array $args = []): object
    {
        $queriedPost = new \WP_Post((object)[]);
        $queriedUser = new \WP_User();
        $queriedTerm = new \WP_Term((object)[]);

        $queriedObject = get_queried_object();

        if ($queriedObject instanceof \WP_Post) {
            $queriedPost = $queriedObject;
        }
        if ($queriedObject instanceof \WP_User) {
            $queriedUser = $queriedObject;
        }
        if ($queriedObject instanceof \WP_Term) {
            $queriedTerm = $queriedObject;
        }

        return (object)[
            'current_post' => $queriedPost,
            'archive_author' => $queriedUser,
            'archive_term' => $queriedTerm
        ];
    }
}