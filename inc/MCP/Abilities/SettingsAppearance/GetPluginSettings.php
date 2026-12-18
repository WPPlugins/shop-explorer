<?php
/**
 * MCP tool: shopex/get-plugin-settings.
 *
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP\Abilities\SettingsAppearance;

use SHOPEXPLORER\MCP\Services\StoreTool as T;
use SHOPEXPLORER\MCP\Services\StoreProducts as SP;

defined( 'ABSPATH' ) || exit;

class GetPluginSettings extends T {

	protected $meta = array (
  'name' => 'shopex/get-plugin-settings',
  'label' => 'Get plugin settings',
  'cat' => 'settings_appearance',
  'pol' => '',
  'scope' => 'read',
  'ro' => true,
  'destr' => false,
  'open' => false,
);

	public function description() {
		return 'Reads a Shop Explorer settings group. Secrets are removed.';
	}

	public function input_schema() {
		return T::obj(['group'=>T::p('string','Settings group.',['enum'=>['general','modules','appearance','setup','store_credit','gift_card_email','store_credit_email','points','analytics']])],['group']);
	}

	protected function execute( array $input ) {
		$d=\SHOPEXPLORER\Core\SHOPEX_SettingsRegistry::get_group(sanitize_key($input["group"])); if(null===$d){return self::err("unknown_group","Unknown settings group.");} return self::ok(["group"=>$input["group"],"settings"=>\SHOPEXPLORER\MCP\Safety\Privacy::scrub($d)]);
	}
}
