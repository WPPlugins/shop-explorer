<?php
/**
 * Ajax Handler for Shop Explorer
 *
 * @package ShopExplorer
 */

namespace ShopExplorer\Ajax;

/**
 * Ajax Handler Class
 */
class SHOPEX_AjaxHandler {

	/**
	 * Initialize Ajax handlers
	 */
	public function __construct() {
		$this->init_hooks();
	}

	/**
	 * Initialize WordPress hooks
	 */
	private function init_hooks() {
		// Additional Ajax endpoints
		add_action( 'wp_ajax_shopex_create_category', [ $this, 'create_category' ] );
		add_action( 'wp_ajax_shopex_create_tag', [ $this, 'create_tag' ] );
		add_action( 'wp_ajax_shopex_create_brand', [ $this, 'create_brand' ] );
	}


	/**
	 * Create product category via Ajax
	 */
	public function create_category() {
		// Verify nonce
		if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'shopex_create_category' ) ) {
			wp_send_json_error( [
				'message' => __( 'Invalid security token.', 'shop-explorer' ),
			] );
		}

		// Check user permissions
		if ( ! current_user_can( 'manage_product_terms' ) ) {
			wp_send_json_error( [
				'message' => __( 'You do not have permission to create categories.', 'shop-explorer' ),
			] );
		}

		$name = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
		$slug = isset( $_POST['slug'] ) ? sanitize_title( wp_unslash( $_POST['slug'] ) ) : '';
		$description = isset( $_POST['description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['description'] ) ) : '';

		if ( empty( $name ) ) {
			wp_send_json_error( [
				'message' => __( 'Category name is required.', 'shop-explorer' ),
			] );
		}

		$args = [
			'description' => $description,
		];

		if ( ! empty( $slug ) ) {
			$args['slug'] = $slug;
		}

		$result = wp_insert_term( $name, 'product_cat', $args );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( [
				'message' => $result->get_error_message(),
			] );
		}

		$term = get_term( $result['term_id'], 'product_cat' );

		wp_send_json_success( [
			'id' => $term->term_id,
			'name' => $term->name,
			'slug' => $term->slug,
			'description' => $term->description,
		] );
	}

	/**
	 * Create product tag via Ajax
	 */
	public function create_tag() {
		// Verify nonce
		if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'shopex_create_tag' ) ) {
			wp_send_json_error( [
				'message' => __( 'Invalid security token.', 'shop-explorer' ),
			] );
		}

		// Check user permissions
		if ( ! current_user_can( 'manage_product_terms' ) ) {
			wp_send_json_error( [
				'message' => __( 'You do not have permission to create tags.', 'shop-explorer' ),
			] );
		}

		$name = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
		$slug = isset( $_POST['slug'] ) ? sanitize_title( wp_unslash( $_POST['slug'] ) ) : '';
		$description = isset( $_POST['description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['description'] ) ) : '';

		if ( empty( $name ) ) {
			wp_send_json_error( [
				'message' => __( 'Tag name is required.', 'shop-explorer' ),
			] );
		}

		$args = [
			'description' => $description,
		];

		if ( ! empty( $slug ) ) {
			$args['slug'] = $slug;
		}

		$result = wp_insert_term( $name, 'product_tag', $args );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( [
				'message' => $result->get_error_message(),
			] );
		}

		$term = get_term( $result['term_id'], 'product_tag' );

		wp_send_json_success( [
			'id' => $term->term_id,
			'name' => $term->name,
			'slug' => $term->slug,
			'description' => $term->description,
		] );
	}

	/**
	 * Create product brand via Ajax
	 */
	public function create_brand() {
		// Verify nonce
		if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'shopex_create_brand' ) ) {
			wp_send_json_error( [
				'message' => __( 'Invalid security token.', 'shop-explorer' ),
			] );
		}

		// Check user permissions
		if ( ! current_user_can( 'manage_product_terms' ) ) {
			wp_send_json_error( [
				'message' => __( 'You do not have permission to create brands.', 'shop-explorer' ),
			] );
		}

		$name = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
		$slug = isset( $_POST['slug'] ) ? sanitize_title( wp_unslash( $_POST['slug'] ) ) : '';
		$description = isset( $_POST['description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['description'] ) ) : '';

		if ( empty( $name ) ) {
			wp_send_json_error( [
				'message' => __( 'Brand name is required.', 'shop-explorer' ),
			] );
		}

		// Ensure brand taxonomy exists
		if ( ! taxonomy_exists( 'shopex_product_brand' ) ) {
			// Register the taxonomy if it doesn't exist
			$this->register_brand_taxonomy();
		}

		$args = [
			'description' => $description,
		];

		if ( ! empty( $slug ) ) {
			$args['slug'] = $slug;
		}

		$result = wp_insert_term( $name, 'shopex_product_brand', $args );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( [
				'message' => $result->get_error_message(),
			] );
		}

		$term = get_term( $result['term_id'], 'shopex_product_brand' );

		wp_send_json_success( [
			'id' => $term->term_id,
			'name' => $term->name,
			'slug' => $term->slug,
			'description' => $term->description,
		] );
	}

	/**
	 * Register brand taxonomy
	 */
	private function register_brand_taxonomy() {
		$labels = [
			'name'              => _x( 'Brands', 'taxonomy general name', 'shop-explorer' ),
			'singular_name'     => _x( 'Brand', 'taxonomy singular name', 'shop-explorer' ),
			'search_items'      => __( 'Search Brands', 'shop-explorer' ),
			'all_items'         => __( 'All Brands', 'shop-explorer' ),
			'parent_item'       => __( 'Parent Brand', 'shop-explorer' ),
			'parent_item_colon' => __( 'Parent Brand:', 'shop-explorer' ),
			'edit_item'         => __( 'Edit Brand', 'shop-explorer' ),
			'update_item'       => __( 'Update Brand', 'shop-explorer' ),
			'add_new_item'      => __( 'Add New Brand', 'shop-explorer' ),
			'new_item_name'     => __( 'New Brand Name', 'shop-explorer' ),
			'menu_name'         => __( 'Brands', 'shop-explorer' ),
		];

		$args = [
			'hierarchical'      => false,
			'labels'            => $labels,
			'show_ui'           => true,
			'show_admin_column' => true,
			'query_var'         => true,
			'rewrite'           => [ 'slug' => 'brand' ],
			'show_in_rest'      => true,
		];

		register_taxonomy( 'shopex_product_brand', [ 'product' ], $args );
	}
}
