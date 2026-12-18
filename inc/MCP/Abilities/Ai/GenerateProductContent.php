<?php
/**
 * MCP tool: shopex/generate-product-content.
 *
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP\Abilities\Ai;

use SHOPEXPLORER\MCP\Services\StoreTool as T;
use SHOPEXPLORER\MCP\Services\StoreProducts as SP;

defined( 'ABSPATH' ) || exit;

class GenerateProductContent extends T {

	protected $meta = array (
  'name' => 'shopex/generate-product-content',
  'label' => 'Generate product content (AI)',
  'cat' => 'ai',
  'pol' => '',
  'scope' => 'write',
  'ro' => false,
  'destr' => false,
  'open' => true,
);

	public function description() {
		return 'Uses the store AI assistant to draft product content (title, descriptions, tags, etc.) from an instruction and optional current product fields. Returns a suggested patch and does NOT save anything; apply it with update-product. Requires the AI module to be enabled and a key configured.';
	}

	public function input_schema() {
		return T::obj(['instruction'=>T::p('string','What to write, e.g. "Write an SEO description for this product".',['minLength'=>3,'maxLength'=>1000]),'product_id'=>T::p('integer','Optional existing product to use as context.'),'product'=>T::p('object','Optional current fields (name, description, short_description, ...).')],['instruction']);
	}

	protected function execute( array $input ) {
		if ( ! \SHOPEXPLORER\Api\SHOPEX_AIController::is_configured() ) { return self::err( 'ai_not_configured', 'Enable AI and add a provider key in Shop Explorer settings first.' ); }
$prod = (array) ( $input['product'] ?? [] );
if ( ! empty( $input['product_id'] ) && ( $p = wc_get_product( (int) $input['product_id'] ) ) ) { $prod += [ 'name' => $p->get_name(), 'description' => $p->get_description(), 'short_description' => $p->get_short_description(), 'regular_price' => $p->get_regular_price() ]; }
$req = new \WP_REST_Request( 'POST', '/shop-explorer/v1/ai/product-assistant' );
$req->set_header( 'content-type', 'application/json' );
$req->set_body( wp_json_encode( [ 'instruction' => $input['instruction'], 'product' => $prod ] ) );
$res = rest_do_request( $req );
if ( $res->is_error() ) { return $res->as_error(); }
return self::ok( [ 'result' => $res->get_data(), 'saved' => false ], [ 'warnings' => [ self::warning( 'not_saved', 'Nothing was saved. Review the patch and apply with shopex/update-product.' ) ] ] );
	}
}
