<?php
/**
 * MCP tool: shopex/list-print-templates.
 *
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP\Abilities\InvoicesPrinting;

use SHOPEXPLORER\MCP\Services\StoreTool as T;
use SHOPEXPLORER\MCP\Services\StoreProducts as SP;

defined( 'ABSPATH' ) || exit;

class ListPrintTemplates extends T {

	protected $meta = array (
  'name' => 'shopex/list-print-templates',
  'label' => 'List print templates',
  'cat' => 'invoices_printing',
  'pol' => '',
  'scope' => 'read',
  'ro' => true,
  'destr' => false,
  'open' => false,
);

	public function description() {
		return 'Lists order sheet / packing slip templates and whether each is Pro-only.';
	}

	public function input_schema() {
		return T::obj([]);
	}

	protected function execute( array $input ) {
		if(!class_exists("\SHOPEX\Printing\SHOPEX_DocumentRenderer")){return self::err("unavailable","Printing module not available.");} return self::ok(["templates"=>array_values(\SHOPEX\Printing\SHOPEX_DocumentRenderer::templates())]);
	}
}
