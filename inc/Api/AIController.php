<?php
/**
 * AI Integration Controller
 *
 * Handles AI provider configuration, connection testing, and content generation
 * for products and orders inside Shop Explorer.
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
	 * Available providers and their models
	 */
	private static $providers = [
		'gemini' => [
			'label'    => 'Google Gemini',
			'api_url'  => 'https://generativelanguage.googleapis.com/v1beta/models/{model}:generateContent',
			'models'   => [
				'gemini-2.5-flash-lite' => 'Gemini 2.5 Flash-Lite (Recommended)',
				'gemini-2.5-flash'      => 'Gemini 2.5 Flash',
				'gemini-2.5-pro'        => 'Gemini 2.5 Pro',
				'gemini-1.5-flash'      => 'Gemini 1.5 Flash',
				'gemini-1.5-pro'        => 'Gemini 1.5 Pro',
			],
		],
		'openai' => [
			'label'   => 'OpenAI',
			'api_url' => 'https://api.openai.com/v1/chat/completions',
			'models'  => [
				'gpt-4o-mini' => 'GPT-4o Mini (Recommended)',
				'gpt-4o'      => 'GPT-4o',
				'gpt-4-turbo' => 'GPT-4 Turbo',
				'gpt-3.5-turbo' => 'GPT-3.5 Turbo',
			],
		],
		'claude' => [
			'label'   => 'Anthropic Claude',
			'api_url' => 'https://api.anthropic.com/v1/messages',
			'models'  => [
				'claude-3-5-haiku-20241022'  => 'Claude 3.5 Haiku (Recommended)',
				'claude-3-5-sonnet-20241022' => 'Claude 3.5 Sonnet',
				'claude-3-opus-20240229'     => 'Claude 3 Opus',
			],
		],
		'deepseek' => [
			'label'   => 'DeepSeek',
			'api_url' => 'https://api.deepseek.com/v1/chat/completions',
			'models'  => [
				'deepseek-chat'   => 'DeepSeek Chat (Recommended)',
				'deepseek-coder'  => 'DeepSeek Coder',
			],
		],
		'openrouter' => [
			'label'   => 'OpenRouter (100+ Models)',
			'api_url' => 'https://openrouter.ai/api/v1/chat/completions',
			'models'  => [
				'openai/gpt-4o-mini'              => 'GPT-4o Mini',
				'anthropic/claude-3.5-haiku'      => 'Claude 3.5 Haiku',
				'google/gemini-2.0-flash-exp:free' => 'Gemini 2.0 Flash (Free)',
				'meta-llama/llama-3.1-8b-instruct:free' => 'Llama 3.1 8B (Free)',
			],
		],
	];

	/**
	 * Register REST routes
	 */
	public function register_routes() {
		// Get providers list
		register_rest_route( self::NAMESPACE, '/ai/providers', [
			'methods'             => 'GET',
			'callback'            => [ $this, 'get_providers' ],
			'permission_callback' => [ $this, 'check_permission' ],
		] );

		// Get / Save AI settings
		register_rest_route( self::NAMESPACE, '/ai/settings', [
			[
				'methods'             => 'GET',
				'callback'            => [ $this, 'get_settings' ],
				'permission_callback' => [ $this, 'check_permission' ],
			],
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'save_settings' ],
				'permission_callback' => [ $this, 'check_permission' ],
			],
		] );

		// Test connection
		register_rest_route( self::NAMESPACE, '/ai/test', [
			'methods'             => 'POST',
			'callback'            => [ $this, 'test_connection' ],
			'permission_callback' => [ $this, 'check_permission' ],
		] );

		// Generate content (product / order)
		register_rest_route( self::NAMESPACE, '/ai/generate', [
			'methods'             => 'POST',
			'callback'            => [ $this, 'generate_content' ],
			'permission_callback' => [ $this, 'check_permission' ],
		] );

		// Revenue analysis
		register_rest_route( self::NAMESPACE, '/ai/analyze-revenue', [
			'methods'             => 'POST',
			'callback'            => [ $this, 'analyze_revenue' ],
			'permission_callback' => [ $this, 'check_permission' ],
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

	/**
	 * Get saved AI settings
	 */
	public function get_settings( $request ) {
		$settings = get_option( self::OPTION_KEY, $this->default_settings() );
		// Never expose the raw API key — mask it
		if ( ! empty( $settings['api_key'] ) ) {
			$settings['api_key_masked'] = str_repeat( '•', max( 0, strlen( $settings['api_key'] ) - 4 ) )
				. substr( $settings['api_key'], -4 );
		} else {
			$settings['api_key_masked'] = '';
		}
		unset( $settings['api_key'] ); // strip real key from response

		return new \WP_REST_Response( [ 'success' => true, 'settings' => $settings ], 200 );
	}

	/**
	 * Save AI settings
	 */
	public function save_settings( $request ) {
		$body     = $request->get_json_params();
		$existing = get_option( self::OPTION_KEY, $this->default_settings() );

		$allowed = [ 'provider', 'model', 'temperature', 'max_tokens', 'enabled' ];
		foreach ( $allowed as $key ) {
			if ( isset( $body[ $key ] ) ) {
				$existing[ $key ] = $body[ $key ];
			}
		}

		// Only update api_key if a real (non-masked) value is sent
		if ( ! empty( $body['api_key'] ) && strpos( $body['api_key'], '•' ) === false ) {
			$existing['api_key'] = sanitize_text_field( $body['api_key'] );
		}

		update_option( self::OPTION_KEY, $existing );

		return new \WP_REST_Response( [ 'success' => true, 'message' => 'AI settings saved.' ], 200 );
	}

	/**
	 * Test the configured AI connection
	 */
	public function test_connection( $request ) {
		$body     = $request->get_json_params();
		$settings = get_option( self::OPTION_KEY, $this->default_settings() );

		// Allow testing with a freshly entered key (not yet saved)
		$api_key  = ( ! empty( $body['api_key'] ) && strpos( $body['api_key'], '•' ) === false )
			? sanitize_text_field( $body['api_key'] )
			: ( $settings['api_key'] ?? '' );

		$provider = sanitize_text_field( $body['provider'] ?? $settings['provider'] );
		$model    = sanitize_text_field( $body['model']    ?? $settings['model'] );

		if ( empty( $api_key ) ) {
			return new \WP_REST_Response( [
				'success' => false,
				'message' => 'API key is required.',
			], 400 );
		}

		$result = $this->call_provider( $provider, $api_key, $model, [
			[ 'role' => 'user', 'content' => 'Reply with exactly: "Connection successful"' ],
		], 0.1, 30 );

		if ( $result['success'] ) {
			return new \WP_REST_Response( [
				'success' => true,
				'message' => 'Connection successful! Provider responded: ' . esc_html( substr( $result['text'], 0, 120 ) ),
			], 200 );
		}

		return new \WP_REST_Response( [
			'success' => false,
			'message' => 'Connection failed: ' . esc_html( $result['error'] ),
		], 200 );
	}

	/**
	 * Generate AI content for product or order
	 */
	public function generate_content( $request ) {
		$body     = $request->get_json_params();
		$settings = get_option( self::OPTION_KEY, $this->default_settings() );

		if ( empty( $settings['enabled'] ) ) {
			return new \WP_REST_Response( [ 'success' => false, 'message' => 'AI integration is disabled.' ], 400 );
		}

		$api_key = $settings['api_key'] ?? '';
		if ( empty( $api_key ) ) {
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

		$result = $this->call_provider(
			$settings['provider'],
			$api_key,
			$settings['model'],
			$messages,
			(float) ( $settings['temperature'] ?? 0.7 ),
			(int)   ( $settings['max_tokens']   ?? 1000 )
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
			'message' => 'Generation failed: ' . esc_html( $result['error'] ),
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
	 * Unified provider caller — supports Gemini, OpenAI-compatible, Claude
	 */
	private function call_provider( string $provider, string $api_key, string $model, array $messages, float $temperature = 0.7, int $max_tokens = 800 ): array {
		switch ( $provider ) {
			case 'gemini':
				return $this->call_gemini( $api_key, $model, $messages, $temperature, $max_tokens );
			case 'claude':
				return $this->call_claude( $api_key, $model, $messages, $temperature, $max_tokens );
			default:
				// OpenAI-compatible: openai, deepseek, openrouter
				return $this->call_openai_compatible( $provider, $api_key, $model, $messages, $temperature, $max_tokens );
		}
	}

	/**
	 * Call Google Gemini API
	 */
	private function call_gemini( string $api_key, string $model, array $messages, float $temperature, int $max_tokens ): array {
		$url = 'https://generativelanguage.googleapis.com/v1beta/models/' . $model . ':generateContent?key=' . $api_key;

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
			'timeout' => 30,
			'headers' => [ 'Content-Type' => 'application/json' ],
			'body'    => wp_json_encode( $body ),
		] );

		if ( is_wp_error( $response ) ) {
			return [ 'success' => false, 'error' => $response->get_error_message() ];
		}

		$decoded = json_decode( wp_remote_retrieve_body( $response ), true );
		$text    = $decoded['candidates'][0]['content']['parts'][0]['text'] ?? '';

		if ( empty( $text ) ) {
			$err = $decoded['error']['message'] ?? 'Empty response from Gemini.';
			return [ 'success' => false, 'error' => $err ];
		}

		return [ 'success' => true, 'text' => $text ];
	}

	/**
	 * Call OpenAI-compatible API (OpenAI, DeepSeek, OpenRouter)
	 */
	private function call_openai_compatible( string $provider, string $api_key, string $model, array $messages, float $temperature, int $max_tokens ): array {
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
			'timeout' => 30,
			'headers' => $headers,
			'body'    => wp_json_encode( $body ),
		] );

		if ( is_wp_error( $response ) ) {
			return [ 'success' => false, 'error' => $response->get_error_message() ];
		}

		$decoded = json_decode( wp_remote_retrieve_body( $response ), true );
		$text    = $decoded['choices'][0]['message']['content'] ?? '';

		if ( empty( $text ) ) {
			$err = $decoded['error']['message'] ?? 'Empty response.';
			return [ 'success' => false, 'error' => $err ];
		}

		return [ 'success' => true, 'text' => $text ];
	}

	/**
	 * Call Anthropic Claude API
	 */
	private function call_claude( string $api_key, string $model, array $messages, float $temperature, int $max_tokens ): array {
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
			'timeout' => 30,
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
		$text    = $decoded['content'][0]['text'] ?? '';

		if ( empty( $text ) ) {
			$err = $decoded['error']['message'] ?? 'Empty response from Claude.';
			return [ 'success' => false, 'error' => $err ];
		}

		return [ 'success' => true, 'text' => $text ];
	}

	/**
	 * Default settings
	 */
	private function default_settings(): array {
		return [
			'enabled'     => false,
			'provider'    => 'gemini',
			'api_key'     => '',
			'model'       => 'gemini-2.5-flash-lite',
			'temperature' => 0.7,
			'max_tokens'  => 1000,
		];
	}

	/**
	 * Analyze revenue data with AI — supports conversation history
	 */
	public function analyze_revenue( $request ) {
		$body     = $request->get_json_params();
		$settings = get_option( self::OPTION_KEY, $this->default_settings() );

		if ( empty( $settings['enabled'] ) ) {
			return new \WP_REST_Response( [ 'success' => false, 'message' => 'AI integration is disabled.' ], 400 );
		}
		if ( empty( $settings['api_key'] ) ) {
			return new \WP_REST_Response( [ 'success' => false, 'message' => 'AI API key not configured.' ], 400 );
		}

		$analytics_data = $body['analytics_data'] ?? [];
		$question       = sanitize_textarea_field( $body['question'] ?? '' );
		$history        = $body['history'] ?? []; // array of {question, answer}

		$summary = $this->build_analytics_summary( $analytics_data );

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

		$result = $this->call_provider(
			$settings['provider'],
			$settings['api_key'],
			$settings['model'],
			$messages,
			0.6,
			(int) ( $settings['max_tokens'] ?? 1500 )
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
			'message' => 'Analysis failed: ' . esc_html( $result['error'] ),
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

