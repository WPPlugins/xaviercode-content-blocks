<?php
/**
 * The parts of Otter Blocks 3.2.7's Base_CSS (ThemeIsle, GPL-2.0-or-later) that the six copied block CSS classes use.
 * Same code as Otter's, so the generated CSS is the same.
 *
 * @package Xaviercode_Content_Blocks
 */

namespace Xaviercode\ContentBlocks\Otter;

defined( 'ABSPATH' ) || exit;

/**
 * Base class of the copied block CSS classes.
 */
class Base_CSS {

	/**
	 * Block library name.
	 *
	 * @var string
	 */
	protected $library_prefix = 'themeisle-blocks';

	/**
	 * Is the value empty (zero is not)?
	 *
	 * @param mixed $value Value.
	 * @return bool
	 */
	public function is_empty( $value ) {
		return empty( $value ) && 0 !== $value;
	}

	/**
	 * Attribute value or a default.
	 *
	 * @param mixed $attr          Value.
	 * @param mixed $default_value Default.
	 * @return mixed
	 */
	public function get_attr_value( $attr, $default_value = 'unset' ) {
		return ! $this->is_empty( $attr ) ? $attr : $default_value;
	}

	/**
	 * Google fonts are not used by the copied blocks' CSS on its own; kept for compatibility.
	 *
	 * @param array $attr Attributes.
	 */
	public function get_google_fonts( $attr ) {
	}

	/**
	 * HEX to RGBA (Otter's code).
	 *
	 * @param string   $color   Colour.
	 * @param bool|int $opacity Opacity.
	 * @return string
	 */
	public static function hex2rgba( $color, $opacity = false ) {
		$default = 'rgb(0,0,0)';
		if ( empty( $color ) ) {
			return $default;
		}
		if ( '#' == $color[0] ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- Otter's code.
			$color = substr( $color, 1 );
		}
		if ( strlen( $color ) == 6 ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual
			$hex = array( $color[0] . $color[1], $color[2] . $color[3], $color[4] . $color[5] );
		} elseif ( strlen( $color ) == 3 ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual
			$hex = array( $color[0] . $color[0], $color[1] . $color[1], $color[2] . $color[2] );
		} else {
			return $default;
		}
		$rgb = array_map( 'hexdec', $hex );
		if ( $opacity >= 0 ) {
			if ( abs( $opacity ) > 1 ) {
				$opacity = 1.0;
			}
			return 'rgba( ' . implode( ',', $rgb ) . ',' . $opacity . ' )';
		}
		return 'rgb( ' . implode( ',', $rgb ) . ' )';
	}

	/**
	 * A colour slug becomes WordPress's CSS variable; colours and variables stay as they are.
	 *
	 * @param string|null $slug Slug or colour.
	 * @return string|null
	 */
	public static function get_color_css_variable( $slug ) {
		if ( empty( $slug ) ) {
			return $slug;
		}
		if ( strpos( $slug, '#' ) === 0 || strpos( $slug, 'rgb' ) === 0 || strpos( $slug, 'hsl' ) === 0 || strpos( $slug, 'var(' ) === 0 ) {
			return $slug;
		}
		return 'var(--wp--preset--color--' . strtolower( preg_replace( '/[^a-z0-9-_]/', '', $slug ) ) . ')';
	}

	/**
	 * Colour value.
	 *
	 * @param string|null $value Value.
	 * @return string|null
	 */
	public static function resolve_color_value( $value ) {
		return self::get_color_css_variable( $value );
	}

	/**
	 * Is it an image URL?
	 *
	 * @param mixed $url URL.
	 * @return bool
	 */
	public static function is_image_url( $url ) {
		return is_string( $url ) && ( preg_match( '/\.(jpeg|jpg|png|gif|svg|bmp|ico|tiff|webp)$/i', $url ) || preg_match( '/\/dynamic\/?.[^"]*/i', $url ) );
	}
}
