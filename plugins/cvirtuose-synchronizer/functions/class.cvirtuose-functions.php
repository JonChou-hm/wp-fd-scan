<?php

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('CVirtuose_Functions')) {
    class CVirtuose_Functions
    {
        public string $api_key;
        public string $scopes;

        public function __construct()
        {
            $this->api_key = (get_option('cvirtuose_options') !== false) ? get_option('cvirtuose_options')['api_key'] : '';
            $this->scopes = (get_option('cvirtuose_options') !== false) ? get_option('cvirtuose_options')['scopes'] : '';
            add_action('admin_post_fetch_job_offers', [$this, 'fetchJobOffers']);
        }

        /**
         * Fetch Auth Token from the CVirtuose API.
         * @return mixed
         * @throws Exception
         */
        public function fetchToken(): mixed
        {
            try {
                $response = wp_remote_get('https://mwsserver.com/cvirtuose/Api/V1/Authentification/getToken/' . $this->api_key . '?scopes=' . $this->scopes);
                $body = wp_remote_retrieve_body($response);

                return json_decode($body, true);
            } catch (\Exception $ex) {
                throw new \Exception('Impossible de récupérer le token');
            }
        }

        /**
         * @return mixed
         * @throws Exception
         */
        public function fetchJobOffers(): mixed
        {
            try {
                $token = $this->fetchToken();
                $args = [
                    'headers' => [
                        'Content-Type' => 'application/json',
                        'Token' => $token['token']
                    ]
                ];

                $languages = ['fr', 'en'];
                $apiJobTitles = [];

                foreach ($languages as $language) {
                    $response = wp_remote_get("https://mwsserver.com/cvirtuose/Api/V1/JobOffer/list/" . $language, $args);
                    $body = json_decode(wp_remote_retrieve_body($response), true);

                    if(!empty($body)) {
                        foreach ($body['jobs'] as $job) {
                            $apiJobTitles[] = $job['title'];

                            $jobOffer = $this->getExistingJobOffer($job['title'], $job['id']);

                            if (!$jobOffer) {
                                $jobOfferId = $this->createJobOffer($job);
                            } else {
                                $jobOfferId = $jobOffer[0]->ID;
                                $this->updateJobOffer(get_post($jobOfferId), $job);
                            }

                            $this->updateAcfFields($job, $jobOfferId);
                        }
                    }
                }
                //After saving job offer, we do a cleaning of the existing ones into WordPress.
                $this->deleteNonExistentJobOffer($apiJobTitles);

                wp_redirect(admin_url("admin.php?page=cvirtuose_admin&tab=manual_sycnhronization&synchro-success=yes"));
                exit();
            } catch (\Exception $ex) {
                throw new \Exception('Impossible de récupérer la liste des jobs');
            }
        }

        /**
         * @param $postType
         * @return int[]|WP_Post[]
         */
        private function getJobOffers($postType = 'job_offer')
        {
            $args = [
                'post_type' => $postType
            ];

            return get_posts($args);
        }

        /**
         * Function used to create a job offer and return an ID to use into
         * the update with the ACF.
         * @param array $job
         * @return int|WP_Error
         */
        private function createJobOffer(array $job)
        {
            //Create a slug concatenate with the ATS ID Job Offer
            $slug = sanitize_title($job['title']) . '-' . $job['id'];

            $jobDataArray = [
                'post_title' => $job['title'],
                'post_content' => $job['description'],
                'post_type' => 'job_offer',
                'post_status' => 'publish',
                'post_name' => $slug
            ];

            return wp_insert_post($jobDataArray);
        }

        /**
         * This function is used to update job offer. If the title change, the slug will be change too.
         * If nothing changes the post will be updated with the same values, so it will affect nothing.
         * @param WP_Post $existingJobOffer
         * @param array $job
         * @return void
         */
        private function updateJobOffer(WP_Post $existingJobOffer, array $job)
        {
            $data = [
                'ID' => $job['ID'],
                'post_title' => $job['name'],
                'post_content' => $job['description'],
            ];

            if($existingJobOffer->post_title != $job['title']) {
                $data['slug'] = sanitize_title($job['title']) . '-' . $job['id'];
            }

            wp_update_post($data);
        }

        /**
         * This function is used to keep everything clean on the side of WordPress.
         * We don't want to keep a job offer already deleted into CVirtuose.
         * @param array $apiJobTitles
         * @return void
         */
        private function deleteNonExistentJobOffer(array $apiJobTitles)
        {
            //We retrieve all the job offer already created into WordPress.
            $existingJobs = get_posts(['post_type' => 'job_offer']);

            foreach ($existingJobs as $job) {
                //If the job offer is not existing into the api response, we delete it.
                if(!in_array($job->post_title, $apiJobTitles)) {
                    //Deletion of the post and everything else related to the post.
                    wp_delete_post($job['ID'], true);
                }
            }
        }

        /**
         * Function used to get a job offer by the ATS ID.
         * @param string $title
         * @param string $atsJobOfferId
         * @return int[]|WP_Post|null
         */
        private function getExistingJobOffer(string $title, string $atsJobOfferId)
        {
            $args = [
                'numberposts' => -1,
                'post_type' => 'job_offer',
                'meta_key' => 'ats_job_offer_id',
                'title' => $title,
                'meta_value' => $atsJobOfferId
            ];

            $the_query = new WP_Query($args);

            if ($the_query->have_posts()) {
                return $the_query->posts;
            }
            return null;
        }

        /**
         * @param array $job
         * @param string $jobOfferId
         * @return void
         */
        private function updateAcfFields(array $job, string $jobOfferId)
        {
            update_field('ats_job_offer_id', $job['id'], $jobOfferId);
            update_field('lang', ($job['lang'] == 'bi') ? 'en' : 'fr', $jobOfferId);
            update_field('creation_date', $job['creation_date'], $jobOfferId);

            if (count($job['categories']) > 0) {
                update_field('category_id', $job['categories'][0]['ca_id'], $jobOfferId);
                update_field('category_name', $job['categories'][0]['ca_name'], $jobOfferId);
                update_field('category_language', $job['categories'][0]['ca_language'], $jobOfferId);
            }
        }
    }
}