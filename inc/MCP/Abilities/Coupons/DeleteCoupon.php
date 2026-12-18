<?php
/**
 * MCP tool: shopex/delete-coupon.
 *
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP\Abilities\Coupons;

use SHOPEXPLORER\MCP\Services\StoreTool as T;
use SHOPEXPLORER\MCP\Services\StoreProducts as SP;

defined( 'ABSPATH' ) || exit;

class DeleteCoupon extends T {

	protected $meta = array (
  'name' => 'shopex/delete-coupon',
  'label' => 'Delete coupon',
  'cat' => 'coupons',
  'pol' => 'delete',
  'scope' => 'delete',
  'ro' => false,
  'destr' => true,
  'open' => false,
);

	public function description() {
		return 'Deletes a coupon (trash unless force=true). Dry run by default.';
	}

	public function input_schema() {
		return T::obj(['coupon_id'=>T::p('integer','Coupon ID.',['minimum'=>1]),'force'=>T::p('boolean','',['default'=>false]),'dry_run'=>self::dry_run_schema(true)],['coupon_id']);
	}

	protected function execute( array $input ) {
		$c=new \WC_Coupon((int)$input["coupon_id"]); if(!$c->get_id()){return self::err("coupon_not_found","Coupon not found.");} $prev=["id"=>$c->get_id(),"code"=>$c->get_code()]; if(!isset($input["dry_run"])||!empty($input["dry_run"])){return self::ok($prev,["dry_run"=>true]);} $c->delete(!empty($input["force"])); return self::ok($prev+["deleted"=>true]);
	}
}
