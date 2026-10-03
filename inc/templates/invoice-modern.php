<?php
/**
 * Invoice Template: Modern
 *
 * Gradient/solid accents with rounded cards and modern typography.
 * Delegated to unified SHOPEX_InvoiceRenderer.
 *
 * @package SHOPEXPLORER
 * @since 1.5.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once SHOPEX_PATH . 'inc/Modules/InvoiceRenderer.php';
echo \SHOPEXPLORER\Modules\SHOPEX_InvoiceRenderer::render( 'modern', $data ?? [], true );
