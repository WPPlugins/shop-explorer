<?php
/**
 * MCP tool: shopex/update-plugin-settings.
 *
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP\Abilities\SettingsAppearance;

use SHOPEXPLORER\MCP\Services\StoreTool as T;
use SHOPEXPLORER\MCP\Services\StoreProducts as SP;

defined( 'ABSPATH' ) || exit;

class UpdatePluginSettings extends T {

	protected $meta = array (
  'name' => 'shopex/update-plugin-settings',
  'label' => 'Update plugin settings',
  'cat' => 'settings_appearance',
  'pol' => 'settings',
  'scope' => 'write',
  'ro' => false,
  'destr' => false,
  'open' => false,
);

	public function description() {
		return 'Updates a Shop Explorer settings group (same validation as the settings screen). AI provider keys cannot be changed here. Returns the settings before and after.';
	}

	public function input_schema() {
		return T::obj(['group'=>T::p('string','Settings group.',['enum'=>['general','modules','appearance','store_credit','gift_card_email','store_credit_email','points','analytics']]),'values'=>T::p('object','Fields to change (merged for general/appearance).')],['group','values']);
	}

	protected function execute( array $input ) {
		$g=sanitize_key($input["group"]); $S="\SHOPEXPLORER\Core\SHOPEX_SettingsRegistry"; $before=$S::get_group($g); if(null===$before){return self::err("unknown_group","Unknown settings group.");} $vals=(array)$input["values"]; unset($vals["keys"],$vals["api_key"],$vals["secret"]); $after=$S::save_group($g,$vals); return self::ok(["group"=>$g,"before"=>\SHOPEXPLORER\MCP\Safety\Privacy::scrub($before),"after"=>\SHOPEXPLORER\MCP\Safety\Privacy::scrub($after)]);
	}
}
