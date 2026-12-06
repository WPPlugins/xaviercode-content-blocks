<?php
/**
 * Otter block names (WordPress.org edition).
 *
 * The WordPress.org edition of this plugin does not include "All Otter blocks and extensions". This small class
 * keeps what the Otter layouts module asks of it: the module is never on, only the six layout blocks are handled,
 * and the names of the other Otter blocks are still known so that a page converted elsewhere can be given back
 * to Otter.
 *
 * @package Xaviercode_Content_Blocks
 */

defined( 'ABSPATH' ) || exit;

/**
 * Otter block names.
 */
final class Xaviercode_Content_Blocks_Otter {

	const OTTER_VERSION = '3.2.7';

	/**
	 * Otter blocks beyond the six of 0.4: part => array( build folder, renderer class under
	 * Xaviercode\ContentBlocks\Otter\ ('' = static block), needs WooCommerce ).
	 */
	const BLOCKS = array(
		'about-author'              => array( 'blocks', 'Render\About_Author_Block', false ),
		'accordion'                 => array( 'blocks', '', false ),
		'accordion-item'            => array( 'blocks', '', false ),
		'circle-counter'            => array( 'blocks', '', false ),
		'content-generator'         => array( 'blocks', '', false ),
		'content-slider'            => array( 'blocks', '', false ),
		'countdown'                 => array( 'blocks', '', false ),
		'flip'                      => array( 'blocks', '', false ),
		'form'                      => array( 'blocks', '', false ),
		'form-captcha'              => array( 'blocks', 'Render\Form_Captcha_Block', false ),
		'form-input'                => array( 'blocks', '', false ),
		'form-nonce'                => array( 'blocks', 'Render\Form_Nonce_Block', false ),
		'form-textarea'             => array( 'blocks', '', false ),
		'form-multiple-choice'      => array( 'blocks', 'Render\Form_Multiple_Choice_Block', false ),
		'google-map'                => array( 'blocks', 'Render\Google_Map_Block', false ),
		'icon-list'                 => array( 'blocks', '', false ),
		'icon-list-item'            => array( 'blocks', '', false ),
		'leaflet-map'               => array( 'blocks', 'Render\Leaflet_Map_Block', false ),
		'lottie'                    => array( 'blocks', '', false ),
		'plugin-cards'              => array( 'blocks', 'Render\Plugin_Card_Block', false ),
		'popup'                     => array( 'blocks', '', false ),
		'modal'                     => array( 'blocks', 'Pro\Render\Modal_Block', false ),
		'posts-grid'                => array( 'blocks', 'Render\Posts_Grid_Block', false ),
		'pricing'                   => array( 'blocks', '', false ),
		'progress-bar'              => array( 'blocks', '', false ),
		'review'                    => array( 'blocks', 'Render\Review_Block', false ),
		'service'                   => array( 'blocks', '', false ),
		'sharing-icons'             => array( 'blocks', 'Render\Sharing_Icons_Block', false ),
		'slider'                    => array( 'blocks', '', false ),
		'stripe-checkout'           => array( 'blocks', 'Render\Stripe_Checkout_Block', false ),
		'tabs'                      => array( 'blocks', '', false ),
		'tabs-item'                 => array( 'blocks', '', false ),
		'testimonials'              => array( 'blocks', '', false ),
		'timeline'                  => array( 'blocks', '', false ),
		'timeline-item'             => array( 'blocks', '', false ),
		'add-to-cart-button'        => array( 'pro', 'Pro\Render\Add_To_Cart_Button_Block', true ),
		'business-hours'            => array( 'pro', '', false ),
		'business-hours-item'       => array( 'pro', '', false ),
		'form-file'                 => array( 'blocks', 'Pro\Render\Form_File_Block', false ),
		'form-hidden-field'         => array( 'blocks', 'Pro\Render\Form_Hidden_Block', false ),
		'form-stripe-field'         => array( 'blocks', 'Pro\Render\Form_Stripe_Block', false ),
		'product-add-to-cart'       => array( 'pro', 'Pro\Render\WooCommerce\Product_Add_To_Cart_Block', true ),
		'product-images'            => array( 'pro', 'Pro\Render\WooCommerce\Product_Images_Block', true ),
		'product-meta'              => array( 'pro', 'Pro\Render\WooCommerce\Product_Meta_Block', true ),
		'product-price'             => array( 'pro', 'Pro\Render\WooCommerce\Product_Price_Block', true ),
		'product-rating'            => array( 'pro', 'Pro\Render\WooCommerce\Product_Rating_Block', true ),
		'product-related-products'  => array( 'pro', 'Pro\Render\WooCommerce\Product_Related_Products_Block', true ),
		'product-short-description' => array( 'pro', 'Pro\Render\WooCommerce\Product_Short_Description_Block', true ),
		'product-stock'             => array( 'pro', 'Pro\Render\WooCommerce\Product_Stock_Block', true ),
		'product-tabs'              => array( 'pro', 'Pro\Render\WooCommerce\Product_Tabs_Block', true ),
		'product-title'             => array( 'pro', 'Pro\Render\WooCommerce\Product_Title_Block', true ),
		'product-upsells'           => array( 'pro', 'Pro\Render\WooCommerce\Product_Upsells_Block', true ),
		'review-comparison'         => array( 'pro', 'Pro\Render\Review_Comparison_Block', false ),
	);

	/**
	 * Is the module working? Never in this edition.
	 *
	 * @return bool
	 */
	public static function enabled() {
		return false;
	}

	/**
	 * Every Otter block part this website handles (the six layout blocks).
	 *
	 * @param bool $always Every Otter block name (giving pages back to Otter must know them all).
	 * @return array<string,string> Otter part => Xaviercode block name.
	 */
	public static function all_blocks( $always = false ) {
		$out = Xaviercode_Content_Blocks_Legacy::BLOCKS;
		if ( $always ) {
			foreach ( array_keys( self::BLOCKS ) as $part ) {
				$out[ $part ] = 'xaviercode/legacy-' . $part;
			}
		}
		return $out;
	}

	/**
	 * Start: nothing to start in this edition.
	 */
	public static function boot() {
	}
}
