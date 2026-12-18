<?php
/**
 * Base class for Shop Explorer MCP abilities.
 *
 * @since 1.11.0
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP\Abilities;

use SHOPEXPLORER\MCP\Auth\Scopes;
use SHOPEXPLORER\MCP\Environment\Edition;
use SHOPEXPLORER\MCP\MCP;
use SHOPEXPLORER\MCP\Server\Endpoint;
use SHOPEXPLORER\MCP\Safety\Privacy;
use SHOPEXPLORER\MCP\Settings;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * One ability = one MCP tool. Subclasses describe the tool and implement
 * execute(); this class handles registration, policy gating and
 * the shared result envelope.
 *
 * @since 1.11.0
 */
abstract class AbilityBase {

	/**
	 * Ability name, e.g. "shopex/get-status".
	 *
	 * @return string
	 */
	abstract public function name();

	/**
	 * Short title.
	 *
	 * @return string
	 */
	abstract public function label();

	/**
	 * Description written for an AI agent.
	 *
	 * @return string
	 */
	abstract public function description();

	/**
	 * JSON Schema of the arguments (type object).
	 *
	 * @return array
	 */
	abstract public function input_schema();

	/**
	 * Runs the tool with validated input.
	 *
	 * @param array $input Arguments.
	 * @return array|WP_Error Envelope from self::ok() or an error.
	 */
	abstract protected function execute( array $input );

	/**
	 * Input schema after extensions had their say.
	 *
	 * @return array
	 */
	public function schema() {
		$schema = $this->input_schema();

		/**
		 * Filters the input schema of a Shop Explorer MCP tool.
		 *
		 * Shop Explorer Pro uses it to add Pro-only arguments.
		 *
		 * @since 1.11.0
		 *
		 * @param array  $schema Input schema (type object).
		 * @param string $name   Ability name.
		 */
		$filtered = apply_filters( 'shopex_mcp_ability_input_schema', $schema, $this->name() );

		return is_array( $filtered ) ? $filtered : $schema;
	}

	/**
	 * Behaviour hints: readonly, destructive, idempotent, open_world.
	 *
	 * @return array
	 */
	public function annotations() {
		return [
			'readonly'    => true,
			'destructive' => false,
			'idempotent'  => true,
			'open_world'  => false,
		];
	}

	/**
	 * Edition label shown in the tool list: "free", or "pro" for tools added by Shop Explorer Pro.
	 *
	 * @return string
	 */
	public function edition() {
		return 'free';
	}

	/**
	 * Legacy policy key ('deletes'), or ''. Prefer sensitive_policy().
	 *
	 * @return string
	 */
	public function policy() {
		return '';
	}

	/**
	 * OAuth scope a caller needs to run this tool.
	 *
	 * Deletes need shopex:delete, other read-only tools shopex:read and
	 * everything else shopex:write. Tools with a live/customer-visible effect
	 * (emails, refunds, publishing) should override it with shopex:publish.
	 *
	 * @since 1.11.0
	 * @return string One of the Scopes constants.
	 */
	public function scope() {
		$annotations = $this->annotations();

		if ( 'deletes' === $this->policy() || 'delete' === $this->sensitive_policy() ) {
			return Scopes::DELETE;
		}

		if ( ! empty( $annotations['destructive'] ) && false !== strpos( $this->name(), 'delete' ) ) {
			return Scopes::DELETE;
		}

		if ( ! empty( $annotations['readonly'] ) ) {
			return Scopes::READ;
		}

		return Scopes::WRITE;
	}

	/**
	 * MCP settings category the tool belongs to (see Settings::CATEGORIES).
	 * A disabled category hides the tool from tools/list and refuses calls.
	 *
	 * @return string
	 */
	public function category(): string {
		return 'store';
	}

	/**
	 * Sensitive policy that must be on for the tool to run, or ''.
	 * One of: pii, customer_email, refund, delete, settings (Settings::POLICIES).
	 *
	 * @return string
	 */
	public function sensitive_policy(): string {
		return '';
	}

	/**
	 * Whether the tool is visible/usable with the current MCP settings
	 * (category switch only; policies are checked on call).
	 *
	 * @return bool
	 */
	public function is_enabled(): bool {
		return Settings::category_enabled( $this->category() );
	}

	/**
	 * Whether the tool can be used right now.
	 *
	 * @return true|WP_Error
	 */
	public function availability() {
		if ( ! Settings::category_enabled( $this->category() ) ) {
			return new WP_Error(
				'category_disabled',
				/* translators: %s: category label */
				sprintf( __( 'The "%s" tools are turned off for MCP on this site.', 'shop-explorer' ), Settings::category_label( $this->category() ) ),
				[
					'status'  => 403,
					'setting' => 'categories.' . $this->category(),
					'hint'    => __( 'An administrator can turn this group on in Shop Explorer → MCP → Tools.', 'shop-explorer' ),
				]
			);
		}

		$policy = $this->sensitive_policy();
		if ( '' === $policy && 'deletes' === $this->policy() ) {
			$policy = 'delete';
		}

		if ( '' !== $policy && ! Settings::policy( $policy ) ) {
			return new WP_Error(
				'policy_disabled',
				/* translators: %s: policy label */
				sprintf( __( 'This action is turned off for MCP on this site. An administrator can enable "%s" in Shop Explorer → MCP → Policies.', 'shop-explorer' ), Settings::policy_label( $policy ) ),
				[
					'status'  => 403,
					'setting' => 'policies.' . $policy,
					'hint'    => sprintf( __( 'Tell the user to enable "%s" in Shop Explorer → MCP → Policies.', 'shop-explorer' ), Settings::policy_label( $policy ) ),
				]
			);
		}

		return true;
	}

