<?php
/**
 * MCP tool: shopex/get-coupon.
 *
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP\Abilities\Coupons;

use SHOPEXPLORER\MCP\Services\StoreTool as T;
use SHOPEXPLORER\MCP\Services\StoreProducts as SP;

defined( 'ABSPATH' ) || exit;

class GetCoupon extends T {

	protected $meta = array (
  'name' => 'shopex/get-coupon',
  'label' => 'Get coupon',
  'cat' => 'coupons',
  'pol' => '',
  'scope' => 'read',
  'ro' => true,
  'destr' => false,
  'open' => false,
);

	public function description() {
		return 'Coupon detail by ID or code.';
	}

	public function input_schema() {
		return T::obj(['coupon_id'=>T::p('integer','Coupon ID.'),'code'=>T::p('string','Coupon code.')]);
	}

	protected function execute( array $input ) {
		$c=new \WC_Coupon(!empty($input["coupon_id"])?(int)$input["coupon_id"]:sanitize_text_field($input["code"]??"")); if(!$c->get_id()){return self::err("coupon_not_found","Coupon not found.");} return self::ok(["id"=>$c->get_id(),"code"=>$c->get_code(),"type"=>$c->get_discount_type(),"amount"=>$c->get_amount(),"description"=>$c->get_description(),"usage"=>$c->get_usage_count(),"usage_limit"=>$c->get_usage_limit(),"usage_limit_per_user"=>$c->get_usage_limit_per_user(),"minimum_amount"=>$c->get_minimum_amount(),"maximum_amount"=>$c->get_maximum_amount(),"free_shipping"=>$c->get_free_shipping(),"individual_use"=>$c->get_individual_use(),"product_ids"=>$c->get_product_ids(),"excluded_product_ids"=>$c->get_excluded_product_ids(),"product_categories"=>$c->get_product_categories(),"expires"=>$c->get_date_expires()?$c->get_date_expires()->date("Y-m-d"):null,"status"=>$c->get_status()]);
	}
}
