<?php
/**
 * MCP tool: shopex/update-expense.
 *
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP\Abilities\Expenses;

use SHOPEXPLORER\MCP\Services\StoreTool as T;
use SHOPEXPLORER\MCP\Services\StoreProducts as SP;

defined( 'ABSPATH' ) || exit;

class UpdateExpense extends T {

	protected $meta = array (
  'name' => 'shopex/update-expense',
  'label' => 'Update expense',
  'cat' => 'expenses',
  'pol' => '',
  'scope' => 'write',
  'ro' => false,
  'destr' => false,
  'open' => false,
);

	public function description() {
		return 'Updates an expense by ID.';
	}

	public function input_schema() {
		return T::obj(array_merge(['expense_id'=>T::p('integer','Expense ID.',['minimum'=>1])],['name'=>T::p('string','Expense title.'),'amount'=>T::p('number','Amount.',['minimum'=>0]),'category'=>T::p('string','Category.'),'expense_date'=>T::p('string','Y-m-d H:i:s or Y-m-d.'),'is_recurring'=>T::p('boolean',''),'notes'=>T::p('string','')]),['expense_id']);
	}

	protected function execute( array $input ) {
		$r=\SHOPEXPLORER\MCP\Services\StoreExpenses::update((int)$input["expense_id"],$input); return is_wp_error($r)?$r:self::ok(["expense"=>$r]);
	}
}
