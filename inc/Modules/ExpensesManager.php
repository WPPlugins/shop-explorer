<?php
namespace ShopExplorer\Modules;

class ExpensesManager {
    const NAMESPACE = 'shop-explorer/v1';

    public function __construct() {
        add_action( 'rest_api_init', [ $this, 'register_routes' ] );
    }

    public function register_routes() {
        register_rest_route( self::NAMESPACE, '/expenses', [
            [
                'methods'             => 'GET',
                'callback'            => [ $this, 'get_expenses' ],
                'permission_callback' => [ $this, 'check_permission' ],
            ],
            [
                'methods'             => 'POST',
                'callback'            => [ $this, 'create_expense' ],
                'permission_callback' => [ $this, 'check_permission' ],
            ]
        ]);

        register_rest_route( self::NAMESPACE, '/expenses/(?P<id>\d+)', [
            [
                'methods'             => 'GET',
                'callback'            => [ $this, 'get_expense' ],
                'permission_callback' => [ $this, 'check_permission' ],
            ],
            [
                'methods'             => 'PUT',
                'callback'            => [ $this, 'update_expense' ],
                'permission_callback' => [ $this, 'check_permission' ],
            ],
            [
                'methods'             => 'DELETE',
                'callback'            => [ $this, 'delete_expense' ],
                'permission_callback' => [ $this, 'check_permission' ],
            ]
        ]);
    }

    public function check_permission() {
        // Restrict to admins initially, but use manage_woocommerce capability check
        return current_user_can( 'manage_woocommerce' );
    }

    private function get_table_name() {
        global $wpdb;
        return $wpdb->prefix . 'shopex_expenses';
    }

    public function create_table() {
        global $wpdb;
        $table_name = $this->get_table_name();
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE $table_name (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            name varchar(255) NOT NULL,
            amount decimal(10,2) NOT NULL,
            category varchar(100) NOT NULL,
            expense_date datetime DEFAULT CURRENT_TIMESTAMP NOT NULL,
            is_recurring tinyint(1) DEFAULT 0 NOT NULL,
            notes text,
            created_at datetime DEFAULT CURRENT_TIMESTAMP NOT NULL,
            PRIMARY KEY  (id)
        ) $charset_collate;";

        require_once( ABSPATH . 'wp-admin/includes/upgrade.php' );
        dbDelta( $sql );
    }

    public function get_expenses( $request ) {
        global $wpdb;
        $table_name = $this->get_table_name();

        // Ensure table exists before querying
        if ( $wpdb->get_var("SHOW TABLES LIKE '$table_name'") != $table_name ) {
            $this->create_table();
        }

        $limit = $request->get_param('limit') ? (int) $request->get_param('limit') : 50;
        $offset = $request->get_param('offset') ? (int) $request->get_param('offset') : 0;
        
        $results = $wpdb->get_results( $wpdb->prepare(
            "SELECT * FROM $table_name ORDER BY expense_date DESC LIMIT %d OFFSET %d",
            $limit,
            $offset
        ), ARRAY_A );

        $total       = $wpdb->get_var("SELECT COUNT(*) FROM $table_name");
        $total_amount = $wpdb->get_var("SELECT SUM(amount) FROM $table_name");

        return new \WP_REST_Response( [ 'success' => true, 'expenses' => $results, 'total' => (int) $total, 'total_amount' => (float) $total_amount ], 200 );
    }

    public function get_expense( $request ) {
        global $wpdb;
        $table_name = $this->get_table_name();
        $id = (int) $request['id'];

        $row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table_name WHERE id = %d", $id ), ARRAY_A );

        if ( ! $row ) {
            return new \WP_Error( 'not_found', 'Expense not found', [ 'status' => 404 ] );
        }

        return new \WP_REST_Response( [ 'success' => true, 'expense' => $row ], 200 );
    }

    public function create_expense( $request ) {
        global $wpdb;
        $table_name = $this->get_table_name();
        
        // Ensure table exists before querying
        if ( $wpdb->get_var("SHOW TABLES LIKE '$table_name'") != $table_name ) {
            $this->create_table();
        }

        $params = $request->get_json_params();

        $data = [
            'name'         => sanitize_text_field( $params['name'] ),
            'amount'       => (float) $params['amount'],
            'category'     => sanitize_text_field( $params['category'] ),
            'expense_date' => sanitize_text_field( $params['expense_date'] ?? current_time('mysql') ),
            'is_recurring' => !empty($params['is_recurring']) ? 1 : 0,
            'notes'        => sanitize_textarea_field( $params['notes'] ?? '' ),
        ];

        $inserted = $wpdb->insert( $table_name, $data );

        if ( ! $inserted ) {
            return new \WP_Error( 'db_error', 'Failed to insert expense', [ 'status' => 500 ] );
        }

        $data['id'] = $wpdb->insert_id;
        return new \WP_REST_Response( [ 'success' => true, 'expense' => $data ], 201 );
    }

    public function update_expense( $request ) {
        global $wpdb;
        $table_name = $this->get_table_name();
        $id = (int) $request['id'];
        $params = $request->get_json_params();

        $data = [];
        if ( isset($params['name']) ) $data['name'] = sanitize_text_field( $params['name'] );
        if ( isset($params['amount']) ) $data['amount'] = (float) $params['amount'];
        if ( isset($params['category']) ) $data['category'] = sanitize_text_field( $params['category'] );
        if ( isset($params['expense_date']) ) $data['expense_date'] = sanitize_text_field( $params['expense_date'] );
        if ( isset($params['is_recurring']) ) $data['is_recurring'] = !empty($params['is_recurring']) ? 1 : 0;
        if ( isset($params['notes']) ) $data['notes'] = sanitize_textarea_field( $params['notes'] );

        if ( empty($data) ) {
            return new \WP_Error( 'no_data', 'No data provided to update', [ 'status' => 400 ] );
        }

        $updated = $wpdb->update( $table_name, $data, [ 'id' => $id ] );

        if ( $updated === false ) {
            return new \WP_Error( 'db_error', 'Failed to update expense', [ 'status' => 500 ] );
        }

        $row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table_name WHERE id = %d", $id ), ARRAY_A );
        return new \WP_REST_Response( [ 'success' => true, 'expense' => $row ], 200 );
    }

    public function delete_expense( $request ) {
        global $wpdb;
        $table_name = $this->get_table_name();
        $id = (int) $request['id'];

        $deleted = $wpdb->delete( $table_name, [ 'id' => $id ] );

        if ( ! $deleted ) {
            return new \WP_Error( 'not_found', 'Expense not found or could not be deleted', [ 'status' => 404 ] );
        }

        return new \WP_REST_Response( [ 'success' => true ], 200 );
    }
}
