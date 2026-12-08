<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Validation list renderer.
 *
 * Renders an EZAU_Validation_Report as
 * a simple list of validation results.
 */
class EZAU_Validation_List {

    /**
     * Render a validation report.
     *
     * @param EZAU_Validation_Report $report Validation report.
     */
    public static function render(
        $report
    ) {

        if ( ! $report ) {

            return;

        }

        ?>

        <ul class="eza-validation-list">

            <?php

            foreach (
                $report->checks() as $check
            ) {

                switch ( $check['severity'] ) {

                    case EZAU_Validation_Report::PASS:

                        $icon = '✓';
                        $class = 'eza-validation-pass';

                        break;

                    case EZAU_Validation_Report::INFO:

                        $icon = 'ℹ';
                        $class = 'eza-validation-info';

                        break;

                    case EZAU_Validation_Report::WARNING:

                        $icon = '⚠';
                        $class = 'eza-validation-warning';

                        break;

                    case EZAU_Validation_Report::ERROR:

                        $icon = '✗';
                        $class = 'eza-validation-error';

                        break;

                    default:

                        $icon = '•';
                        $class = '';

                        break;

                }

                ?>

                <li class="eza-validation-item <?php
                    echo esc_attr(
                        $class
                    );
                ?>">

                    <span class="eza-validation-icon">

                        <?php

                        echo esc_html(
                            $icon
                        );

                        ?>

                    </span>

                    <div class="eza-validation-content">

                        <div class="eza-validation-message">

                            <?php

                            echo esc_html(
                                $check['message']
                            );

                            ?>

                        </div>

                        <?php

                        if (
                            ! empty(
                                $check['recommendation']
                            )
                        ) {

                            ?>

                            <div class="eza-validation-recommendation">

                                <?php

                                echo esc_html(
                                    $check['recommendation']
                                );

                                ?>

                            </div>

                            <?php

                        }

                        ?>

                    </div>

                </li>

                <?php

            }

            ?>

        </ul>

        <?php

    }

}