<?php


function dt_save_log( $name, $content = "", $timestamp = true ) {
    if ( empty( $name ) ) {
        return false;
    }

    $file = dt_get_log_location( $name );
    if ( $timestamp ) {
        $content = current_time( 'mysql' ) . ': ' . $content;
    }
    dt_write_log( $content );
    return file_put_contents( $file, $content.PHP_EOL, FILE_APPEND | LOCK_EX );
}

function dt_reset_log( $name ) {
    if ( empty( $name ) ) {
        return false;
    }

    $file = dt_get_log_location( $name );

    $fh = fopen( $file, 'w' );
    ftruncate( $fh, 0 );
    fclose( $fh );
    return true;
}

function dt_get_log_location( $name, $type = null ) {
    $dir = WP_CONTENT_DIR . '/uploads/network-dashboard/';
    if ( ! file_exists( $dir ) ) {
        mkdir( $dir, 0755, true );
    }
    if ( ! file_exists( $dir . 'index.php' ) ) {
        file_put_contents( $dir . 'index.php', '<?php // Silence is golden.' );
    }
    $file_name = dt_get_log_file_prefix() . '-' . $name . '.txt';
    if ( 'url' === $type ) {
        return set_url_scheme( WP_CONTENT_URL, 'https' ) . '/uploads/network-dashboard/' . $file_name;
    }
    else {
        // default returns path
        return $dir . $file_name;
    }
}

/* Log file names include a random per-site secret, so they cannot be derived from the public site id. */
function dt_get_log_file_prefix() : string {
    $secret = get_option( 'dt_network_dashboard_log_secret' );
    if ( empty( $secret ) ) {
        $secret = wp_generate_password( 32, false );
        update_option( 'dt_network_dashboard_log_secret', $secret, false );
        foreach ( glob( WP_CONTENT_DIR . '/uploads/network-dashboard/' . hash( 'sha256', dt_network_site_id() ) . '-*.txt' ) ?: [] as $old_log ) {
            wp_delete_file( $old_log );
        }
    }
    return hash( 'sha256', dt_network_site_id() . $secret );
}

/* Test if the log was created today. */
function dt_is_todays_log( $name ) : bool {
    if ( empty( $name ) ) {
        return false;
    }

    $file = dt_get_log_location( $name );

    if ( ! file_exists( $file ) ){
        return false;
    }

    $time = filemtime( $file );

    return ( $time < strtotime( 'today' ) );
}


//keep activity_timestamp from being recorded in dt_activity_log
add_filter( 'dt_ignore_fields_logging', function ( $fields ){
    $fields[] = 'activity_timestamp';
    return $fields;
});
