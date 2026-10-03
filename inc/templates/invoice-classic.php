<?php
/**
 * Invoice Template: Classic
 *
 * Traditional invoice layout with professional borders.
 * Delegated to unified SHOPEX_InvoiceRenderer.
 *
 * @package SHOPEXPLORER
 * @since 1.5.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once SHOPEX_PATH . 'inc/Modules/InvoiceRenderer.php';
echo \SHOPEXPLORER\Modules\SHOPEX_InvoiceRenderer::render( 'classic', $data ?? [], true );
