<?php

/**
 * The admin-specific functionality of the plugin.
 *
 * @link       https://wordpress.org/plugins/genealogical-tree
 * @since      1.0.0
 *
 * @package    Genealogical_Tree
 * @subpackage Genealogical_Tree/admin
 */
namespace Zqe\Traits;

trait Genealogical_Tree_Single_Member_Info
{
    /**
     * Function for `single_member_info`
     *
     * @param  mixed $post_id post_id.
     * @param  mixed $html html.
     *
     * @return mixed
     *
     * @since    1.0.0
     */
    public function single_member_info( $post_id, $html = '' ) {
        $post_id = absint( $post_id );
        /**
         * Post id.
         *
         * @since
         */
        if ( !$post_id ) {
            return $html;
        }
        /**
         * Only a gt-member the visitor may read (published, or their own/editable draft).
         *
         * @since 2.2.9
         */
        if ( !gt_is_visible_member( $post_id ) ) {
            return $html;
        }
        /**
         * Phone, e-mail and address are shown to logged-in users only unless a site opts in via the filter.
         *
         * @since 2.2.9
         *
         * @param bool $show      Whether to render the contact block.
         * @param int  $member_id Member post ID.
         */
        $show_contact_info = (bool) apply_filters( 'gt_show_contact_info', is_user_logged_in(), $post_id );
        /**
         * A linked person is only listed when the visitor may read them.
         *
         * @since 2.2.9
         */
        $visible_id = static function ( $id ) {
            $id = ( is_scalar( $id ) ? absint( $id ) : 0 );
            return ( $id && gt_is_visible_member( $id ) ? $id : 0 );
        };
        /**
         * Through import.
         *
         * @since
         */
        $through_import = get_post_meta( $post_id, 'through_import', true );
        /**
         * Premium.
         *
         * @since
         */
        $premium = false;
        if ( $through_import && !$premium ) {
            return;
        }
        /**
         * Even.
         *
         * @since
         */
        $even_array = ( get_post_meta( $post_id, 'even' ) ? get_post_meta( $post_id, 'even' ) : array() );
        /**
         * Drop legacy rows without a tag and fix the tag to uppercase.
         *
         * @since
         */
        foreach ( (array) $even_array as $key => $value ) {
            if ( !is_array( $value ) || !isset( $value['tag'] ) || !is_scalar( $value['tag'] ) ) {
                unset($even_array[$key]);
                continue;
            }
            $even_array[$key]['tag'] = strtoupper( (string) $value['tag'] );
            $even_array[$key]['date'] = ( isset( $value['date'] ) && is_scalar( $value['date'] ) ? (string) $value['date'] : '' );
            $even_array[$key]['plac'] = ( isset( $value['plac'] ) && is_scalar( $value['plac'] ) ? (string) $value['plac'] : '' );
            $even_array[$key]['type'] = ( isset( $value['type'] ) && is_scalar( $value['type'] ) ? (string) $value['type'] : '' );
        }
        $event = array();
        $event['EVEN'] = array();
        foreach ( $even_array as $key => $value ) {
            if ( 'BIRT' === $value['tag'] ) {
                $event['BIRT'][$key] = $value;
            } elseif ( 'DEAT' === $value['tag'] ) {
                $event['DEAT'][$key] = $value;
            } else {
                $event[$value['tag']][$key] = $value;
            }
        }
        $birt = ( isset( $event['BIRT'] ) && !empty( $event['BIRT'] ) ? current( $event['BIRT'] ) : array(
            'date' => '',
            'plac' => '',
        ) );
        $chr = ( isset( $event['CHR'] ) && !empty( $event['CHR'] ) ? current( $event['CHR'] ) : array(
            'date' => '',
            'plac' => '',
        ) );
        $deat = ( isset( $event['DEAT'] ) && !empty( $event['DEAT'] ) ? current( $event['DEAT'] ) : array(
            'date' => '',
            'plac' => '',
        ) );
        $buri = ( isset( $event['BURI'] ) && !empty( $event['BURI'] ) ? current( $event['BURI'] ) : array(
            'date' => '',
            'plac' => '',
        ) );
        $bapl = get_post_meta( $post_id, 'bapl', true );
        $bapl = wp_parse_args( ( is_array( $bapl ) ? $bapl : array() ), array(
            'date' => '',
            'plac' => '',
        ) );
        $endl = get_post_meta( $post_id, 'endl', true );
        $endl = wp_parse_args( ( is_array( $endl ) ? $endl : array() ), array(
            'date' => '',
            'plac' => '',
        ) );
        /**
         * Note.
         *
         * @since
         */
        $note = ( get_post_meta( $post_id, 'note' ) ? get_post_meta( $post_id, 'note' ) : array() );
        foreach ( (array) $note as $key => $value ) {
            if ( !is_array( $value ) || empty( $value['note'] ) || !is_scalar( $value['note'] ) ) {
                unset($note[$key]);
            }
        }
        /**
         * Gender.
         *
         * @since
         */
        $gender = 'U';
        if ( get_post_meta( $post_id, 'sex', true ) === 'M' ) {
            $gender = esc_html__( '♂️ Male', 'genealogical-tree' );
        }
        if ( get_post_meta( $post_id, 'sex', true ) === 'F' ) {
            $gender = esc_html__( '♀️ Female', 'genealogical-tree' );
        }
        /**
         * Slgc.
         *
         * @since
         */
        $slgcs = ( get_post_meta( $post_id, 'slgc' ) ? get_post_meta( $post_id, 'slgc' ) : array(array(
            'famc' => '',
            'date' => '',
            'plac' => '',
        )) );
        /**
         * To do make it done with array_filter.
         *
         * @since
         */
        $empty_event = array(
            'date' => '',
            'plac' => '',
        );
        /**
         * Family events of a gt-family post, grouped by uppercase tag, legacy rows dropped.
         *
         * @since 2.2.9
         */
        $family_events = static function ( $family_id ) use($empty_event) {
            $grouped = array();
            foreach ( (array) get_post_meta( $family_id, 'even' ) as $even_key => $even ) {
                if ( !is_array( $even ) || !isset( $even['tag'] ) || !is_scalar( $even['tag'] ) ) {
                    continue;
                }
                $grouped[strtoupper( (string) $even['tag'] )][$even_key] = wp_parse_args( $even, $empty_event );
            }
            return $grouped;
        };
        /**
         * Normalise a relationship row (famc/fams): scalar ID, array( key => ID ) or array( key => array( key => ID ) ).
         *
         * @since 2.2.9
         */
        $row_family_id = static function ( $row, $key ) {
            if ( is_array( $row ) ) {
                $row = ( isset( $row[$key] ) ? $row[$key] : 0 );
                if ( is_array( $row ) ) {
                    $row = ( isset( $row[$key] ) ? $row[$key] : 0 );
                }
            }
            $row = ( is_scalar( $row ) ? absint( $row ) : 0 );
            return ( $row && gt_is_visible_post( $row, 'gt-family' ) ? $row : 0 );
        };
        $parents = array();
        $seen_famcs = array();
        foreach ( (array) get_post_meta( $post_id, 'famc' ) as $key => $famc ) {
            $family_id = $row_family_id( $famc, 'famc' );
            if ( !$family_id || in_array( $family_id, $seen_famcs, true ) ) {
                continue;
            }
            $seen_famcs[] = $family_id;
            $parents[$key]['family_id'] = $family_id;
            $parents[$key]['father_id'] = $visible_id( get_post_meta( $family_id, 'husb', true ) );
            $parents[$key]['mother_id'] = $visible_id( get_post_meta( $family_id, 'wife', true ) );
            $parents[$key]['chil'] = array();
            foreach ( (array) get_post_meta( $family_id, 'chil' ) as $chil ) {
                $chil = $visible_id( $chil );
                if ( $chil && $chil !== $post_id ) {
                    $parents[$key]['chil'][] = $chil;
                }
            }
            $parents[$key]['even'] = $family_events( $family_id );
            $parents[$key]['SLGC'] = array(
                'famc' => '',
                'date' => '',
                'plac' => '',
            );
            foreach ( $slgcs as $slgc ) {
                if ( is_array( $slgc ) && isset( $slgc['famc'] ) && (int) $slgc['famc'] === $family_id ) {
                    $parents[$key]['SLGC'] = wp_parse_args( $slgc, $empty_event );
                }
            }
            $parents[$key]['MARR'] = ( !empty( $parents[$key]['even']['MARR'] ) ? current( $parents[$key]['even']['MARR'] ) : $empty_event );
        }
        /**
         * Spouse families.
         *
         * @since
         */
        $spouses = array();
        foreach ( (array) get_post_meta( $post_id, 'fams' ) as $key => $fams ) {
            $family_id = $row_family_id( $fams, 'fams' );
            if ( !$family_id ) {
                continue;
            }
            $husb = absint( get_post_meta( $family_id, 'husb', true ) );
            $wife = absint( get_post_meta( $family_id, 'wife', true ) );
            $spouses[$key]['family_id'] = $family_id;
            $spouses[$key]['spouse'] = $visible_id( ( $husb === $post_id ? $wife : $husb ) );
            $spouses[$key]['even'] = $family_events( $family_id );
            $spouses[$key]['MARR'] = ( !empty( $spouses[$key]['even']['MARR'] ) ? current( $spouses[$key]['even']['MARR'] ) : $empty_event );
            $slgs = get_post_meta( $family_id, 'slgs' );
            $slgs = ( $slgs && is_array( current( $slgs ) ) ? current( $slgs ) : array() );
            $spouses[$key]['SLGS'] = wp_parse_args( $slgs, $empty_event );
            $spouses[$key]['chil'] = array();
            foreach ( (array) get_post_meta( $family_id, 'chil' ) as $chil ) {
                $chil = $visible_id( $chil );
                if ( $chil ) {
                    $spouses[$key]['chil'][] = $chil;
                }
            }
        }
        /**
         * Additional fields.
         *
         * @since
         */
        $additional_fields = ( get_post_meta( $post_id, 'additional_fields' ) ? get_post_meta( $post_id, 'additional_fields' ) : array() );
        /**
         * Contact details (only when $show_contact_info allows it).
         *
         * @since
         */
        $phone = array();
        $email = array();
        $address = array();
        if ( $show_contact_info ) {
            $phone = array_values( array_filter( (array) get_post_meta( $post_id, 'phone' ), 'is_scalar' ) );
            $email = array_values( array_filter( (array) get_post_meta( $post_id, 'email' ), 'is_scalar' ) );
            $address = array_values( array_filter( (array) get_post_meta( $post_id, 'address' ), 'is_scalar' ) );
        }
        $featured_img_url = get_the_post_thumbnail_url( $post_id, 'full' );
        ob_start();
        ?>

		<!-- Personal Information -->
		<h4>
			<?php 
        esc_html_e( 'Personal Information', 'genealogical-tree' );
        ?>
		</h4>
		<table border="0" style="width:100%; max-width: 800px;" class="table table-hover table-condensed indi genealogical-tree-member">

		<?php 
        if ( $featured_img_url ) {
            ?>
			<tr>
				<td colspan="3">
					<img src="<?php 
            echo esc_url( $featured_img_url );
            ?>" alt="">
				</td>
			</tr>
			<?php 
        }
        ?>

			<tr>
				<td>
					<div style="width:150px;">
						<?php 
        esc_html_e( 'Name', 'genealogical-tree' );
        ?>
					</div>
				</td>
				<td width="100%" colspan="2">
					<a href="<?php 
        echo esc_url( get_the_permalink( $post_id ) );
        ?>">
						<?php 
        echo esc_html( $this->plugin->helper->get_full_name( $post_id ) );
        ?>
					</a>
					<?php 
        $this->get_tree_link( $post_id );
        ?>
				</td>
			</tr>

			<?php 
        if ( $birt['date'] || $birt['plac'] ) {
            ?>
			<tr>
				<td>
					<?php 
            esc_html_e( 'Born', 'genealogical-tree' );
            ?>
				</td>
				<td>
					<?php 
            echo esc_html( $birt['date'] );
            ?>
				</td>
				<td>
					<?php 
            echo esc_html( $birt['plac'] );
            ?>
				</td>
			</tr>
			<?php 
        }
        ?>

			<?php 
        if ( $chr['date'] || $chr['plac'] ) {
            ?>
			<tr>
				<td>
					<?php 
            esc_html_e( 'Christened', 'genealogical-tree' );
            ?>
				</td>
				<td>
					<?php 
            echo esc_html( $chr['date'] );
            ?>
				</td>
				<td>
					<?php 
            echo esc_html( $chr['plac'] );
            ?>
				</td>
			</tr>
			<?php 
        }
        ?>

			<tr>
				<td>
					<?php 
        esc_html_e( 'Gender', 'genealogical-tree' );
        ?>
				</td>
				<td colspan="2">
					<span class="gt-gender-emoji">
						<?php 
        echo esc_html( $gender );
        ?>
					</span>
				</td>
			</tr>

			<?php 
        if ( $deat['date'] || $deat['plac'] ) {
            ?>
			<tr>
				<td>
					<?php 
            esc_html_e( 'Died', 'genealogical-tree' );
            ?>
				</td>
				<td>
					<?php 
            echo esc_html( $deat['date'] );
            ?>
				</td>
				<td>
					<?php 
            echo esc_html( $deat['plac'] );
            ?>
				</td>
			</tr>
			<?php 
        }
        ?>

			<?php 
        if ( $buri['date'] || $buri['plac'] ) {
            ?>
			<tr>
				<td>
					<?php 
            esc_html_e( 'Buried', 'genealogical-tree' );
            ?>
				</td>
				<td>
					<?php 
            echo esc_html( $buri['date'] );
            ?>
				</td>
				<td>
					<?php 
            echo esc_html( $buri['plac'] );
            ?>
				</td>
			</tr>
			<?php 
        }
        ?>

			<?php 
        if ( $bapl['date'] || $bapl['plac'] ) {
            ?>
			<tr>
				<td>
					<?php 
            esc_html_e( 'Baptized (LDS)', 'genealogical-tree' );
            ?>
				</td>
				<td>
					<?php 
            echo esc_html( $bapl['date'] );
            ?>
				</td>
				<td>
					<?php 
            echo esc_html( $bapl['plac'] );
            ?>
				</td>
			</tr>
			<?php 
        }
        ?>

			<?php 
        if ( $endl['date'] || $endl['plac'] ) {
            ?>
			<tr>
				<td>
					<?php 
            esc_html_e( 'Endowed (LDS)', 'genealogical-tree' );
            ?>
				</td>
				<td>
					<?php 
            echo esc_html( $endl['date'] );
            ?>
				</td>
				<td>
					<?php 
            echo esc_html( $endl['plac'] );
            ?>
				</td>
			</tr>
			<?php 
        }
        ?>

			<?php 
        if ( !empty( $note ) ) {
            ?>
			<tr>
				<td valign="top"  colspan="3">
					<?php 
            esc_html_e( 'Notes ', 'genealogical-tree' );
            ?>
				</td>
			</tr>
			<tr>
				<td colspan="3">
					<div style="max-height: 300px; width: 100%; overflow-y: scroll;">
					<?php 
            foreach ( $note as $key => $value ) {
                if ( (!isset( $value['isRef'] ) || $value['isRef']) && $value['note'] ) {
                    echo nl2br( esc_textarea( (string) $value['note'] ) );
                    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped with esc_textarea() before nl2br() adds the <br> tags.
                    echo '<br>';
                    echo '<br>';
                }
            }
            ?>
					</div>
				</td>
			</tr>
			<?php 
        }
        ?>


			<!-- <tr>
				<td>
					<?php 
        esc_html_e( 'Person ID', 'genealogical-tree' );
        ?>
				</td>
				<td colspan="2">
					<?php 
        echo esc_html( $post_id );
        ?>
				</td>
			</tr>
			<tr>
				<td>
					<?php 
        esc_html_e( 'Last Modified', 'genealogical-tree' );
        ?>
				</td>
				<td colspan="2">
					<?php 
        echo esc_html( get_post( $post_id )->post_modified );
        ?>
				</td>
			</tr> -->


		</table>

		<!-- Parents -->
		<?php 
        if ( !empty( $parents ) ) {
            ?>
			<?php 
            $parents_count = 1;
            foreach ( $parents as $key => $family ) {
                ?>
		<h4>
				<?php 
                esc_html_e( 'Parents', 'genealogical-tree' );
                ?> 
				(
					<?php 
                echo esc_html( $parents_count );
                ?> 
					<?php 
                $parents_count++;
                ?>
				)
		</h4>
		<table border="0" style="width:100%; max-width: 800px;">
				<?php 
                if ( $family['father_id'] ) {
                    ?>
			<tr>
				<td>
					<div style="width:150px;">
						<?php 
                    esc_html_e( 'Father', 'genealogical-tree' );
                    ?>
					</div>
				</td>
				<td width="100%" colspan="2">
					<a href="<?php 
                    echo esc_url( get_the_permalink( $family['father_id'] ) );
                    ?>">
						<?php 
                    echo esc_html( $this->plugin->helper->get_full_name( $family['father_id'] ) );
                    ?>
					</a>
				</td>
			</tr>
			<?php 
                }
                ?>

				<?php 
                if ( $family['mother_id'] ) {
                    ?>
			<tr>
				<td>
					<?php 
                    esc_html_e( 'Mother', 'genealogical-tree' );
                    ?>
				</td>
				<td colspan="2">
					<a href="<?php 
                    echo esc_url( get_the_permalink( $family['mother_id'] ) );
                    ?>">
						<?php 
                    echo esc_html( $this->plugin->helper->get_full_name( $family['mother_id'] ) );
                    ?>
					</a>
				</td>
			</tr>
			<?php 
                }
                ?>

				<?php 
                if ( isset( $family['MARR'] ) && ($family['MARR']['date'] || $family['MARR']['plac']) ) {
                    ?>
			<tr>
				<td>
					<?php 
                    esc_html_e( 'Married', 'genealogical-tree' );
                    ?>
				</td>
				<td>
					<?php 
                    echo esc_html( $family['MARR']['date'] );
                    ?>
				</td>
				<td>
					<?php 
                    echo esc_html( $family['MARR']['plac'] );
                    ?>
				</td>
			</tr>
			<?php 
                }
                ?>

				<?php 
                if ( $family['SLGC']['date'] || $family['SLGC']['plac'] ) {
                    ?>
			<tr>
				<td>
					<?php 
                    esc_html_e( 'Sealed P (LDS)', 'genealogical-tree' );
                    ?>
				</td>
				<td>
					<?php 
                    echo esc_html( $family['SLGC']['date'] );
                    ?>
				</td>
				<td>
					<?php 
                    echo esc_html( $family['SLGC']['plac'] );
                    ?>
				</td>
			</tr>
			<?php 
                }
                ?>

				<?php 
                if ( !empty( $family['chil'] ) ) {
                    ?>
			<tr>
				<td valign="top">
					<?php 
                    esc_html_e( 'Siblings ', 'genealogical-tree' );
                    ?>
				</td>
				<td colspan="2">
					<?php 
                    $chils = array_unique( $family['chil'] );
                    foreach ( $chils as $key => $chil ) {
                        if ( $post_id !== (int) $chil ) {
                            $gender = '⚥';
                            if ( 'M' === get_post_meta( $chil, 'sex', true ) ) {
                                $gender = '♂️';
                            }
                            if ( 'F' === get_post_meta( $chil, 'sex', true ) ) {
                                $gender = '♀️';
                            }
                            ?>
							<a href="<?php 
                            echo esc_url( get_the_permalink( $chil ) );
                            ?>">
								<span class="gt-gender-emoji"><?php 
                            echo esc_html( $gender );
                            ?></span> <?php 
                            echo esc_html( $this->plugin->helper->get_full_name( $chil ) );
                            ?>
							</a>
							<br>
							<?php 
                        }
                    }
                    ?>
				</td>
			</tr>
			<?php 
                }
                ?>
			<!-- <tr>
				<td>
					<?php 
                esc_html_e( 'Family  ID', 'genealogical-tree' );
                ?>
				</td>
				<td colspan="2">
					<?php 
                echo esc_html( $family['family_id'] );
                ?>
				</td>
			</tr>
			<tr>
				<td>
					<?php 
                esc_html_e( 'Last Modified', 'genealogical-tree' );
                ?>
				</td>
				<td colspan="2">
					<?php 
                echo esc_html( get_post( $family['family_id'] )->post_modified );
                ?>
				</td>
			</tr> -->
		</table>
		<?php 
            }
            ?>
		<?php 
        }
        ?>

		<?php 
        if ( !empty( $spouses ) ) {
            ?>
		<!-- Families -->
			<?php 
            $spouses_count = 1;
            foreach ( $spouses as $key => $family ) {
                ?>
		<h4>
				<?php 
                esc_html_e( 'Spouses', 'genealogical-tree' );
                ?> (
				<?php 
                echo esc_html( $spouses_count );
                ?>
				<?php 
                $spouses_count++;
                ?>
				)
		</h4>
		<table border="0" style="width:100%; max-width: 800px;">
			<tr>
				<td>
					<div style="width:150px;"><?php 
                esc_html_e( 'Spouse', 'genealogical-tree' );
                ?> </div>
				</td>
				<td width="100%" colspan="2">
				<?php 
                if ( $family['spouse'] ) {
                    ?>
					<a href="<?php 
                    echo esc_url( get_the_permalink( $family['spouse'] ) );
                    ?>">
						<?php 
                    echo esc_html( $this->plugin->helper->get_full_name( $family['spouse'] ) );
                    ?>
					</a>
					<?php 
                } else {
                    ?>
						<?php 
                    esc_html_e( 'Unknown', 'genealogical-tree' );
                    ?>
					<?php 
                }
                ?>
				</td>
			</tr>
				<?php 
                if ( $family['MARR']['date'] || $family['MARR']['plac'] ) {
                    ?>
			<tr>
				<td>
					<?php 
                    esc_html_e( 'Married', 'genealogical-tree' );
                    ?>
				</td>
				<td>
					<?php 
                    echo esc_html( $family['MARR']['date'] );
                    ?>
				</td>
				<td>
					<?php 
                    echo esc_html( $family['MARR']['plac'] );
                    ?>
				</td>
			</tr>
			<?php 
                }
                ?>

				<?php 
                if ( $family['SLGS']['date'] || $family['SLGS']['plac'] ) {
                    ?>

			<tr>
				<td>
					<?php 
                    esc_html_e( 'Sealed S (LDS)', 'genealogical-tree' );
                    ?>
				</td>
				<td>
					<?php 
                    echo esc_html( $family['SLGS']['date'] );
                    ?>
				</td>
				<td>
					<?php 
                    echo esc_html( ( isset( $family['SLGS']['plac'] ) ? $family['SLGS']['plac'] : '' ) );
                    ?>
				</td>
			</tr>
			<?php 
                }
                ?>

				<?php 
                if ( !empty( $family['chil'] ) ) {
                    ?>
			<tr>
				<td valign="top">
					<?php 
                    esc_html_e( 'Children', 'genealogical-tree' );
                    ?>
				</td>
				<td colspan="2">
					<?php 
                    foreach ( array_unique( $family['chil'] ) as $key => $chil ) {
                        ?>
						<?php 
                        $gender = '⚥';
                        if ( 'M' === get_post_meta( $chil, 'sex', true ) ) {
                            $gender = '♂️';
                        }
                        if ( 'F' === get_post_meta( $chil, 'sex', true ) ) {
                            $gender = '♀️';
                        }
                        ?>
						<a href="<?php 
                        echo esc_url( get_the_permalink( $chil ) );
                        ?>">
							<span class="gt-gender-emoji"><?php 
                        echo esc_html( $gender );
                        ?></span> <?php 
                        echo esc_html( $this->plugin->helper->get_full_name( $chil ) );
                        ?>
						</a>
						<br>
					<?php 
                    }
                    ?>
				</td>
			</tr>
			<?php 
                }
                ?>
			<!-- <tr>
				<td>
					<?php 
                esc_html_e( 'Family  ID', 'genealogical-tree' );
                ?>
				</td>
				<td colspan="2">
					<?php 
                echo esc_html( $family['family_id'] );
                ?>
				</td>
			</tr>
			<tr>
				<td>
					<?php 
                esc_html_e( 'Last Modified', 'genealogical-tree' );
                ?>
				</td>
				<td colspan="2">
					<?php 
                echo esc_html( get_post( $family['family_id'] )->post_modified );
                ?>
				</td>
			</tr> -->
		</table>
		<?php 
            }
            ?>
		<?php 
        }
        ?>
		<?php 
        $individual_events = $this->plugin->helper->get_individual_events();
        foreach ( $even_array as $key => $value ) {
            $even_array[$key]['ev'] = $this->plugin->helper->search_for_tag( $value['tag'], $individual_events );
            if ( !$value['date'] && !$value['plac'] ) {
                unset($even_array[$key]);
            }
        }
        ?>
		<?php 
        if ( !empty( $even_array ) ) {
            ?>
		<!-- Events -->
		<h4>
			<?php 
            esc_html_e( 'Events', 'genealogical-tree' );
            ?>
		</h4>
			<?php 
            uasort( $even_array, array($this->plugin->helper, 'sort_events') );
            ?>
		<div class="gt-tree-timeline" style="max-width:800px;">
			<?php 
            foreach ( $even_array as $key => $value ) {
                $even = ( is_array( $value['ev'] ) ? $value['ev'] : array() );
                ?>
			<div class="gt-tree-timeline__event">
				<div class="gt-tree-timeline__event__icon ">
					<i class="lni-cake"></i>
					<div class="gt-tree-timeline__event__date">
						<?php 
                echo esc_html( $value['date'] );
                ?>
					</div>
				</div>
				<div class="gt-tree-timeline__event__content ">
					<div class="gt-tree-timeline__event__title">
						<?php 
                echo esc_html( ( !empty( $even['title'] ) ? $even['title'] : $value['type'] ) );
                ?>
						<small style="text-transform: initial; font-weight: 400; color: #646464;">
							<i><?php 
                echo esc_html( ( !empty( $even['disc'] ) ? $even['disc'] : '' ) );
                ?></i>
						</small>
					</div>
					<div class="gt-tree-timeline__event__description">
						<p style="margin-bottom:0;"> 📍 <?php 
                echo esc_html( $value['plac'] );
                ?></p>
					</div>
				</div>
			</div>
			<?php 
            }
            ?>
		</div>
		<?php 
        }
        ?>
		<?php 
        foreach ( (array) $additional_fields as $key => $value ) {
            if ( !is_array( $value ) || empty( $value['name'] ) && empty( $value['value'] ) ) {
                unset($additional_fields[$key]);
                continue;
            }
            $additional_fields[$key]['name'] = ( isset( $value['name'] ) && is_scalar( $value['name'] ) ? (string) $value['name'] : '' );
            $additional_fields[$key]['value'] = ( isset( $value['value'] ) && is_scalar( $value['value'] ) ? (string) $value['value'] : '' );
        }
        if ( !empty( $additional_fields ) || get_post_meta( $post_id, 'additional_info', true ) ) {
            ?>
		<!-- Additional Information -->
		<h4>
			<?php 
            esc_html_e( 'Additional Information', 'genealogical-tree' );
            ?>
		</h4>
		<table border="0" style="width:100%; max-width: 800px;">

			<?php 
            if ( !empty( $additional_fields ) ) {
                ?>
				<?php 
                foreach ( $additional_fields as $key => $additional_field ) {
                    ?>
					<tr>
						<td>
							<div style="width:150px;">
								<strong><?php 
                    echo esc_html( $additional_fields[$key]['name'] );
                    ?></strong>
							</div>
						</td>
						<td width="100%">
							<?php 
                    echo esc_html( $additional_fields[$key]['value'] );
                    ?>
						</td>
					</tr>
				<?php 
                }
                ?>
			<?php 
            }
            ?>

			<?php 
            if ( get_post_meta( $post_id, 'additional_info', true ) ) {
                ?>
			<tr>
				<td colspan="2">
					<div style="width:150px;">
						<strong> <?php 
                esc_html_e( 'Additional Info', 'genealogical-tree' );
                ?> </strong>
					</div>
					<?php 
                echo wp_kses_post( wpautop( get_post_meta( $post_id, 'additional_info', true ) ) );
                ?>
				</td>
			</tr>
			<?php 
            }
            ?>

		</table>
		<?php 
        }
        ?>

		<?php 
        if ( get_post_meta( $post_id, 'some_custom_gallery', true ) ) {
            ?>

		<!-- Photos -->
		<h4><?php 
            esc_html_e( 'Photos', 'genealogical-tree' );
            ?> </h4>
		<table border="0" style="width:100%; max-width: 800px;">
			<tr>
				<td>
					<?php 
            $this->gt_member_gallery_images( $post_id );
            ?>
				</td>
			</tr>
		</table>
		<?php 
        }
        ?>

		<?php 
        if ( $show_contact_info && ($phone && !empty( $phone ) && current( $phone ) || $email && !empty( $email ) && current( $email ) || $address && !empty( $address ) && current( $address )) ) {
            ?>

		<!-- Contact Information (logged-in users only unless the gt_show_contact_info filter says otherwise) -->
		<h4>
			<?php 
            esc_html_e( 'Contact Information', 'genealogical-tree' );
            ?>
		</h4>

		<table border="0" style="width:100%; max-width: 800px;">
			<?php 
            if ( $phone && !empty( $phone ) && current( $phone ) ) {
                ?>

				<tr>
					<td width="10" valign="top" rowspan="<?php 
                echo count( $phone );
                ?>">
						<div style="width:150px;">
							<?php 
                esc_html_e( 'Phone', 'genealogical-tree' );
                ?>
						</div>
					</td>
				<?php 
                foreach ( $phone as $key => $value ) {
                    ?>

					<?php 
                    if ( $key >= 1 ) {
                        ?>
				<tr>
				<?php 
                    }
                    ?>
					<td>
						<?php 
                    echo esc_html( $value );
                    ?>
					</td>
				</tr>
				<?php 
                }
                ?>

			<?php 
            }
            ?>

			<?php 
            if ( $email && !empty( $email ) && current( $email ) ) {
                ?>
				<tr>
					<td rowspan="<?php 
                echo count( $email );
                ?>">
						<?php 
                esc_html_e( 'Email', 'genealogical-tree' );
                ?>
					</td>
				<?php 
                foreach ( $email as $key => $value ) {
                    ?>
					<?php 
                    if ( $key >= 1 ) {
                        ?>
				<tr>
				<?php 
                    }
                    ?>
					<td>
						<?php 
                    echo esc_html( $value );
                    ?>
					</td>
				</tr>
				<?php 
                }
                ?>
			<?php 
            }
            ?>

			<?php 
            if ( $address && !empty( $address ) && current( $address ) ) {
                ?>
				<tr>
					<td rowspan="<?php 
                echo count( $address );
                ?>">
						<?php 
                esc_html_e( 'Address', 'genealogical-tree' );
                ?>
					</td>
				<?php 
                foreach ( $address as $key => $value ) {
                    ?>
					<?php 
                    if ( $key >= 1 ) {
                        ?>
				<tr>
				<?php 
                    }
                    ?>
					<td>
						<?php 
                    echo esc_html( $value );
                    ?>
					</td>
				</tr>
				<?php 
                }
                ?>
			<?php 
            }
            ?>
		</table>

		<?php 
        }
        ?>

		<?php 
        do_action( 'colabaration', $post_id );
        ?>

		<?php 
        $html = ob_get_clean();
        return $html;
    }

}