<?php
/**
 * MCP tool: shopex/list-invoice-templates.
 *
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP\Abilities\InvoicesPrinting;

use SHOPEXPLORER\MCP\Services\StoreTool as T;
use SHOPEXPLORER\MCP\Services\StoreProducts as SP;

defined( 'ABSPATH' ) || exit;

class ListInvoiceTemplates extends T {

	protected $meta = array (
  'name' => 'shopex/list-invoice-templates',
  'label' => 'List invoice templates',
  'cat' => 'invoices_printing',
  'pol' => '',
  'scope' => 'read',
  'ro' => true,
  'destr' => false,
  'open' => false,
);

	public function description() {
		return 'Lists available invoice templates.';
	}

	public function input_schema() {
		return T::obj([]);
	}

	protected function execute( array $input ) {
		if(!class_exists("\SHOPEXPLORER\Modules\SHOPEX_InvoiceRenderer") && file_exists(SHOPEX_PATH."inc/Modules/InvoiceRenderer.php")){require_once SHOPEX_PATH."inc/Modules/InvoiceRenderer.php";} if(!class_exists("\SHOPEXPLORER\Modules\SHOPEX_InvoiceRenderer")){return self::err("unavailable","Invoice module not available.");} return self::ok(["templates"=>\SHOPEXPLORER\Modules\SHOPEX_InvoiceRenderer::get_templates()]);
	}
}