	/**
	 * Registers the ability with the core Abilities API.
	 *
	 * @return void
	 */
	public function register() {
		$annotations = $this->annotations();

		$schema = $this->schema();
		if ( ! isset( $schema['default'] ) ) {
			$schema['default'] = [];
		}

		wp_register_ability(
			$this->name(),
			[
				'label'               => $this->label(),
				'description'         => $this->description(),
				'category'            => MCP::CATEGORY,
				'input_schema'        => $schema,
				'output_schema'       => self::envelope_schema(),
				'execute_callback'    => [ $this, 'run' ],
				'permission_callback' => [ $this, 'permission' ],
				'meta'                => [
					// Only the MCP endpoint (strict mode, audit log, rate limits) runs these tools.
					'show_in_rest' => false,
					'annotations'  => [
						'readonly'    => (bool) $annotations['readonly'],
						'destructive' => (bool) $annotations['destructive'],
						'idempotent'  => (bool) $annotations['idempotent'],
					],
					'mcp'          => [ 'public' => false ],
					'shopex'       => [
						'edition'    => $this->edition(),
						'open_world' => (bool) $annotations['open_world'],
						'policy'     => $this->policy(),
						'category'   => $this->category(),
						'sensitive'  => $this->sensitive_policy(),
					],
				],
			]
		);
	}

	/**
	 * Permission callback.
	 *
	 * @return bool
	 */
	public function permission() {
		return current_user_can( Endpoint::required_capability() );
	}

	/**
	 * Execute callback: gating, then execute().
	 *
	 * @param mixed $input Validated input.
	 * @return array|WP_Error
	 */
	public function run( $input = [] ) {
		$available = $this->availability();
		if ( is_wp_error( $available ) ) {
			return $available;
		}

		$input = is_array( $input ) ? $input : [];

		// Core validates input but does not fill property defaults, so apply
		// them here (e.g. dry_run=true by default on consequential tools).
		$schema = $this->schema();
		if ( isset( $schema['properties'] ) && is_array( $schema['properties'] ) ) {
			foreach ( $schema['properties'] as $key => $definition ) {
				if ( ! array_key_exists( $key, $input ) && is_array( $definition ) && array_key_exists( 'default', $definition ) ) {
					$input[ $key ] = $definition['default'];
				}
			}
		}

		try {
			$result = $this->execute( $input );
			// Secrets never leave the site, whatever the tool returned.
			if ( is_array( $result ) && isset( $result['result'] ) ) {
				$result['result'] = Privacy::scrub( $result['result'] );
			}
			return $result;
		} catch ( \Throwable $e ) {
			return new WP_Error(
				'internal_error',
				__( 'Unexpected error while running the tool.', 'shop-explorer' ),
				[ 'details' => [ 'ref' => substr( md5( $e->getMessage() . microtime() ), 0, 10 ) ] ]
			);
		}
	}

	/**
	 * Successful envelope.
	 *
	 * @param array $result Tool result.
	 * @param array $extra  Optional: warnings, dry_run, confirmation, verification, snapshot_id.
	 * @return array
	 */
	protected static function ok( array $result, array $extra = [] ) {
		return [
			'ok'           => true,
			'result'       => $result,
			'warnings'     => isset( $extra['warnings'] ) ? array_values( $extra['warnings'] ) : [],
			'dry_run'      => ! empty( $extra['dry_run'] ),
			'confirmation' => isset( $extra['confirmation'] ) ? $extra['confirmation'] : [ 'required' => false ],
			'verification' => isset( $extra['verification'] ) ? $extra['verification'] : [ 'verified' => true ],
			'snapshot_id'  => isset( $extra['snapshot_id'] ) ? (int) $extra['snapshot_id'] : 0,
			'edition'      => Edition::envelope(),
		];
	}

	/**
	 * Warning item.
	 *
	 * @param string $code    Code.
	 * @param string $message Message.
	 * @return array
	 */
	protected static function warning( $code, $message ) {
		return [
			'code'    => $code,
			'message' => $message,
		];
	}

	/**
	 * Output schema shared by every tool.
	 *
	 * @return array
	 */
	public static function envelope_schema() {
		return [
			'type'       => 'object',
			'properties' => [
				'ok'           => [ 'type' => 'boolean' ],
				'result'       => [
					'type'                 => 'object',
					'additionalProperties' => true,
				],
				'warnings'     => [
					'type'  => 'array',
					'items' => [
						'type'       => 'object',
						'properties' => [
							'code'    => [ 'type' => 'string' ],
							'message' => [ 'type' => 'string' ],
						],
					],
				],
				'dry_run'      => [ 'type' => 'boolean' ],
				'confirmation' => [
					'type'                 => 'object',
					'additionalProperties' => true,
				],
				'verification' => [
					'type'                 => 'object',
					'additionalProperties' => true,
				],
				'snapshot_id'  => [ 'type' => 'integer' ],
				'edition'      => [
					'type'                 => 'object',
					'additionalProperties' => true,
				],
			],
			'required'   => [ 'ok', 'result' ],
		];
	}

	/**
	 * Schema fragment: dry_run flag.
	 *
	 * @param bool $default Default value.
	 * @return array
	 */
	public static function dry_run_schema( $default = false ) {
		return [
			'type'        => 'boolean',
			'default'     => $default,
			'description' => 'Preview the change without saving anything.',
		];
	}

	/**
	 * Schema fragment: confirmation token.
	 *
	 * @return array
	 */
	public static function confirmation_schema() {
		return [
			'type'        => 'string',
			'maxLength'   => 64,
			'description' => 'Token returned by the dry_run preview. Only send it after the user has approved the preview.',
		];
	}
}
