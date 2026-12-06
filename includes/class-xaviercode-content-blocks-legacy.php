<?php
/**
 * Otter layouts: pages built with the Otter Blocks plugin keep their look, and stay editable, after Otter is
 * switched off.
 *
 * What Otter adds around its six layout blocks (section/columns, column, heading, button group, button, icon) is CSS
 * only: the blocks' saved HTML is what visitors get. This module prints the same CSS in the same places, by Otter's
 * own rules:
 *  - the four block stylesheets (copied from Otter 3.2.7, GPL) in the page head, only on pages whose content, or a
 *    reusable block it uses, holds one of those blocks; plus WordPress's own button stylesheet, which Otter's button
 *    pulled in;
 *  - each post's block CSS in the footer, for the main post, every reusable block it uses and every other post shown
 *    with its full content. WordPress.org edition: written here from the blocks' settings by the copies of Otter's
 *    CSS writers (Xaviercode_Content_Blocks_Legacy_Css, plain values only). The CSS Otter saved in post meta, Otter's CSS
 *    files and Otter's per-block "Custom CSS" are never printed (custom CSS belongs in the Site Editor or the
 *    Customizer, Additional CSS);
 *  - the button defaults Otter printed on every page, written from Otter's saved defaults (colours, sizes, names);
 *  - Font Awesome 5.15.4 (handles xaviercode-content-blocks-fa5 and xaviercode-content-blocks-fa4-shims) in the footer on pages with an icon
 *    block or an icon button, and, if switched on, on pages whose HTML blocks use Font Awesome classes.
 * The editor side (class Xaviercode_Content_Blocks_Legacy_Convert) turns Otter's blocks into Xaviercode blocks with the
 * same HTML, so they open and edit normally.
 *
 * It all stays silent while Otter is active, and on a website with no Otter content ("automatic" setting).
 *
 * @package Xaviercode_Content_Blocks
 */

defined( 'ABSPATH' ) || exit;

/**
 * Front end of the Otter layouts module.
 */
final class Xaviercode_Content_Blocks_Legacy {

	const OPTION        = 'xaviercode_content_blocks_legacy';
	const META_OTTER    = '_themeisle_gutenberg_block_styles';
	const META_FILE     = '_themeisle_gutenberg_block_stylesheet';
	const META_CHANGED  = '_xaviercode_legacy_css_changed';

	/** Otter block name part => Xaviercode block name. */
	const BLOCKS = array(
		'advanced-columns'   => 'xaviercode/legacy-section',
		'advanced-column'    => 'xaviercode/legacy-column',
		'advanced-heading'   => 'xaviercode/legacy-heading',
		'button-group'       => 'xaviercode/legacy-buttons',
		'button'             => 'xaviercode/legacy-button',
		'font-awesome-icons' => 'xaviercode/legacy-icon',
	);

	/** Stylesheet => the blocks that need it (Otter: columns covers column, button group covers button). */
	const STYLES = array(
		'advanced-columns'   => array( 'advanced-columns', 'advanced-column' ),
		'advanced-heading'   => array( 'advanced-heading' ),
		'button-group'       => array( 'button-group', 'button' ),
		'font-awesome-icons' => array( 'font-awesome-icons' ),
	);

	/** @var bool Inside get_the_excerpt (Otter skips excerpts). */
	private static $in_excerpt = false;

	/** @var array<int,bool> Posts whose CSS is already handled on this page. */
	private static $done = array();

	/** @var array<string,bool> Stylesheets already enqueued. */
	private static $styles_done = array();

	/** @var bool Font Awesome needed on this page. */
	private static $fa = false;

	/**
	 * Defaults. mode: off (default: nothing changes), auto = on when Otter is not active and the website holds Otter
	 * content, on.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'mode'       => 'off', // Off until switched on in Tools > Otter layouts.
			'fa_html'    => 0,     // Also load Font Awesome where HTML blocks use fa- classes.
			'conditions' => 1,     // Otter's visibility conditions.
			// The names conditions may read (Tools > Otter layouts, administrators only). Empty: none is read.
			'user_meta_keys' => array(),
			'post_meta_keys' => array(),
			'cookie_names'   => array(),
		);
	}

	/**
	 * Settings.
	 *
	 * @return array
	 */
	public static function settings() {
		$s = get_option( self::OPTION, array() );
		return is_array( $s ) ? array_merge( self::defaults(), array_intersect_key( $s, self::defaults() ) ) : self::defaults();
	}

