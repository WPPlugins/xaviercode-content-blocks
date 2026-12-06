<?php
/**
 * Comparison table: a caption, a row of column headings, and rows whose first cell names the
 * row. Marked up with <caption>, <th scope="col"> and <th scope="row"> so readers, screen
 * readers and AI parsers all know which value belongs to what.
 *
 *   [xaviercode_comparison caption="Plans compared"]
 *   Feature | Basic | Pro
 *   Storage | 10 GB | 100 GB
 *   Support | Email | Phone and email
 *   [/xaviercode_comparison]
 *
 * The first line holds the headings; cells are separated by "|". A Markdown table pasted in
 * works too. JSON is still accepted, between the tags or (older form) in a json="…" attribute.
 *
 * @package Xaviercode_Content_Blocks
 */

defined( 'ABSPATH' ) || exit;

final class Xaviercode_Content_Blocks_Table {

	/** A cell as trimmed text; anything that is not a plain value becomes empty. */
	private static function cell( $value ) {
		return is_scalar( $value ) ? trim( (string) $value ) : '';
	}

	/**
	 * Tidies headings and rows. Rows with no text at all are dropped and short rows are padded
	 * with empty cells. Returns an error message when the table cannot be drawn honestly.
	 *
	 * @return array|string array( headers, rows ) or a sentence saying what is wrong.
	 */
	public static function prepare( $headers, $rows ) {
		$headers = array_map( array( __CLASS__, 'cell' ), array_values( is_array( $headers ) ? $headers : array() ) );
		if ( '' === implode( '', $headers ) ) {
			return __( 'Give the comparison table at least one column heading.', 'xaviercode-content-blocks' );
		}
		$columns = count( $headers );
		$clean   = array();
		foreach ( array_values( is_array( $rows ) ? $rows : array() ) as $index => $row ) {
			$row = array_map( array( __CLASS__, 'cell' ), array_values( is_array( $row ) ? $row : array( $row ) ) );
			if ( '' === implode( '', $row ) ) {
				continue;
			}
			if ( count( $row ) > $columns ) {
				return sprintf(
					/* translators: 1: row number, 2: number of cells in that row, 3: number of column headings */
					__( 'Row %1$d of the comparison table has %2$d cells but there are only %3$d column headings. Add a heading or remove the extra cells.', 'xaviercode-content-blocks' ),
					$index + 1,
					count( $row ),
					$columns
				);
			}
			$clean[] = array_pad( $row, $columns, '' );
		}
		return array( $headers, $clean );
	}

	/**
	 * @param string $caption            Shown above the table.
	 * @param array  $headers            Column headings.
	 * @param array  $rows               One array of cells per row.
	 * @param string $wrapper_attributes Attributes for the outer <div>, already escaped.
	 * @param string $table_class        Extra class on the <table>.
	 * @return string HTML; for a table that cannot be drawn, a notice for editors and '' for visitors.
	 */
	public static function render( $caption, $headers, $rows, $wrapper_attributes = 'class="xaviercode-comparison"', $table_class = '' ) {
		$prepared = self::prepare( $headers, $rows );
		if ( is_string( $prepared ) ) {
			return Xaviercode_Content_Blocks::notice( $prepared );
		}
		list( $headers, $rows ) = $prepared;

		$out     = '<div ' . $wrapper_attributes . '><table class="' . esc_attr( trim( 'xaviercode-comparison__table ' . $table_class ) ) . '">';
		$caption = self::cell( $caption );
		if ( '' !== $caption ) {
			$out .= '<caption>' . esc_html( $caption ) . '</caption>';
		}
		$out .= '<thead><tr>';
		foreach ( $headers as $heading ) {
			$out .= '<th scope="col">' . esc_html( $heading ) . '</th>';
		}
		$out .= '</tr></thead><tbody>';
		foreach ( $rows as $row ) {
			$out .= '<tr>';
			foreach ( $row as $i => $cell ) {
				$out .= 0 === $i ? '<th scope="row">' . esc_html( $cell ) . '</th>' : '<td>' . esc_html( $cell ) . '</td>';
			}
			$out .= '</tr>';
		}
		return $out . '</tbody></table></div>';
	}

	/** Block: xaviercode/comparison-table. */
	public static function render_block( $attributes ) {
		$caption = isset( $attributes['caption'] ) ? $attributes['caption'] : '';
		$headers = isset( $attributes['headers'] ) ? $attributes['headers'] : array();
		$rows    = isset( $attributes['rows'] ) ? $attributes['rows'] : array();
		return self::render( $caption, $headers, $rows, get_block_wrapper_attributes( array( 'class' => 'xaviercode-comparison' ) ) );
	}

	/**
	 * Reads "a | b | c" lines: the first line is the headings. Leading and trailing pipes and
	 * Markdown separator lines (|---|---|) are ignored.
	 */
	public static function from_lines( $text ) {
		$lines = preg_split( '/\R/u', (string) $text );
		$table = array();
		foreach ( is_array( $lines ) ? $lines : array() as $line ) {
			$line = trim( html_entity_decode( $line, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
			if ( '' === $line || preg_match( '/^\|?\s*:?-{2,}:?\s*(\|\s*:?-{2,}:?\s*)*\|?$/', $line ) ) {
				continue;
			}
			if ( '|' === substr( $line, 0, 1 ) ) {
				$line = substr( $line, 1 );
			}
			if ( '|' === substr( $line, -1 ) ) {
				$line = substr( $line, 0, -1 );
			}
			$table[] = array_map( 'trim', explode( '|', $line ) );
		}
		return array(
			'caption' => '',
			'headers' => $table ? array_shift( $table ) : array(),
			'rows'    => $table,
		);
	}

	/** Reads the JSON form: {"caption": "…", "headers": […], "rows": [[…], …]}. Null if unreadable. */
	public static function from_json( $json ) {
		$data = json_decode( (string) $json, true );
		if ( ! is_array( $data ) ) {
			return null;
		}
		return array(
			'caption' => isset( $data['caption'] ) ? $data['caption'] : '',
			'headers' => isset( $data['headers'] ) && is_array( $data['headers'] ) ? $data['headers'] : array(),
			'rows'    => isset( $data['rows'] ) && is_array( $data['rows'] ) ? $data['rows'] : array(),
		);
	}

	/** Shortcode: [xaviercode_comparison]. */
	public static function shortcode( $atts, $content = null, $tag = '' ) {
		$atts = is_array( $atts ) ? $atts : array();
		$text = Xaviercode_Content_Blocks::shortcode_text( $content );

		if ( isset( $atts['json'] ) ) {
			$data = self::from_json( $atts['json'] );
		} elseif ( '{' === substr( $text, 0, 1 ) ) {
			$data = self::from_json( $text );
		} else {
			$data = self::from_lines( $text );
		}
		if ( null === $data ) {
			return Xaviercode_Content_Blocks::notice( __( 'The comparison table could not be read: its JSON is not valid.', 'xaviercode-content-blocks' ) );
		}
		if ( isset( $atts['caption'] ) ) {
			$data['caption'] = $atts['caption'];
		}

		$html = self::render( $data['caption'], $data['headers'], $data['rows'], Xaviercode_Content_Blocks::class_attribute( array( 'xaviercode-comparison' ) ), '' );
		if ( '' !== $html ) {
			wp_enqueue_style( Xaviercode_Content_Blocks::STYLE );
		}
		return $html;
	}
}
