<select name="download_id">
    <option <?php selected( 0, absint( $data['download'] ), true ) ?> value="0"><?php _e( 'Choose a Download', 'edd-courses' ); ?></option>
    <?php 
    if ( $data['downloads'] ) {
        foreach( $data['downloads'] as $download ) {
            echo '<option value="' . esc_attr( $download->ID ) . '" ' . selected( $download->ID, absint( $data['download'] ), true ) . '>' . $download->post_title . '</option>';
        }
    }
    ?>
</select>
<em class="description"><?php esc_html_e( 'If a download is not selected, it will be considered free.', 'edd-courses' ); ?></em>