	/**
	 * Is Otter itself running?
	 *
	 * @return bool
	 */
	public static function otter_active() {
		return defined( 'OTTER_BLOCKS_VERSION' ) || class_exists( 'ThemeIsle\GutenbergBlocks\Main', false );
	}

	/**
	 * Does this website hold Otter content? Cached; refreshed when a post is saved.
	 *
	 * @return bool
	 */
	public static function site_has_legacy() {
		$c = get_transient( 'xaviercode_cb_legacy_present' );
		if ( false !== $c ) {
			return '1' === $c;
		}
		global $wpdb;
		$found = (bool) $wpdb->get_var( "SELECT ID FROM {$wpdb->posts} WHERE post_status IN ('publish','private','draft','pending','future') AND ( post_content LIKE '%wp:themeisle-blocks/%' OR post_content LIKE '%wp:xaviercode/legacy-%' ) LIMIT 1" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( ! $found ) {
			$found = (bool) $wpdb->get_var( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value <> '' LIMIT 1", self::META_OTTER ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		set_transient( 'xaviercode_cb_legacy_present', $found ? '1' : '0', DAY_IN_SECONDS );
		return $found;
	}

	/**
	 * Is the module working?
	 *
	 * @return bool
	 */
	public static function active() {
		if ( self::otter_active() ) {
			return false;
		}
		$mode = self::settings()['mode'];
		if ( 'off' === $mode ) {
			return false;
		}
		return 'on' === $mode || self::site_has_legacy();
	}

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'plugins_loaded', array( __CLASS__, 'boot' ), 20 );
	}

	/**
	 * Once every plugin is loaded (Otter loads after this plugin): with the module off, or Otter running, nothing is
	 * registered, so every page stays exactly as it was.
	 */
	public static function boot() {
		if ( ! self::active() ) {
			return;
		}
		add_action( 'init', array( __CLASS__, 'register_assets' ), 20 );
		add_action( 'save_post', array( __CLASS__, 'forget_presence' ) );
		Xaviercode_Content_Blocks_Legacy_Convert::boot();
		Xaviercode_Content_Blocks_Legacy_Css::init();
		Xaviercode_Content_Blocks_Legacy_Conditions::init();
		Xaviercode_Content_Blocks_Otter::boot(); // All other Otter blocks and extensions, only when switched on.
		if ( is_admin() ) {
			return;
		}
		add_action( 'wp', array( __CLASS__, 'front' ), 10 );
	}

	/**
	 * Forget the cached "has Otter content" answer when content changes.
	 */
	public static function forget_presence() {
		delete_transient( 'xaviercode_cb_legacy_present' );
	}

	/**
	 * Register the stylesheets (with their file path, so WordPress prints them inline like Otter's).
	 */
	public static function register_assets() {
		$url = plugin_dir_url( XAVIERCODE_CONTENT_BLOCKS_FILE );
		$dir = XAVIERCODE_CONTENT_BLOCKS_DIR;
		foreach ( array_keys( self::STYLES ) as $name ) {
			$handle = 'xaviercode-legacy-' . $name;
			wp_register_style( $handle, $url . 'assets/legacy/css/' . $name . '.css', array(), XAVIERCODE_CONTENT_BLOCKS_VERSION );
			wp_style_add_data( $handle, 'path', $dir . 'assets/legacy/css/' . $name . '.css' );
		}
		self::register_fa();
	}

	/**
	 * Font Awesome, under this plugin's own handles (WordPress.org edition).
	 */
	public static function register_fa() {
		$url    = plugin_dir_url( XAVIERCODE_CONTENT_BLOCKS_FILE ) . 'assets/vendor/fontawesome/css/';
		foreach ( array( 'xaviercode-content-blocks-fa5' => 'all.min.css', 'xaviercode-content-blocks-fa4-shims' => 'v4-shims.min.css' ) as $handle => $file ) {
			wp_register_style( $handle, $url . $file, array(), '5.15.4' );
		}
	}

	/**
	 * Front-end hooks, once the query is known.
	 */
	public static function front() {
		if ( ! self::active() ) {
			return;
		}
		add_filter( 'get_the_excerpt', array( __CLASS__, 'excerpt_start' ), 1 );
		add_filter( 'get_the_excerpt', array( __CLASS__, 'excerpt_end' ), 20 );
		add_filter( 'render_block', array( __CLASS__, 'watch_block' ), 10, 2 );
		add_action( 'wp_footer', array( __CLASS__, 'print_global_css' ), 10 );
		add_action( 'wp_footer', array( __CLASS__, 'enqueue_fa' ), 11 );
		add_action( 'enqueue_block_assets', array( __CLASS__, 'enqueue_block_styles' ) );

		$main = 0;
		if ( is_singular() ) {
			$main = (int) get_queried_object_id();
			self::post_css( $main, false );
		}
		add_filter(
			'the_content',
			static function ( $content ) use ( $main ) {
				$id = (int) get_the_ID();
				if ( ! self::$in_excerpt && $id && $id !== $main ) {
					self::post_css( $id, true );
				}
				return $content;
			}
		);
	}

	/**
	 * Otter does not add CSS for content shown as an excerpt.
	 *
	 * @param string $excerpt Excerpt.
	 * @return string
	 */
	public static function excerpt_start( $excerpt ) {
		self::$in_excerpt = true;
		return $excerpt;
	}

	/**
	 * End of an excerpt.
	 *
	 * @param string $excerpt Excerpt.
	 * @return string
	 */
	public static function excerpt_end( $excerpt ) {
		self::$in_excerpt = false;
		return $excerpt;
	}

	/**
	 * Blocks found in content (Otter's names and ours), following reusable blocks.
	 *
	 * @param string $content Post content.
	 * @param array  $seen    Reusable blocks already followed.
	 * @return array<string,bool> Otter block name part => true.
	 */
	public static function blocks_in( $content, &$seen = array() ) {
		$found = array();
		if ( ! is_string( $content ) || ( false === strpos( $content, 'wp:themeisle-blocks/' ) && false === strpos( $content, 'wp:xaviercode/legacy-' ) && false === strpos( $content, 'wp:block' ) ) ) {
			return $found;
		}
		$names = array_flip( self::BLOCKS );
		if ( preg_match_all( '~<!--\s+wp:(themeisle-blocks/([a-z-]+)|xaviercode/legacy-[a-z]+)[\s/]~', $content, $m ) ) {
			foreach ( $m[1] as $i => $full ) {
				$part = '' !== $m[2][ $i ] ? $m[2][ $i ] : ( $names[ $full ] ?? '' );
				if ( isset( self::BLOCKS[ $part ] ) ) {
					$found[ $part ] = true;
				}
			}
		}
		if ( preg_match_all( '~<!--\s+wp:block\s+\{[^}]*"ref":(\d+)~', $content, $r ) ) {
			foreach ( $r[1] as $ref ) {
				$ref = (int) $ref;
				if ( isset( $seen[ $ref ] ) ) {
					continue;
				}
				$seen[ $ref ] = true;
				$found       += self::blocks_in( (string) get_post_field( 'post_content', $ref ), $seen );
			}
		}
		return $found;
	}

	/**
	 * The four block stylesheets (and WordPress's button stylesheet) for the main post, as Otter enqueued them.
	 */
	public static function enqueue_block_styles() {
		global $wp_query;
		if ( is_singular() ) {
			self::enqueue_styles_for( self::blocks_in( (string) get_post_field( 'post_content', get_queried_object_id() ) ) );
		} elseif ( $wp_query instanceof WP_Query && ! empty( $wp_query->posts ) ) {
			foreach ( $wp_query->posts as $p ) {
				self::enqueue_styles_for( self::blocks_in( (string) ( $p instanceof WP_Post ? $p->post_content : get_post_field( 'post_content', (int) $p ) ) ) );
			}
		}
		// Other posts shown with their full content (Otter's the_content hook).
		add_filter(
			'the_content',
			static function ( $content ) {
				$id = (int) get_the_ID();
				if ( $id ) {
					self::enqueue_styles_for( self::blocks_in( (string) get_post_field( 'post_content', $id ) ) );
				}
				return $content;
			}
		);
	}

	/**
	 * Enqueue the stylesheets the given blocks need.
	 *
	 * @param array $found Otter block name part => true.
	 */
	public static function enqueue_styles_for( $found ) {
		foreach ( self::STYLES as $style => $blocks ) {
			if ( isset( self::$styles_done[ $style ] ) ) {
				continue;
			}
			foreach ( $blocks as $b ) {
				if ( isset( $found[ $b ] ) ) {
					wp_enqueue_style( 'xaviercode-legacy-' . $style );
					self::$styles_done[ $style ] = true;
					break;
				}
			}
		}
		// As Otter: only its button block asks for WordPress's button CSS (an old v1 button group without button
		// blocks inside does not).
		if ( isset( $found['button'] ) && ! isset( self::$styles_done['wp-block-button'] ) ) {
			wp_enqueue_style( 'wp-block-button' );
			self::$styles_done['wp-block-button'] = true;
		}
	}

	/**
	 * A post's block CSS plus that of the reusable blocks it uses, written from their settings (WordPress.org edition:
	 * never the CSS Otter saved).
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	public static function css_of( $post_id ) {
		return Xaviercode_Content_Blocks_Legacy_Css::post_css( (int) $post_id );
	}

	/**
	 * Print a post's CSS in the footer (where Otter printed it). Reusable blocks are part of it.
	 *
	 * @param int  $post_id      Post ID.
	 * @param bool $from_content Called from the_content (prints last).
	 */
	public static function post_css( $post_id, $from_content ) {
		$post_id = (int) $post_id;
		if ( ! $post_id || ! has_blocks( $post_id ) ) {
			return;
		}
		add_action( 'wp_footer', static function () use ( $post_id ) { self::print_post_css( $post_id ); }, $from_content ? PHP_INT_MAX : 10 );
	}

	/**
	 * Print a post's CSS (Otter's get_post_css()).
	 *
	 * @param int $post_id Post ID.
	 */
	public static function print_post_css( $post_id ) {
		$css = self::css_of( $post_id );
		if ( '' === $css ) {
			return;
		}
		self::print_style( self::clean( $css ) );
	}

	/**
	 * Print CSS in a style element right here (in the footer, where Otter printed it), through WordPress's style
	 * functions: an inline stylesheet of its own handle, printed at once.
	 *
	 * @param string $css    CSS (already cleaned).
	 * @param string $handle Handle ('' = a new one for each).
	 */
	public static function print_style( $css, $handle = '' ) {
		static $n = 0;
		$handle = '' !== $handle ? $handle : 'xaviercode-legacy-css-' . ( ++$n );
		wp_register_style( $handle, false, array(), XAVIERCODE_CONTENT_BLOCKS_VERSION );
		wp_add_inline_style( $handle, $css );
		wp_print_styles( $handle );
	}

	/**
	 * Saved CSS must not be able to close the style element.
	 *
	 * @param string $css CSS.
	 * @return string
	 */
	public static function clean( $css ) {
		return str_ireplace( '</style', '<\/style', wp_check_invalid_utf8( (string) $css ) );
	}

	/**
	 * The button defaults Otter printed on every page.
	 */
	public static function print_global_css() {
		$css = self::global_css();
		if ( '' !== $css ) {
			self::print_style( self::clean( $css ) );
		}
	}

	/**
	 * The button defaults, written from Otter's saved defaults (colours, sizes and names checked when saved on the
	 * Tools screen). WordPress.org edition: no stored CSS text.
	 *
	 * @return string
	 */
	public static function global_css() {
		return Xaviercode_Content_Blocks_Legacy_Css::global_css();
	}

	/**
	 * Note which rendered blocks need Font Awesome (Otter's subscribe_fa()) and which stylesheets other posts need.
	 *
	 * @param string $content Block HTML.
	 * @param array  $block   Block.
	 * @return string
	 */
	public static function watch_block( $content, $block ) {
		$name  = (string) ( $block['blockName'] ?? '' );
		$attrs = isset( $block['attrs'] ) && is_array( $block['attrs'] ) ? $block['attrs'] : array();
		$orig  = isset( $attrs['otter'] ) && is_array( $attrs['otter'] ) ? $attrs['otter'] : $attrs;
		if ( 'themeisle-blocks/button' === $name || 'xaviercode/legacy-button' === $name ) {
			if ( isset( $orig['iconType'] ) && ( $orig['library'] ?? '' ) !== 'themeisle-icons' ) {
				self::$fa = true;
			}
		} elseif ( 'themeisle-blocks/font-awesome-icons' === $name || 'xaviercode/legacy-icon' === $name ) {
			if ( ! isset( $orig['library'] ) ) {
				self::$fa = true;
			}
		} elseif ( 'core/html' === $name && self::settings()['fa_html'] && preg_match( '/\bfa[bsrld]?\s+fa-[a-z0-9-]+/', $content ) ) {
			self::$fa = true;
		}
		return $content;
	}

	/**
	 * Another part (the other Otter blocks) needs Font Awesome on this page.
	 */
	public static function need_fa() {
		self::$fa = true;
	}

	/**
	 * Font Awesome in the footer when needed.
	 */
	public static function enqueue_fa() {
		if ( self::$fa ) {
			wp_enqueue_style( 'xaviercode-content-blocks-fa5' );
			wp_enqueue_style( 'xaviercode-content-blocks-fa4-shims' );
		}
	}

}
