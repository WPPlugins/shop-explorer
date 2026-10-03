<?php
/**
 * Invoice Template: Minimal
 *
 * Clean white background with simple table layout.
 * Delegated to unified SHOPEX_InvoiceRenderer.
 *
 * @package SHOPEXPLORER
 * @since 1.5.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once SHOPEX_PATH . 'inc/Modules/InvoiceRenderer.php';
echo \SHOPEXPLORER\Modules\SHOPEX_InvoiceRenderer::render( 'minimal', $data ?? [], true );
