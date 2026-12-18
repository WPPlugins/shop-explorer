<?php
/**
 * MCP tool: shopex/create-coupon.
 *
 * @package SHOPEXPLORER
 */

namespace SHOPEXPLORER\MCP\Abilities\Coupons;

use SHOPEXPLORER\MCP\Services\StoreTool as T;
use SHOPEXPLORER\MCP\Services\StoreProducts as SP;

defined( 'ABSPATH' ) || exit;

class CreateCoupon extends T {

	protected $meta = array (
  'name' => 'shopex/create-coupon',
  'label' => 'Create coupon',
  'cat' => 'coupons',
  'pol' => '',
  'scope' => 'publish',
  'ro' => false,
  'destr' => false,
  'open' => false,
);

	public function description() {
		return 'Creates a coupon. Published coupons are usable immediately by customers, so this needs publish scope; pass status=draft to stage it.';
	}

	public function input_schema() {
		return T::obj(['code'=>T::p('string','Coupon code.'),'discount_type'=>T::p('string','Type.',['enum'=>['percent','fixed_cart','fixed_product']]),'amount'=>T::p(['string','number'],'Discount amount.'),'description'=>T::p('string',''),'date_expires'=>T::p('string','Y-m-d; empty clears.'),'usage_limit'=>T::p('integer','0 = unlimited.'),'usage_limit_per_user'=>T::p('integer',''),'minimum_amount'=>T::p('string',''),'maximum_amount'=>T::p('string',''),'individual_use'=>T::p('boolean',''),'free_shipping'=>T::p('boolean',''),'product_ids'=>T::p('array','',['items'=>['type'=>'integer']]),'exclude_product_ids'=>T::p('array','',['items'=>['type'=>'integer']]),'product_categories'=>T::p('array','Category IDs.',['items'=>['type'=>'integer']]),'status'=>T::p('string','',['enum'=>['publish','draft']])],['code','discount_type','amount']);
	}

	protected function execute( array $input ) {
		$c=new \WC_Coupon(); if(wc_get_coupon_id_by_code($input["code"])){return self::err("coupon_exists","A coupon with this code already exists.");} $c->set_status("publish"); $m=["code"=>"set_code","discount_type"=>"set_discount_type","amount"=>"set_amount","description"=>"set_description","usage_limit"=>"set_usage_limit","usage_limit_per_user"=>"set_usage_limit_per_user","minimum_amount"=>"set_minimum_amount","maximum_amount"=>"set_maximum_amount","individual_use"=>"set_individual_use","free_shipping"=>"set_free_shipping","product_ids"=>"set_product_ids","exclude_product_ids"=>"set_excluded_product_ids","product_categories"=>"set_product_categories","status"=>"set_status"]; foreach($m as $k=>$fn){ if(isset($input[$k])){ $v=$input[$k]; if(is_array($v)){$v=array_map("absint",$v);}elseif(is_string($v)){$v=sanitize_text_field($v);} $c->$fn($v);} } if(isset($input["date_expires"])){$c->set_date_expires($input["date_expires"]===""?null:sanitize_text_field($input["date_expires"]));} $id=$c->save(); return self::ok(["id"=>$id,"code"=>$c->get_code()]);
	}
}
