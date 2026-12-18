<?php
/**
 * MCP tool: shopex/get-appearance.
 *
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP\Abilities\SettingsAppearance;

use SHOPEXPLORER\MCP\Services\StoreTool as T;
use SHOPEXPLORER\MCP\Services\StoreProducts as SP;

defined( 'ABSPATH' ) || exit;

class GetAppearance extends T {

	protected $meta = array (
  'name' => 'shopex/get-appearance',
  'label' => 'Get appearance',
  'cat' => 'settings_appearance',
  'pol' => '',
  'scope' => 'read',
  'ro' => true,
  'destr' => false,
  'open' => false,
);

	public function description() {
		return 'Returns the Shop Explorer theme: mode (light/dark/system), dark theme, colour combination, layout style and brand name.';
	}

	public function input_schema() {
		return T::obj([]);
	}

	protected function execute( array $input ) {
		$a=\SHOPEXPLORER\Core\SHOPEX_SettingsRegistry::get_resolved_appearance(); return self::ok(["appearance"=>array_intersect_key($a,array_flip(["mode","dark_theme","color","custom_color","layout","brand_name"])),"options"=>["mode"=>\SHOPEXPLORER\Core\SHOPEX_SettingsRegistry::VALID_MODES,"dark_theme"=>\SHOPEXPLORER\Core\SHOPEX_SettingsRegistry::VALID_DARK_THEMES,"color"=>\SHOPEXPLORER\Core\SHOPEX_SettingsRegistry::VALID_COLORS,"layout"=>\SHOPEXPLORER\Core\SHOPEX_SettingsRegistry::VALID_LAYOUTS]]);
	}
}
