<?php
/**
 * MCP tool: shopex/get-ai-status.
 *
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP\Abilities\Ai;

use SHOPEXPLORER\MCP\Services\StoreTool as T;
use SHOPEXPLORER\MCP\Services\StoreProducts as SP;

defined( 'ABSPATH' ) || exit;

class GetAiStatus extends T {

	protected $meta = array (
  'name' => 'shopex/get-ai-status',
  'label' => 'AI status',
  'cat' => 'ai',
  'pol' => '',
  'scope' => 'read',
  'ro' => true,
  'destr' => false,
  'open' => false,
);

	public function description() {
		return 'Shows whether the built-in AI assistant is enabled and configured: provider, model and key counts. Never returns the keys themselves.';
	}

	public function input_schema() {
		return T::obj([]);
	}

	protected function execute( array $input ) {
		if(!class_exists("\SHOPEXPLORER\Api\SHOPEX_AIController")){return self::err("unavailable","AI module not available.");} $s=\SHOPEXPLORER\Api\SHOPEX_AIController::load_settings(); $tot=0;$act=0; foreach((array)($s["keys"]??[]) as $list){foreach((array)$list as $k){$tot++; if(!empty($k["enabled"])&&""!==(string)($k["key"]??"")){$act++;}}} return self::ok(["enabled"=>!empty($s["enabled"]),"provider"=>$s["provider"]??"","model"=>$s["model"]??"","keys_total"=>$tot,"keys_active"=>$act,"configured"=>\SHOPEXPLORER\Api\SHOPEX_AIController::is_configured()]);
	}
}
