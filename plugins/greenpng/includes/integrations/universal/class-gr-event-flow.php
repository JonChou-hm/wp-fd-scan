<?php
/**
 * Event flow synthesizer & funnel generator: transforms scanned or traced
 * hook sequences into structured journey flows, renders Mermaid flowcharts,
 * and compiles selected nodes into persistent conversion funnels.
 *
 * @package GreenPNG
 */

declare( strict_types = 1 );

namespace GreenPNG\Integrations\Universal;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

use GreenPNG\Storage\Gr_Funnel_Repository;

/**
 * Synthesizes event sequences into lifecycle flows and conversion funnels.
 */
final class Gr_Event_Flow {

    /**
     * Synthesizes a runtime trace buffer into a cleaned chronological flow.
     *
     * @param array<int, array<string, mixed>> $raw_traces Raw events from runtime tracer.
     * @return array<int, array<string, mixed>>
     */
    public static function from_runtime_trace( array $raw_traces ): array {
        $flow = array();
        $seen = array();
        $step = 1;

        foreach ( $raw_traces as $entry ) {
            $hook = is_string( $entry['hook'] ?? null ) ? trim( (string) $entry['hook'] ) : '';
            if ( '' === $hook ) {
                continue;
            }

            if ( ! isset( $seen[ $hook ] ) ) {
                $seen[ $hook ] = count( $flow );
                $flow[]        = array(
                    'step'       => $step++,
                    'hook'       => $hook,
                    'rel_time'   => $entry['rel_time'] ?? '+0.000s',
                    'actor_type' => $entry['actor_type'] ?? 'visitor',
                    'actor_id'   => $entry['actor_id'] ?? '',
                    'email'      => $entry['email'] ?? null,
                    'count'      => 1,
                    'file'       => $entry['file'] ?? '',
                    'line'       => $entry['line'] ?? 0,
                );
            } else {
                $idx = $seen[ $hook ];
                ++$flow[ $idx ]['count'];
            }
        }

        return $flow;
    }

    /**
     * Builds Mermaid flowchart syntax from an array of flow steps.
     *
     * @param array<int, array<string, mixed>> $steps Flow steps array.
     * @return string Mermaid syntax string.
     */
    public static function generate_mermaid( array $steps ): string {
        if ( empty( $steps ) ) {
            return 'graph LR' . "\n" . '    empty["' . __( 'No events captured yet', 'greenpng' ) . '"]';
        }

        $lines   = array( 'graph LR' );
        $nodes   = array();
        $counter = 1;

        foreach ( $steps as $step ) {
            $hook  = is_string( $step['hook'] ?? null ) ? $step['hook'] : 'Event';
            $stage = is_string( $step['stage'] ?? null ) ? $step['stage'] : 'Step';
            $id    = 'node_' . $counter;
            $label = sprintf( '%d. %s [%s]', $counter, esc_attr( $hook ), esc_attr( $stage ) );

            $nodes[] = $id;
            $lines[] = sprintf( '    %s["%s"]', $id, $label );
            ++$counter;
        }

        $node_count = count( $nodes );
        for ( $i = 0; $i < $node_count - 1; ++$i ) {
            $lines[] = sprintf( '    %s --> %s', $nodes[ $i ], $nodes[ $i + 1 ] );
        }

        return implode( "\n", $lines );
    }

    /**
     * Builds a clean high-level conversion funnel diagram in Mermaid syntax.
     *
     * @param array<int, array<string, mixed>> $milestones Key milestone steps.
     * @param string                           $title      Funnel title; empty falls back to the generic name.
     * @return string
     */
    public static function generate_funnel_mermaid( array $milestones, string $title = '' ): string {
        if ( empty( $milestones ) ) {
            return 'graph LR' . "\n" . '    empty["' . __( 'No funnel steps defined', 'greenpng' ) . '"]';
        }

        if ( '' === $title ) {
            $title = __( 'Core Conversion Funnel', 'greenpng' );
        }

        // The title rides as a mermaid comment line: renderers ignore
        // it, and the caller's context stays traceable in the source.
        $lines   = array( 'graph LR', '%% ' . $title );
        $nodes   = array();
        $counter = 1;

        foreach ( $milestones as $step ) {
            $hook  = is_string( $step['hook'] ?? null ) ? $step['hook'] : 'Step';
            $event = is_string( $step['suggested_event'] ?? null ) ? $step['suggested_event'] : 'CustomEvent';
            $label = is_string( $step['name'] ?? null ) && '' !== $step['name'] ? $step['name'] : $hook;
            $id    = 'funnel_' . $counter;

            $node_text = sprintf( '%d. %s<br/><i>(%s)</i>', $counter, esc_attr( $label ), esc_attr( $event ) );
            $nodes[]   = $id;
            $lines[]   = sprintf( '    %s["%s"]', $id, $node_text );
            ++$counter;
        }

        $node_count = count( $nodes );
        for ( $i = 0; $i < $node_count - 1; ++$i ) {
            $lines[] = sprintf( '    %s ==> %s', $nodes[ $i ], $nodes[ $i + 1 ] );
        }

        return implode( "\n", $lines );
    }

