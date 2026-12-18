<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Reduces the location precision of snapshots and activity sent to other sites, per receiving site link.
 * Levels: 'admin0', 'admin1', 'admin2', or 'full' (no reduction). The default is 'admin2'.
 */
class DT_Network_Dashboard_Location_Precision {

    public const DEFAULT_LEVEL = 'admin2';
    public const LEVELS = [ 'admin0', 'admin1', 'admin2', 'full' ];

    public function __construct() {
        add_filter( 'dt_network_dashboard_snapshot_location_precision', [ $this, 'filter_snapshot' ], 10, 2 );
    }

    public static function get_level( $site_link_post_id ) : string {
        $dashboard_post_id = get_post_meta( (int) $site_link_post_id, 'dt_network_dashboard', true );
        $level = empty( $dashboard_post_id ) ? '' : get_post_meta( $dashboard_post_id, 'location_precision', true );
        return in_array( $level, self::LEVELS, true ) ? $level : self::DEFAULT_LEVEL;
    }

    /**
     * Maps each grid id to its ancestor at the given admin level; ids coarser than the level map to themselves.
     * Ids that are unknown or have no ancestor at or above the level are left out.
     */
    public static function rollup_grid_ids( array $grid_ids, int $level ) : array {
        global $wpdb;
        $grid_ids = array_values( array_unique( array_filter( array_map( 'intval', $grid_ids ) ) ) );
        if ( empty( $grid_ids ) ) {
            return [];
        }
        $placeholders = implode( ',', array_fill( 0, count( $grid_ids ), '%d' ) );
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
        $rows = $wpdb->get_results( $wpdb->prepare( "SELECT grid_id, level, admin0_grid_id, admin1_grid_id, admin2_grid_id FROM $wpdb->dt_location_grid WHERE grid_id IN ( $placeholders )", $grid_ids ), ARRAY_A );

        $map = [];
        foreach ( $rows as $row ) {
            if ( (int) $row['level'] <= $level ) {
                $map[ (int) $row['grid_id'] ] = (int) $row['grid_id'];
                continue;
            }
            for ( $i = $level; $i >= 0; $i-- ) {
                if ( ! empty( $row[ 'admin' . $i . '_grid_id' ] ) ) {
                    $map[ (int) $row['grid_id'] ] = (int) $row[ 'admin' . $i . '_grid_id' ];
                    break;
                }
            }
        }
        return $map;
    }

    public function filter_snapshot( $snapshot, $site_link_post_id ) {
        $level_name = self::get_level( $site_link_post_id );
        if ( 'full' === $level_name || ! is_array( $snapshot ) || empty( $snapshot['locations'] ) ) {
            return $snapshot;
        }
        $level = (int) substr( $level_name, -1 );
        $locations = $snapshot['locations'];

        $grid_ids = array_keys( $locations['list'] ?? [] );
        foreach ( [ 'contacts', 'groups', 'churches', 'users' ] as $type ) {
            foreach ( $locations[ $type ] ?? [] as $by_grid ) {
                $grid_ids = array_merge( $grid_ids, array_keys( (array) $by_grid ) );
            }
        }
        // Location totals already count each record at every ancestor level, so finer entries are dropped, not summed.
        $map = self::rollup_grid_ids( $grid_ids, $level );
        $keep = function ( $by_grid ) use ( $map ) {
            $kept = [];
            foreach ( (array) $by_grid as $grid_id => $value ) {
                if ( isset( $map[ (int) $grid_id ] ) && $map[ (int) $grid_id ] === (int) $grid_id ) {
                    $kept[ $grid_id ] = $value;
                }
            }
            return $kept;
        };

        if ( isset( $locations['list'] ) && is_array( $locations['list'] ) ) {
            $locations['list'] = $keep( $locations['list'] );
        }
        foreach ( [ 'contacts', 'groups', 'churches', 'users' ] as $type ) {
            if ( empty( $locations[ $type ] ) || ! is_array( $locations[ $type ] ) ) {
                continue;
            }
            foreach ( $locations[ $type ] as $status => $by_grid ) {
                $locations[ $type ][ $status ] = $keep( $by_grid );
            }
        }

        for ( $i = $level + 1; $i <= 2; $i++ ) {
            if ( isset( $locations['current_state'][ 'active_admin' . $i ] ) ) {
                $locations['current_state'][ 'active_admin' . $i ] = 0;
                $locations['current_state'][ 'active_admin' . $i . '_grid_ids' ] = [];
            }
        }

        $snapshot['locations'] = $locations;
        return $snapshot;
    }

    /**
     * Prepares movement log rows for sending to another site: rolls locations up to the link's level
     * and replaces local record ids with ids that are stable for that link only.
     */
    public static function prepare_activity( array $rows, $site_link_post_id ) : array {
        global $wpdb;
        $level_name = self::get_level( $site_link_post_id );
        $key = wp_salt( 'auth' ) . '|' . dt_network_site_id() . '|' . (int) $site_link_post_id;

        $grid_rows = [];
        if ( 'full' !== $level_name ) {
            $level = (int) substr( $level_name, -1 );
            $map = self::rollup_grid_ids( array_column( $rows, 'grid_id' ), $level );
            $targets = array_values( array_unique( $map ) );
            if ( ! empty( $targets ) ) {
                $placeholders = implode( ',', array_fill( 0, count( $targets ), '%d' ) );
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
                $results = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $wpdb->dt_location_grid WHERE grid_id IN ( $placeholders )", $targets ), ARRAY_A );
                $geocoder = new Location_Grid_Geocoder();
                foreach ( $results as $result ) {
                    $result['full_name'] = $geocoder->_format_full_name( $result );
                    $grid_rows[ (int) $result['grid_id'] ] = $result;
                }
            }
        }

        foreach ( $rows as $index => $row ) {
            if ( ! empty( $row['site_object_id'] ) ) {
                $rows[ $index ]['site_object_id'] = (string) hexdec( substr( hash_hmac( 'sha256', (string) $row['site_object_id'], $key ), 0, 13 ) );
            }

            if ( 'full' !== $level_name ) {
                $target = isset( $map[ (int) $row['grid_id'] ] ) ? $grid_rows[ $map[ (int) $row['grid_id'] ] ] ?? null : null;
                $rows[ $index ]['grid_id'] = $target ? $target['grid_id'] : null;
                $rows[ $index ]['lng'] = $target ? $target['longitude'] : 0;
                $rows[ $index ]['lat'] = $target ? $target['latitude'] : 0;
                $rows[ $index ]['level'] = $target ? $target['level_name'] : '';
                $rows[ $index ]['label'] = $target ? $target['full_name'] : '';
            }

            unset( $rows[ $index ]['hash'] );
            $rows[ $index ]['hash'] = hash( 'sha256', serialize( $rows[ $index ] ) );
        }

        return $rows;
    }
}
new DT_Network_Dashboard_Location_Precision();
