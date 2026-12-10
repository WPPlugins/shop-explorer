<?php
/**
 * AI assistants: product editor assistant and order assistant.
 *
 * Both endpoints ask the configured AI provider for a strict JSON answer, then
 * validate and resolve it server-side (term names → IDs, media search, status
 * whitelist ...). Nothing is saved here: the client previews the result and the
 * user applies / executes each change explicitly.
 *
 * @package ShopExplorer\Api
 */

namespace SHOPEXPLORER\Api;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * AI assistant controller.
 */
class SHOPEX_AIAssistantController {

	const NAMESPACE = 'shop-explorer/v1';

	/** Brand taxonomies the product save code understands (same order). */
	const BRAND_TAXONOMIES = [ 'product_brand', 'product_brands', 'pwb-brand', 'yith_product_brand', 'berocket_brand', 'brand', 'brands', 'shopex_product_brand' ];

	/**
	 * Register routes.
	 */
	public function register_routes() {
		register_rest_route( self::NAMESPACE, '/ai/product-assistant', [
			'methods'             => 'POST',
			'callback'            => [ $this, 'product_assistant' ],
			'permission_callback' => [ $this, 'check_permission' ],
		] );

		register_rest_route( self::NAMESPACE, '/ai/product-assistant/terms', [
			'methods'             => 'POST',
			'callback'            => [ $this, 'create_terms' ],
			'permission_callback' => [ $this, 'check_permission' ],
		] );

		register_rest_route( self::NAMESPACE, '/ai/order-assistant', [
			'methods'             => 'POST',
			'callback'            => [ $this, 'order_assistant' ],
			'permission_callback' => [ $this, 'check_permission' ],
		] );
	}

	/**
	 * Same permission as ai/generate.
	 */
	public function check_permission() {
		return current_user_can( 'manage_woocommerce' ) || current_user_can( 'manage_options' );
	}

	// ---------------------------------------------------------------------
	// Shared helpers
	// ---------------------------------------------------------------------

	/**
	 * Error response with a machine-readable code (not_configured | ai_failed | parse_failed | invalid).
	 */
	private function error( string $code, string $message, int $status = 200, array $extra = [] ): \WP_REST_Response {
		return new \WP_REST_Response( array_merge( [
			'success' => false,
			'code'    => $code,
			'message' => $message,
		], $extra ), $status );
	}

	/**
	 * Run the model and parse a JSON object out of the reply.
	 *
	 * @return array{ok:bool,data?:array,raw?:string,code?:string,message?:string}
	 */
	private function ask_json( string $system, string $user, int $max_tokens ): array {
		if ( ! SHOPEX_AIController::is_configured() ) {
			return [ 'ok' => false, 'code' => 'not_configured', 'message' => 'AI is not set up yet. Turn it on and add an API key in AI settings.' ];
		}

		$result = SHOPEX_AIController::complete( [
			[ 'role' => 'system', 'content' => $system ],
			[ 'role' => 'user', 'content' => $user ],
		], [ 'max_tokens' => $max_tokens, 'temperature' => 0.3, 'timeout' => 90 ] );

		if ( empty( $result['success'] ) ) {
			return [ 'ok' => false, 'code' => 'ai_failed', 'message' => 'The AI provider returned an error: ' . $result['error'] ];
		}

		$raw  = trim( (string) $result['text'] );
		$data = self::parse_json( $raw );
		if ( ! is_array( $data ) ) {
			return [ 'ok' => false, 'code' => 'parse_failed', 'message' => 'The AI reply was not valid JSON. Try again or rephrase.', 'raw' => $raw ];
		}
		return [ 'ok' => true, 'data' => $data, 'raw' => $raw ];
	}

	/**
	 * Tolerant JSON extraction: strips code fences and surrounding prose.
	 */
	public static function parse_json( string $text ) {
		$clean = preg_replace( '/^```(?:json)?\s*/i', '', trim( $text ) );
		$clean = trim( preg_replace( '/\s*```\s*$/', '', (string) $clean ) );
		$data  = json_decode( $clean, true );
		if ( is_array( $data ) ) {
			return $data;
		}
		$start = strpos( $clean, '{' );
		$end   = strrpos( $clean, '}' );
		if ( false !== $start && false !== $end && $end > $start ) {
			$data = json_decode( substr( $clean, $start, $end - $start + 1 ), true );
			if ( is_array( $data ) ) {
				return $data;
			}
		}
		return null;
	}

	/**
	 * Non-negative decimal as string, or null when not a number.
	 */
	private static function money( $v ) {
		if ( is_string( $v ) ) {
			$v = preg_replace( '/[^\d.\-]/', '', $v );
		}
		if ( '' === $v || null === $v || ! is_numeric( $v ) ) {
			return null;
		}
		$n = (float) $v;
		if ( $n < 0 ) {
			return null;
		}
		return function_exists( 'wc_format_decimal' ) ? (string) wc_format_decimal( $n, wc_get_price_decimals() ) : (string) round( $n, 2 );
	}

	/**
	 * Non-negative decimal (weights / dimensions).
	 */
	private static function decimal( $v ) {
		if ( is_string( $v ) ) {
			$v = preg_replace( '/[^\d.\-]/', '', $v );
		}
		if ( '' === $v || null === $v || ! is_numeric( $v ) || (float) $v < 0 ) {
			return null;
		}
		return (string) ( 0 + round( (float) $v, 4 ) );
	}

	private static function int_or_null( $v, $min = 0 ) {
		if ( '' === $v || null === $v || ! is_numeric( $v ) ) {
			return null;
		}
		$n = (int) round( (float) $v );
		return $n < $min ? null : $n;
	}

	private static function bool( $v ) {
		if ( is_bool( $v ) ) {
			return $v;
		}
		if ( is_string( $v ) ) {
			return in_array( strtolower( $v ), [ 'true', 'yes', '1', 'on' ], true );
		}
		return (bool) $v;
	}

	private static function clip( $s, int $len ): string {
		$s = trim( wp_strip_all_tags( (string) $s ) );
		return function_exists( 'mb_substr' ) ? mb_substr( $s, 0, $len ) : substr( $s, 0, $len );
	}

	/**
	 * First registered brand taxonomy, or ''.
	 */
	private static function brand_taxonomy(): string {
		foreach ( self::BRAND_TAXONOMIES as $tax ) {
			if ( taxonomy_exists( $tax ) ) {
				return $tax;
			}
		}
		return '';
	}