    /**
     * Builds a multi-branch business scenario flowchart in Mermaid syntax.
     *
     * @param array<string, array<string, mixed>> $scenarios Categorized scenarios.
     * @param string                              $plugin_name Plugin name.
     * @return string
     */
    public static function generate_lifecycle_flowchart( array $scenarios, string $plugin_name = '' ): string {
        $lines = array( 'flowchart TD' );

        $start   = 'START["' . esc_attr( '' !== $plugin_name ? $plugin_name : __( 'Plugin', 'greenpng' ) ) . ' ' . __( 'Lifecycle Entry', 'greenpng' ) . '"]';
        $lines[] = '    ' . $start;

        if ( ! empty( $scenarios['primary_funnel']['items'] ) ) {
            $lines[] = '    subgraph HappyPath ["' . __( 'Happy path conversion funnel', 'greenpng' ) . '"]';
            $prev    = 'START';
            $idx     = 1;
            foreach ( $scenarios['primary_funnel']['items'] as $item ) {
                $id      = 'happy_' . $idx;
                $label   = sprintf( '%d. %s [%s]', $idx, esc_attr( $item['hook'] ), esc_attr( $item['suggested_event'] ?? 'Event' ) );
                $lines[] = sprintf( '        %s["%s"]', $id, $label );
                $lines[] = sprintf( '        %s --> %s', $prev, $id );
                $prev    = $id;
                ++$idx;
            }
            $lines[] = '    end';
        }

        if ( ! empty( $scenarios['exceptions']['items'] ) ) {
            $lines[] = '    subgraph Errors ["' . __( 'Exception interception and validation failures', 'greenpng' ) . '"]';
            $idx     = 1;
            foreach ( array_slice( $scenarios['exceptions']['items'], 0, 4 ) as $item ) {
                $id      = 'err_' . $idx;
                $label   = esc_attr( $item['hook'] );
                $lines[] = sprintf( '        %s["%s"]', $id, $label );
                $lines[] = sprintf( '        START -.-> %s', $id );
                ++$idx;
            }
            $lines[] = '    end';
        }

        if ( ! empty( $scenarios['monetization']['items'] ) ) {
            $lines[] = '    subgraph Money ["' . __( 'Payment and monetization flow', 'greenpng' ) . '"]';
            $idx     = 1;
            foreach ( array_slice( $scenarios['monetization']['items'], 0, 4 ) as $item ) {
                $id      = 'money_' . $idx;
                $label   = esc_attr( $item['hook'] ) . ' [' . esc_attr( $item['suggested_event'] ?? 'Purchase' ) . ']';
                $lines[] = sprintf( '        %s["%s"]', $id, $label );
                $lines[] = sprintf( '        START ==> %s', $id );
                ++$idx;
            }
            $lines[] = '    end';
        }

        if ( ! empty( $scenarios['notifications']['items'] ) ) {
            $lines[] = '    subgraph Notices ["' . __( 'Notifications and webhooks flow', 'greenpng' ) . '"]';
            $idx     = 1;
            foreach ( array_slice( $scenarios['notifications']['items'], 0, 4 ) as $item ) {
                $id      = 'notice_' . $idx;
                $label   = esc_attr( $item['hook'] );
                $lines[] = sprintf( '        %s["%s"]', $id, $label );
                $lines[] = sprintf( '        START -.-> %s', $id );
                ++$idx;
            }
            $lines[] = '    end';
        }

        if ( ! empty( $scenarios['interactions']['items'] ) ) {
            $lines[] = '    subgraph Engagement ["' . __( 'Engagement and intent flow', 'greenpng' ) . '"]';
            $idx     = 1;
            foreach ( array_slice( $scenarios['interactions']['items'], 0, 4 ) as $item ) {
                $id      = 'intent_' . $idx;
                $label   = esc_attr( $item['hook'] );
                $lines[] = sprintf( '        %s["%s"]', $id, $label );
                $lines[] = sprintf( '        START --> %s', $id );
                ++$idx;
            }
            $lines[] = '    end';
        }

        return implode( "\n", $lines );
    }

    /**
     * Creates a persistent conversion funnel in GreenPNG from an ordered set of hooks.
     *
     * @param string                $funnel_name    User-defined name for the funnel.
     * @param array<int, string>    $selected_hooks Ordered array of hook names (2 to 10).
     * @param array<string, string> $labels         Optional custom label map (hook => label).
     * @return int|\WP_Error The new funnel ID or WP_Error on validation failure.
     */
    public static function create_funnel( string $funnel_name, array $selected_hooks, array $labels = array() ) {
        $funnel_name = trim( $funnel_name );
        if ( '' === $funnel_name ) {
            $funnel_name = 'Universal Funnel ' . current_time( 'Y-m-d H:i' );
        }

        $clean_hooks = array();
        foreach ( $selected_hooks as $h ) {
            $clean = trim( (string) $h );
            if ( '' !== $clean && ! in_array( $clean, $clean_hooks, true ) ) {
                $clean_hooks[] = $clean;
            }
        }

        if ( count( $clean_hooks ) < 2 ) {
            return new \WP_Error( 'greenpng_funnel_too_few_steps', __( 'A funnel requires at least 2 distinct steps.', 'greenpng' ) );
        }

        if ( count( $clean_hooks ) > Gr_Funnel_Repository::MAX_STEPS ) {
            $clean_hooks = array_slice( $clean_hooks, 0, Gr_Funnel_Repository::MAX_STEPS );
        }

        $steps = array();
        foreach ( $clean_hooks as $idx => $hook ) {
            $step_num = $idx + 1;
            $name     = isset( $labels[ $hook ] ) && '' !== trim( (string) $labels[ $hook ] )
                ? trim( (string) $labels[ $hook ] )
                : sprintf( 'Step %d: %s', $step_num, $hook );

            if ( strlen( $name ) > 64 ) {
                $name = substr( $name, 0, 61 ) . '...';
            }

            $steps[] = array(
                'name'  => $name,
                'match' => array(
                    'kind'    => 'event',
                    'value'   => $hook,
                    'compare' => 'exact',
                ),
            );
        }

        $repo   = new Gr_Funnel_Repository();
        $result = $repo->save( $funnel_name, $steps, true, 0 );

        return $result;
    }
}
