<?php
/**
 * MCP tool: shopex/set-appearance.
 *
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP\Abilities\SettingsAppearance;

use SHOPEXPLORER\MCP\Services\StoreTool as T;
use SHOPEXPLORER\MCP\Services\StoreProducts as SP;

defined( 'ABSPATH' ) || exit;

class SetAppearance extends T {

	protected $meta = array (
  'name' => 'shopex/set-appearance',
  'label' => 'Set appearance',
  'cat' => 'settings_appearance',
  'pol' => 'settings',
  'scope' => 'write',
  'ro' => false,
  'destr' => false,
  'open' => false,
);

	public function description() {
		return 'Changes the Shop Explorer site theme: mode, dark theme, colour combination, custom colour (when color=custom), layout style.';
	}

	public function input_schema() {
		return T::obj(['mode'=>T::p('string','',['enum'=>['light','dark','system']]),'dark_theme'=>T::p('string','',['enum'=>['midnight','slate','charcoal','forest']]),'color'=>T::p('string','',['enum'=>['emerald','ocean','purple','sunset','rose','teal','amber','slate','crimson','indigo','custom']]),'custom_color'=>T::p('string','Hex like #0E9594.'),'layout'=>T::p('string','',['enum'=>['bold','compact','modern','classic','soft']])]);
	}

	protected function execute( array $input ) {
		$v=array_intersect_key($input,array_flip(["mode","dark_theme","color","custom_color","layout"])); if(!$v){return self::err("nothing_to_update","Provide at least one option.");} $a=\SHOPEXPLORER\Core\SHOPEX_SettingsRegistry::save_appearance($v); return self::ok(["appearance"=>array_intersect_key($a,array_flip(["mode","dark_theme","color","custom_color","layout"]))]);
	}
}
