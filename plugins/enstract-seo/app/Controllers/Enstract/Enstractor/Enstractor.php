<?php

use GuzzleHttp\Client;

class Enstractor {

    protected $client;
    protected $api_route;

    public function __construct() {
        include_once(ENSTRACT_PLUGIN_PATH . '/app/models/Entities.php');

        $this->client = new Client;
        $this->entity = new Entities;

        // $this->api_route = 'http://api.enstract.local:8000/';
        $this->api_route = 'https://enstract.bluearray.co.uk/';
    }
    
    public function fetchEntites($post_id) {

        $terms = get_terms(array(
            'taxonomy' => 'entities',
            'hide_empty' => false,
        ));

        $terms_for_post = get_the_terms($post_id, 'entities');

        $all_entities  = [];
        $post_entities = [];

            foreach($terms as $term) {
                $all_entities[] = [
                  'id' => $term->term_id,
                  'name' => $term->name,
                  'checked' => 0,
                  'count' => $term->count,
                ];
            }


          if(!empty($terms_for_post)) {

            $not_enstracted = false;

            foreach($terms_for_post as $term) {
                $post_entities[] = [
                  'id' => $term->term_id,
                  'name' => $term->name,
                  'checked' => 1,
                  'count' => $term->count,
                ];
            }
           } else {
             $not_enstracted = true;
           }

         $merge = array_merge($all_entities, $post_entities);
         $terms = array();

        // Loop through your existing array
        foreach ($merge as $key => $value) {
            // Check if the value is already in the container array
            // If this is the case, its a duplicate.
            if (array_key_exists($value['name'], $terms)) {
                $terms[$value['name']]++;
            }

             // Add each value to the array
            $terms[$value['name']] = [
                'id' => $value['id'],
                'name' => $value['name'],
                'checked' => $value['checked'],
                'count' => $value['count'],
            ];
        }

        if($not_enstracted == true) {
            return $terms;
        }
    }

    public function storeEntity($data) {
        
        $data = $data->get_params();
        $post_id = $data['post_id'];
        $term_name = $data['term_name'];

        wp_insert_term(
          $term_name,
          'entities'
        );

        // then we get the term details
        $term = get_term_by('name', $term_name, 'entities');

        return $term;
    }

    public function enstract($data) {
        
        $data = $data->get_params();
        $post_id = $data['post_id'];
        $referrer = $data['referrer'];

        $output = [];

        if(!empty($data['term_names'])) {
            foreach($data['term_names'] as $entity) {
                $term = term_exists($entity, 'entities');
                if($term == null) {
                    // we create the term
                    $term = $this->entity->createTerm($entity);

                    $output[] = array(
                     'term_id' => $term->term_id,
                     'term_name' => strval($term->name),
                    );
                } else {
                    $output[] = array(
                        'term_id' => $term['term_id'],
                        'term_name' => $entity,
                    );
                }
            }
        }

        // Update our api with the correct term_ids
        try {
            $response = $this->client->post($this->api_route . 'api/enstract/process-terms', [
                'form_params' => [
                    'terms' => $output,
                    'referrer' => $referrer,
                ],
                'headers' => [
                    'Authorization' => 'Bearer ' . get_option('enstractUserToken'),
                    'Accept' => 'application/json',
                ]
           ]);

        } catch (Exception $e) {
            print_r($e);
        }

        // update post
        $this->entity->updatePost($post_id, $data['body'], $data['term_names'], $data['previous_terms']);
     }

    public function sortEntities($data) {
        
        $data = $data->get_params();

        $assigned_terms = $data['assignedEntites'];
        $unassigned_terms = $data['unassignedEntites'];

        $post_id = $data['post_id'];
        $body = $data['body'];
        $referrer = $data['referrer'];

        try {
            $response = $this->client->post($this->api_route . 'api/enstract/assign', [
                'form_params' => [
                  'post_id' => $post_id,
                  'body' => $body,
                  'assigned_terms' => $assigned_terms,
                  'unassigned_terms' => $unassigned_terms,
                  'referrer' => $referrer,
                ],
                'headers' => [
                    'Authorization' => 'Bearer ' . get_option('enstractUserToken'),
                    'Accept' => 'application/json',
                ]
            ]);

            $json = $response->getBody(); 
            $output = json_decode($json, false);

            $response_text = [];

            if(empty($output->no_terms_exist)) {
                foreach($output->terms_exist as $term) {
                    $response_text[] = ' <p style="color:green;">Succesfully added entites <br />' . $term . '</p><br />';
                }
            }

             if(empty($output->terms_exist)) {
                 foreach($output->terms_exist as $term) {
                    $response_text[] = ' <p style="color:red;">Entity name ' . $term . ' does not exist</p>';
                }
            }

            if(!empty($output->no_terms_exist) && !empty($output->terms_exist)) {
                foreach($output->no_terms_exist as $term) {
                    $response_text[] = ' <p style="color:#ffbf00;">Entity name ' . $term .' does not exist</p>';
                }

                foreach($output->terms_exist as $term) {
                    $response_text[] = ' <p style="color:green;">Succesfully added ' . $term .' Entity</p>';
                }
            }

            if(!empty($output->unassigned_terms)) {
                foreach($output->unassigned_terms as $term) {
                    $response_text[] = ' <p style="color:green;">Succesfully unassigned ' . $term .' Entity</p>';
                }
            }

            // New body 
            $this->entity->updatePost($post_id, $output->body, $output->terms_exist, $output->unassigned_terms);

            return array('body' => $output->body, 'message' => $response_text, 'referrer' => $output->referrer);


        } catch (Exception $e) {
            print_r($e);
        }
    }

    public function mergeSlugs($data) {
      $data = json_decode($data->get_body());

      $entities_array = [];

      foreach($data->entities as $index => $entity) {
        // First we look up the term and get the slug
        $term = get_term_by('id', $entity->term_id, 'entities');

        $entities_array[] = array(
          'id' => $entity->id,
          'name' => $entity->name,
          'slug' => $term->slug,
          'salience' => $entity->salience,
          'article_count' => $entity->article_count,
          // 'post_id' => $entity['post_id'],
          'term_id' => $entity->term_id,
          'user_id' => $entity->user_id,
        );
      }

      return $entities_array;
    }

    public function update($data) {
        $data = $data->get_params();
        $entity = $data['entity'];

        // First update the entity on wordpress
        wp_update_term($entity['term_id'], 'entities', array(
          'slug' => $entity['slug'],
        ));
    }

    public function deleteEntities ($data) {
        $data = $data->get_params();

        // if(count(array($data['entities'])) == 1) {                                                                 
        //   $entities = array($data['entities']);
        //     // wp_delete_term($entities['term_id'], 'entities');
        // }
          $entities = $data['entities'];
            // Loop through ids
            foreach($entities as $entity) {
            // first we delete entities from Wordpress...
              wp_delete_term($entity['term_id'], 'entities');
           }

            // we can now delete from the api.... we may change this to go in the foreach loop so it sends
            // a request every entity (this may come in handy if we get asked to up to show more entites on that page)
            // purely because bulking deleting 1000s of entities with one massive request may cause the users php memory to exeeced
                try {
                    $response = $this->client->post($this->api_route . 'api/entities/delete', [
                        'form_params' => [
                          'entities' => $entities,
                        ],
                        'headers' => [
                            'Authorization' => 'Bearer ' . get_option('enstractUserToken'),
                            'Accept' => 'application/json',
                        ]
                    ]);


              $json = $response->getBody(); 
            $output = json_decode($json, false);

            return $output;

                } catch (Exception $e) {
                  print_r($e);
                }
    }
}