	private static function term_names( string $taxonomy, int $limit = 200 ): array {
		if ( '' === $taxonomy || ! taxonomy_exists( $taxonomy ) ) {
			return [];
		}
		$names = get_terms( [ 'taxonomy' => $taxonomy, 'hide_empty' => false, 'number' => $limit, 'fields' => 'names', 'orderby' => 'count', 'order' => 'DESC' ] );
		return is_wp_error( $names ) ? [] : array_values( array_map( 'html_entity_decode', $names ) );
	}

	// ---------------------------------------------------------------------
	// Product assistant
	// ---------------------------------------------------------------------

	/**
	 * Store context used by the product prompt and the resolver.
	 */
	private function product_context(): array {
		$tax_classes = [ [ 'slug' => '', 'name' => 'Standard' ] ];
		if ( class_exists( '\WC_Tax' ) ) {
			foreach ( \WC_Tax::get_tax_classes() as $name ) {
				$tax_classes[] = [ 'slug' => sanitize_title( $name ), 'name' => $name ];
			}
		}
		$shipping_classes = [];
		$terms            = get_terms( [ 'taxonomy' => 'product_shipping_class', 'hide_empty' => false ] );
		if ( ! is_wp_error( $terms ) ) {
			foreach ( $terms as $t ) {
				$shipping_classes[] = [ 'slug' => $t->slug, 'name' => $t->name ];
			}
		}
		$attributes = [];
		if ( function_exists( 'wc_get_attribute_taxonomies' ) ) {
			foreach ( wc_get_attribute_taxonomies() as $tax ) {
				$taxonomy     = wc_attribute_taxonomy_name( $tax->attribute_name );
				$values       = get_terms( [ 'taxonomy' => $taxonomy, 'hide_empty' => false, 'number' => 60, 'fields' => 'names' ] );
				$attributes[] = [
					'id'     => (int) $tax->attribute_id,
					'name'   => $tax->attribute_label ? $tax->attribute_label : $tax->attribute_name,
					'values' => is_wp_error( $values ) ? [] : array_values( $values ),
				];
			}
		}
		$brand_tax = self::brand_taxonomy();

		return [
			'currency'         => function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : 'USD',
			'currency_symbol'  => function_exists( 'get_woocommerce_currency_symbol' ) ? html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ) : '$',
			'weight_unit'      => get_option( 'woocommerce_weight_unit', 'kg' ),
			'dimension_unit'   => get_option( 'woocommerce_dimension_unit', 'cm' ),
			'categories'       => self::term_names( 'product_cat' ),
			'tags'             => self::term_names( 'product_tag' ),
			'brand_taxonomy'   => $brand_tax,
			'brands'           => self::term_names( $brand_tax ),
			'attributes'       => $attributes,
			'tax_classes'      => $tax_classes,
			'shipping_classes' => $shipping_classes,
		];
	}

	private function product_system_prompt( array $ctx ): string {
		$attr_lines = [];
		foreach ( $ctx['attributes'] as $a ) {
			$attr_lines[] = $a['name'] . ( $a['values'] ? ' [' . implode( ', ', array_slice( $a['values'], 0, 40 ) ) . ']' : '' );
		}
		$list = static function ( array $items ) {
			return $items ? implode( ', ', $items ) : '(none)';
		};

		return implode( "\n", [
			'You are a WooCommerce product editing assistant inside a store admin. The user gives an instruction about ONE product. Reply with a single JSON object (a "patch") and nothing else: no markdown, no code fences, no comments.',
			'Only include keys for things the instruction asks to change or create. When the user asks to create a whole product, fill everything that makes sense (name, descriptions, price, categories, tags, etc.). Never change values the user did not ask about.',
			'',
			'Patch schema (every key optional):',
			'{',
			'  "summary": "one short sentence describing the changes",',
			'  "fields": {',
			'    "name": string, "slug": string, "type": "simple"|"variable"|"grouped"|"external",',
			'    "status": "publish"|"draft"|"private", "catalog_visibility": "visible"|"catalog"|"search"|"hidden", "featured": bool,',
			'    "description": HTML string (paragraphs, <ul> lists allowed), "short_description": HTML string (1-2 sentences),',
			'    "sku": string, "regular_price": number, "sale_price": number (must be lower than regular_price), "date_on_sale_from": "YYYY-MM-DD", "date_on_sale_to": "YYYY-MM-DD", "cost": number (cost of goods),',
			'    "tax_status": "taxable"|"shipping"|"none", "tax_class": one of the tax class slugs,',
			'    "manage_stock": bool, "stock_quantity": integer, "stock_status": "instock"|"outofstock"|"onbackorder", "backorders": "no"|"notify"|"yes", "low_stock_amount": integer, "sold_individually": bool,',
			'    "weight": number, "length": number, "width": number, "height": number, "shipping_class": one of the shipping class slugs,',
			'    "virtual": bool, "downloadable": bool, "external_url": string, "button_text": string, "purchase_note": string, "menu_order": integer, "reviews_allowed": bool',
			'  },',
			'  "categories": [names], "tags": [names], "brands": [names]  (these are ADDED to the product; prefer existing names listed below; set "replace_terms": true only if the user asks to replace them),',
			'  "attributes": [{"name": string, "values": [strings], "variation": bool, "visible": bool}]  (options such as Size or Color; for variable products set variation true; prefer the existing global attributes and value spellings below),',
			'  "variations": {"generate": bool (create one variation per combination of variation attributes), "regular_price": number, "sale_price": number, "sale_percent": number (percent off each variation regular price), "stock": integer, "overrides": [{"options": {"AttributeName": "Value"}, "regular_price": number, "sale_price": number, "stock": integer}]},',
			'  "custom_fields": [{"key": string, "value": string}],',
			'  "images": {"search": "keywords to find images in the media library", "count": integer 1-8}',
			'}',
			'',
			'Rules:',
			'- Prices are plain numbers in ' . $ctx['currency'] . ' (' . $ctx['currency_symbol'] . '), no symbols. Weight is in ' . $ctx['weight_unit'] . ', dimensions in ' . $ctx['dimension_unit'] . '; convert other units.',
			'- "X% off" or "discount" on a simple product: compute "sale_price" from the current regular price. On a variable product use variations.sale_percent.',
			'- Variable product (type "variable" or the user asks for sizes/colors with separate stock/prices): put prices and stock in "variations" (not in fields.regular_price), set fields.type to "variable" when it is not already, and set variations.generate true when new combinations are needed.',
			'- Stock quantity on a simple product also needs "manage_stock": true.',
			'- To use a picture from the media library, give "images.search" with 1-4 descriptive keywords (e.g. "blue shirt").',
			'- Descriptions: write natural, specific, persuasive copy; no invented certifications or claims about materials the user did not give.',
			'',
			'Store context:',
			'- Categories: ' . $list( $ctx['categories'] ),
			'- Tags: ' . $list( $ctx['tags'] ),
			'- Brands: ' . ( $ctx['brand_taxonomy'] ? $list( $ctx['brands'] ) : '(brands not available in this store; do not use "brands")' ),
			'- Global attributes: ' . $list( $attr_lines ),
			'- Tax classes (slug:name): ' . $list( array_map( static fn( $t ) => ( '' === $t['slug'] ? '""' : $t['slug'] ) . ':' . $t['name'], $ctx['tax_classes'] ) ),
			'- Shipping classes (slug:name): ' . $list( array_map( static fn( $t ) => $t['slug'] . ':' . $t['name'], $ctx['shipping_classes'] ) ),
		] );
	}

	/**
	 * POST /ai/product-assistant
	 */
	public function product_assistant( $request ) {
		$body        = (array) $request->get_json_params();
		$instruction = sanitize_textarea_field( (string) ( $body['instruction'] ?? '' ) );
		if ( '' === trim( $instruction ) ) {
			return $this->error( 'invalid', 'Tell the assistant what to do.', 400 );
		}

		$product    = is_array( $body['product'] ?? null ) ? $body['product'] : [];
		$attributes = is_array( $body['attributes'] ?? null ) ? $body['attributes'] : [];
		$variations = is_array( $body['variations'] ?? null ) ? $body['variations'] : [];

		// Trim the client state: long text only as excerpts.
		foreach ( [ 'description' => 2500, 'short_description' => 800 ] as $k => $len ) {
			if ( isset( $product[ $k ] ) ) {
				$product[ $k ] = self::clip( $product[ $k ], $len );
			}
		}
		$current = wp_json_encode( [
			'product'    => $product,
			'attributes' => array_slice( $attributes, 0, 10 ),
			'variations' => $variations,
		] );
		if ( strlen( $current ) > 12000 ) {
			$current = substr( $current, 0, 12000 );
		}

		$ctx    = $this->product_context();
		$system = $this->product_system_prompt( $ctx );
		$user   = "Current product state (JSON, empty values mean not set yet):\n" . $current . "\n\nInstruction: " . $instruction;

		$res = $this->ask_json( $system, $user, 6000 );
		if ( ! $res['ok'] ) {
			return $this->error( $res['code'], $res['message'], 200, isset( $res['raw'] ) ? [ 'raw' => $res['raw'] ] : [] );
		}

		$warnings = [];
		$patch    = $this->resolve_product_patch( $res['data'], $product, $ctx, $warnings );
		$patch['fields'] = (object) $patch['fields'];

		return new \WP_REST_Response( [
			'success'  => true,
			'summary'  => self::clip( $res['data']['summary'] ?? '', 300 ),
			'patch'    => $patch,
			'warnings' => $warnings,
		], 200 );
	}

	/**
	 * Validate and resolve the model's patch.
	 */
	private function resolve_product_patch( array $data, array $current, array $ctx, array &$warnings ): array {
		$in     = is_array( $data['fields'] ?? null ) ? $data['fields'] : [];
		$fields = [];

		$enums = [
			'type'               => [ 'simple', 'variable', 'grouped', 'external' ],
			'status'             => [ 'publish', 'draft', 'private', 'pending' ],
			'catalog_visibility' => [ 'visible', 'catalog', 'search', 'hidden' ],
			'tax_status'         => [ 'taxable', 'shipping', 'none' ],
			'stock_status'       => [ 'instock', 'outofstock', 'onbackorder' ],
			'backorders'         => [ 'no', 'notify', 'yes' ],
			'tax_class'          => array_column( $ctx['tax_classes'], 'slug' ),
			'shipping_class'     => array_merge( [ '' ], array_column( $ctx['shipping_classes'], 'slug' ) ),
		];
		foreach ( $enums as $k => $allowed ) {
			if ( ! array_key_exists( $k, $in ) ) {
				continue;
			}
			$v = strtolower( sanitize_text_field( (string) $in[ $k ] ) );
			if ( 'shipping_class' === $k || 'tax_class' === $k ) {
				// Accept a name too.
				$list = 'shipping_class' === $k ? $ctx['shipping_classes'] : $ctx['tax_classes'];
				foreach ( $list as $c ) {
					if ( strtolower( $c['name'] ) === $v ) {
						$v = $c['slug'];
					}
				}
			}
			if ( in_array( $v, $allowed, true ) ) {
				$fields[ $k ] = $v;
			} else {
				$warnings[] = sprintf( 'Ignored %s "%s" (not a valid option).', $k, $v );
			}
		}

		foreach ( [ 'name', 'sku', 'button_text' ] as $k ) {
			if ( isset( $in[ $k ] ) && is_scalar( $in[ $k ] ) ) {
				$fields[ $k ] = sanitize_text_field( (string) $in[ $k ] );
			}
		}
		if ( isset( $in['slug'] ) && is_scalar( $in['slug'] ) ) {
			$fields['slug'] = sanitize_title( (string) $in['slug'] );
		}
		if ( isset( $in['purchase_note'] ) && is_scalar( $in['purchase_note'] ) ) {
			$fields['purchase_note'] = sanitize_textarea_field( (string) $in['purchase_note'] );
		}
		if ( isset( $in['external_url'] ) && is_scalar( $in['external_url'] ) ) {
			$fields['external_url'] = esc_url_raw( (string) $in['external_url'] );
		}
		foreach ( [ 'description', 'short_description' ] as $k ) {
			if ( isset( $in[ $k ] ) && is_scalar( $in[ $k ] ) ) {
				$html = (string) $in[ $k ];
				if ( false === strpos( $html, '<' ) ) {
					$html = wpautop( $html );
				}
				$fields[ $k ] = wp_kses_post( $html );
			}
		}
		foreach ( [ 'regular_price', 'sale_price', 'cost' ] as $k ) {
			if ( ! array_key_exists( $k, $in ) ) {
				continue;
			}
			if ( '' === $in[ $k ] || null === $in[ $k ] ) {
				$fields[ 'cost' === $k ? '_shopex_cogs' : $k ] = ''; // explicit clear.
				continue;
			}
			$m = self::money( $in[ $k ] );
			if ( null === $m ) {
				$warnings[] = sprintf( 'Ignored %s (not a valid amount).', $k );
				continue;
			}
			$fields[ 'cost' === $k ? '_shopex_cogs' : $k ] = $m;
		}
		foreach ( [ 'date_on_sale_from', 'date_on_sale_to' ] as $k ) {
			if ( isset( $in[ $k ] ) && is_scalar( $in[ $k ] ) ) {
				$d = substr( sanitize_text_field( (string) $in[ $k ] ), 0, 10 );
				if ( '' === $d || preg_match( '/^\d{4}-\d{2}-\d{2}$/', $d ) ) {
					$fields[ $k ] = $d;
				}
			}
		}
		foreach ( [ 'stock_quantity' => -100000, 'low_stock_amount' => 0, 'menu_order' => -100000 ] as $k => $min ) {
			if ( array_key_exists( $k, $in ) ) {
				$n = self::int_or_null( $in[ $k ], $min );
				if ( null !== $n ) {
					$fields[ $k ] = (string) $n;
				}
			}
		}
		foreach ( [ 'weight', 'length', 'width', 'height' ] as $k ) {
			if ( array_key_exists( $k, $in ) ) {
				$n = self::decimal( $in[ $k ] );
				if ( null !== $n ) {
					$fields[ $k ] = $n;
				}
			}
		}
		$bools = [ 'featured' => 'featured', 'manage_stock' => 'manage_stock', 'sold_individually' => 'sold_individually', 'virtual' => 'virtual', 'downloadable' => 'downloadable', 'reviews_allowed' => 'enable_reviews', 'enable_reviews' => 'enable_reviews' ];
		foreach ( $bools as $k => $to ) {
			if ( array_key_exists( $k, $in ) ) {
				$fields[ $to ] = self::bool( $in[ $k ] );
			}
		}
		if ( isset( $fields['stock_quantity'] ) && ! isset( $fields['manage_stock'] ) ) {
			$fields['manage_stock'] = true;
		}

		// Sale must be lower than regular.
		$type = $fields['type'] ?? ( $current['type'] ?? 'simple' );
		if ( isset( $fields['sale_price'] ) && '' !== $fields['sale_price'] ) {
			$regular = $fields['regular_price'] ?? ( $current['regular_price'] ?? '' );
			if ( '' === $regular || (float) $fields['sale_price'] >= (float) $regular ) {
				$warnings[] = 'Dropped the sale price: it must be lower than the regular price.';
				unset( $fields['sale_price'] );
			}
		}
		if ( 'variable' === $type ) {
			foreach ( [ 'regular_price', 'sale_price' ] as $k ) {
				if ( isset( $fields[ $k ] ) ) {
					unset( $fields[ $k ] );
					$warnings[] = 'Variable products are priced per variation; the product-level price was moved to the variations.';
					if ( ! isset( $data['variations'][ $k ] ) ) {
						$data['variations'][ $k ] = $in[ $k ];
					}
				}
			}
		}

		$patch = [ 'fields' => $fields ];

		// Terms.
		$replace = ! empty( $data['replace_terms'] );
		$patch['categories'] = $this->resolve_terms( $data['categories'] ?? [], 'product_cat', $replace );
		$patch['tags']       = $this->resolve_terms( $data['tags'] ?? [], 'product_tag', $replace );
		$patch['brands']     = $ctx['brand_taxonomy'] ? $this->resolve_terms( $data['brands'] ?? [], $ctx['brand_taxonomy'], $replace ) : null;
		if ( ! $ctx['brand_taxonomy'] && ! empty( $data['brands'] ) ) {
			$warnings[] = 'Brands are not available in this store.';
		}

		// Attributes.
		$attrs = [];
		foreach ( array_slice( is_array( $data['attributes'] ?? null ) ? $data['attributes'] : [], 0, 10 ) as $a ) {
			if ( ! is_array( $a ) || empty( $a['name'] ) ) {
				continue;
			}
			$name   = sanitize_text_field( (string) $a['name'] );
			$values = [];
			foreach ( array_slice( (array) ( $a['values'] ?? [] ), 0, 60 ) as $v ) {
				if ( is_scalar( $v ) && '' !== trim( (string) $v ) ) {
					$values[] = sanitize_text_field( (string) $v );
				}
			}
			$global = null;
			foreach ( $ctx['attributes'] as $g ) {
				if ( strtolower( $g['name'] ) === strtolower( $name ) ) {
					$global = $g;
					break;
				}
			}
			if ( $global ) {
				$name = $global['name'];
				// Use the stored spelling of existing values.
				$values = array_map( static function ( $v ) use ( $global ) {
					foreach ( $global['values'] as $gv ) {
						if ( strtolower( $gv ) === strtolower( $v ) ) {
							return $gv;
						}
					}
					return $v;
				}, $values );
			}
			$values  = array_values( array_unique( $values ) );
			$attrs[] = [
				'id'        => $global ? (int) $global['id'] : 0,
				'name'      => $name,
				'values'    => $values,
				'variation' => array_key_exists( 'variation', $a ) ? self::bool( $a['variation'] ) : ( 'variable' === $type ),
				'visible'   => array_key_exists( 'visible', $a ) ? self::bool( $a['visible'] ) : true,
			];
		}
		$patch['attributes'] = $attrs;

		// Variations.
		$patch['variations'] = null;
		if ( is_array( $data['variations'] ?? null ) ) {
			$v   = $data['variations'];
			$out = [ 'generate' => ! empty( $v['generate'] ) ];
			foreach ( [ 'regular_price', 'sale_price' ] as $k ) {
				if ( isset( $v[ $k ] ) && null !== self::money( $v[ $k ] ) ) {
					$out[ $k ] = self::money( $v[ $k ] );
				}
			}
			if ( isset( $out['sale_price'], $out['regular_price'] ) && (float) $out['sale_price'] >= (float) $out['regular_price'] ) {
				unset( $out['sale_price'] );
				$warnings[] = 'Dropped the variation sale price: it must be lower than the regular price.';
			}
			if ( isset( $v['sale_percent'] ) && is_numeric( $v['sale_percent'] ) && (float) $v['sale_percent'] > 0 && (float) $v['sale_percent'] < 100 ) {
				$out['sale_percent'] = round( (float) $v['sale_percent'], 2 );
			}
			if ( isset( $v['stock'] ) ) {
				$n = self::int_or_null( $v['stock'], 0 );
				if ( null !== $n ) {
					$out['stock'] = $n;
				}
			}
			$overrides = [];
			foreach ( array_slice( is_array( $v['overrides'] ?? null ) ? $v['overrides'] : [], 0, 200 ) as $o ) {
				if ( ! is_array( $o ) || ! is_array( $o['options'] ?? null ) ) {
					continue;
				}
				$opts = [];
				foreach ( $o['options'] as $ok => $ov ) {
					if ( is_scalar( $ov ) ) {
						$opts[ sanitize_text_field( (string) $ok ) ] = sanitize_text_field( (string) $ov );
					}
				}
				$row = [ 'options' => $opts ];
				foreach ( [ 'regular_price', 'sale_price' ] as $k ) {
					if ( isset( $o[ $k ] ) && null !== self::money( $o[ $k ] ) ) {
						$row[ $k ] = self::money( $o[ $k ] );
					}
				}
				if ( isset( $o['stock'] ) && null !== self::int_or_null( $o['stock'], 0 ) ) {
					$row['stock'] = self::int_or_null( $o['stock'], 0 );
				}
				if ( count( $row ) > 1 ) {
					$overrides[] = $row;
				}
			}
			if ( $overrides ) {
				$out['overrides'] = $overrides;
			}
			if ( count( $out ) > 1 || $out['generate'] ) {
				$patch['variations'] = $out;
			}
		}

		// Custom fields.
		$cf = [];
		foreach ( array_slice( is_array( $data['custom_fields'] ?? null ) ? $data['custom_fields'] : [], 0, 30 ) as $f ) {
			if ( ! is_array( $f ) || ! isset( $f['key'] ) ) {
				continue;
			}
			$key = trim( preg_replace( '/[^A-Za-z0-9_\- ]/', '', (string) $f['key'] ) );
			if ( '' === $key ) {
				continue;
			}
			$cf[] = [ 'key' => $key, 'value' => sanitize_textarea_field( is_scalar( $f['value'] ?? '' ) ? (string) ( $f['value'] ?? '' ) : wp_json_encode( $f['value'] ) ) ];
		}
		$patch['custom_fields'] = $cf;

		// Images.
		$patch['images'] = null;
		if ( is_array( $data['images'] ?? null ) && ! empty( $data['images']['search'] ) ) {
			$search = sanitize_text_field( (string) $data['images']['search'] );
			$count  = max( 1, min( 8, (int) ( $data['images']['count'] ?? 1 ) ) );
			$found  = $this->search_media( $search, max( 6, $count * 2 ) );
			$patch['images'] = [ 'search' => $search, 'count' => $count, 'candidates' => $found ];
			if ( ! $found ) {
				$warnings[] = sprintf( 'No images in the media library matched "%s".', $search );
			}
		}

		return $patch;
	}

	/**
	 * Map names to term objects; unmatched names are returned as "new".
	 */
	private function resolve_terms( $names, string $taxonomy, bool $replace ): array {
		$out = [ 'matched' => [], 'new' => [], 'replace' => $replace ];
		if ( ! is_array( $names ) || ! taxonomy_exists( $taxonomy ) ) {
			return $out;
		}
		$seen = [];
		foreach ( array_slice( $names, 0, 20 ) as $name ) {
			if ( ! is_scalar( $name ) ) {
				continue;
			}
			$name = trim( sanitize_text_field( (string) $name ) );
			if ( '' === $name || isset( $seen[ strtolower( $name ) ] ) ) {
				continue;
			}
			$seen[ strtolower( $name ) ] = true;
			$term = $this->find_term( $name, $taxonomy );
			if ( $term ) {
				$out['matched'][] = [ 'id' => (int) $term->term_id, 'name' => html_entity_decode( $term->name ), 'slug' => $term->slug ];
			} else {
				$out['new'][] = $name;
			}
		}
		return $out;
	}

	private function find_term( string $name, string $taxonomy ) {
		$term = get_term_by( 'name', $name, $taxonomy );
		if ( ! $term ) {
			$term = get_term_by( 'slug', sanitize_title( $name ), $taxonomy );
		}
		if ( ! $term ) {
			// Case-insensitive / entity-insensitive match.
			$found = get_terms( [ 'taxonomy' => $taxonomy, 'hide_empty' => false, 'search' => $name, 'number' => 20 ] );
			if ( ! is_wp_error( $found ) ) {
				foreach ( $found as $t ) {
					if ( strtolower( html_entity_decode( $t->name ) ) === strtolower( $name ) ) {
						return $t;
					}
				}
			}
		}
		return $term ?: null;
	}

	/**
	 * Media library image search by title, alt text and file name. Ranked by matched words.
	 */
	private function search_media( string $search, int $limit ): array {
		$words = array_values( array_filter( array_unique( preg_split( '/[\s,]+/', strtolower( $search ) ) ), static fn( $w ) => strlen( $w ) >= 2 ) );
		if ( ! $words ) {
			return [];
		}

		$ids = get_posts( [
			'post_type'      => 'attachment',
			'post_status'    => 'inherit',
			'post_mime_type' => 'image',
			's'              => $search,
			'posts_per_page' => 40,
			'fields'         => 'ids',
		] );

		$meta_or = [ 'relation' => 'OR' ];
		foreach ( array_slice( $words, 0, 5 ) as $w ) {
			$meta_or[] = [ 'key' => '_wp_attachment_image_alt', 'value' => $w, 'compare' => 'LIKE' ];
			$meta_or[] = [ 'key' => '_wp_attached_file', 'value' => $w, 'compare' => 'LIKE' ];
		}
		$ids = array_merge( $ids, get_posts( [
			'post_type'      => 'attachment',
			'post_status'    => 'inherit',
			'post_mime_type' => 'image',
			'meta_query'     => $meta_or, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			'posts_per_page' => 60,
			'fields'         => 'ids',
		] ) );
		// Individual words in titles.
		foreach ( array_slice( $words, 0, 3 ) as $w ) {
			$ids = array_merge( $ids, get_posts( [
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'post_mime_type' => 'image',
				's'              => $w,
				'posts_per_page' => 30,
				'fields'         => 'ids',
			] ) );
		}

		$scored = [];
		foreach ( array_unique( array_map( 'intval', $ids ) ) as $id ) {
			$hay   = strtolower( get_the_title( $id ) . ' ' . get_post_meta( $id, '_wp_attachment_image_alt', true ) . ' ' . basename( (string) get_post_meta( $id, '_wp_attached_file', true ) ) . ' ' . get_post_field( 'post_excerpt', $id ) );
			$score = 0;
			foreach ( $words as $w ) {
				if ( false !== strpos( $hay, $w ) ) {
					$score++;
				}
			}
			if ( $score > 0 ) {
				$scored[ $id ] = $score;
			}
		}
		arsort( $scored );

		$out = [];
		foreach ( array_slice( array_keys( $scored ), 0, $limit ) as $id ) {
			$src = wp_get_attachment_image_url( $id, 'medium' );
			if ( ! $src ) {
				continue;
			}
			$out[] = [
				'id'    => $id,
				'src'   => $src,
				'name'  => get_the_title( $id ),
				'alt'   => (string) get_post_meta( $id, '_wp_attachment_image_alt', true ),
				'score' => $scored[ $id ],
			];
		}
		return $out;
	}

	/**
	 * POST /ai/product-assistant/terms {taxonomy: category|tag|brand, names: []}
	 * Creates (or finds) terms the user explicitly accepted in the preview.
	 */
	public function create_terms( $request ) {
		$body = (array) $request->get_json_params();
		$map  = [ 'category' => 'product_cat', 'tag' => 'product_tag', 'brand' => self::brand_taxonomy() ];
		$key  = sanitize_key( (string) ( $body['taxonomy'] ?? '' ) );
		$tax  = $map[ $key ] ?? '';
		if ( '' === $tax || ! taxonomy_exists( $tax ) ) {
			return $this->error( 'invalid', 'Unknown taxonomy.', 400 );
		}
		if ( ! current_user_can( 'manage_product_terms' ) && ! current_user_can( 'manage_woocommerce' ) ) {
			return $this->error( 'forbidden', 'You cannot create terms.', 403 );
		}
		$terms  = [];
		$errors = [];
		foreach ( array_slice( (array) ( $body['names'] ?? [] ), 0, 20 ) as $name ) {
			$name = trim( sanitize_text_field( (string) $name ) );
			if ( '' === $name ) {
				continue;
			}
			$term = $this->find_term( $name, $tax );
			if ( ! $term ) {
				$res = wp_insert_term( $name, $tax );
				if ( is_wp_error( $res ) ) {
					$errors[] = $name . ': ' . $res->get_error_message();
					continue;
				}
				$term = get_term( (int) $res['term_id'], $tax );
			}
			if ( $term && ! is_wp_error( $term ) ) {
				$terms[] = [ 'id' => (int) $term->term_id, 'name' => html_entity_decode( $term->name ), 'slug' => $term->slug ];
			}
		}
		return new \WP_REST_Response( [ 'success' => true, 'terms' => $terms, 'errors' => $errors ], 200 );
	}

	// ---------------------------------------------------------------------
	// Order assistant
	// ---------------------------------------------------------------------

	/**
	 * Compact order + customer data for the prompt.
	 */
	private function order_data( \WC_Order $order ): array {
		$money = static fn( $v ) => wc_format_decimal( $v, wc_get_price_decimals() );
		$date  = static fn( $d ) => $d ? $d->date_i18n( 'Y-m-d H:i' ) : null;

		$items = [];
		foreach ( $order->get_items() as $item ) {
			$product = $item->get_product();
			$items[] = [
				'name'     => $item->get_name(),
				'sku'      => $product ? $product->get_sku() : '',
				'qty'      => $item->get_quantity(),
				'refunded_qty' => abs( (int) $order->get_qty_refunded_for_item( $item->get_id() ) ),
				'subtotal' => $money( $item->get_subtotal() ),
				'total'    => $money( $item->get_total() ),
				'stock'    => $product && $product->managing_stock() ? $product->get_stock_quantity() : null,
			];
		}
		$fees = [];
		foreach ( $order->get_fees() as $fee ) {
			$fees[] = [ 'name' => $fee->get_name(), 'total' => $money( $fee->get_total() ) ];
		}
		$shipping = [];
		foreach ( $order->get_shipping_methods() as $s ) {
			$shipping[] = [ 'method' => $s->get_name(), 'total' => $money( $s->get_total() ) ];
		}
		$refunds = [];
		foreach ( $order->get_refunds() as $r ) {
			$refunds[] = [ 'amount' => $money( $r->get_amount() ), 'reason' => $r->get_reason(), 'date' => $date( $r->get_date_created() ) ];
		}
		$notes = [];
		if ( function_exists( 'wc_get_order_notes' ) ) {
			foreach ( wc_get_order_notes( [ 'order_id' => $order->get_id(), 'limit' => 20 ] ) as $n ) {
				$notes[] = [
					'date'     => $n->date_created ? $n->date_created->date_i18n( 'Y-m-d H:i' ) : null,
					'type'     => $n->customer_note ? 'customer' : 'private',
					'by'       => $n->added_by,
					'content'  => self::clip( $n->content, 400 ),
				];
			}
		}
		$tracking = [];
		if ( ! class_exists( 'SHOPEX\\Shipping\\SHOPEX_Shipment' ) && defined( 'SHOPEX_PATH' ) && file_exists( SHOPEX_PATH . 'inc/Shipping/SHOPEX_Shipment.php' ) ) {
			require_once SHOPEX_PATH . 'inc/Shipping/SHOPEX_Shipment.php';
		}
		if ( class_exists( 'SHOPEX\\Shipping\\SHOPEX_Shipment' ) ) {
			foreach ( (array) \SHOPEX\Shipping\SHOPEX_Shipment::get_all( $order ) as $s ) {
				if ( ! empty( $s['tracking_number'] ) ) {
					$tracking[] = [
						'carrier'         => $s['carrier_name'] ?? ( $s['carrier'] ?? '' ),
						'tracking_number' => $s['tracking_number'],
						'ship_date'       => $s['ship_date'] ?? '',
					];
				}
			}
		}

		$addr = static function ( array $a ) {
			$a = array_filter( $a, static fn( $v ) => '' !== $v && null !== $v );
			return $a ?: null;
		};

		$data = [
			'id'               => $order->get_id(),
			'number'           => $order->get_order_number(),
			'status'           => $order->get_status(),
			'created'          => $date( $order->get_date_created() ),
			'modified'         => $date( $order->get_date_modified() ),
			'paid'             => $date( $order->get_date_paid() ),
			'completed'        => $date( $order->get_date_completed() ),
			'currency'         => $order->get_currency(),
			'subtotal'         => $money( $order->get_subtotal() ),
			'discount'         => $money( $order->get_discount_total() ),
			'shipping_total'   => $money( $order->get_shipping_total() ),
			'tax'              => $money( $order->get_total_tax() ),
			'total'            => $money( $order->get_total() ),
			'refunded'         => $money( $order->get_total_refunded() ),
			'payment_method'   => $order->get_payment_method_title() ?: $order->get_payment_method(),
			'transaction_id'   => $order->get_transaction_id(),
			'created_via'      => $order->get_created_via(),
			'customer_note'    => self::clip( $order->get_customer_note(), 500 ),
			'coupons'          => $order->get_coupon_codes(),
			'items'            => $items,
			'fees'             => $fees,
			'shipping'         => $shipping,
			'billing'          => $addr( $order->get_address( 'billing' ) ),
			'shipping_address' => $addr( $order->get_address( 'shipping' ) ),
			'refunds'          => $refunds,
			'tracking'         => $tracking,
			'notes_newest_first' => $notes,
		];

		// Customer history.
		$customer_id = $order->get_customer_id();
		$email       = $order->get_billing_email();
		$query       = [ 'limit' => 100, 'orderby' => 'date', 'order' => 'DESC', 'type' => 'shop_order', 'status' => array_keys( wc_get_order_statuses() ) ];
		if ( $customer_id ) {
			$query['customer_id'] = $customer_id;
		} elseif ( $email ) {
			$query['billing_email'] = $email;
		}
		$history = [];
		if ( $customer_id || $email ) {
			$orders = wc_get_orders( $query );
			$spent  = 0.0;
			$paid   = 0;
			foreach ( $orders as $o ) {
				if ( $o->is_paid() ) {
					$spent += (float) $o->get_total() - (float) $o->get_total_refunded();
					$paid++;
				}
			}
			$last = [];
			foreach ( array_slice( $orders, 0, 6 ) as $o ) {
				if ( $o->get_id() === $order->get_id() ) {
					continue;
				}
				$last[] = [ 'number' => $o->get_order_number(), 'date' => $date( $o->get_date_created() ), 'status' => $o->get_status(), 'total' => $money( $o->get_total() ), 'items' => count( $o->get_items() ) ];
			}
			$first   = end( $orders );
			$history = [
				'type'             => $customer_id ? 'registered' : 'guest',
				'orders_count'     => count( $orders ) . ( count( $orders ) >= 100 ? '+' : '' ),
				'paid_orders'      => $paid,
				'total_spent'      => $money( $spent ),
				'first_order_date' => $first ? $date( $first->get_date_created() ) : null,
				'previous_orders'  => array_slice( $last, 0, 5 ),
			];
		}
		$data['customer_history'] = $history ? $history : 'Not available: guest order without a customer account or billing email.';

		return $data;
	}

	/**
	 * POST /ai/order-assistant {order_id, question, history?}
	 */
	public function order_assistant( $request ) {
		$body     = (array) $request->get_json_params();
		$order_id = absint( $body['order_id'] ?? 0 );
		$question = sanitize_textarea_field( (string) ( $body['question'] ?? '' ) );
		if ( ! $order_id || '' === trim( $question ) ) {
			return $this->error( 'invalid', 'An order and a question are required.', 400 );
		}
		$order = wc_get_order( $order_id );
		if ( ! $order || ! ( $order instanceof \WC_Order ) ) {
			return $this->error( 'invalid', 'Order not found.', 404 );
		}

		$statuses = [];
		foreach ( wc_get_order_statuses() as $slug => $label ) {
			$statuses[ str_replace( 'wc-', '', $slug ) ] = $label;
		}
		$carriers = [];
		if ( ! class_exists( 'SHOPEX\\Shipping\\SHOPEX_CarrierRegistry' ) && defined( 'SHOPEX_PATH' ) && file_exists( SHOPEX_PATH . 'inc/Shipping/SHOPEX_CarrierRegistry.php' ) ) {
			require_once SHOPEX_PATH . 'inc/Shipping/SHOPEX_CarrierRegistry.php';
		}
		if ( class_exists( 'SHOPEX\\Shipping\\SHOPEX_CarrierRegistry' ) ) {
			foreach ( \SHOPEX\Shipping\SHOPEX_CarrierRegistry::enabled() as $c ) {
				$carriers[ $c['id'] ] = $c['name'];
			}
		}

		$data      = $this->order_data( $order );
		$remaining = max( 0, (float) $order->get_total() - (float) $order->get_total_refunded() );

		$status_list = [];
		foreach ( $statuses as $s => $l ) {
			$status_list[] = $s . ' (' . $l . ')';
		}
		$system = implode( "\n", [
			'You are an assistant for a WooCommerce store owner looking at one order in their admin. Answer using ONLY the order data provided; if something is not in the data, say you do not know. Be concise and specific (dates, amounts, item names). Today is ' . wp_date( 'Y-m-d H:i' ) . ' (store time).',
			'Reply with a single JSON object and nothing else (no markdown fences):',
			'{"answer": "plain-text answer; short paragraphs or \"- \" bullet lines", "actions": [ ... up to 4 suggested actions, or [] ]}',
			'Only suggest actions that clearly help with the question. Allowed action objects:',
			'- {"type":"change_status","label":"short button text","params":{"status": one of: ' . implode( ', ', $status_list ) . '}}',
			'- {"type":"add_note","label":"...","params":{"content":"note text","note_type":"private"|"customer"}}  (customer notes are emailed to the customer)',
			'- {"type":"draft_email","label":"...","params":{"subject":"...","body":"email text the owner can copy; sign off with the store name ' . get_bloginfo( 'name' ) . '"}}',
			'- {"type":"add_tracking","label":"...","params":{"tracking_number":"...","carrier": one of: ' . ( $carriers ? implode( ', ', array_keys( $carriers ) ) : '(none)' ) . '}}  (ONLY when the user gives a tracking number)',
			'- {"type":"refund_suggestion","label":"...","params":{"amount": number up to ' . wc_format_decimal( $remaining, 2 ) . ',"reason":"..."}}  (suggestion only; the owner refunds manually)',
			'Never invent tracking numbers, emails, or facts.',
		] );

		$messages_user = '';
		$history       = array_slice( is_array( $body['history'] ?? null ) ? $body['history'] : [], -4 );
		foreach ( $history as $h ) {
			if ( ! empty( $h['question'] ) && ! empty( $h['answer'] ) ) {
				$messages_user .= 'Earlier question: ' . self::clip( $h['question'], 400 ) . "\nEarlier answer: " . self::clip( $h['answer'], 800 ) . "\n\n";
			}
		}
		$user = "Order data (JSON):\n" . wp_json_encode( $data ) . "\n\n" . $messages_user . 'Question: ' . $question;

		$res = $this->ask_json( $system, $user, 4000 );
		if ( ! $res['ok'] ) {
			if ( 'parse_failed' === $res['code'] && ! empty( $res['raw'] ) ) {
				$raw = $res['raw'];
				// Cut-off JSON: salvage the answer string if it is there.
				if ( preg_match( '/"answer"\s*:\s*"((?:[^"\\\\]|\\\\.)*)/s', $raw, $m ) && strlen( $m[1] ) > 20 ) {
					$answer = json_decode( '"' . $m[1] . '"' );
					$answer = is_string( $answer ) ? $answer : stripcslashes( $m[1] );
					return new \WP_REST_Response( [ 'success' => true, 'answer' => sanitize_textarea_field( $answer ), 'actions' => [], 'warnings' => [ 'The AI reply was cut short, so no actions are suggested.' ] ], 200 );
				}
				// A plain-text (non-JSON) reply is still a useful answer.
				if ( '{' !== substr( ltrim( preg_replace( '/^```(?:json)?/i', '', ltrim( $raw ) ) ), 0, 1 ) ) {
					return new \WP_REST_Response( [ 'success' => true, 'answer' => self::clip( $raw, 4000 ), 'actions' => [], 'warnings' => [ 'The AI did not return structured actions.' ] ], 200 );
				}
				return $this->error( 'parse_failed', 'The AI reply was cut short. Please try again.', 200, [ 'raw' => $raw ] );
			}
			return $this->error( $res['code'], $res['message'], 200, isset( $res['raw'] ) ? [ 'raw' => $res['raw'] ] : [] );
		}

		$warnings = [];
		$actions  = [];
		foreach ( array_slice( is_array( $res['data']['actions'] ?? null ) ? $res['data']['actions'] : [], 0, 6 ) as $a ) {
			$clean = $this->clean_order_action( $a, $order, $statuses, $carriers, $remaining, $warnings );
			if ( $clean ) {
				$actions[] = $clean;
			}
		}

		$answer = $res['data']['answer'] ?? '';
		return new \WP_REST_Response( [
			'success'  => true,
			'answer'   => is_scalar( $answer ) ? sanitize_textarea_field( (string) $answer ) : '',
			'actions'  => $actions,
			'warnings' => $warnings,
		], 200 );
	}

	/**
	 * Whitelist + validate one proposed order action.
	 */
	private function clean_order_action( $a, \WC_Order $order, array $statuses, array $carriers, float $remaining, array &$warnings ) {
		if ( ! is_array( $a ) || empty( $a['type'] ) ) {
			return null;
		}
		$type   = sanitize_key( (string) $a['type'] );
		$p      = is_array( $a['params'] ?? null ) ? $a['params'] : [];
		$label  = self::clip( $a['label'] ?? '', 80 );
		$params = null;

		switch ( $type ) {
			case 'change_status':
				$s = str_replace( 'wc-', '', sanitize_key( (string) ( $p['status'] ?? '' ) ) );
				if ( isset( $statuses[ $s ] ) && $s !== $order->get_status() ) {
					$params = [ 'status' => $s, 'status_label' => $statuses[ $s ] ];
					$label  = $label ?: 'Mark as ' . $statuses[ $s ];
				}
				break;
			case 'add_note':
				$content = sanitize_textarea_field( (string) ( $p['content'] ?? '' ) );
				if ( '' !== trim( $content ) ) {
					$params = [ 'content' => $content, 'note_type' => 'customer' === ( $p['note_type'] ?? '' ) ? 'customer' : 'private' ];
					$label  = $label ?: ( 'customer' === $params['note_type'] ? 'Send note to customer' : 'Add private note' );
				}
				break;
			case 'draft_email':
				$bodytext = sanitize_textarea_field( (string) ( $p['body'] ?? '' ) );
				if ( '' !== trim( $bodytext ) ) {
					$params = [ 'subject' => sanitize_text_field( (string) ( $p['subject'] ?? '' ) ), 'body' => $bodytext, 'to' => $order->get_billing_email() ];
					$label  = $label ?: 'Email draft';
				}
				break;
			case 'add_tracking':
				$num = sanitize_text_field( (string) ( $p['tracking_number'] ?? '' ) );
				if ( '' !== $num ) {
					$carrier = sanitize_text_field( (string) ( $p['carrier'] ?? '' ) );
					$slug    = '';
					foreach ( $carriers as $id => $name ) {
						if ( strtolower( $id ) === strtolower( $carrier ) || strtolower( $name ) === strtolower( $carrier ) ) {
							$slug = $id;
						}
					}
					$params = [ 'tracking_number' => $num, 'carrier' => $slug, 'carrier_name' => $slug ? $carriers[ $slug ] : $carrier ];
					$label  = $label ?: 'Add tracking ' . $num;
				}
				break;
			case 'refund_suggestion':
				$amt = self::money( $p['amount'] ?? null );
				if ( null !== $amt && (float) $amt > 0 ) {
					if ( (float) $amt > $remaining ) {
						$warnings[] = 'The suggested refund was capped at the refundable amount.';
						$amt        = wc_format_decimal( $remaining, wc_get_price_decimals() );
					}
					if ( (float) $amt > 0 ) {
						$params = [ 'amount' => $amt, 'reason' => sanitize_text_field( (string) ( $p['reason'] ?? '' ) ) ];
						$label  = $label ?: 'Review refund';
					}
				}
				break;
		}

		if ( null === $params ) {
			return null;
		}
		return [ 'type' => $type, 'label' => $label, 'params' => $params ];
	}
}
