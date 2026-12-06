<?php
/**
 * Registers the three blocks, their shortcodes and their styles.
 *
 * Blocks:     xaviercode/summary, xaviercode/comparison-table, xaviercode/breadcrumb.
 * Shortcodes: [xaviercode_summary], [xaviercode_comparison], [xaviercode_breadcrumb].
 *
 * @package Xaviercode_Content_Blocks
 */

defined( 'ABSPATH' ) || exit;

final class Xaviercode_Content_Blocks {

	const STYLE  = 'xaviercode-content-blocks';
	const EDITOR = 'xaviercode-content-blocks-editor';

	/** Shortcode name => class that draws it. */
	public static function shortcodes() {
		return array(
			'xaviercode_summary'    => 'Xaviercode_Content_Blocks_Summary',
			'xaviercode_comparison' => 'Xaviercode_Content_Blocks_Table',
			'xaviercode_breadcrumb' => 'Xaviercode_Content_Blocks_Breadcrumb',
		);
	}

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_for_shortcodes' ) );
		add_filter( 'no_texturize_shortcodes', array( __CLASS__, 'no_texturize' ) );
		add_filter( 'the_content', array( __CLASS__, 'rescue_json_attributes' ), 8 );
	}

	/**
	 * A table or trail typed as [xaviercode_comparison json='{…}'] or [xaviercode_breadcrumb json='[…]'].
	 * WordPress stops reading a shortcode at the first "]", which JSON is full of, so those
	 * showed fragments of JSON instead of a table. Before WordPress reads the shortcodes, move
	 * the JSON between an opening and a closing tag, where it is read whole.
	 */
	public static function rescue_json_attributes( $content ) {
		if ( ! is_string( $content ) || false === strpos( $content, 'json=' ) ) {
			return $content;
		}
		$fixed = preg_replace_callback(
			'/\[(xaviercode_comparison|xaviercode_breadcrumb)((?:\s+[a-z_]+="[^"\]]*")*)\s+json=\'([^\']*)\'((?:\s+[a-z_]+="[^"\]]*")*)\s*\]/',
			static function ( $m ) {
				return '[' . $m[1] . $m[2] . $m[4] . ']' . $m[3] . '[/' . $m[1] . ']';
			},
			$content
		);
		return is_string( $fixed ) ? $fixed : $content;
	}

	public static function register() {
		$url     = plugin_dir_url( XAVIERCODE_CONTENT_BLOCKS_FILE );
		$dir     = plugin_dir_path( XAVIERCODE_CONTENT_BLOCKS_FILE );
		// A build-number update changes the files but not the version, so the file's time joins it.
		$ver = function ( $file ) use ( $dir ) {
			return XAVIERCODE_CONTENT_BLOCKS_VERSION . '-' . (int) @filemtime( $dir . $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a missing file only means no cache-buster.
		};

		/**
		 * Whether to load the plugin's small default stylesheet on the site. Return false to style
		 * the blocks entirely from your theme.
		 *
		 * @param bool $load Default true.
		 */
		$styles = (bool) apply_filters( 'xaviercode_content_blocks_load_styles', true );
		wp_register_style( self::STYLE, $styles ? $url . 'assets/css/content-blocks.css' : false, array(), $ver( 'assets/css/content-blocks.css' ) );
		wp_register_style( self::EDITOR, $url . 'assets/css/editor.css', array(), $ver( 'assets/css/editor.css' ) );
		wp_register_script(
			self::EDITOR,
			$url . 'assets/js/editor.js',
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n', 'wp-server-side-render' ),
			$ver( 'assets/js/editor.js' ),
			true
		);
		wp_add_inline_script(
			self::EDITOR,
			'window.xaviercodeContentBlocks = ' . wp_json_encode(
				array(
					'summaryWords' => Xaviercode_Content_Blocks_Summary::limits(),
					'homeUrl'      => home_url( '/' ),
				)
			) . ';',
			'before'
		);
		wp_set_script_translations( self::EDITOR, 'xaviercode-content-blocks', XAVIERCODE_CONTENT_BLOCKS_DIR . 'languages' );

		register_block_type( XAVIERCODE_CONTENT_BLOCKS_DIR . 'blocks/summary', array( 'render_callback' => array( 'Xaviercode_Content_Blocks_Summary', 'render_block' ) ) );
		register_block_type( XAVIERCODE_CONTENT_BLOCKS_DIR . 'blocks/comparison-table', array( 'render_callback' => array( 'Xaviercode_Content_Blocks_Table', 'render_block' ) ) );
		register_block_type( XAVIERCODE_CONTENT_BLOCKS_DIR . 'blocks/breadcrumb', array( 'render_callback' => array( 'Xaviercode_Content_Blocks_Breadcrumb', 'render_block' ) ) );

		foreach ( self::shortcodes() as $tag => $class ) {
			add_shortcode( $tag, array( $class, 'shortcode' ) );
		}
	}

	/** Load the stylesheet in the page head when the post uses one of the shortcodes. */
	public static function enqueue_for_shortcodes() {
		if ( ! is_singular() ) {
			return;
		}
		$post = get_queried_object();
		if ( ! $post instanceof WP_Post ) {
			return;
		}
		foreach ( array_keys( self::shortcodes() ) as $tag ) {
			if ( has_shortcode( $post->post_content, $tag ) ) {
				wp_enqueue_style( self::STYLE );
				return;
			}
		}
	}

	/**
	 * Table and breadcrumb shortcodes may hold JSON or addresses, which "smart quotes" would
	 * break. The summary is ordinary prose and keeps WordPress's usual typography.
	 */
	public static function no_texturize( $tags ) {
		$tags   = is_array( $tags ) ? $tags : array();
		$tags[] = 'xaviercode_comparison';
		$tags[] = 'xaviercode_breadcrumb';
		return $tags;
	}

	/**
	 * Something is wrong with a block's content. People who can edit see why, right where the
	 * block is; visitors see nothing at all (not even an HTML comment).
	 */
	public static function notice( $message ) {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return '';
		}
		wp_enqueue_style( self::STYLE );
		return '<p class="xaviercode-content-blocks-notice" role="note">' . esc_html( $message ) . '</p>';
	}

	/** True while the block editor asks the server for a preview of a block. */
	public static function is_editor_preview() {
		return defined( 'REST_REQUEST' ) && REST_REQUEST;
	}

	/**
	 * Shortcode content as plain text: tags that the editor or wpautop() wrapped around the lines
	 * are removed, line breaks are kept.
	 */
	public static function shortcode_text( $content ) {
		return trim( wp_strip_all_tags( (string) $content ) );
	}

	/** Builds a class="…" attribute for shortcode output. */
	public static function class_attribute( $classes ) {
		return 'class="' . esc_attr( implode( ' ', array_filter( (array) $classes ) ) ) . '"';
	}
}
