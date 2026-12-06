<?php
/**
 * Tools > Otter layouts (WordPress.org edition): this edition has no "All Otter blocks and extensions" settings.
 *
 * @package Xaviercode_Content_Blocks
 */

defined( 'ABSPATH' ) || exit;

/**
 * Settings screen part for the Otter blocks and extensions: none in this edition.
 */
final class Xaviercode_Content_Blocks_Otter_Admin {

	/**
	 * The fields: none.
	 *
	 * @param array $s Settings.
	 */
	public static function fields( $s ) {
		unset( $s );
	}

	/**
	 * Save: nothing to add in this edition.
	 *
	 * @param array $s    Settings (Otter layouts) being saved.
	 * @param array $post Posted values (unslashed).
	 * @return array Settings, unchanged.
	 */
	public static function save( $s, $post ) {
		unset( $post );
		return $s;
	}
}
