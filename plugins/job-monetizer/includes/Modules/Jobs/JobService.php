<?php

namespace JobMonetizer\Modules\Jobs;

use JobMonetizer\API\Client;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class JobService {

    private Client $client;
    private array $settings;

    /**
     * Total jobs count from last API response.
     */
    private int $total_jobs = 0;

    /**
     * Whether the API has more pages of results.
     */
    private bool $has_more = false;

    public function __construct() {
        $this->client   = new Client();
        $this->settings = get_option( 'jobmo_settings', [] );
    }

    /**
     * Get jobs with all filter params.
     *
     * Sorting by highest RPA/RPC is handled server-side via the
     * sort_by=high_cpa API parameter.
     *
     * @return array List of normalized jobs.
     */
    public function get_jobs( array $params = [] ): array {
        $response = $this->client->fetch_jobs( $params );

        if ( false === $response ) {
            return [];
        }

        // Extract metadata from response.
        $this->total_jobs = isset( $response['total'] ) ? (int) $response['total'] : 0;
        $this->has_more   = ! empty( $response['has_more'] );

        return $this->normalize_response( $response );
    }

    /**
     * Get the total job count from the last request.
     */
    public function get_total_jobs(): int {
        return $this->total_jobs;
    }

    /**
     * Whether the API indicates more pages are available.
     */
    public function has_more(): bool {
        return $this->has_more;
    }

    private function normalize_response( mixed $response ): array {
        $jobs_raw = [];

        if ( isset( $response['items'] ) && is_array( $response['items'] ) ) {
            $jobs_raw = $response['items'];
        } elseif ( isset( $response['data'] ) && is_array( $response['data'] ) ) {
            $jobs_raw = $response['data'];
        } elseif ( isset( $response['jobs'] ) && is_array( $response['jobs'] ) ) {
            $jobs_raw = $response['jobs'];
        } elseif ( is_array( $response ) && isset( $response[0] ) ) {
            $jobs_raw = $response;
        }

        $jobs = [];

        foreach ( $jobs_raw as $job ) {
            if ( is_array( $job ) ) {
                $jobs[] = $this->normalize_job( $job );
            }
        }

        return $jobs;
    }

    public function normalize_job( array $job ): array {
        // Handle category — API may return an array.
        $category = $job['category'] ?? '';
        if ( is_array( $category ) ) {
            $category = implode( ', ', $category );
        }

        $skills         = $job['skills'] ?? '';
        $qualifications = $job['qualifications'] ?? '';

        // Logo fallback.
        $logo = ! empty( $job['logo'] ) ? $job['logo'] : '';
        if ( empty( $logo ) && ! empty( $job['company_info']['logo_url'] ) ) {
            $logo = $job['company_info']['logo_url'];
        }

        return [
            'id'              => $job['id'] ?? '',
            'ref_id'          => $job['ref_id'] ?? '',
            'title'           => $job['title'] ?? '',
            'slug'            => $job['slug'] ?? '',
            'description'     => $job['description'] ?? '',
            'company'         => $job['company'] ?? '',
            'logo'            => $logo,
            'aggregator_name' => $job['aggregator_name'] ?? '',
            'city'            => $job['city'] ?? '',
            'state'           => $job['state'] ?? '',
            'country'         => $job['country'] ?? '',
            'posted_date'     => $job['posted_date'] ?? '',
            'exp_min'         => $job['exp_min'] ?? '',
            'exp_max'         => $job['exp_max'] ?? '',
            'exp_unit'        => $job['exp_unit'] ?? 'years',
            'salary_min'      => $this->to_numeric( $job['salary_min'] ?? '' ),
            'salary_max'      => $this->to_numeric( $job['salary_max'] ?? '' ),
            'salary_curr'     => $job['salary_curr'] ?? ( $job['salary_currency'] ?? 'USD' ),
            'job_type'        => $job['job_type'] ?? '',
            'work_mode'       => $job['work_mode'] ?? '',
            'category'        => $category,
            'skills'          => $skills,
            'qualifications'  => $qualifications,
            'cpa_value'       => $this->to_numeric( $job['cpa_value'] ?? '' ),
            'cpc_value'       => $this->to_numeric( $job['cpc_value'] ?? '' ),
            'apply_url'       => $job['url'] ?? '',
        ];
    }

    private function to_numeric( mixed $value ): float {
        if ( is_numeric( $value ) ) {
            return (float) $value;
        }

        if ( is_string( $value ) ) {
            $cleaned = preg_replace( '/[^0-9.]/', '', $value );
            return ( '' !== $cleaned && false !== $cleaned ) ? (float) $cleaned : 0;
        }

        return 0;
    }
}
