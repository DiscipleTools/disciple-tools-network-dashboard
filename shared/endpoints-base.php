<?php

abstract class DT_Network_Dashboard_Endpoints_Base {

    public $namespace = "dt/v1";
    public $public_namespace = "dt-public/v1";

    public function __construct() {}

    /**
     * Process the standard security checks on an api request to network endpoints.
     * @param \WP_REST_Request $request
     *
     * @return array|\WP_Error
     */
    public function process_token( WP_REST_Request $request, string $direction = 'any' ) {

        $params = $request->get_params();

        // required token parameter challenge
        if ( ! isset( $params['transfer_token'] ) ) {
            return new WP_Error( __METHOD__, 'Missing parameters.' );
        }

        $valid_token = Site_Link_System::verify_transfer_token( $params['transfer_token'] );

        // required valid token challenge
        if ( ! $valid_token ) {
            dt_write_log( $valid_token );
            return new WP_Error( __METHOD__, 'Invalid transfer token' );
        }

        // Add post id for site to site link
        $decrypted_key = Site_Link_System::decrypt_transfer_token( $params['transfer_token'] );
        $keys = Site_Link_System::get_site_keys();
        $params['site_post_id'] = $keys[$decrypted_key]['post_id'];

        if ( ! dt_network_dashboard_link_allows( $params['site_post_id'], $direction ) ) {
            return new WP_Error( __METHOD__, 'Site link does not allow this network dashboard request.' );
        }

        return $params;
    }
}
