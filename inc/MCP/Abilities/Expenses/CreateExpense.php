<?php
/**
 * MCP tool: shopex/create-expense.
 *
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP\Abilities\Expenses;

use SHOPEXPLORER\MCP\Services\StoreTool as T;
use SHOPEXPLORER\MCP\Services\StoreProducts as SP;

defined( 'ABSPATH' ) || exit;

class CreateExpense extends T {

	protected $meta = array (
  'name' => 'shopex/create-expense',
  'label' => 'Create expense',
  'cat' => 'expenses',
  'pol' => '',
  'scope' => 'write',
  'ro' => false,
  'destr' => false,
  'open' => false,
);

	public function description() {
		return 'Records a store expense.';
	}

	public function input_schema() {
		return T::obj(['name'=>T::p('string','Expense title.'),'amount'=>T::p('number','Amount.',['minimum'=>0]),'category'=>T::p('string','Category.'),'expense_date'=>T::p('string','Y-m-d H:i:s or Y-m-d.'),'is_recurring'=>T::p('boolean',''),'notes'=>T::p('string','')],['name','amount','category']);
	}

	protected function execute( array $input ) {
		$r=\SHOPEXPLORER\MCP\Services\StoreExpenses::create($input); return is_wp_error($r)?$r:self::ok(["expense"=>$r]);
	}
}
