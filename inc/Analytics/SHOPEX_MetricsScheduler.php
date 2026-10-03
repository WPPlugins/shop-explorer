<?php
/**
 * Shop Explorer Customer Analytics Scheduler.
 *
 * @package ShopExplorer
 */

namespace SHOPEX\Analytics;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SHOPEX_MetricsScheduler {

	public const CRON_HOOK = 'shopex_nightly_customer_analytics';

	/**
	 * Initialize hooks.
	 */
	public static function init(): void {
		add_action( self::CRON_HOOK, [ self::class, 'run_nightly' ] );

		// Register daily cron if not scheduled
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( strtotime( 'tomorrow 02:00:00' ), 'daily', self::CRON_HOOK );
		}
	}

	/**
	 * Run nightly recomputation.
	 */
	public static function run_nightly(): void {
		SHOPEX_MetricsEngine::run_full();
	}

	/**
	 * Trigger manual recompute.
	 *
	 * @return array
	 */
	public static function start_recompute(): array {
		update_option( 'shopex_analytics_status', [
			'state'      => 'running',
			'started_at' => current_time( 'mysql' ),
			'rows'       => 0,
			'duration'   => 0,
		] );

		// For robust real-time feedback, execute run_full directly
		$result = SHOPEX_MetricsEngine::run_full();

		return [
			'success'  => true,
			'message'  => sprintf(
				/* translators: 1: number of rows, 2: duration in seconds */
				__( 'Customer metrics recomputed (%1$d rows in %2$s seconds).', 'shop-explorer' ),
				$result['rows_processed'],
				$result['duration']
			),
			'result'   => $result,
		];
	}

	/**
	 * Get current analytics scheduler status.
	 *
	 * @return array
	 */
	public static function get_status(): array {
		$default = [
			'state'       => 'idle',
			'computed_at' => SHOPEX_CustomerMetricsTable::get_computed_at(),
			'rows'        => 0,
			'duration'    => 0,
		];
		$status = get_option( 'shopex_analytics_status', $default );
		return wp_parse_args( (array) $status, $default );
	}
}
