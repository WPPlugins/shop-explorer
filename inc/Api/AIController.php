<?php
/**
 * AI Integration Controller
 *
 * Handles AI provider configuration, multiple API keys per provider with rotation
 * and automatic failover, live model lists, connection testing, and content
 * generation for products and orders inside Shop Explorer.
 *
 * Storage:
 *  - shopex_ai_settings   enabled, provider, model, temperature, max_tokens, rotation,
 *                         keys => [ provider => [ {id, key, label, tags[], enabled, created} ] ]
 *                         (a legacy single 'api_key' is migrated into keys[provider] as "Default").
 *  - shopex_ai_key_state  [ key_id => {status, last_error, last_used, cooldown_until,
 *                         success_count, fail_count, fail_streak} ] (not autoloaded; written on change).
 *  - shopex_ai_models_{provider} transient, 12h: live model list.
 *
 * Full keys never leave the server: responses carry masked keys and opaque ids only.
 *
 * @package ShopExplorer\Api
 * @since 1.1.0
 */

namespace SHOPEXPLORER\Api;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * AI Controller class
 */
class SHOPEX_AIController {

	/**
	 * API namespace
	 */
	const NAMESPACE = 'shop-explorer/v1';

	/**
	 * Option key for AI settings
	 */
	const OPTION_KEY = 'shopex_ai_settings';

	/**
	 * Option key for per-key runtime state (status, cooldowns, counters).
	 */
	const STATE_OPTION = 'shopex_ai_key_state';

	/**
	 * Transient prefix for live model lists.
	 */
	const MODELS_TRANSIENT = 'shopex_ai_models_';

	/**
	 * Escalating cooldowns (seconds) for rate-limited keys without a provider retry hint.
	 */
	const COOLDOWNS = [ 60, 300, 900, 3600 ];

	/**
	 * Available providers, curated models and recommended defaults.
	 * The live list (Load models) is the source of truth; these are fallbacks.
	 */
	private static $providers = [
		'gemini' => [
			'label'         => 'Google Gemini',
			'api_url'       => 'https://generativelanguage.googleapis.com/v1beta/models/{model}:generateContent',
			'default_model' => 'gemini-3.5-flash-lite',
			'live_primary'  => false,
			'models'        => [
				'gemini-3.5-flash-lite'    => 'Gemini 3.5 Flash-Lite (Recommended)',
				'gemini-3.1-flash-lite'    => 'Gemini 3.1 Flash-Lite',
				'gemini-flash-lite-latest' => 'Gemini Flash-Lite (latest alias)',
				'gemini-flash-latest'      => 'Gemini Flash (latest alias)',
			],
		],
		'openai' => [
			'label'         => 'OpenAI',
			'api_url'       => 'https://api.openai.com/v1/chat/completions',
			'default_model' => 'gpt-4o-mini',
			'live_primary'  => true,
			'models'        => [
				'gpt-4o-mini' => 'GPT-4o Mini',
				'gpt-4o'      => 'GPT-4o',
			],
		],
		'claude' => [
			'label'         => 'Anthropic Claude',
			'api_url'       => 'https://api.anthropic.com/v1/messages',
			'default_model' => 'claude-haiku-5-5',
			'live_primary'  => false,
			'models'        => [
				'claude-haiku-5-5'  => 'Claude Haiku 5.5 (Recommended)',
				'claude-sonnet-5-5' => 'Claude Sonnet 5.5',
				'claude-opus-5-5'   => 'Claude Opus 5.5',
			],
		],
		'deepseek' => [
			'label'         => 'DeepSeek',
			'api_url'       => 'https://api.deepseek.com/v1/chat/completions',
			'default_model' => 'deepseek-v4-flash',
			'live_primary'  => false,
			'models'        => [
				'deepseek-v4-flash' => 'DeepSeek V4 Flash (Recommended)',
				'deepseek-v4-pro'   => 'DeepSeek V4 Pro',
			],
		],
		'openrouter' => [
			'label'         => 'OpenRouter (100+ Models)',
			'api_url'       => 'https://openrouter.ai/api/v1/chat/completions',
			'default_model' => 'openrouter/auto',
			'live_primary'  => true,
			'models'        => [
				'openrouter/auto'    => 'Auto (OpenRouter picks a model)',
				'openai/gpt-4o-mini' => 'GPT-4o Mini',
			],
		],
	];

	/**
	 * Known-retired model IDs, per provider: regex => replacement.
	 */
	private static $retired = [
		'gemini'   => [ '/^gemini-(1\.0|1\.5|2\.0|2\.5)-|^gemini-pro(-vision)?$/' => 'gemini-3.5-flash-lite' ],
		'deepseek' => [ '/^deepseek-(chat|reasoner|coder)$/' => 'deepseek-v4-flash' ],
		'claude'   => [ '/^claude-(instant|2\.|3-)/' => 'claude-haiku-5-5' ],
	];

