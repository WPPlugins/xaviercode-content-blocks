<?php
/**
 * Short summary: one paragraph of 40 to 80 words that answers the page's main question. Longer
 * text is cut at the word limit with an ellipsis; shorter text is shown as is, with a marker
 * the theme can use to flag it.
 *
 *   [xaviercode_summary]Your summary…[/xaviercode_summary]
 *
 * @package Xaviercode_Content_Blocks
 */

defined( 'ABSPATH' ) || exit;

final class Xaviercode_Content_Blocks_Summary {

	/** The word band, 40 to 80 unless a theme or plugin changes it. */
	public static function limits() {
		/**
		 * The shortest and longest summary, in words.
		 *
		 * @param array $limits array( 'min' => 40, 'max' => 80 ).
		 */
		$limits = apply_filters( 'xaviercode_content_blocks_summary_words', array( 'min' => 40, 'max' => 80 ) );
		$limits = is_array( $limits ) ? $limits : array();
		$max    = isset( $limits['max'] ) ? max( 1, (int) $limits['max'] ) : 80;
		$min    = isset( $limits['min'] ) ? max( 0, min( $max, (int) $limits['min'] ) ) : min( 40, $max );
		return array(
			'min' => $min,
			'max' => $max,
		);
	}

	/** Splits text into words on any run of white space. */
	public static function words( $text ) {
		$text  = trim( (string) $text );
		$words = preg_split( '/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY );
		if ( ! is_array( $words ) ) {
			// Not valid UTF-8: count on plain white space rather than failing.
			$words = preg_split( '/\s+/', $text, -1, PREG_SPLIT_NO_EMPTY );
		}
		return is_array( $words ) ? $words : array();
	}

	/** The summary as plain text, cut at the longest length with "…". */
	public static function clamp( $text ) {
		$words  = self::words( $text );
		$limits = self::limits();
		if ( ! $words ) {
			return '';
		}
		if ( count( $words ) > $limits['max'] ) {
			return rtrim( implode( ' ', array_slice( $words, 0, $limits['max'] ) ), '.,;:!?' ) . '…';
		}
		return implode( ' ', $words );
	}

	/**
	 * @param string $text               Plain text.
	 * @param string $wrapper_attributes Attributes for the <p>, already escaped.
	 * @return string HTML, or '' when there is no text.
	 */
	public static function render( $text, $wrapper_attributes = 'class="xaviercode-summary"' ) {
		$clamped = self::clamp( $text );
		if ( '' === $clamped ) {
			return '';
		}
		$limits = self::limits();
		$status = count( self::words( $clamped ) ) < $limits['min'] ? ' data-xaviercode-summary-status="below-min"' : '';
		return '<p ' . $wrapper_attributes . $status . '>' . esc_html( $clamped ) . '</p>';
	}

	/** Block: xaviercode/summary. */
	public static function render_block( $attributes ) {
		$text = isset( $attributes['text'] ) && is_string( $attributes['text'] ) ? $attributes['text'] : '';
		if ( '' === trim( $text ) ) {
			return '';
		}
		return self::render( $text, get_block_wrapper_attributes( array( 'class' => 'xaviercode-summary' ) ) );
	}

	/** Shortcode: [xaviercode_summary]. */
	public static function shortcode( $atts, $content = null, $tag = '' ) {
		$text = Xaviercode_Content_Blocks::shortcode_text( $content );
		// Entities such as &nbsp; would otherwise count as part of a word. esc_html() re-escapes.
		$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$html = self::render( $text, Xaviercode_Content_Blocks::class_attribute( array( 'xaviercode-summary' ) ) );
		if ( '' !== $html ) {
			wp_enqueue_style( Xaviercode_Content_Blocks::STYLE );
		}
		return $html;
	}
}
