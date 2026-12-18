<?php
/**
 * MCP tool: shopex/list-expenses.
 *
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP\Abilities\Expenses;

use SHOPEXPLORER\MCP\Services\StoreTool as T;
use SHOPEXPLORER\MCP\Services\StoreProducts as SP;

defined( 'ABSPATH' ) || exit;

class ListExpenses extends T {

	protected $meta = array (
  'name' => 'shopex/list-expenses',
  'label' => 'List expenses',
  'cat' => 'expenses',
  'pol' => '',
  'scope' => 'read',
  'ro' => true,
  'destr' => false,
  'open' => false,
);

	public function description() {
		return 'Lists expenses with optional category and date filters, plus the total.';
	}

	public function input_schema() {
		return T::obj(array_merge(T::pg(),['category'=>T::p('string',''),'date_from'=>T::p('string','Y-m-d.'),'date_to'=>T::p('string','Y-m-d.')]));
	}

	protected function execute( array $input ) {
		return self::ok(\SHOPEXPLORER\MCP\Services\StoreExpenses::list($input));
	}
}
