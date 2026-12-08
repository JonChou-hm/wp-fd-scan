<?php

class Entities {

    public function createTerm($entity) {
        $stored_term = wp_insert_term(
            $entity,   // the term 
            'entities', // the taxonomy
            array(
            'description' => '',
            )
        );

        $term_id = $stored_term['term_id'];
        $term = get_term_by('id', $term_id, 'entities');

        return $term;
    }

    public function removeTerm($post_id, $term_id) {
      wp_remove_object_terms($post_id, $term_id, 'entities', true);
      wp_delete_term($term_id, 'entities');
    }

    public function updatePost($id, $body, $entities, $previous_terms, $unassinged_entities = null) {
        // Update the post first 
        $post = array('ID' => $id, 'post_content' => $body, 'post_status'   => 'publish');
        wp_update_post($post);

        // We update the previous terms
        foreach($previous_terms as $term) {
           wp_remove_object_terms($id, $term, 'entities', true);
        }

        // Then we add the post to the terms
        foreach($entities as $item) {
            // Remove slashes
            $item = str_replace(['/\b\s','\s\b/'], '', $item);
            $term = get_term_by('name', $item, 'entities');
            // wp_update_term_count($id, )
            wp_set_object_terms($id, $term->term_id, 'entities', true);
        }

         if(!empty($unassinged_entities)) {
            foreach($unassinged_entities as $entity) {
                $entity = str_replace(['/\b\s','\s\b/'], '', $entity);
                $term = get_term_by('name', $entity, 'entities');
                // wp_remove_object_terms($id, $term->term_id, 'entities', true);
            }
        }
    }
}