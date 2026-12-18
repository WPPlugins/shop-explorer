<?php
/**
 * MCP tool: shopex/delete-expense.
 *
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP\Abilities\Expenses;

use SHOPEXPLORER\MCP\Services\StoreTool as T;
use SHOPEXPLORER\MCP\Services\StoreProducts as SP;

defined( 'ABSPATH' ) || exit;

class DeleteExpense extends T {

	protected $meta = array (
  'name' => 'shopex/delete-expense',
  'label' => 'Delete expense',
  'cat' => 'expenses',
  'pol' => 'delete',
  'scope' => 'delete',
  'ro' => false,
  'destr' => true,
  'open' => false,
);

	public function description() {
		return 'Deletes an expense. Dry run by default.';
	}

	public function input_schema() {
		return T::obj(['expense_id'=>T::p('integer','Expense ID.',['minimum'=>1]),'dry_run'=>self::dry_run_schema(true)],['expense_id']);
	}

	protected function execute( array $input ) {
		$id=(int)$input["expense_id"]; $row=\SHOPEXPLORER\MCP\Services\StoreExpenses::get($id); if(!$row){return self::err("expense_not_found","Expense not found.");} if(!isset($input["dry_run"])||!empty($input["dry_run"])){return self::ok(["expense"=>$row],["dry_run"=>true]);} \SHOPEXPLORER\MCP\Services\StoreExpenses::delete($id); return self::ok(["deleted"=>$id]);
	}
}
