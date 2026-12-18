<?php
/**
 * Globally set the permissions to check
 */

/**
 * If a person has permissions, the it returns false
 * All other cases it returns a true
 * @param null $type
 *
 * @return bool
 */
function dt_network_dashboard_denied( $type = null ): bool {

    switch ( $type ) {
        // add other cases if necessary
        default:
            if ( current_user_can( 'dt_all_access_contacts' ) || current_user_can( 'view_project_metrics' ) || current_user_can( 'view_network_dashboard' ) ) {
                return false;
            }
            break;
    }
    return true;
}

function dt_network_dashboard_has_permission(){
    if ( current_user_can( 'dt_all_access_contacts' ) || current_user_can( 'view_project_metrics' ) || current_user_can( 'view_network_dashboard' ) ) {
        return true;
    }
    return false;
}

/**
 * Configures the site link system for the network reporting
 */

// Adds the type of network connection to the site link system
add_filter( 'site_link_type', 'dt_network_dashboard_site_link_type', 10, 1 );
function dt_network_dashboard_site_link_type( $type ) {
    $type['network_dashboard_both'] = __( 'Network Dashboard Transfer Both Ways' );
    $type['network_dashboard_receiving'] = __( 'Network Dashboard Receiving Only' );
    $type['network_dashboard_sending'] = __( 'Network Dashboard Sending Only' );
    return $type;
}

// Add the specific capabilities needed for the site to site linking.
add_filter( 'site_link_type_capabilities', 'dt_network_dashboard_site_link_capabilities', 10, 1 );
function dt_network_dashboard_site_link_capabilities( $args ) {
    if ( 'network_dashboard_receiving' === $args['connection_type'] || 'network_dashboard_both' === $args['connection_type'] || 'network_dashboard_sending' === $args['connection_type'] ) {
        $args['capabilities'][] = 'network_dashboard_both';
        $args['capabilities'][] = 'network_dashboard_receiving';
        $args['capabilities'][] = 'network_dashboard_sending';
    }
    return $args;
}


/**
 * Whether a site link is a network dashboard link that lets this site send ('send') or receive ('receive') network data.
 */
function dt_network_dashboard_link_allows( $site_link_post_id, string $direction ) : bool {
    $allowed = [
        'send' => [ 'network_dashboard_both', 'network_dashboard_sending' ],
        'receive' => [ 'network_dashboard_both', 'network_dashboard_receiving' ],
        'any' => [ 'network_dashboard_both', 'network_dashboard_sending', 'network_dashboard_receiving' ],
    ];
    $type = get_post_meta( (int) $site_link_post_id, 'type', true );
    return in_array( $type, $allowed[ $direction ] ?? [], true );
}

/**
 * Whether the site administrator set this site link to send nothing.
 */
function dt_network_dashboard_link_sends_nothing( $site_link_post_id ) : bool {
    $dashboard_post_id = get_post_meta( (int) $site_link_post_id, 'dt_network_dashboard', true );
    return ! empty( $dashboard_post_id ) && 'none' === get_post_meta( $dashboard_post_id, 'send_activity', true );
}

/**
 * Sends an outbound request only to public hosts, so site link and webhook URLs cannot reach internal services.
 */
function dt_network_dashboard_safe_remote( string $url, array $args = [] ) {
    $host = wp_parse_url( $url, PHP_URL_HOST );
    if ( ! wp_http_validate_url( $url ) || empty( $host ) ) {
        return new WP_Error( __FUNCTION__, 'URL is not allowed.' );
    }
    $ip = filter_var( $host, FILTER_VALIDATE_IP ) ? $host : gethostbyname( $host );
    if ( ! filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
        return new WP_Error( __FUNCTION__, 'URL resolves to a private or reserved address.' );
    }
    return wp_safe_remote_request( $url, $args );
}

/**
 * Tests if the site is approved as a network dashboard for the current multisite system.
 * This must be enabled in the Network Admin Panel of the multisite by a super admin
 *
 * @return bool
 */
function dt_network_dashboard_multisite_is_approved() : bool {
    if ( ! is_multisite() ) {
        return false;
    }

    $approved_sites = dt_dashboard_approved_sites();
    if ( empty( $approved_sites ) ) {
        return false;
    }
    foreach ( $approved_sites as $key => $site ) {
        if ( get_current_blog_id() === $key ) {
            return true;
        }
    }

    return false;
}

/**
 * @return bool|array
 *                   if get is empty, return empty array
 *                   if get success, return option array
 *                   if update success, return true, else false
 *                   if delete success, return true, else false
 *                   anything else return false
 */
function dt_dashboard_approved_sites( $type = 'get', $data = null ) {
    if ( $type === 'get' ) {
        return get_site_option( 'dt_dashboard_approved_sites', array() );
    } else if ( $type === 'update' ) {
        return update_site_option( 'dt_dashboard_approved_sites', $data );
    } else if ( $type === 'delete' ) {
        return delete_site_option( 'dt_dashboard_approved_sites' );
    } else {
        return false;
    }
}

/**
 * @return bool
 */
function dt_is_current_multisite_dashboard_approved() : bool {
    if ( ! is_multisite() ) {
        return false;
    }

    $current_site_id = get_current_blog_id();
    $enabled_sites = dt_dashboard_approved_sites();
    if ( ! isset( $enabled_sites[$current_site_id] ) ) {
        return false;
    }

    return true;
}

function dt_is_network_dashboard_plugin_active( $site_id = null ) : bool {

    if ( is_multisite() ){
        $active_plugins = get_blog_option( $site_id, 'active_plugins' );
        if ( in_array( 'disciple-tools-network-dashboard/disciple-tools-network-dashboard.php', $active_plugins ) ){
            return true;
        }
        $plugins = get_site_option( 'active_sitewide_plugins' );
        if ( isset( $plugins['disciple-tools-network-dashboard/disciple-tools-network-dashboard.php'] ) ) {
            return true;
        }
    } else {
        $active_plugins = get_option( 'active_plugins' );
        if ( in_array( 'disciple-tools-network-dashboard/disciple-tools-network-dashboard.php', $active_plugins ) ){
            return true;
        }
    }

    return false;
}

/**
 * @param int $id
 *
 * @return array
 */
function dt_get_dashboard_approved_sites_by_id( int $id ) : array {
    $approved_sites = dt_dashboard_approved_sites();
    if ( isset( $approved_sites[$id] ) ) {
        return $approved_sites[$id];
    }
    return array();
}
