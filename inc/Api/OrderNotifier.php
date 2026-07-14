<?php
namespace ShopExplorer\Api;

class OrderNotifier {
    const NAMESPACE = 'shop-explorer/v1';

    public function __construct() {
    }

    public function register_routes() {
        register_rest_route( self::NAMESPACE, '/dashboard/latest-orders', [
            'methods'             => 'GET',
            'callback'            => [ $this, 'get_latest_orders' ],
            'permission_callback' => [ $this, 'check_permission' ],
        ]);
    }

    public function check_permission() {
        return current_user_can( 'manage_woocommerce' );
    }

    public function get_latest_orders( $request ) {
        global $wpdb;

        $since_timestamp = (int) $request->get_param( 'since' );
        if ( ! $since_timestamp ) {
            $since_timestamp = time() - 3600; // default to last hour
        }

        $since_date = gmdate( 'Y-m-d H:i:s', $since_timestamp );
        $orders = [];

        // Determine if we're using HPOS
        $hpos_enabled = false;
        if ( class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) ) {
            $hpos_enabled = \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
        }

        if ( $hpos_enabled ) {
            $orders_table = $wpdb->prefix . 'wc_orders';
            $results = $wpdb->get_results( $wpdb->prepare(
                "SELECT id, total_amount as total, status, date_created_gmt as date_created
                FROM `" . esc_sql( $orders_table ) . "`
                WHERE type = 'shop_order'
                AND date_created_gmt > %s
                ORDER BY date_created_gmt DESC
                LIMIT 10",
                $since_date
            ) );

            if ( $results ) {
                foreach ( $results as $row ) {
                    $orders[] = [
                        'id'      => (int) $row->id,
                        'total'   => (float) $row->total,
                        'status'  => str_replace( 'wc-', '', $row->status ),
                        'time'    => strtotime( $row->date_created . ' UTC' )
                    ];
                }
            }
        } else {
            $results = $wpdb->get_results( $wpdb->prepare(
                "SELECT p.ID as id, p.post_status as status, p.post_date_gmt as date_created, pm.meta_value as total
                FROM {$wpdb->posts} p
                LEFT JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = '_order_total'
                WHERE p.post_type = 'shop_order'
                AND p.post_date_gmt > %s
                ORDER BY p.post_date_gmt DESC
                LIMIT 10",
                $since_date
            ) );

            if ( $results ) {
                foreach ( $results as $row ) {
                    $orders[] = [
                        'id'      => (int) $row->id,
                        'total'   => (float) $row->total,
                        'status'  => str_replace( 'wc-', '', $row->status ),
                        'time'    => strtotime( $row->date_created . ' UTC' )
                    ];
                }
            }
        }

        return new \WP_REST_Response( [ 'success' => true, 'orders' => $orders, 'server_time' => time() ], 200 );
    }
}