	/**
	 * Register REST routes
	 */
	public function register_routes() {
		$perm = [ $this, 'check_permission' ];
		$id   = '(?P<id>[a-z0-9]{6,32})';

		register_rest_route( self::NAMESPACE, '/ai/providers', [
			'methods'             => 'GET',
			'callback'            => [ $this, 'get_providers' ],
			'permission_callback' => $perm,
		] );

		register_rest_route( self::NAMESPACE, '/ai/settings', [
			[
				'methods'             => 'GET',
				'callback'            => [ $this, 'get_settings' ],
				'permission_callback' => $perm,
			],
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'save_settings' ],
				'permission_callback' => $perm,
			],
		] );

		register_rest_route( self::NAMESPACE, '/ai/models', [
			'methods'             => 'GET',
			'callback'            => [ $this, 'get_models' ],
			'permission_callback' => $perm,
		] );

		register_rest_route( self::NAMESPACE, '/ai/keys', [
			'methods'             => 'POST',
			'callback'            => [ $this, 'add_key' ],
			'permission_callback' => $perm,
		] );

		register_rest_route( self::NAMESPACE, '/ai/keys/test-all', [
			'methods'             => 'POST',
			'callback'            => [ $this, 'test_all_keys' ],
			'permission_callback' => $perm,
		] );

		register_rest_route( self::NAMESPACE, '/ai/key-order', [
			'methods'             => 'POST',
			'callback'            => [ $this, 'order_keys' ],
			'permission_callback' => $perm,
		] );

		register_rest_route( self::NAMESPACE, '/ai/keys/' . $id, [
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'update_key' ],
				'permission_callback' => $perm,
			],
			[
				'methods'             => 'DELETE',
				'callback'            => [ $this, 'delete_key' ],
				'permission_callback' => $perm,
			],
		] );

		register_rest_route( self::NAMESPACE, '/ai/keys/' . $id . '/test', [
			'methods'             => 'POST',
			'callback'            => [ $this, 'test_key' ],
			'permission_callback' => $perm,
		] );

		// Test connection (rotation, or a freshly typed key).
		register_rest_route( self::NAMESPACE, '/ai/test', [
			'methods'             => 'POST',
			'callback'            => [ $this, 'test_connection' ],
			'permission_callback' => $perm,
		] );

		// Generate content (product / order)
		register_rest_route( self::NAMESPACE, '/ai/generate', [
			'methods'             => 'POST',
			'callback'            => [ $this, 'generate_content' ],
			'permission_callback' => $perm,
		] );

		// Revenue analysis
		register_rest_route( self::NAMESPACE, '/ai/analyze-revenue', [
			'methods'             => 'POST',
			'callback'            => [ $this, 'analyze_revenue' ],
			'permission_callback' => $perm,
		] );
	}

	/**
	 * Permission check
	 */
	public function check_permission() {
		return current_user_can( 'manage_woocommerce' ) || current_user_can( 'manage_options' );
	}

	/**
	 * Return available providers and their models
	 */
	public function get_providers( $request ) {
		return new \WP_REST_Response( [
			'success'   => true,
			'providers' => self::$providers,
		], 200 );
	}

	// -------------------------------------------------------------------------
	// Settings storage, migration and key state
	// -------------------------------------------------------------------------

	/**
	 * Default settings
	 */
	private static function default_settings(): array {
		return [
			'enabled'     => false,
			'provider'    => 'gemini',
			'api_key'     => '',
			'model'       => 'gemini-3.5-flash-lite',
			'temperature' => 0.7,
			'max_tokens'  => 1000,
			'rotation'    => 'failover',
			'keys'        => [],
		];
	}

	/**
	 * Load settings, migrating the legacy single key and retired model IDs (persisted once).
	 */
	public static function load_settings(): array {
		$raw   = get_option( self::OPTION_KEY, [] );
		$raw   = is_array( $raw ) ? $raw : [];
		$s     = array_merge( self::default_settings(), $raw );
		$dirty = false;

		if ( ! is_array( $s['keys'] ) ) {
			$s['keys'] = [];
		}
		if ( ! isset( self::$providers[ $s['provider'] ] ) ) {
			$s['provider'] = 'gemini';
		}

		// Legacy: one key in 'api_key' for the saved provider becomes key #1 "Default".
		if ( empty( $s['keys_migrated'] ) ) {
			$legacy = trim( (string) ( $s['api_key'] ?? '' ) );
			if ( '' !== $legacy && empty( $s['keys'][ $s['provider'] ] ) ) {
				$s['keys'][ $s['provider'] ] = [ self::new_key_entry( $legacy, 'Default' ) ];
			}
			$s['keys_migrated'] = true;
			$dirty              = true;
		}

		$model = self::migrate_model( $s['provider'], (string) $s['model'] );
		if ( $model !== $s['model'] ) {
			$s['model'] = $model;
			$dirty      = true;
		}

		if ( ! in_array( $s['rotation'], [ 'failover', 'round_robin' ], true ) ) {
			$s['rotation'] = 'failover';
		}

		if ( $dirty && ! empty( $raw ) ) {
			update_option( self::OPTION_KEY, $s );
		}
		return $s;
	}

	/**
	 * Map known-retired model IDs to the provider's current default.
	 */
	private static function migrate_model( string $provider, string $model ): string {
		if ( '' === $model ) {
			return self::$providers[ $provider ]['default_model'] ?? '';
		}
		foreach ( self::$retired[ $provider ] ?? [] as $re => $replacement ) {
			if ( preg_match( $re, $model ) ) {
				return $replacement;
			}
		}
		return $model;
	}

	/**
	 * A new stored key entry.
	 */
	private static function new_key_entry( string $key, string $label, array $tags = [] ): array {
		return [
			'id'      => 'k' . strtolower( wp_generate_password( 11, false, false ) ),
			'key'     => $key,
			'label'   => '' !== $label ? $label : 'Key',
			'tags'    => $tags,
			'enabled' => true,
			'created' => time(),
		];
	}

	/**
	 * Masked form of a key: bullets + last 4 characters.
	 */
	private static function mask( string $key ): string {
		return '••••' . ( strlen( $key ) >= 12 ? substr( $key, -4 ) : '' );
	}

	/**
	 * Clean a list of tags.
	 */
	private static function clean_tags( $tags ): array {
		$out = [];
		foreach ( (array) $tags as $t ) {
			$t = trim( sanitize_text_field( (string) $t ) );
			if ( '' !== $t && ! in_array( $t, $out, true ) ) {
				$out[] = mb_substr( $t, 0, 40 );
			}
		}
		return array_slice( $out, 0, 20 );
	}

	/**
	 * Runtime state for all keys.
	 */
	private static function get_state(): array {
		$st = get_option( self::STATE_OPTION, [] );
		return is_array( $st ) ? $st : [];
	}

	/**
	 * Persist runtime state (not autoloaded).
	 */
	private static function save_state( array $state ): void {
		update_option( self::STATE_OPTION, $state, false );
	}

	/**
	 * State of one key, with defaults.
	 */
	private static function key_state( array $state, string $id ): array {
		return array_merge( [
			'status'         => 'active',
			'last_error'     => '',
			'last_used'      => 0,
			'cooldown_until' => 0,
			'success_count'  => 0,
			'fail_count'     => 0,
			'fail_streak'    => 0,
		], is_array( $state[ $id ] ?? null ) ? $state[ $id ] : [] );
	}

	/**
	 * Client-safe view of a key (never the full key).
	 */
	private static function public_key( array $k, array $state, int $now ): array {
		$st     = self::key_state( $state, $k['id'] );
		$status = $st['status'];
		if ( empty( $k['enabled'] ) ) {
			$status = 'disabled';
		} elseif ( 'rate_limited' === $status && (int) $st['cooldown_until'] <= $now ) {
			$status = 'active';
		}
		return [
			'id'             => $k['id'],
			'label'          => (string) ( $k['label'] ?? '' ),
			'tags'           => array_values( (array) ( $k['tags'] ?? [] ) ),
			'enabled'        => ! empty( $k['enabled'] ),
			'masked'         => self::mask( (string) $k['key'] ),
			'status'         => $status,
			'last_error'     => (string) $st['last_error'],
			'last_used'      => (int) $st['last_used'],
			'cooldown_until' => (int) $st['cooldown_until'],
			'success_count'  => (int) $st['success_count'],
			'fail_count'     => (int) $st['fail_count'],
			'created'        => (int) ( $k['created'] ?? 0 ),
		];
	}

	/**
	 * Client-safe list of a provider's keys.
	 */
	private static function public_keys( array $settings, string $provider ): array {
		$state = self::get_state();
		$now   = time();
		$out   = [];
		foreach ( $settings['keys'][ $provider ] ?? [] as $k ) {
			$out[] = self::public_key( $k, $state, $now );
		}
		return $out;
	}

	/**
	 * Find a key by id across providers. Returns [ provider, index ] or null.
	 */
	private static function find_key( array $settings, string $id ): ?array {
		foreach ( $settings['keys'] as $provider => $list ) {
			foreach ( (array) $list as $i => $k ) {
				if ( ( $k['id'] ?? '' ) === $id ) {
					return [ $provider, $i ];
				}
			}
		}
		return null;
	}

	/**
	 * Sanitize a model ID typed by the user.
	 */
	private static function clean_model( $model ): string {
		$model = trim( (string) $model );
		return preg_match( '#^[A-Za-z0-9._:/@+-]{1,200}$#', $model ) ? $model : '';
	}

	// -------------------------------------------------------------------------
	// REST: settings
	// -------------------------------------------------------------------------

	/**
	 * Get saved AI settings (keys masked).
	 */
	public function get_settings( $request ) {
		$s    = self::load_settings();
		$keys = [];
		foreach ( array_keys( self::$providers ) as $p ) {
			$keys[ $p ] = self::public_keys( $s, $p );
		}
		$first = $s['keys'][ $s['provider'] ][0]['key'] ?? '';

		return new \WP_REST_Response( [
			'success'  => true,
			'now'      => time(),
			'settings' => [
				'enabled'        => (bool) $s['enabled'],
				'provider'       => $s['provider'],
				'model'          => $s['model'],
				'temperature'    => (float) $s['temperature'],
				'max_tokens'     => (int) $s['max_tokens'],
				'rotation'       => $s['rotation'],
				'keys'           => $keys,
				'api_key_masked' => '' !== $first ? self::mask( $first ) : '',
			],
		], 200 );
	}

	/**
	 * Save AI settings
	 */
	public function save_settings( $request ) {
		$body = (array) $request->get_json_params();
		$s    = self::load_settings();

		if ( isset( $body['provider'] ) && isset( self::$providers[ $body['provider'] ] ) ) {
			$s['provider'] = $body['provider'];
		}
		if ( isset( $body['model'] ) ) {
			$model = self::clean_model( $body['model'] );
			if ( '' === $model ) {
				return new \WP_REST_Response( [ 'success' => false, 'message' => 'Model ID can only contain letters, numbers and . _ : / @ + -' ], 400 );
			}
			$s['model'] = $model;
		}
		if ( isset( $body['temperature'] ) ) {
			$s['temperature'] = min( 2, max( 0, (float) $body['temperature'] ) );
		}
		if ( isset( $body['max_tokens'] ) ) {
			$s['max_tokens'] = min( 64000, max( 16, (int) $body['max_tokens'] ) );
		}
		if ( isset( $body['enabled'] ) ) {
			$s['enabled'] = (bool) $body['enabled'];
		}
		if ( isset( $body['rotation'] ) && in_array( $body['rotation'], [ 'failover', 'round_robin' ], true ) && self::pro_enabled() ) {
			$s['rotation'] = $body['rotation'];
		}

		// Backward compatible: a raw api_key in the body is added as a new key.
		if ( ! empty( $body['api_key'] ) && false === strpos( (string) $body['api_key'], '•' ) ) {
			$key = trim( sanitize_text_field( (string) $body['api_key'] ) );
			$dup = false;
			foreach ( $s['keys'][ $s['provider'] ] ?? [] as $k ) {
				$dup = $dup || $k['key'] === $key;
			}
			if ( ! $dup ) {
				$s['keys'][ $s['provider'] ][] = self::new_key_entry( $key, 'Key ' . ( count( $s['keys'][ $s['provider'] ] ?? [] ) + 1 ) );
			}
		}

		update_option( self::OPTION_KEY, $s );

		return new \WP_REST_Response( [ 'success' => true, 'message' => 'AI settings saved.' ], 200 );
	}

	// -------------------------------------------------------------------------
	// REST: keys
	// -------------------------------------------------------------------------

	/**
	 * Standard keys response for a provider.
	 */
	private static function keys_response( array $settings, string $provider, array $extra = [] ): \WP_REST_Response {
		return new \WP_REST_Response( array_merge( [
			'success'  => true,
			'provider' => $provider,
			'now'      => time(),
			'keys'     => self::public_keys( $settings, $provider ),
		], $extra ), 200 );
	}

	/**
	 * Multiple keys and key rotation are Pro features.
	 *
	 * @return bool
	 */
	private static function pro_enabled(): bool {
		return class_exists( '\SHOPEXPLORER\Core\SHOPEX_SettingsRegistry' )
			&& \SHOPEXPLORER\Core\SHOPEX_SettingsRegistry::pro_unlocked();
	}

	/**
	 * Add a key: { provider, key, label, tags[] }.
	 */
	public function add_key( $request ) {
		$body     = (array) $request->get_json_params();
		$s        = self::load_settings();
		$provider = (string) ( $body['provider'] ?? $s['provider'] );
		if ( ! isset( self::$providers[ $provider ] ) ) {
			return new \WP_REST_Response( [ 'success' => false, 'message' => 'Unknown provider.' ], 400 );
		}
		$key = trim( sanitize_text_field( (string) ( $body['key'] ?? '' ) ) );
		if ( strlen( $key ) < 8 || false !== strpos( $key, '•' ) || preg_match( '/\s/', $key ) ) {
			return new \WP_REST_Response( [ 'success' => false, 'message' => 'Paste a complete API key.' ], 400 );
		}
		foreach ( $s['keys'][ $provider ] ?? [] as $k ) {
			if ( $k['key'] === $key ) {
				return new \WP_REST_Response( [ 'success' => false, 'message' => 'This key is already saved as "' . $k['label'] . '".' ], 400 );
			}
		}
		$count = count( $s['keys'][ $provider ] ?? [] );
		// Free: one key per provider. Multiple keys + rotation are Pro.
		if ( $count >= 1 && ! self::pro_enabled() ) {
			return new \WP_REST_Response( [ 'success' => false, 'code' => 'pro_required', 'message' => 'Adding more than one API key is a Pro feature.' ], 403 );
		}
		$label = mb_substr( trim( sanitize_text_field( (string) ( $body['label'] ?? '' ) ) ), 0, 60 );
		$entry = self::new_key_entry( $key, '' !== $label ? $label : ( 0 === $count ? 'Default' : 'Key ' . ( $count + 1 ) ), self::clean_tags( $body['tags'] ?? [] ) );

		$s['keys'][ $provider ][] = $entry;
		update_option( self::OPTION_KEY, $s );

		return self::keys_response( $s, $provider, [ 'id' => $entry['id'] ] );
	}

	/**
	 * Update a key's label, tags or enabled flag.
	 */
	public function update_key( $request ) {
		$body = (array) $request->get_json_params();
		$s    = self::load_settings();
		$loc  = self::find_key( $s, (string) $request['id'] );
		if ( ! $loc ) {
			return new \WP_REST_Response( [ 'success' => false, 'message' => 'Key not found.' ], 404 );
		}
		[ $provider, $i ] = $loc;
		$k = &$s['keys'][ $provider ][ $i ];
		if ( isset( $body['label'] ) ) {
			$label      = mb_substr( trim( sanitize_text_field( (string) $body['label'] ) ), 0, 60 );
			$k['label'] = '' !== $label ? $label : 'Key';
		}
		if ( isset( $body['tags'] ) ) {
			$k['tags'] = self::clean_tags( $body['tags'] );
		}
		if ( isset( $body['enabled'] ) ) {
			$k['enabled'] = (bool) $body['enabled'];
		}
		unset( $k );
		update_option( self::OPTION_KEY, $s );

		return self::keys_response( $s, $provider );
	}

	/**
	 * Delete a key.
	 */
	public function delete_key( $request ) {
		$s   = self::load_settings();
		$id  = (string) $request['id'];
		$loc = self::find_key( $s, $id );
		if ( ! $loc ) {
			return new \WP_REST_Response( [ 'success' => false, 'message' => 'Key not found.' ], 404 );
		}
		[ $provider, $i ] = $loc;
		if ( ( $s['api_key'] ?? '' ) === $s['keys'][ $provider ][ $i ]['key'] ) {
			$s['api_key'] = ''; // Legacy copy goes with it.
		}
		array_splice( $s['keys'][ $provider ], $i, 1 );
		update_option( self::OPTION_KEY, $s );

		$state = self::get_state();
		if ( isset( $state[ $id ] ) ) {
			unset( $state[ $id ] );
			self::save_state( $state );
		}
		return self::keys_response( $s, $provider );
	}

	/**
	 * Set key order: { provider, order: [ids] }.
	 */
	public function order_keys( $request ) {
		$body     = (array) $request->get_json_params();
		$s        = self::load_settings();
		$provider = (string) ( $body['provider'] ?? '' );
		if ( ! isset( self::$providers[ $provider ] ) ) {
			return new \WP_REST_Response( [ 'success' => false, 'message' => 'Unknown provider.' ], 400 );
		}
		$order = array_map( 'strval', (array) ( $body['order'] ?? [] ) );
		$list  = $s['keys'][ $provider ] ?? [];
		usort( $list, function ( $a, $b ) use ( $order ) {
			$ia = array_search( $a['id'], $order, true );
			$ib = array_search( $b['id'], $order, true );
			return ( false === $ia ? PHP_INT_MAX : $ia ) <=> ( false === $ib ? PHP_INT_MAX : $ib );
		} );
		$s['keys'][ $provider ] = $list;
		update_option( self::OPTION_KEY, $s );
		return self::keys_response( $s, $provider );
	}

	/**
	 * Ping one key and record the outcome. Returns [ success, kind, message ].
	 */
	private function ping_key( string $provider, array $k, string $model, array &$state ): array {
		$res  = $this->call_with_key( $provider, $k, $model, [
			[ 'role' => 'user', 'content' => 'Reply with exactly: "Connection successful"' ],
		], 0.1, 64, 30 );
		$kind = self::classify( $res );
		self::apply_outcome( $state, $k['id'], $kind, $res, time(), true );

		switch ( $kind ) {
			case 'ok':
				$msg = 'Works. Provider replied: ' . mb_substr( trim( (string) $res['text'] ), 0, 80 );
				break;
			case 'rate_limited':
				$st  = self::key_state( $state, $k['id'] );
				$msg = 'Rate limited, rests until ' . wp_date( get_option( 'time_format' ), (int) $st['cooldown_until'] ) . '. ' . $res['error'];
				break;
			case 'invalid':
				$msg = 'Invalid key: ' . $res['error'];
				break;
			case 'model':
				$msg = self::model_error_message( $provider, $model, (string) $res['error'] );
				break;
			default:
				$msg = 'Error: ' . $res['error'];
		}
		return [ 'ok' === $kind, $kind, $msg ];
	}

	/**
	 * Test one key: { model? }.
	 */
	public function test_key( $request ) {
		$body = (array) $request->get_json_params();
		$s    = self::load_settings();
		$loc  = self::find_key( $s, (string) $request['id'] );
		if ( ! $loc ) {
			return new \WP_REST_Response( [ 'success' => false, 'message' => 'Key not found.' ], 404 );
		}
		[ $provider, $i ] = $loc;
		$model = self::clean_model( $body['model'] ?? '' );
		if ( '' === $model ) {
			$model = $provider === $s['provider'] ? $s['model'] : self::$providers[ $provider ]['default_model'];
		}

		$state                  = self::get_state();
		[ $ok, $kind, $message ] = $this->ping_key( $provider, $s['keys'][ $provider ][ $i ], $model, $state );
		self::save_state( $state );

		return self::keys_response( $s, $provider, [
			'result' => [ 'id' => $s['keys'][ $provider ][ $i ]['id'], 'success' => $ok, 'kind' => $kind, 'message' => $message ],
		] );
	}

	/**
	 * Test every enabled key of a provider: { provider, model? }.
	 */
	public function test_all_keys( $request ) {
		$body     = (array) $request->get_json_params();
		$s        = self::load_settings();
		$provider = (string) ( $body['provider'] ?? $s['provider'] );
		if ( ! isset( self::$providers[ $provider ] ) ) {
			return new \WP_REST_Response( [ 'success' => false, 'message' => 'Unknown provider.' ], 400 );
		}
		$model = self::clean_model( $body['model'] ?? '' );
		if ( '' === $model ) {
			$model = $provider === $s['provider'] ? $s['model'] : self::$providers[ $provider ]['default_model'];
		}

		$state   = self::get_state();
		$results = [];
		$active  = 0;
		$keys    = $s['keys'][ $provider ] ?? [];
		foreach ( $keys as $k ) {
			if ( empty( $k['enabled'] ) ) {
				$results[] = [ 'id' => $k['id'], 'success' => false, 'kind' => 'disabled', 'message' => 'Disabled, not tested.' ];
				continue;
			}
			[ $ok, $kind, $message ] = $this->ping_key( $provider, $k, $model, $state );
			$active                 += $ok ? 1 : 0;
			$results[]               = [ 'id' => $k['id'], 'success' => $ok, 'kind' => $kind, 'message' => $message ];
		}
		self::save_state( $state );

		return self::keys_response( $s, $provider, [
			'results' => $results,
			'summary' => sprintf( '%d of %d %s active', $active, count( $keys ), 1 === count( $keys ) ? 'key' : 'keys' ),
			'active'  => $active,
			'total'   => count( $keys ),
		] );
	}

	// -------------------------------------------------------------------------
	// REST: live models
	// -------------------------------------------------------------------------

	/**
	 * GET /ai/models?provider=x&refresh=1 — cached list, or fetch live with a saved key.
	 */
	public function get_models( $request ) {
		$s        = self::load_settings();
		$provider = (string) ( $request->get_param( 'provider' ) ?: $s['provider'] );
		if ( ! isset( self::$providers[ $provider ] ) ) {
			return new \WP_REST_Response( [ 'success' => false, 'message' => 'Unknown provider.' ], 400 );
		}
		$cached = get_transient( self::MODELS_TRANSIENT . $provider );

		if ( ! $request->get_param( 'refresh' ) ) {
			return new \WP_REST_Response( [
				'success'    => true,
				'provider'   => $provider,
				'models'     => is_array( $cached ) ? $cached['models'] : [],
				'fetched_at' => is_array( $cached ) ? (int) $cached['fetched_at'] : 0,
			], 200 );
		}

		$keys = self::candidates( $s['keys'][ $provider ] ?? [], self::get_state(), 'failover', time() );
		if ( empty( $keys ) && 'openrouter' === $provider ) {
			$keys = [ [ 'id' => '', 'key' => '' ] ]; // Public list.
		}
		if ( empty( $keys ) ) {
			return new \WP_REST_Response( [ 'success' => false, 'message' => 'Add a working API key first, then load models.' ], 200 );
		}

		$error = '';
		foreach ( $keys as $k ) {
			$res = $this->fetch_models( $provider, (string) $k['key'] );
			if ( $res['success'] ) {
				$data = [ 'models' => $res['models'], 'fetched_at' => time() ];
				set_transient( self::MODELS_TRANSIENT . $provider, $data, 12 * HOUR_IN_SECONDS );
				return new \WP_REST_Response( array_merge( [ 'success' => true, 'provider' => $provider ], $data ), 200 );
			}
			$error = self::scrub( (string) $res['error'], (string) $k['key'] );
		}
		return new \WP_REST_Response( [ 'success' => false, 'message' => 'Could not load models: ' . $error ], 200 );
	}

	/**
	 * Fetch and filter a provider's live model list.
	 *
	 * @return array{success:bool,models?:array,error?:string}
	 */
	private function fetch_models( string $provider, string $key ): array {
		$headers = [];
		switch ( $provider ) {
			case 'gemini':
				$url     = 'https://generativelanguage.googleapis.com/v1beta/models?pageSize=1000';
				$headers = [ 'x-goog-api-key' => $key ];
				break;
			case 'claude':
				$url     = 'https://api.anthropic.com/v1/models?limit=1000';
				$headers = [ 'x-api-key' => $key, 'anthropic-version' => '2023-06-01' ];
				break;
			case 'deepseek':
				$url     = 'https://api.deepseek.com/models';
				$headers = [ 'Authorization' => 'Bearer ' . $key ];
				break;
			case 'openrouter':
				$url     = 'https://openrouter.ai/api/v1/models';
				$headers = '' !== $key ? [ 'Authorization' => 'Bearer ' . $key ] : [];
				break;
			default:
				$url     = 'https://api.openai.com/v1/models';
				$headers = [ 'Authorization' => 'Bearer ' . $key ];
		}

		$response = wp_remote_get( $url, [ 'timeout' => 20, 'headers' => $headers ] );
		if ( is_wp_error( $response ) ) {
			return [ 'success' => false, 'error' => $response->get_error_message() ];
		}
		$code    = (int) wp_remote_retrieve_response_code( $response );
		$decoded = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( $code >= 400 || ! is_array( $decoded ) ) {
			$fail = self::http_fail( $response, is_array( $decoded ) ? $decoded : [], 'Unexpected response.' );
			return [ 'success' => false, 'error' => $fail['error'] ];
		}

		$models = [];
		if ( 'gemini' === $provider ) {
			foreach ( (array) ( $decoded['models'] ?? [] ) as $m ) {
				$id = preg_replace( '#^models/#', '', (string) ( $m['name'] ?? '' ) );
				if ( '' === $id || ! in_array( 'generateContent', (array) ( $m['supportedGenerationMethods'] ?? [] ), true ) ) {
					continue;
				}
				if ( preg_match( '/embed|tts|image|imagen|veo|aqa|audio|live|robotics|computer-use|learnlm|transcribe|lyria|banana|deep-research|antigravity|customtools/i', $id ) ) {
					continue;
				}
				$models[] = [ 'id' => $id, 'label' => (string) ( $m['displayName'] ?? $id ) ];
			}
		} else {
			foreach ( (array) ( $decoded['data'] ?? [] ) as $m ) {
				$id = (string) ( $m['id'] ?? '' );
				if ( '' === $id ) {
					continue;
				}
				if ( 'openai' === $provider && ( ! preg_match( '/^(gpt-|o\d|chatgpt-)/', $id ) || preg_match( '/audio|realtime|tts|transcribe|image|search|embedding|instruct|whisper|dall-e|moderation/', $id ) ) ) {
					continue;
				}
				$models[] = [ 'id' => $id, 'label' => (string) ( $m['display_name'] ?? $m['name'] ?? $id ) ];
			}
		}
		usort( $models, fn( $a, $b ) => strcmp( $a['id'], $b['id'] ) );

		return [ 'success' => true, 'models' => $models ];
	}

	// -------------------------------------------------------------------------
	// REST: test + generate
	// -------------------------------------------------------------------------

	/**
	 * Test the configured AI connection (through rotation), or a freshly typed key.
	 */
	public function test_connection( $request ) {
		$body     = (array) $request->get_json_params();
		$s        = self::load_settings();
		$provider = isset( self::$providers[ $body['provider'] ?? '' ] ) ? $body['provider'] : $s['provider'];
		$model    = self::clean_model( $body['model'] ?? '' );
		$model    = '' !== $model ? $model : $s['model'];
		$messages = [ [ 'role' => 'user', 'content' => 'Reply with exactly: "Connection successful"' ] ];

		if ( ! empty( $body['api_key'] ) && false === strpos( (string) $body['api_key'], '•' ) ) {
			$key    = trim( sanitize_text_field( (string) $body['api_key'] ) );
			$result = $this->call_provider( $provider, $key, $model, $messages, 0.1, 64, 30 );
			if ( empty( $result['success'] ) ) {
				$result['error'] = self::scrub( (string) $result['error'], $key );
				if ( 'model' === self::classify( $result ) ) {
					$result['error']           = self::model_error_message( $provider, $model, $result['error'] );
					$result['code_name']       = 'model_unavailable';
					$result['suggested_model'] = self::$providers[ $provider ]['default_model'];
				}
			}
		} else {
			$s['provider'] = $provider;
			$result        = $this->run( $s, $messages, 0.1, 64, 30, $model );
		}

		if ( ! empty( $result['success'] ) ) {
			return new \WP_REST_Response( [
				'success' => true,
				'message' => 'Connection successful! Provider responded: ' . wp_strip_all_tags( mb_substr( (string) $result['text'], 0, 120 ) ),
			], 200 );
		}

		return new \WP_REST_Response( [
			'success'         => false,
			'message'         => 'Connection failed: ' . wp_strip_all_tags( (string) $result['error'] ),
			'code'            => $result['code_name'] ?? '',
			'suggested_model' => $result['suggested_model'] ?? '',
		], 200 );
	}

	/**
	 * Generate AI content for product or order
	 */
	public function generate_content( $request ) {
		$body     = $request->get_json_params();
		$settings = self::load_settings();

		if ( empty( $settings['enabled'] ) ) {
			return new \WP_REST_Response( [ 'success' => false, 'message' => 'AI integration is disabled.' ], 400 );
		}
		if ( ! self::has_keys( $settings ) ) {
			return new \WP_REST_Response( [ 'success' => false, 'message' => 'AI API key not configured.' ], 400 );
		}

		$type   = sanitize_text_field( $body['type']   ?? 'product' ); // product | order
		$prompt = sanitize_textarea_field( $body['prompt'] ?? '' );
		$context = $body['context'] ?? [];

		if ( empty( $prompt ) ) {
			return new \WP_REST_Response( [ 'success' => false, 'message' => 'Prompt is required.' ], 400 );
		}

		$system_prompt = $this->build_system_prompt( $type, $context );

		// If current field values are provided, append them so AI knows what's already filled
		if ( ! empty( $context['current'] ) && is_array( $context['current'] ) ) {
			$filled = [];
			foreach ( $context['current'] as $key => $val ) {
				if ( $val !== '' && $val !== null && $val !== false && $val !== '0' ) {
					$filled[] = $key . '=' . ( is_bool( $val ) ? ( $val ? 'true' : 'false' ) : $val );
				}
			}
			if ( ! empty( $filled ) ) {
				$system_prompt .= ' Current product already has these values set: ' . implode( ', ', $filled ) . '. Do NOT change these unless the user explicitly asks to.';
			}
		}

		$messages = [
			[ 'role' => 'system', 'content' => $system_prompt ],
			[ 'role' => 'user',   'content' => $prompt ],
		];

		$result = $this->run(
			$settings,
			$messages,
			(float) ( $settings['temperature'] ?? 0.7 ),
			(int)   ( $settings['max_tokens']   ?? 1000 ),
			30
		);

		if ( $result['success'] ) {
			$text = trim( $result['text'] );

			// Strip markdown code fences (```json ... ``` or ``` ... ```)
			$clean = preg_replace( '/^```(?:json)?\s*/i', '', $text );
			$clean = preg_replace( '/\s*```\s*$/i', '', trim( $clean ) );
			$clean = trim( $clean );

			// Attempt JSON decode
			$parsed = null;
			if ( str_starts_with( $clean, '{' ) || str_starts_with( $clean, '[' ) ) {
				$parsed = json_decode( $clean, true );
			}

			return new \WP_REST_Response( [
				'success' => true,
				'text'    => $text,
				'data'    => $parsed,
			], 200 );
		}

		return new \WP_REST_Response( [
			'success' => false,
			'message' => 'Generation failed: ' . wp_strip_all_tags( (string) $result['error'] ),
		], 200 );
	}

	// -------------------------------------------------------------------------
	// Private helpers
	// -------------------------------------------------------------------------

	/**
	 * Build a system prompt based on content type
	 */
	private function build_system_prompt( string $type, array $context ): string {
		if ( $type === 'product' ) {
			$product_type = $context['type'] ?? 'simple';
			$is_virtual   = ! empty( $context['virtual'] );

			$price_note  = $product_type === 'variable'
				? 'Do NOT include "regular_price" or "sale_price" (prices are set per variation). '
				: '';
			$weight_note = $is_virtual
				? 'Do NOT include "weight" (virtual product). '
				: '';

			return 'You are a WooCommerce product content expert. '
				. 'Your job is to return ONLY the fields the user explicitly asks to create or update. '
				. 'CRITICAL RULE: If the user does NOT mention a field, do NOT include it in the JSON. '
				. 'For example: if the user says "add sale price $39.99", return ONLY {"sale_price": 39.99}. '
				. 'If the user says "set stock to 50", return ONLY {"stock_quantity": 50, "manage_stock": true}. '
				. 'If the user says "generate a product about X", return all relevant fields for a new product. '
				. 'Available fields you MAY include (only when relevant): '
				. '"name" (string), '
				. '"short_description" (string, plain text), '
				. '"description" (string, plain text), '
				. '"regular_price" (number), '
				. '"sale_price" (number), '
				. '"sku" (string), '
				. '"stock_quantity" (integer), '
				. '"manage_stock" (boolean), '
				. '"weight" (string in kg), '
				. '"virtual" (boolean), '
				. '"downloadable" (boolean), '
				. '"tags" (array of strings), '
				. '"categories" (array of strings). '
				. $price_note
				. $weight_note
				. 'Product type: ' . $product_type . '. '
				. 'Return ONLY a raw JSON object with the relevant fields. No markdown, no code fences, no explanation.';
		}

		if ( $type === 'order_note' ) {
			return 'You are a WooCommerce store assistant. '
				. 'Generate a professional, friendly customer-facing order message. '
				. 'Return ONLY a raw JSON object: {"customer_note": "your message here"}. '
				. 'No markdown, no code fences, no extra text.';
		}

		return 'You are a helpful WooCommerce store assistant. Answer concisely and professionally.';
	}


	/**
	 * Generic completion with the saved provider/model, through key rotation.
	 * No permission check: callers must check capabilities.
	 *
	 * @param array $messages [ [ 'role' => 'system|user|assistant', 'content' => string ], ... ].
	 * @param array $opts     max_tokens (int), temperature (float, default 0.4), timeout (int, default 45).
	 * @return array{success:bool,text:string,error:string,provider:string,model:string}
	 */
	public static function complete( array $messages, array $opts = [] ): array {
		$self     = new self();
		$settings = self::load_settings();
		$provider = (string) $settings['provider'];
		$model    = (string) $settings['model'];
		$out      = [
			'success'  => false,
			'text'     => '',
			'error'    => '',
			'provider' => $provider,
			'model'    => $model,
		];

		if ( empty( $settings['enabled'] ) ) {
			$out['error'] = 'AI integration is disabled.';
			return $out;
		}
		if ( ! self::has_keys( $settings ) ) {
			$out['error'] = 'AI API key not configured.';
			return $out;
		}

		$max_tokens  = isset( $opts['max_tokens'] ) ? (int) $opts['max_tokens'] : (int) ( $settings['max_tokens'] ?? 1000 );
		$max_tokens  = $max_tokens > 0 ? $max_tokens : 1000;
		$temperature = isset( $opts['temperature'] ) ? (float) $opts['temperature'] : 0.4;
		$timeout     = isset( $opts['timeout'] ) ? max( 5, (int) $opts['timeout'] ) : 45;

		$result = $self->run( $settings, $messages, $temperature, $max_tokens, $timeout );

		if ( ! empty( $result['success'] ) ) {
			$out['success'] = true;
			$out['text']    = (string) $result['text'];
		} else {
			$out['error'] = (string) ( $result['error'] ?? 'AI request failed.' );
		}
		return $out;
	}

	/**
	 * Whether the provider in $settings has at least one enabled key.
	 */
	private static function has_keys( array $settings ): bool {
		foreach ( $settings['keys'][ $settings['provider'] ] ?? [] as $k ) {
			if ( ! empty( $k['enabled'] ) && '' !== (string) ( $k['key'] ?? '' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether any API key is saved (for setup checklists).
	 */
	public static function has_any_key(): bool {
		return self::has_keys( self::load_settings() );
	}

	/**
	 * Whether AI is enabled and an API key is saved.
	 */
	public static function is_configured(): bool {
		$settings = self::load_settings();
		return ! empty( $settings['enabled'] ) && self::has_keys( $settings );
	}

	/**
	 * Human label of the saved provider, e.g. 'Google Gemini'.
	 */
	public static function provider_label(): string {
		$settings = get_option( self::OPTION_KEY, [] );
		$provider = is_array( $settings ) ? (string) ( $settings['provider'] ?? 'gemini' ) : 'gemini';
		return isset( self::$providers[ $provider ] ) ? self::$providers[ $provider ]['label'] : $provider;
	}

	// -------------------------------------------------------------------------
	// Rotation and failover
	// -------------------------------------------------------------------------

	/**
	 * Usable keys in the order to try: enabled, not invalid, not cooling down.
	 * Failover keeps list order; round robin puts the least recently used first.
	 */
	private static function candidates( array $keys, array $state, string $rotation, int $now ): array {
		$out = [];
		foreach ( array_values( $keys ) as $i => $k ) {
			if ( empty( $k['enabled'] ) || '' === (string) ( $k['key'] ?? '' ) ) {
				continue;
			}
			$st = self::key_state( $state, $k['id'] );
			if ( 'invalid' === $st['status'] || (int) $st['cooldown_until'] > $now ) {
				continue;
			}
			$out[] = $k + [ '_order' => $i, '_used' => (int) $st['last_used'] ];
		}
		if ( 'round_robin' === $rotation ) {
			usort( $out, fn( $a, $b ) => ( $a['_used'] <=> $b['_used'] ) ?: ( $a['_order'] <=> $b['_order'] ) );
		}
		return $out;
	}

	/**
	 * Run a completion with key selection, failover and state tracking.
	 *
	 * @return array{success:bool,text?:string,error?:string,code_name?:string,suggested_model?:string}
	 */
	private function run( array $settings, array $messages, float $temperature, int $max_tokens, int $timeout, string $model = '' ): array {
		$provider = (string) $settings['provider'];
		$model    = '' !== $model ? $model : (string) $settings['model'];
		$rotation = (string) $settings['rotation'];
		$keys     = $settings['keys'][ $provider ] ?? [];
		if ( ! self::pro_enabled() ) {
			// Free: only the first key, no rotation or automatic switching.
			$rotation = 'failover';
			$keys     = array_slice( $keys, 0, 1 );
		}
		$state    = self::get_state();
		$cands    = self::candidates( $keys, $state, $rotation, time() );

		if ( ! self::has_keys( $settings ) ) {
			return [ 'success' => false, 'error' => 'AI API key not configured.' ];
		}
		if ( empty( $cands ) ) {
			return [ 'success' => false, 'error' => self::no_key_message( $provider, $keys, $state ) ];
		}

		$last      = [ 'success' => false, 'error' => 'AI request failed.' ];
		$last_kind = 'error';
		foreach ( $cands as $k ) {
			$res  = $this->call_with_key( $provider, $k, $model, $messages, $temperature, $max_tokens, $timeout );
			$kind = self::classify( $res );
			if ( self::apply_outcome( $state, $k['id'], $kind, $res, time(), false, $rotation ) ) {
				self::save_state( $state );
			}
			if ( 'ok' === $kind ) {
				return $res;
			}
			$last      = $res;
			$last_kind = $kind;
			if ( 'rate_limited' !== $kind && 'invalid' !== $kind ) {
				break; // Model or other errors would repeat with every key.
			}
		}

		if ( 'model' === $last_kind ) {
			return [
				'success'         => false,
				'error'           => self::model_error_message( $provider, $model, (string) $last['error'] ),
				'code_name'       => 'model_unavailable',
				'suggested_model' => self::$providers[ $provider ]['default_model'],
			];
		}
		if ( ( 'rate_limited' === $last_kind || 'invalid' === $last_kind ) && empty( self::candidates( $keys, $state, $rotation, time() ) ) ) {
			return [ 'success' => false, 'error' => self::no_key_message( $provider, $keys, $state ) ];
		}
		return $last;
	}

	/**
	 * Why no key can be used right now, naming the soonest time one rests out.
	 */
	private static function no_key_message( string $provider, array $keys, array $state ): string {
		$label = self::$providers[ $provider ]['label'] ?? $provider;
		$soon  = 0;
		foreach ( $keys as $k ) {
			$st = self::key_state( $state, $k['id'] );
			if ( empty( $k['enabled'] ) || 'invalid' === $st['status'] ) {
				continue;
			}
			$until = (int) $st['cooldown_until'];
			if ( $until > time() && ( 0 === $soon || $until < $soon ) ) {
				$soon = $until;
			}
		}
		if ( $soon ) {
			$mins = max( 1, (int) ceil( ( $soon - time() ) / 60 ) );
			return sprintf(
				'All %s API keys are rate limited. The next one is available at %s (in %d min). Add another key or try again then.',
				$label,
				wp_date( get_option( 'time_format' ), $soon ),
				$mins
			);
		}
		return sprintf( 'No usable %s API key: every enabled key is marked invalid. Fix or re-test the keys in AI settings.', $label );
	}

	/**
	 * Classify a provider result: ok | rate_limited | invalid | model | error.
	 */
	private static function classify( array $res ): string {
		if ( ! empty( $res['success'] ) ) {
			return 'ok';
		}
		$code = (int) ( $res['code'] ?? 0 );
		$text = strtolower( (string) ( $res['error'] ?? '' ) . ' ' . (string) ( $res['status'] ?? '' ) );

		if ( 429 === $code || 529 === $code || preg_match( '/quota|resource[ _]?exhausted|rate[ _-]?limit|too many requests|high demand|overloaded/', $text ) ) {
			return 'rate_limited';
		}
		if ( 401 === $code || 403 === $code || preg_match( '/api[ _]?key[ _]not[ _]valid|invalid[ _]api[ _]?key|invalid x-api-key|incorrect api key|api_key_invalid|authentication|unauthori[sz]ed|permission[ _]denied/', $text ) ) {
			return 'invalid';
		}
		if ( 404 === $code || preg_match( '/not found|no longer available|deprecated|does not exist|unknown model|invalid model|model.{0,40}not supported|decommissioned|retired/', $text ) ) {
			return 'model';
		}
		return 'error';
	}

	/**
	 * Record a call outcome in the key state. Returns true when it should be persisted.
	 */
	private static function apply_outcome( array &$state, string $id, string $kind, array $res, int $now, bool $force = false, string $rotation = 'failover' ): bool {
		$st     = self::key_state( $state, $id );
		$before = $st;
		$error  = mb_substr( (string) ( $res['error'] ?? '' ), 0, 300 );

		switch ( $kind ) {
			case 'ok':
				$st['success_count']++;
				$st['status']         = 'active';
				$st['last_error']     = '';
				$st['cooldown_until'] = 0;
				$st['fail_streak']    = 0;
				$st['last_used']      = $now;
				// Persist only on a state change, for round robin (needs last_used), or at most every 5 min.
				$persist = 'round_robin' === $rotation || 'active' !== $before['status'] || $before['fail_streak'] || $before['cooldown_until']
					|| $now - (int) $before['last_used'] >= 300;
				break;
			case 'rate_limited':
				$st['fail_count']++;
				$st['fail_streak']++;
				$wait = (int) ( $res['retry_after'] ?? 0 );
				if ( $wait <= 0 ) {
					$wait = self::COOLDOWNS[ min( $st['fail_streak'], count( self::COOLDOWNS ) ) - 1 ];
				}
				$st['status']         = 'rate_limited';
				$st['cooldown_until'] = $now + min( max( $wait, 5 ), DAY_IN_SECONDS );
				$st['last_error']     = $error;
				$st['last_used']      = $now;
				$persist              = true;
				break;
			case 'invalid':
				$st['fail_count']++;
				$st['status']         = 'invalid';
				$st['cooldown_until'] = 0;
				$st['last_error']     = $error;
				$persist              = true;
				break;
			case 'model':
				$persist = false; // Not the key's fault.
				break;
			default:
				$st['fail_count']++;
				$st['status']     = 'error';
				$st['last_error'] = $error;
				$persist          = true;
		}
		$state[ $id ] = $st;
		return $force || $persist;
	}

	/**
	 * Call the provider with one stored key. Filter 'shopex_ai_pre_provider_call' can short-circuit
	 * (return a result array) for tests. Errors are scrubbed of the key.
	 */
	private function call_with_key( string $provider, array $k, string $model, array $messages, float $temperature, int $max_tokens, int $timeout ): array {
		$pre = apply_filters( 'shopex_ai_pre_provider_call', null, $provider, (string) $k['id'], $model );
		$res = is_array( $pre ) ? $pre : $this->call_provider( $provider, (string) $k['key'], $model, $messages, $temperature, $max_tokens, $timeout );
		if ( empty( $res['success'] ) ) {
			$res['error'] = self::scrub( (string) ( $res['error'] ?? '' ), (string) $k['key'] );
		}
		return $res;
	}

	/**
	 * Remove a key from a string.
	 */
	private static function scrub( string $text, string $key ): string {
		return '' !== $key ? str_replace( $key, self::mask( $key ), $text ) : $text;
	}

	/**
	 * Message for a missing / retired model, with the recommended default.
	 */
	private static function model_error_message( string $provider, string $model, string $err ): string {
		$def   = self::$providers[ $provider ]['default_model'] ?? '';
		$label = self::$providers[ $provider ]['models'][ $def ] ?? $def;
		$label = trim( str_replace( '(Recommended)', '', $label ) );
		return sprintf(
			'The model "%s" is not available (%s). Switch to the recommended %s (%s), or use Load models to pick a current one.',
			$model,
			self::excerpt( $err ),
			$label,
			$def
		);
	}

	/**
	 * First sentence or two of a provider error, cut at a word boundary.
	 */
	private static function excerpt( string $err ): string {
		$err = trim( preg_replace( '/\s+/', ' ', $err ) );
		if ( preg_match( '/^(.{20,220}?[.!?])(\s|$)/u', $err, $m ) ) {
			$first = $m[1];
			if ( preg_match( '/^(.{20,220}?[.!?])(\s|$)/u', trim( mb_substr( $err, mb_strlen( $first ) ) ), $m2 ) && mb_strlen( $first . $m2[1] ) <= 240 ) {
				$first .= ' ' . $m2[1];
			}
			return rtrim( $first, '.' );
		}
		return mb_strlen( $err ) > 200 ? preg_replace( '/\s+\S*$/u', '', mb_substr( $err, 0, 200 ) ) . '…' : rtrim( $err, '.' );
	}

	/**
	 * Seconds to wait from Retry-After or the provider's retry hint, 0 when absent.
	 */
	private static function parse_retry( $response, array $decoded ): int {
		$h = is_wp_error( $response ) ? '' : (string) wp_remote_retrieve_header( $response, 'retry-after' );
		if ( '' !== $h ) {
			if ( is_numeric( $h ) ) {
				return (int) ceil( (float) $h );
			}
			$t = strtotime( $h );
			if ( $t ) {
				return max( 0, $t - time() );
			}
		}
		foreach ( (array) ( $decoded['error']['details'] ?? [] ) as $d ) {
			if ( isset( $d['retryDelay'] ) && preg_match( '/([\d.]+)s/', (string) $d['retryDelay'], $m ) ) {
				return (int) ceil( (float) $m[1] );
			}
		}
		$msg = (string) ( is_array( $decoded['error'] ?? null ) ? ( $decoded['error']['message'] ?? '' ) : '' );
		if ( preg_match( '/retry in ([\d.]+)\s*s/i', $msg, $m ) ) {
			return (int) ceil( (float) $m[1] );
		}
		return 0;
	}

	/**
	 * Failure result from an HTTP response: error, HTTP code, provider status and retry hint.
	 */
	private static function http_fail( $response, array $decoded, string $fallback ): array {
		$code = (int) wp_remote_retrieve_response_code( $response );
		$e    = $decoded['error'] ?? null;
		$err  = is_array( $e ) ? (string) ( $e['message'] ?? '' ) : ( is_string( $e ) ? $e : '' );
		if ( '' === $err ) {
			$err = $code >= 400 ? trim( 'HTTP ' . $code . ' ' . wp_remote_retrieve_response_message( $response ) ) : $fallback;
		}
		return [
			'success'     => false,
			'error'       => $err,
			'code'        => $code,
			'status'      => is_array( $e ) ? (string) ( $e['status'] ?? $e['type'] ?? $e['code'] ?? '' ) : '',
			'retry_after' => self::parse_retry( $response, $decoded ),
		];
	}

	/**
	 * Unified provider caller — supports Gemini, OpenAI-compatible, Claude
	 */
	private function call_provider( string $provider, string $api_key, string $model, array $messages, float $temperature = 0.7, int $max_tokens = 800, int $timeout = 30 ): array {
		switch ( $provider ) {
			case 'gemini':
				return $this->call_gemini( $api_key, $model, $messages, $temperature, $max_tokens, $timeout );
			case 'claude':
				return $this->call_claude( $api_key, $model, $messages, $temperature, $max_tokens, $timeout );
			default:
				// OpenAI-compatible: openai, deepseek, openrouter
				return $this->call_openai_compatible( $provider, $api_key, $model, $messages, $temperature, $max_tokens, $timeout );
		}
	}

	/**
	 * Call Google Gemini API (key sent as a header, not in the URL).
	 */
	private function call_gemini( string $api_key, string $model, array $messages, float $temperature, int $max_tokens, int $timeout = 30 ): array {
		$url = 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode( $model ) . ':generateContent';

		// Convert messages to Gemini format
		$contents      = [];
		$system_text   = '';
		foreach ( $messages as $msg ) {
			if ( $msg['role'] === 'system' ) {
				$system_text = $msg['content'];
				continue;
			}
			$role      = $msg['role'] === 'assistant' ? 'model' : 'user';
			$contents[] = [ 'role' => $role, 'parts' => [ [ 'text' => $msg['content'] ] ] ];
		}

		// Prepend system prompt to first user message
		if ( $system_text && ! empty( $contents ) ) {
			$contents[0]['parts'][0]['text'] = $system_text . "\n\n" . $contents[0]['parts'][0]['text'];
		}

		$body = [
			'contents'         => $contents,
			'generationConfig' => [
				'temperature'     => $temperature,
				'maxOutputTokens' => $max_tokens,
			],
		];

		$response = wp_remote_post( $url, [
			'timeout' => $timeout,
			'headers' => [ 'Content-Type' => 'application/json', 'x-goog-api-key' => $api_key ],
			'body'    => wp_json_encode( $body ),
		] );

		if ( is_wp_error( $response ) ) {
			return [ 'success' => false, 'error' => $response->get_error_message() ];
		}

		$decoded = json_decode( wp_remote_retrieve_body( $response ), true );
		$decoded = is_array( $decoded ) ? $decoded : [];
		// Newer Gemini models can split a reply over several parts: join them (skipping thought parts).
		$text = '';
		foreach ( (array) ( $decoded['candidates'][0]['content']['parts'] ?? [] ) as $part ) {
			if ( empty( $part['thought'] ) && isset( $part['text'] ) ) {
				$text .= $part['text'];
			}
		}

		if ( empty( $text ) ) {
			return self::http_fail( $response, $decoded, 'Empty response from Gemini.' );
		}

		return [ 'success' => true, 'text' => $text ];
	}

	/**
	 * Call OpenAI-compatible API (OpenAI, DeepSeek, OpenRouter)
	 */
	private function call_openai_compatible( string $provider, string $api_key, string $model, array $messages, float $temperature, int $max_tokens, int $timeout = 30 ): array {
		$urls = [
			'openai'     => 'https://api.openai.com/v1/chat/completions',
			'deepseek'   => 'https://api.deepseek.com/v1/chat/completions',
			'openrouter' => 'https://openrouter.ai/api/v1/chat/completions',
		];
		$url = $urls[ $provider ] ?? $urls['openai'];

		$body = [
			'model'       => $model,
			'messages'    => $messages,
			'temperature' => $temperature,
			'max_tokens'  => $max_tokens,
		];

		$headers = [
			'Content-Type'  => 'application/json',
			'Authorization' => 'Bearer ' . $api_key,
		];

		if ( $provider === 'openrouter' ) {
			$headers['HTTP-Referer'] = get_site_url();
			$headers['X-Title']      = get_bloginfo( 'name' );
		}

		$response = wp_remote_post( $url, [
			'timeout' => $timeout,
			'headers' => $headers,
			'body'    => wp_json_encode( $body ),
		] );

		if ( is_wp_error( $response ) ) {
			return [ 'success' => false, 'error' => $response->get_error_message() ];
		}

		$decoded = json_decode( wp_remote_retrieve_body( $response ), true );
		$decoded = is_array( $decoded ) ? $decoded : [];
		$text    = $decoded['choices'][0]['message']['content'] ?? '';

		if ( empty( $text ) ) {
			return self::http_fail( $response, $decoded, 'Empty response.' );
		}

		return [ 'success' => true, 'text' => $text ];
	}

	/**
	 * Call Anthropic Claude API
	 */
	private function call_claude( string $api_key, string $model, array $messages, float $temperature, int $max_tokens, int $timeout = 30 ): array {
		$system  = '';
		$claude_messages = [];
		foreach ( $messages as $msg ) {
			if ( $msg['role'] === 'system' ) {
				$system = $msg['content'];
			} else {
				$claude_messages[] = [ 'role' => $msg['role'], 'content' => $msg['content'] ];
			}
		}

		$body = [
			'model'      => $model,
			'max_tokens' => $max_tokens,
			'messages'   => $claude_messages,
		];
		if ( $system ) {
			$body['system'] = $system;
		}

		$response = wp_remote_post( 'https://api.anthropic.com/v1/messages', [
			'timeout' => $timeout,
			'headers' => [
				'Content-Type'      => 'application/json',
				'x-api-key'         => $api_key,
				'anthropic-version' => '2023-06-01',
			],
			'body' => wp_json_encode( $body ),
		] );

		if ( is_wp_error( $response ) ) {
			return [ 'success' => false, 'error' => $response->get_error_message() ];
		}

		$decoded = json_decode( wp_remote_retrieve_body( $response ), true );
		$decoded = is_array( $decoded ) ? $decoded : [];
		$text    = '';
		foreach ( (array) ( $decoded['content'] ?? [] ) as $block ) {
			if ( 'text' === ( $block['type'] ?? '' ) ) {
				$text .= (string) $block['text'];
			}
		}

		if ( empty( $text ) ) {
			return self::http_fail( $response, $decoded, 'Empty response from Claude.' );
		}

		return [ 'success' => true, 'text' => $text ];
	}

	/**
	 * Analyze revenue data with AI — supports conversation history
	 */
	public function analyze_revenue( $request ) {
		$body     = $request->get_json_params();
		$settings = self::load_settings();

		if ( empty( $settings['enabled'] ) ) {
			return new \WP_REST_Response( [ 'success' => false, 'message' => 'AI integration is disabled.' ], 400 );
		}
		if ( ! self::has_keys( $settings ) ) {
			return new \WP_REST_Response( [ 'success' => false, 'message' => 'AI API key not configured.' ], 400 );
		}

		$analytics_data = $body['analytics_data'] ?? [];
		$question       = sanitize_textarea_field( $body['question'] ?? '' );
		$history        = $body['history'] ?? []; // array of {question, answer}

		$summary = $this->build_analytics_summary( $analytics_data );

		/**
		 * Filter the revenue analytics context sent to the AI provider.
		 *
		 * @param string $summary        Compact text summary.
		 * @param array  $analytics_data Raw analytics data from the request.
		 */
		$summary = (string) apply_filters( 'shopex_ai_revenue_context', $summary, $analytics_data );

		$system_prompt = 'You are an expert WooCommerce business analyst. '
			. 'You have been given the following store analytics data: ' . $summary . ' '
			. 'Answer questions about this data, provide actionable insights, identify trends, '
			. 'and suggest improvements. Be concise, specific, and data-driven. '
			. 'Format your response in clear paragraphs. Use bullet points for lists of recommendations.';

		$messages = [ [ 'role' => 'system', 'content' => $system_prompt ] ];

		// Inject conversation history so AI remembers previous Q&A
		foreach ( $history as $item ) {
			if ( ! empty( $item['question'] ) ) {
				$messages[] = [ 'role' => 'user',      'content' => sanitize_textarea_field( $item['question'] ) ];
			}
			if ( ! empty( $item['answer'] ) ) {
				$messages[] = [ 'role' => 'assistant', 'content' => sanitize_textarea_field( $item['answer'] ) ];
			}
		}

		$user_message = ! empty( $question )
			? $question
			: 'Please analyze this store data and provide key insights, trends, and your top 5 actionable recommendations to improve revenue and performance.';

		$messages[] = [ 'role' => 'user', 'content' => $user_message ];

		$result = $this->run(
			$settings,
			$messages,
			0.6,
			(int) ( $settings['max_tokens'] ?? 1500 ),
			30
		);

		if ( $result['success'] ) {
			return new \WP_REST_Response( [
				'success'  => true,
				'analysis' => $result['text'],
				'question' => $user_message,
			], 200 );
		}

		return new \WP_REST_Response( [
			'success' => false,
			'message' => 'Analysis failed: ' . wp_strip_all_tags( (string) $result['error'] ),
		], 200 );
	}

	/**
	 * Build a compact text summary of analytics data for the AI prompt
	 */
	private function build_analytics_summary( array $data ): string {
		if ( empty( $data ) ) return 'No analytics data provided.';

		$lines = [];
		$from = $data['date_from'] ?? 'N/A';
		$to   = $data['date_to']   ?? 'N/A';
		$lines[] = "Period: {$from} to {$to}";

		$oa = $data['order_analytics'] ?? [];
		if ( ! empty( $oa ) ) {
			$total      = $oa['total']      ?? 0;
			$completed  = $oa['completed']  ?? 0;
			$processing = $oa['processing'] ?? 0;
			$pending    = $oa['pending']    ?? 0;
			$cancelled  = $oa['cancelled']  ?? 0;
			$refunded   = $oa['refunded']   ?? 0;
			$lines[] = "Orders: {$total} total ({$completed} completed, {$processing} processing, {$pending} pending, {$cancelled} cancelled, {$refunded} refunded)";
		}

		$ra = $data['revenue_analytics'] ?? [];
		if ( ! empty( $ra ) ) {
			$currency  = html_entity_decode( $ra['currency'] ?? '$' );
			$total_rev = number_format( (float)( $ra['total'] ?? 0 ), 2 );
			$lines[] = "Revenue: {$currency}{$total_rev} total for period";
		}

		$ca = $data['customer_analytics'] ?? [];
		if ( ! empty( $ca ) ) {
			$new_c = $ca['new_customers']       ?? 0;
			$ret_c = $ca['returning_customers'] ?? 0;
			$lines[] = "Customers: {$new_c} new, {$ret_c} returning";
		}

		$tp = $data['top_products'] ?? [];
		if ( ! empty( $tp ) ) {
			$product_lines = [];
			foreach ( array_slice( $tp, 0, 5 ) as $p ) {
				$name = $p['name'] ?? 'Unknown';
				$qty  = $p['total_quantity'] ?? $p['quantity'] ?? 0;
				$rev  = number_format( (float)( $p['total_revenue'] ?? $p['revenue'] ?? 0 ), 2 );
				$product_lines[] = "{$name} (qty: {$qty}, revenue: \${$rev})";
			}
			$lines[] = 'Top Products: ' . implode( '; ', $product_lines );
		}

		$trends = $data['order_trends'] ?? [];
		if ( ! empty( $trends ) ) {
			$non_zero = array_filter( $trends, fn( $t ) => ( $t['total_orders'] ?? 0 ) > 0 );
			$lines[]  = 'Days with orders: ' . count( $non_zero ) . ' out of ' . count( $trends );
			if ( ! empty( $non_zero ) ) {
				$best = array_reduce(
					$non_zero,
					fn( $carry, $item ) => ( $item['total_revenue'] > ( $carry['total_revenue'] ?? 0 ) ) ? $item : $carry,
					[]
				);
				if ( ! empty( $best ) ) {
					$lines[] = 'Best day: ' . $best['date'] . ' with ' . $best['total_orders'] . ' orders and $' . number_format( $best['total_revenue'], 2 ) . ' revenue';
				}
			}
		}

		return implode( '. ', $lines ) . '.';
	}
}

