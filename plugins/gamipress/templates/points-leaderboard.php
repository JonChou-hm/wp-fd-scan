<?php
/**
 * Points leaderboard template
 *
 * This template can be overridden by copying it to yourtheme/gamipress/points-leaderboard.php
 * To override a specific points type just copy it as yourtheme/gamipress/points-leaderboard-{points-type}.php
 */
global $gamipress_template_args;

// Shorthand
$a = $gamipress_template_args;

$classes = array(
    'gamipress-points-leaderboard',
    'gamipress-points-type-' . $a['type'],
    'gamipress-users-' . $a['users'],
);

/**
 * Points leaderboard classes
 *
 * @since 8.2.0
 *
 * @param array     $classes            Array of points classes
 * @param array     $template_args      Template received arguments
 */
$classes = apply_filters( 'gamipress_points_leaderboard_classes', $classes, $a ); ?>

<div class="<?php echo esc_attr( implode( ' ', $classes ) ); ?>">

    <table class="gamipress-points-leaderboard-table">

        <thead>
            <tr>
                <?php foreach ( $a['columns'] as $column => $column_label ) : ?>
                    <th class="column-<?php echo esc_attr( $column ); ?>">
                        <?php echo esc_html( $column_label ); ?>
                    </th>
                <?php endforeach; ?>
            </tr>
        </thead>

        <tbody>

            <?php foreach ( $a['results'] as $result ) : ?>
                <tr class="position-<?php echo esc_attr( $result['position'] ); ?>">
                    <?php foreach ( $a['columns'] as $column => $column_label ) : ?>
                        <td class="column-<?php echo esc_attr( $column ); ?>">
                            <?php

                            $value = isset( $result[$column] ) ? $result[$column] : '';

                            switch ( $column ) {
                                case 'position':
                                    $position = absint( $value );
                                    echo '<span>' . esc_html( $position ) . '</span>';
                                    break;
                                case 'user_id':
                                    $user_id = absint( $value );

                                    $user = get_userdata( $user_id );

                                    if( $user ) {
                                        echo get_avatar( $user_id );
                                        echo '<strong>' . esc_html( $user->display_name ) . '</strong>';
                                    }

                                    break;
                                case 'points':
                                    $points = absint( $value );
                                    echo gamipress_format_points( $points, $a['type'] );
                                    break;
                            } ?>
                        </td>
                    <?php endforeach; ?>
                </tr>
            <?php endforeach; ?>

        </tbody>

    </table>

</div>
