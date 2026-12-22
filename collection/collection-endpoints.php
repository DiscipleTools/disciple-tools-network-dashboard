<?php
/**
 * Rest Endpoints for the network feature of Disciple.Tools
 *
 * @class      Disciple_Tools_Notifications
 * @version    0.1.0
 * @since      0.1.0
 * @package    Disciple_Tools
 */

if ( !defined( 'ABSPATH' ) ) { exit; } // Exit if accessed directly.

/**
 * Class DT_Network_Dashboard_Network_Endpoints
 */

class DT_Network_Dashboard_Network_Endpoints extends DT_Network_Dashboard_Endpoints_Base
{
    /**
     * DT_Network_Dashboard_Network_Endpoints The single instance of DT_Network_Dashboard_Network_Endpoints.
     *
     * @var     object
     * @access    private
     * @since     0.1.0
     */
    private static $_instance = null;

    /**
     * Main DT_Network_Dashboard_Network_Endpoints Instance
     * Ensures only one instance of DT_Network_Dashboard_Network_Endpoints is loaded or can be loaded.
     *
     * @since 0.1.0
     * @static
     * @return DT_Network_Dashboard_Network_Endpoints instance
     */
    public static function instance() {
        if ( is_null( self::$_instance ) ) {
            self::$_instance = new self();
        }
        return self::$_instance;
    } // End instance()

    /**
     * Constructor function.
     *
     * @access  public
     * @since   0.1.0
     */
    public function __construct() {
        parent::__construct();

        add_action( 'rest_api_init', array( $this, 'add_api_routes' ) );
    } // End __construct()

    public function add_api_routes() {
        register_rest_route(
            $this->public_namespace,
            '/network_dashboard/collector',
            array(
                'methods'  => 'POST',
                'callback' => array( $this, 'collector' ),
                'permission_callback' => '__return_true',
            )
        );

        register_rest_route(
            $this->public_namespace,
            '/network_dashboard/activity',
            array(
                'methods'  => 'POST',
                'callback' => array( $this, 'activity' ),
                'permission_callback' => '__return_true',
            )
        );
    }

    public function collector( WP_REST_Request $request ) {
        $params = $this->process_token( $request, 'receive' );
        if ( is_wp_error( $params ) ) {
            return array(
                'status' => 'FAIL',
                'error' => $params,
            );
        }

        if ( ! isset( $params['snapshot'] ) || empty( $params['snapshot'] ) ){
            return array(
                'status' => 'FAIL',
                'error' => $params,
            );
        }

        return DT_Network_Dashboard_Site_Post_Type::update_snapshot( $params['snapshot'], $params['site_post_id'] );
    }

    public function activity( WP_REST_Request $request ) {
        dt_write_log( __METHOD__ );

        // test if valid request for activity log
        $params = $this->process_token( $request, 'send' );
        if ( is_wp_error( $params ) ) {
            return array(
                'status' => 'FAIL',
                'error' => $params,
            );
        }

        // get dashboard id from site-to-site link
        $dt_network_dashboard_id = get_post_meta( $params['site_post_id'], 'dt_network_dashboard', true );
        if ( empty( $dt_network_dashboard_id ) ){
            return array(
                'status' => 'FAIL',
                'error' => 'No network dashboard post type setup for this site link. Check configuration.',
            );
        }

        // test if activity can be sent.
        $send_activity_configuration = get_post_meta( $dt_network_dashboard_id, 'send_activity', true );
        if ( 'none' === $send_activity_configuration ) {
            return array(
                'status' => 'REJECT',
                'error' => 'Activity collection is rejected by administrator configuration.',
            );
        } else if ( 'live' === $send_activity_configuration ) {
            return array(
                'status' => 'REJECT',
                'error' => 'Activity log is currently being send live and does not need to be collected.',
            );
        }

        $site_id = dt_network_site_id();

        $last_site_record_id = sanitize_text_field( wp_unslash( $params['last_site_record_id'] ?? 0 ) );
        $raw_actions = dt_recursive_sanitize_array( $params['actions'] ?? [] );
        $actions = dt_array_to_sql( $raw_actions ); // removed from query @todo replace

        // @phpcs:disable
        global $wpdb;
        $activity = $wpdb->get_results( $wpdb->prepare( "
                SELECT *
                FROM $wpdb->dt_movement_log
                WHERE
                    site_id = %s
                    AND id > %s
                ORDER BY id
                LIMIT 10000
                ",
            $site_id,
            $last_site_record_id
        ),
        ARRAY_A );
        // @phpcs:enable
        if ( is_wp_error( $activity ) ) {
            return array(
                'status' => 'FAIL',
                'error' => $activity,
            );
        }

        return array(
            'status' => 'SUCCESS',
            'data' => DT_Network_Dashboard_Location_Precision::prepare_activity( $activity, $params['site_post_id'] ),
        );
    }
}
DT_Network_Dashboard_Network_Endpoints::instance();
