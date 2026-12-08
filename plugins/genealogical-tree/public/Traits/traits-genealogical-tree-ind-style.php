<?php

/**
 * Indi handeler.
 *
 * @since      1.0.0
 *
 * @package    Genealogical_Tree
 * @subpackage Genealogical_Tree/admin
 */
namespace Zqe\Traits;

trait Genealogical_Tree_Ind_Style
{
    /**
     * It displays the individual's information in the tree.
     *
     * @param  int    $ind The ID of the individual.
     * @param  object $setting the settings for the tree.
     * @param  int    $gen the generation of the individual.
     * @param  array  $fams_or_chills array of family IDs or child IDs.
     * @param  string $type root, spouse, child.
     * @param  string $sign This is the +/- sign that appears on the left of the person's box..
     *
     * @return void
     */
    public function ind_style(
        $ind,
        $setting,
        $gen = null,
        $fams_or_chills = array(),
        $type = 'root',
        $sign = '-'
    ) {
        $ind = absint( $ind );
        /**
         * Only people the visitor may read are rendered at all.
         *
         * @since 2.2.9
         */
        if ( !$ind || !gt_is_visible_member( $ind ) ) {
            return;
        }
        /**
         * Check premium?.
         *
         * @since 1.0.0
         */
        $premium = false;
        /**
         * Check through_import?.
         *
         * @since 1.0.0
         */
        $through_import = get_post_meta( $ind, 'through_import', true );
        if ( $through_import && !$premium ) {
            ?>
			<div class="ind">
				<div class="ind-cont">
					<div class="info"><?php 
            echo esc_html__( 'Your license is not active.', 'genealogical-tree' );
            ?></div>
				</div>
			</div>
			<?php 
            return;
        }
        /**
         * Get events.
         *
         * @since 1.0.0
         */
        $events = ( get_post_meta( $ind, 'even' ) ? get_post_meta( $ind, 'even' ) : array() );
        $event = array();
        foreach ( (array) $events as $key => $value ) {
            // Legacy rows may be scalars or lack a tag.
            if ( !is_array( $value ) || !isset( $value['tag'] ) || !is_scalar( $value['tag'] ) ) {
                continue;
            }
            $value['tag'] = strtoupper( (string) $value['tag'] );
            if ( 'BIRT' === $value['tag'] ) {
                $event['BIRT'][$key] = $value;
            }
            if ( 'DEAT' === $value['tag'] ) {
                $event['DEAT'][$key] = $value;
            }
        }
        /**
         * Reduce a stored date to what the tree may show: full, the year only, or nothing.
         *
         * @since 2.2.9
         */
        $format_date = static function ( $date, $mode ) {
            $date = ( is_scalar( $date ) ? trim( (string) $date ) : '' );
            if ( '' === $date || 'none' === $mode ) {
                return null;
            }
            if ( 'year' === $mode ) {
                $year = gt_date_year( $date );
                return ( '' !== $year ? $year : null );
            }
            return $date;
        };
        /**
         * Check if have birth date data.
         *
         * @since 1.0.0
         */
        $birt = null;
        if ( isset( $event['BIRT'] ) && is_array( $event['BIRT'] ) && is_array( current( $event['BIRT'] ) ) ) {
            $first = current( $event['BIRT'] );
            $birt = $format_date( ( isset( $first['date'] ) ? $first['date'] : '' ), (string) $setting->birt );
        }
        /**
         * Check if have death date data.
         *
         * @since 1.0.0
         */
        $deat = null;
        if ( isset( $event['DEAT'] ) && is_array( $event['DEAT'] ) && is_array( current( $event['DEAT'] ) ) ) {
            $first = current( $event['DEAT'] );
            $deat = $format_date( ( isset( $first['date'] ) ? $first['date'] : '' ), (string) $setting->deat );
        }
        /**
         * Is alive?
         *
         * @since 1.0.0
         */
        $isalive = ( $deat ? false : true );
        /**
         * Get gender.
         *
         * @since 1.0.0
         */
        $gender = gt_sanitize_sex( get_post_meta( $ind, 'sex', true ) );
        /**
         * Get name.
         *
         * @since 1.0.0
         */
        $name = $this->plugin->helper->get_full_name( $ind );
        if ( isset( $setting->name ) && 'first' === $setting->name ) {
            $name = explode( ' ', $name )[0];
        }
        if ( isset( $setting->name ) && 'title' === $setting->name ) {
            $name = get_the_title( $ind );
        }
        $name = trim( str_replace( array('/', '\\', '  '), array(' ', '', ' '), (string) $name ) );
        if ( '' === $name ) {
            $name = __( 'Unknown', 'genealogical-tree' );
        }
        /**
         * Chick highlight.
         *
         * @since 1.0.0
         */
        $highlight = '';
        if ( isset( $setting->root ) && (int) $setting->root === $ind && 'on' === $setting->root_highlight ) {
            $highlight = 'H';
        }
        if ( '3' !== $setting->style && '3-alt' !== $setting->style || 'alter' === $type ) {
            ?>
			<div data-pid="<?php 
            echo absint( $ind );
            ?>" class="ind <?php 
            echo esc_attr( $gender );
            ?> <?php 
            echo esc_attr( $setting->box->layout );
            ?> <?php 
            echo esc_attr( get_post_status( $ind ) );
            ?> <?php 
            echo esc_attr( $highlight );
            ?>">
			<?php 
        }
        /**
         * Is collapsible?
         *
         * @since 1.0.0
         */
        $collapsible = '';
        if ( ($setting->collapsible_family_root && 'root' === $type || $setting->collapsible_family_spouse && 'spouse' === $type) && count( $fams_or_chills ) > 0 ) {
            $collapsible = 'gt-collapsible';
        }
        ?>
		<div class="ind-cont <?php 
        echo esc_attr( $collapsible );
        ?>">
		<?php 
        /**
         * Show image?
         *
         * @since 1.0.0
         */
        if ( isset( $setting->image ) && 'true' === $setting->image ) {
            $setting->thumb->show = 'on';
        }
        if ( isset( $setting->thumb->show ) && 'on' === $setting->thumb->show ) {
            $image_url = GENEALOGICAL_TREE_DIR_URL . 'public/img/ava-' . $gender . '.jpg';
            if ( defined( 'GENEALOGICAL_DEV' ) && \GENEALOGICAL_TREE_DEBUG ) {
                if ( 'F' === $gender ) {
                    $image_url = 'https://randomuser.me/api/portraits/med/women/' . wp_rand( 1, 99 ) . '.jpg';
                }
                if ( 'M' === $gender ) {
                    $image_url = 'https://randomuser.me/api/portraits/med/men/' . wp_rand( 1, 99 ) . '.jpg';
                }
            }
            ?>
			<div class="image">
				<div class="image-cont">
					<img src="<?php 
            echo esc_url( $image_url );
            ?>" alt="">
				</div>
			</div>
			<?php 
        }
        ?>
		<div class="info" data-member-id="<?php 
        echo absint( $ind );
        ?>">
		<?php 
        if ( $gen ) {
            if ( isset( $setting->generation ) && 'on' === $setting->generation ) {
                ?>
				<div class="gt-generation"><?php 
                echo esc_html__( 'GEN:', 'genealogical-tree' );
                ?> <?php 
                echo esc_html( $gen );
                ?></div>
				<?php 
            }
        }
        if ( $ind ) {
            if ( isset( $setting->treelink ) && 'on' === $setting->treelink ) {
                ?>
				<div class="tree-link">
					<a data-popid="<?php 
                echo absint( $ind );
                ?>" href="<?php 
                echo esc_url( add_query_arg( 'root', $ind ) );
                ?>">
						<img style="width:20px;display:block;" src="<?php 
                echo esc_url( GENEALOGICAL_TREE_DIR_URL . 'public/img/family-tree.svg' );
                ?>" alt="">
					</a>
				</div>
				<?php 
            }
        }
        ?>
			<div class="name">
				<a data-popid="<?php 
        echo absint( $ind );
        ?>" href="<?php 
        echo esc_url( get_the_permalink( $ind ) );
        ?>">
					<?php 
        echo esc_html( $name );
        ?>
				</a>
		<?php 
        if ( isset( $setting->gender ) && 'none' !== $setting->gender ) {
            ?>
			<span class="gender <?php 
            echo esc_attr( $gender );
            ?>">

			<?php 
            if ( 'icon' === $setting->gender ) {
                ?>
				<span></span>
			<?php 
            }
            ?>
			<?php 
            if ( 'short' === $setting->gender ) {
                if ( 'M' === $gender ) {
                    ?>
					(<?php 
                    echo esc_html__( 'M', 'genealogical-tree' );
                    ?>)
					<?php 
                }
                if ( 'F' === $gender ) {
                    ?>
					(<?php 
                    echo esc_html__( 'F', 'genealogical-tree' );
                    ?>)
					<?php 
                }
            }
            if ( 'full' === $setting->gender ) {
                if ( 'M' === $gender ) {
                    ?>
					(<?php 
                    echo esc_html__( 'Male', 'genealogical-tree' );
                    ?>)
					<?php 
                }
                if ( 'F' === $gender ) {
                    ?>
					(<?php 
                    echo esc_html__( 'Female', 'genealogical-tree' );
                    ?>)
					<?php 
                }
            }
            ?>
			</span>
			<?php 
        }
        ?>
		</div>

			<?php 
        if ( ('none' !== $setting->birt || 'none' !== $setting->deat) && ($birt || $deat) ) {
            ?>
			<div class="birt-deat">
				<?php 
            if ( 'none' !== $setting->birt && 'none' !== $setting->deat && ($birt && $deat) ) {
                ?>
					(
				<?php 
            }
            ?>

				<?php 
            if ( 'none' !== $setting->birt && $birt ) {
                if ( isset( $setting->birt_hide_alive ) && 'on' === $setting->birt_hide_alive ) {
                    if ( !$isalive ) {
                        ?>
							<?php 
                        echo esc_html__( 'B', 'genealogical-tree' );
                        ?> : <?php 
                        echo esc_html( $birt );
                        ?>
							<?php 
                    }
                } else {
                    ?>
						<?php 
                    echo esc_html__( 'B', 'genealogical-tree' );
                    ?> : <?php 
                    echo esc_html( $birt );
                    ?>
						<?php 
                }
            }
            ?>

				<?php 
            if ( 'none' !== $setting->birt && 'none' !== $setting->deat && ($birt && $deat) ) {
                ?>
					-
				<?php 
            }
            ?>

				<?php 
            if ( 'none' !== $setting->deat && $deat ) {
                ?>
					<?php 
                echo esc_html__( 'D', 'genealogical-tree' );
                ?> : <?php 
                echo esc_html( $deat );
                ?>
				<?php 
            }
            ?>

				<?php 
            if ( 'none' !== $setting->birt && 'none' !== $setting->deat && ($birt && $deat) ) {
                ?>
					)
				<?php 
            }
            ?>
			</div>
			<?php 
        }
        ?>
		</div>
		<?php 
        if ( ($setting->collapsible_family_root && 'root' === $type || $setting->collapsible_family_spouse && 'spouse' === $type) && count( $fams_or_chills ) > 0 ) {
            if ( '+' === $sign ) {
                $gt_collapsed = 'gt-collapsed';
            } elseif ( '-' === $sign ) {
                $gt_collapsed = '';
            } else {
                $gt_collapsed = '';
            }
            ?>
			<div class="gt-collapse-family <?php 
            echo esc_attr( $gt_collapsed );
            ?>"> <?php 
            echo esc_html( $sign );
            ?></div>
			<?php 
        }
        ?>
				</div>
		<?php 
        if ( '3' !== $setting->style && '3-alt' !== $setting->style || 'alter' === $type ) {
            ?>
			</div>
			<?php 
        }
    }

}