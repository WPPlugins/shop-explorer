<?php
/**
 * MCP tool: shopex/add-customer-tag.
 *
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP\Abilities\Customers;

use SHOPEXPLORER\MCP\Services\StoreTool as T;
use SHOPEXPLORER\MCP\Services\StoreProducts as SP;

defined( 'ABSPATH' ) || exit;

class AddCustomerTag extends T {

	protected $meta = array (
  'name' => 'shopex/add-customer-tag',
  'label' => 'Add customer tag',
  'cat' => 'customers',
  'pol' => '',
  'scope' => 'write',
  'ro' => false,
  'destr' => false,
  'open' => false,
);

	public function description() {
		return 'Add customer tag (Shop Explorer customer tags).';
	}

	public function input_schema() {
		return T::obj(['customer_id'=>T::p('integer','WP user ID.',['minimum'=>1]),'tag'=>T::p('string','Tag.',['minLength'=>1,'maxLength'=>50])],['customer_id','tag']);
	}

	protected function execute( array $input ) {
		if(!class_exists("\SHOPEXPLORER\Modules\SHOPEX_CustomerTagger")){return self::err("unavailable","Customer tagging is not available.");} $ok=\SHOPEXPLORER\Modules\SHOPEX_CustomerTagger::add_manual_tag((int)$input["customer_id"],sanitize_text_field($input["tag"])); return self::ok(["customer_id"=>(int)$input["customer_id"],"tags"=>\SHOPEXPLORER\Modules\SHOPEX_CustomerTagger::get_display_tags((int)$input["customer_id"]),"changed"=>(bool)$ok]);
	}
}
