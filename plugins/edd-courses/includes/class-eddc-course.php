<?php
/**
 * Class for handling a single Course
 */

 if ( ! defined( 'ABSPATH' ) ) { return; }

 /**
  * Undocumented class
  */
 class EDDC_Course extends EDDC_Post_Type {

    public $current_item = 0;

    /**
     * Current Student on the Course.
     * Instantiated in start()
     *
     * @var null|EDDC_Student
     */
    protected $student = null;

    /**
     * Items with IDs
     *
     * @var null|array
     */
    protected $items = null;

    /**
     * Set current lesson
     *
     * @param integer $lesson_id
     * @return void
     */
    public function set_current_item( $item_id ) {
        $this->current_item = absint( $item_id );
    }

    /**
     * Check if we are viewing the current item.
     *
     * @param integer $item_id
     * @return boolean
     */
    public function is_current_item( $item_id ) {
        return $this->current_item === absint( $item_id );
    }

    /**
     * Get all items that can be counted, tracked, completed.
     *
     * @return void
     */
    public function get_trackable_items() {
        $items  = $this->get_prepared_items();
        $_items = array();
         
        foreach( $items as $item ) {
            // We don't track item containers such as modules.
            if ( isset( $item['items'] ) ) {
                foreach( $item['items'] as $_item ) {
                    $_items[] = $_item;
                }
            } else {
                $_items[] = $item;
            }
        }
        
        return $_items;
    }

    /**
     * Get Items
     *
     * @return null|array
     */
    public function get_items() {
        if ( null === $this->items ) {
            $this->items = (array) get_post_meta( $this->get_id(), '_course_items', true );
        }
        return $this->items;
    }

    /**
     * Get the Next Item
     *
     * @param  integer $item_id
     * @return void
     */
    public function get_next_item( $item_id ) {
        $items = $this->get_prepared_items();
        $found = false;
        foreach( $items as $item ) {
            if ( isset( $item['items'] ) ) {
                foreach( $item['items'] as $sub_item ) {
                    if ( $found ) {
                        return eddc_get_course_item( $sub_item['id'] );
                    }
                    if ( $item_id === absint( $sub_item['id'] ) ) {
                        $found = true;
                    }
                }
            } else {
                if ( $found ) {
                    return eddc_get_course_item( $item['id'] );
                }
                if ( $item_id === absint( $item['id'] ) ) {
                    $found = true;
                }
            }
        }

        return false;
    }

    /**
     * Get the First Item of the Course
     *
     * @return void
     */
    public function get_first_item() {
        $items = $this->get_prepared_items();
        if ( ! $items ) { return false; }
        $first = current( $items );
        
        if ( isset( $first['items'] ) && $first['items'] ) {
            $item = $first['items'][0];
        } else {
            $item = $first;
        }

        return eddc_get_course_item( $item['id'] );
    }

    /**
     * Return an array of prepared items.
     *
     * @param boolean $admin If true, it will also return empty modules.
     * @return void
     */
    public function get_prepared_items( $admin = false ) {
        $items   = $this->get_items();
        $lessons = $this->get_lessons();
        $modules = $this->get_modules( $admin );
        
        if ( ! $items ) {
            $items = array();
        }

        $prepared_items = array();

        foreach( $items as $item ) {
            $item_id = $item[0];
            $item_array = [];

            // This is a Module, has items.
            if ( isset( $item['items'] ) ) {
                if ( isset( $modules[ $item_id ] ) ) {
                    $module = $modules[ $item_id ];
                    $item_array['id'] = absint( $item_id );
                    $item_array['text'] = $module->name;
                    $item_array['type'] = 'module';
                    $item_array['items'] = array();

                    $related_posts = get_posts( array(
                        'post_type'     => 'lesson',
                        'post_status'   => 'publish',
                        'numberposts'   => -1, // get all posts.
                        'tax_query'     => array(
                            array(
                                'taxonomy'  => 'module',
                                'field'     => 'term_id',
                                'terms'     =>  array( $item_id ),
                            ),
                        ),
                        'fields'        => 'ids', // only get post IDs.
                    ) );

                    if ( $item['items'] ) {
                        foreach( $item['items'] as $post_id ) {
                            if ( isset( $lessons[ $post_id ] ) ) {
                                $lesson = $lessons[ $post_id ];
                                $array = [
                                    'id'      => absint( $post_id ),
                                    'text'    => $lesson->post_title,
                                    'type'    => $lesson->post_type,
                                    'preview' => eddc_is_lesson_free_for_preview( $post_id ),
                                ];
                                $item_array['items'][] = $array;
                                unset( $lessons[ $post_id ] );
                            }
                        }
                    }
                    
                    if ( $related_posts ) {
                        foreach( $related_posts as $post_id ) {
                            if ( isset( $lessons[ $post_id ] ) ) {
                                $lesson = $lessons[ $post_id ];
                                $array = [
                                    'id'      => absint( $post_id ),
                                    'text'    => $lesson->post_title,
                                    'type'    => $lesson->post_type,
                                    'preview' => eddc_is_lesson_free_for_preview( $post_id ),
                                ];
                                $item_array['items'][] = $array;
                                unset( $lessons[ $post_id ] );
                            }
                        }
                    }
                    unset( $modules[ $item_id ] );
                }
            } elseif ( isset( $lessons[ $item_id ] ) ) {
                $lesson = $lessons[ $item_id ];
                $item_array['id']      = absint( $item_id );
                $item_array['text']    = $lesson->post_title;
                $item_array['type']    = $lesson->post_type;
                $item_array['preview'] = eddc_is_lesson_free_for_preview( $item_id );
                unset( $lessons[ $item_id ] );
            }

            if ( $item_array ) {
                $prepared_items[] = $item_array;
            }
        }

        // Not all modules were saved?
        if ( $modules ) {
            foreach( $modules as $item_id => $module ) {
                $item_array = [
                    'id' => $item_id
                ];
                $item_array['text'] = $module->name;
                $item_array['type'] = 'module';
                $item_array['items'] = array();
                $related_posts = get_posts( array(
                    'post_type'     => 'lesson',
                    'post_status'   => 'publish',
                    'numberposts'   => -1, // get all posts.
                    'tax_query'     => array(
                        array(
                            'taxonomy'  => 'module',
                            'field'     => 'term_id',
                            'terms'     =>  array( $item_id ),
                        ),
                    ),
                    'fields'        => 'ids', // only get post IDs.
                ) );
                
                if ( $related_posts ) {
                    foreach( $related_posts as $post_id ) {
                        if ( isset( $lessons[ $post_id ] ) ) {
                            $lesson = $lessons[ $post_id ];
                            $array = [
                                'id'      => $post_id,
                                'text'    => $lesson->post_title,
                                'type'    => $lesson->post_type,
                                'preview' => eddc_is_lesson_free_for_preview( $post_id ),
                            ];
                            $item_array['items'][] = $array;
                            unset( $lessons[ $post_id ] );
                        }
                    }
                }

                $prepared_items[] = $item_array;
            }
        }

        // Not all lessons were saved?
        if ( $lessons ) {
            foreach( $lessons as $item_id => $lesson ) {
                $item_array = [
                    'id' => $item_id
                ];
                $item_array['text']    = $lesson->post_title;
                $item_array['type']    = $lesson->post_type;
                $item_array['preview'] = eddc_is_lesson_free_for_preview( $item_id );
                $prepared_items[] = $item_array;
            }
        }

        return apply_filters( 'eddc_course_prepared_items', $prepared_items, $this->get_id(), $this );
    }

    /**
     * Get modules for the course.
     *
     * @return array Array of WP_Term objects.
     */
    public function get_modules( $admin = false ) {
        global $wp_version;

        $term_args = [
            'taxonomy' => 'module',
            'meta_key' => '_course_id',
            'meta_value' => $this->get_id(),
        ];
        
        if ( $admin ) {
            $term_args['hide_empty'] = false;
        }

        if ( version_compare( $wp_version, '4.5.0', '>=' ) ) {
            $terms = get_terms( $term_args );
        } else {
            $terms = get_terms( 'module', $term_args );
        }

        $modules = array();

        if ( ! is_wp_error( $terms ) && $terms ) {
            foreach( $terms as $term ) {
                $modules[ $term->term_id ] = $term;
            }
        }
        
        return $modules;
    }

    /**
     * Return Lessons
     *
     * @return void
     */
    public function get_lessons() {
        $args = [
            'post_type'      => 'lesson',
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'meta_key'       => '_course_id',
            'meta_value'     => $this->get_id(),
        ];

        $posts = get_posts( $args );

        $lessons = array();

        if ( $posts ) {
            foreach( $posts as $post ) {
                $lessons[ $post->ID ] = $post;
            }
        }
        return $lessons;
    } 

    /**
     * Get Related Download ID.
     *
     * @return void
     */
    public function get_download_id() {
        return eddc_get_download_id_by_course( $this->get_id() );
    }

    /**
     * Get Purchase button for the Course.
     *
     * @return string
     */
    public function get_purchase_button() {
        $download_id = $this->get_download_id();
        if ( ! $download_id ) { return ''; }

        $student = $this->get_student();
        if ( $student->is_visitor() ) {
            return '<p><em>' . __( 'You have to be logged in to purchase this course', 'edd-courses' ) . '</em></p>';
        }
         
        return edd_get_purchase_link( array( 'download_id' => $download_id, 'direct' => true ) );
    }

    /**
     * Start the course. Set everything.
     *
     * @return void
     */
    public function start() {
        $this->student = new EDDC_Student();

        add_filter( 'eddc_course_item_classes', array( $this, 'get_item_class' ), 20, 3 );
        add_action( 'eddc_curriculum_item_inside_title', array( $this, 'show_curriculum_icon' ) );
        
        if ( $this->student->has_access_to_course( $this->get_id() ) ) {
            remove_action( 'eddc_curriculum_item_title_lesson', 'eddc_curriculum_item_title_lesson' );
        }
    } 

    /**
     * Show Complete Icon
     *
     * @param EDDC_Course_Item $item
     * @return void
     */
    public function show_curriculum_icon( $item ) {
        if( 'module' === $item['type'] ) { return; }
        ?>
        <svg class="edd-course-item-completed-icon" aria-hidden="true" data-prefix="fas" data-icon="check-circle" class="svg-inline--fa fa-check-circle fa-w-16" role="img" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512"><path fill="currentColor" d="M504 256c0 136.967-111.033 248-248 248S8 392.967 8 256 119.033 8 256 8s248 111.033 248 248zM227.314 387.314l184-184c6.248-6.248 6.248-16.379 0-22.627l-22.627-22.627c-6.248-6.249-16.379-6.249-22.628 0L216 308.118l-70.059-70.059c-6.248-6.248-16.379-6.248-22.628 0l-22.627 22.627c-6.248 6.248-6.248 16.379 0 22.627l104 104c6.249 6.249 16.379 6.249 22.628.001z"></path></svg>
        <?php
    }

    /**
     * Get the student.
     *
     * @return void
     */
    public function get_student() {
        if ( null === $this->student ) {
            $this->student = new EDDC_Student();
        }

        return $this->student;
    }

    /**
     * Set the student.
     *
     * @return void
     */
    public function set_student( EDDC_Student $student ) {
        $this->student = $student;
    }

    /**
     * Get the student Progress
     *
     * @return void
     */
    public function get_student_progress() {
        $student       = $this->get_student();
        $student_count = $student->completed_count( $this->get_id() );
        $total_count   = count( $this->get_trackable_items() );
        $html          = '%1$d / %2$d';
        return apply_filters( 'edd_course_get_student_progress', sprintf( $html, $student_count, $total_count ), $student_count, $total_count, $this );
    }

    /**
     * Add item classes
     *
     * @param array $classes
     * @param EDDC_Course_Item $item
     * @return void
     */
    public function get_item_class( $classes, $item, $item_info ) {
        if ( $this->is_current_item( $item->get_id() ) ) {
            $classes[] = 'edd-course-current-item';
        }

        if ( 'module' !== $item_info['type'] ) {
            $classes[] = 'edd-course-item-has-icon';
        }
        $student = $this->get_student();
        if ( 'module' !== $item_info['type'] && $student->has_completed_item( $item->get_id(), $this->get_id() ) ) {
            $classes[] = 'edd-course-item-completed';
        }

        if ( ! $student->is_enrolled_to( $this->get_id() ) ) {
            if ( 'module' !== $item_info['type'] ) {
                $preview = isset( $item_info['preview'] ) ? (bool) $item_info['preview'] : false;
                if ( ! $preview ) {
                    $classes[] = 'edd-course-item-no-preview';
                }
            }
            
        }
        
        return $classes;
    }
 }