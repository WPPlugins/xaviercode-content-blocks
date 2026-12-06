<?php
/**
 * Otter layouts, editor side: Otter's six layout blocks become Xaviercode blocks that keep the exact same HTML, so the
 * pages open in the block editor without "this block is not supported" and stay editable after Otter is gone.
 *
 * Conversion is per post, reversible and checked: the page's HTML is rendered before and after, and the new content
 * is written only when both are byte-identical. The original content is kept in post meta _xaviercode_legacy_backup
 * (and a revision), so "Restore" puts it back exactly. Otter's own attributes are kept inside each new block
 * (attribute "otter"), and Otter's saved CSS is not touched.
 *
 * Block shapes (attribute "xaviercode"):
 *  - containers (section, column, button group with blocks inside): open = the HTML before the inner blocks,
 *    close = the HTML after them; the inner blocks stay ordinary blocks;
 *  - everything else: html = the block's whole HTML; the editor edits the heading text, the button's label and link
 *    and the icon's classes inside that HTML.
 *
 * @package Xaviercode_Content_Blocks
 */

defined( 'ABSPATH' ) || exit;

/**
 * Conversion, block types, editor assets and the Tools screen.
 */
final class Xaviercode_Content_Blocks_Legacy_Convert {

	const BACKUP    = '_xaviercode_legacy_backup';
	const BACKUP_AT = '_xaviercode_legacy_backup_at';
	const CSS_BACKUP = '_xaviercode_legacy_css_backup';
	const EDITED     = '_xaviercode_legacy_edited';
	const ORIGINAL   = '_xaviercode_legacy_original';
	const NO_CSS     = 'xaviercode:no-otter-css';
	const SLUG      = 'xaviercode-otter-layouts';
	const CAP       = 'edit_others_pages';
	const DONE      = 'xaviercode_content_blocks_done'; // User meta: the result of the last action, shown once on the screen.

	/**
	 * Hooks.
	 */
	public static function init() {
		// Admin only: the Tools screen (where the module is switched on) and the "Otter is back" notice.
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_xaviercode_otter_layouts', array( __CLASS__, 'handle' ) );
		add_action( 'admin_notices', array( __CLASS__, 'otter_back_notice' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( XAVIERCODE_CONTENT_BLOCKS_FILE ), array( __CLASS__, 'action_link' ) );
	}

	/**
	 * Block types, editor assets and CSS tracking, only while the module works.
	 */
	public static function boot() {
		add_action( 'init', array( __CLASS__, 'register' ), 21 );
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'editor_script' ) );
		add_action( 'enqueue_block_assets', array( __CLASS__, 'editor_styles' ) );
		add_filter( 'update_post_metadata', array( __CLASS__, 'keep_otter_css' ), 1, 3 );
		add_filter( 'add_post_metadata', array( __CLASS__, 'keep_otter_css' ), 1, 3 );
		add_filter( 'delete_post_metadata', array( __CLASS__, 'keep_otter_css' ), 1, 3 );
	}

	/**
	 * Before Otter's saved CSS of a converted post is first changed (WordPress.org edition: never by this plugin),
	 * keep Otter's version, so "Restore" gives Otter back its exact CSS too. Changes nothing itself.
	 *
	 * @param mixed  $check   Short-circuit value (passed through).
	 * @param int    $post_id Post ID.
	 * @param string $key     Meta key.
	 * @return mixed
	 */
	public static function keep_otter_css( $check, $post_id, $key ) {
		if ( Xaviercode_Content_Blocks_Legacy::META_OTTER !== $key || null !== $check || ! $post_id ) {
			return $check;
		}
		if ( metadata_exists( 'post', $post_id, self::CSS_BACKUP ) || '' === (string) get_post_meta( $post_id, self::BACKUP, true ) ) {
			return $check;
		}
		$had = metadata_exists( 'post', $post_id, Xaviercode_Content_Blocks_Legacy::META_OTTER );
		// NO_CSS marks "Otter had saved no CSS for this post".
		add_post_meta( $post_id, self::CSS_BACKUP, wp_slash( $had ? (string) get_post_meta( $post_id, Xaviercode_Content_Blocks_Legacy::META_OTTER, true ) : self::NO_CSS ), true );
		return $check;
	}

	/**
	 * Was the post changed after its conversion (its content is no longer what the conversion wrote)?
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	public static function edited_since_conversion( $post_id ) {
		$old = (string) get_post_meta( $post_id, self::BACKUP, true );
		if ( '' === $old ) {
			return false;
		}
		return self::convert_content( $old )['content'] !== (string) get_post_field( 'post_content', $post_id, 'raw' );
	}

	/**
	 * Converted posts (they keep a backup of their Otter content).
	 *
	 * @return int[]
	 */
	public static function converted_ids() {
		global $wpdb;
		return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value <> ''", self::BACKUP ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Posts that hold Xaviercode layout blocks: the converted ones and those made with them later (no Otter original).
	 *
	 * @return int[]
	 */
	public static function restorable_ids() {
		global $wpdb;
		$made = $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_type NOT IN ('revision','customize_changeset') AND post_status <> 'auto-draft' AND post_content LIKE '%wp:xaviercode/legacy-%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return array_values( array_unique( array_merge( self::converted_ids(), array_map( 'intval', $made ) ) ) );
	}

	/**
	 * Turn Xaviercode layout blocks back into Otter's blocks: Otter's name, Otter's attributes (with every change made
	 * here), the same HTML. Used to give Otter back pages edited after the conversion, with those edits.
	 *
	 * @param string $content Content.
	 * @return array{content:string,changed:int}
	 */
	public static function unconvert_content( $content ) {
		$blocks  = parse_blocks( (string) $content );
		$changed = self::unconvert_blocks( $blocks );
		return array( 'content' => $changed ? serialize_blocks( $blocks ) : (string) $content, 'changed' => $changed );
	}

	/**
	 * Unconvert one parsed block list (in place). Returns the number of blocks changed.
	 *
	 * @param array $blocks Parsed blocks.
	 * @return int
	 */
	private static function unconvert_blocks( array &$blocks ) {
		$n    = 0;
		$back = array_flip( Xaviercode_Content_Blocks_Otter::all_blocks( true ) );
		foreach ( $blocks as &$b ) {
			$name = (string) $b['blockName'];
			if ( isset( $back[ $name ] ) ) {
				$b['blockName'] = 'themeisle-blocks/' . $back[ $name ];
				$b['attrs']     = isset( $b['attrs']['otter'] ) && is_array( $b['attrs']['otter'] ) ? $b['attrs']['otter'] : array();
				$n++;
			}
			if ( ! empty( $b['innerBlocks'] ) ) {
				$n += self::unconvert_blocks( $b['innerBlocks'] );
			}
		}
		unset( $b );
		return $n;
	}

	/**
	 * Put every converted post back to its Otter content (before switching Otter on again).
	 *
	 * @return int Posts restored.
	 */
	public static function restore_all() {
		$n             = 0;
		self::$skipped = 0;
		foreach ( self::restorable_ids() as $id ) {
			if ( ! self::may_edit( $id ) ) {
				++self::$skipped; // The screen's capability is not enough: each page needs its own edit right.
				continue;
			}
			$n += self::restore_post( $id ) ? 1 : 0;
		}
		return $n;
	}

	/** @var int Pages the last "Convert all", "Check all" or "Restore all" left alone: the person may not edit them. */
	public static $skipped = 0;

	/**
	 * May the current user edit this post? (edit_post, the right the block editor asks for.) A post of a type no
	 * longer registered (its plugin switched off) is left to administrators.
	 *
	 * @param int $id Post ID.
	 * @return bool
	 */
	public static function may_edit( $id ) {
		$type = get_post_type( (int) $id );
		if ( ! $type ) {
			return false;
		}
		return post_type_exists( $type ) ? current_user_can( 'edit_post', (int) $id ) : current_user_can( 'manage_options' );
	}

	/** @var array<int,string> How each post was restored in this request: "original", "edits", "edits kept aside". */
	public static $restored = array();

	/**
	 * "Otter blocks" link on the Plugins screen (the screen has no menu entry on websites without Otter content).
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_link( $links ) {
		if ( current_user_can( 'manage_options' ) ) {
			$links[] = '<a href="' . esc_url( admin_url( ( Xaviercode_Content_Blocks_Legacy::site_has_legacy() ? 'tools.php' : 'admin.php' ) . '?page=' . self::SLUG ) ) . '">' . esc_html__( 'Otter blocks', 'xaviercode-content-blocks' ) . '</a>';
		}
		return $links;
	}

	/**
	 * Otter switched on again while pages are still converted: Otter does not know the Xaviercode blocks, so those pages
	 * lose their layout styles until they are restored. Say so, with the button.
	 */
	public static function otter_back_notice() {
		if ( ! Xaviercode_Content_Blocks_Legacy::otter_active() || ! current_user_can( self::CAP ) ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! ( in_array( $screen->id, array( 'dashboard', 'plugins' ), true ) || false !== strpos( (string) $screen->id, self::SLUG ) ) ) {
			return; // Only on the Dashboard, the Plugins screen and the Otter layouts screen (a meta lookup).
		}
		$ids = array_filter( self::converted_ids(), array( __CLASS__, 'may_edit' ) ); // Only pages this person may edit.
		if ( ! $ids ) {
			return;
		}
		$url = wp_nonce_url( admin_url( 'admin-post.php?action=xaviercode_otter_layouts&do=restore_all' ), 'xaviercode_otter_layouts' );
		/* translators: %d: number of pages */
		echo '<div class="notice notice-error"><p>' . esc_html( sprintf( _n( 'Otter is active again, but %d page or block still uses the Xaviercode copies of its layouts, which Otter does not style. Restore them to Otter\'s blocks:', 'Otter is active again, but %d pages or blocks still use the Xaviercode copies of its layouts, which Otter does not style. Restore them to Otter\'s blocks:', count( $ids ), 'xaviercode-content-blocks' ), count( $ids ) ) ) . ' <a class="button button-primary" href="' . esc_url( $url ) . '">' . esc_html__( 'Restore all', 'xaviercode-content-blocks' ) . '</a></p></div>';
	}

	/**
	 * The six block types (static: their saved HTML is what visitors get) and their editor script (no post meta).
	 */
	public static function register() {
		foreach ( Xaviercode_Content_Blocks_Legacy::BLOCKS as $name ) {
			if ( WP_Block_Type_Registry::get_instance()->is_registered( $name ) ) {
				continue;
			}
			register_block_type(
				$name,
				array(
					'api_version'   => 3,
					'attributes'    => array(
						'xaviercode'   => array( 'type' => 'object', 'default' => array() ),
						'otter' => array( 'type' => 'object', 'default' => array() ),
					),
					'supports'      => array( 'inserter' => false, 'html' => false, 'className' => false, 'customClassName' => false, 'reusable' => true ),
					'editor_script' => 'xaviercode-legacy-blocks',
				)
			);
		}
		$url = plugin_dir_url( XAVIERCODE_CONTENT_BLOCKS_FILE );
		wp_register_script(
			'xaviercode-legacy-blocks',
			$url . 'assets/legacy/js/legacy-blocks.js',
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n', 'wp-data', 'wp-core-data', 'wp-plugins', 'wp-editor', 'wp-dom-ready', 'wp-hooks', 'wp-compose', 'wp-api-fetch' ),
			XAVIERCODE_CONTENT_BLOCKS_VERSION . '-' . (int) @filemtime( XAVIERCODE_CONTENT_BLOCKS_DIR . 'assets/legacy/js/legacy-blocks.js' ), // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			true
		);
		wp_set_script_translations( 'xaviercode-legacy-blocks', 'xaviercode-content-blocks', XAVIERCODE_CONTENT_BLOCKS_DIR . 'languages' );
	}

	/**
	 * Editor script, only when Otter is not active (Otter's own blocks then edit themselves).
	 */
	public static function editor_script() {
		if ( Xaviercode_Content_Blocks_Legacy::otter_active() ) {
			return;
		}
		wp_enqueue_script( 'xaviercode-legacy-blocks' );
		$post_id = (int) get_the_ID();
		wp_add_inline_script(
			'xaviercode-legacy-blocks',
			'window.xaviercodeLegacy = ' . wp_json_encode(
				array(
					'convertUrl'  => wp_nonce_url( admin_url( 'admin-post.php?action=xaviercode_otter_layouts&do=convert&post=' . $post_id ), 'xaviercode_otter_layouts' ),
					'hasOtterRaw' => $post_id ? false !== strpos( (string) get_post_field( 'post_content', $post_id ), 'wp:themeisle-blocks/' ) : false,
					'conditions'  => Xaviercode_Content_Blocks_Legacy_Conditions::enabled(),
					'inserter'    => true,
					'pageCss'     => $post_id && current_user_can( 'edit_post', $post_id ) ? Xaviercode_Content_Blocks_Legacy::clean( Xaviercode_Content_Blocks_Legacy::css_of( $post_id ) ) : '',
				)
			) . ';',
			'before'
		);
	}

	/**
	 * In the editor canvas: the same stylesheets as the front end, so layouts look like they do on the website.
	 */
	public static function editor_styles() {
		if ( ! is_admin() || Xaviercode_Content_Blocks_Legacy::otter_active() ) {
			return;
		}
		// The post WordPress opened in the editor (post.php has set it up), not a number read from the address.
		$post_id = (int) get_the_ID();
		if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$found = Xaviercode_Content_Blocks_Legacy::blocks_in( (string) get_post_field( 'post_content', $post_id ) );
		if ( ! $found ) {
			return;
		}
		foreach ( Xaviercode_Content_Blocks_Legacy::STYLES as $style => $blocks ) {
			wp_enqueue_style( 'xaviercode-legacy-' . $style );
		}
		wp_enqueue_style( 'wp-block-button' );
		wp_enqueue_style( 'xaviercode-content-blocks-fa5' );
		wp_enqueue_style( 'xaviercode-content-blocks-fa4-shims' );
		$css = Xaviercode_Content_Blocks_Legacy::global_css() . "\n" . Xaviercode_Content_Blocks_Legacy::css_of( $post_id );
		wp_add_inline_style( 'xaviercode-legacy-advanced-columns', Xaviercode_Content_Blocks_Legacy::clean( $css ) );
	}

	/**
	 * Convert one parsed block list. Returns the number of blocks changed.
	 *
	 * @param array $blocks Parsed blocks (changed in place).
	 * @return int
	 */
	public static function convert_blocks( array &$blocks ) {
		$n = 0;
		foreach ( $blocks as &$b ) {
			$name = (string) $b['blockName'];
			$all  = Xaviercode_Content_Blocks_Otter::all_blocks();
			if ( 0 === strpos( $name, 'themeisle-blocks/' ) && isset( $all[ substr( $name, 17 ) ] ) ) {
				$attrs        = is_array( $b['attrs'] ) ? $b['attrs'] : array();
				$b['blockName'] = $all[ substr( $name, 17 ) ];
				$b['attrs']     = array(
					'xaviercode'   => self::shape( $b ),
					'otter' => (object) $attrs,
				);
				$n++;
			}
			if ( ! empty( $b['innerBlocks'] ) ) {
				$n += self::convert_blocks( $b['innerBlocks'] );
			}
		}
		unset( $b );
		return $n;
	}

	/**
	 * The HTML pieces a converted block keeps.
	 *
	 * @param array $b Parsed block.
	 * @return array
	 */
	public static function shape( array $b ) {
		$ic = $b['innerContent'];
		if ( ! empty( $b['innerBlocks'] ) ) {
			$first = array_search( null, $ic, true );
			$last  = max( array_keys( $ic, null, true ) );
			$open  = implode( '', array_filter( array_slice( $ic, 0, $first ), 'is_string' ) );
			$close = implode( '', array_filter( array_slice( $ic, $last + 1 ), 'is_string' ) );
			return array( 'kind' => 'wrap', 'open' => $open, 'close' => $close );
		}
		$html = (string) $b['innerHTML'];
		$type = (string) $b['blockName'];
		// Empty containers: keep a place where blocks can be added later.
		if ( in_array( $type, array( 'xaviercode/legacy-section', 'xaviercode/legacy-column' ), true ) ) {
			$t = rtrim( $html );
			if ( preg_match( '~^(.*<div class="innerblocks-wrap">)(</div>\s*</div>)$~s', $t, $m ) || preg_match( '~^(\s*<div\b[^>]*>)(</div>)$~s', $t, $m ) ) {
				return array( 'kind' => 'wrap', 'open' => $m[1], 'close' => $m[2] . substr( $html, strlen( $t ) ) );
			}
		}
		return array( 'kind' => 'html', 'html' => $html );
	}

	/**
	 * Convert a post's content (no writing). Returns the new content and the number of blocks changed.
	 *
	 * @param string $content Content.
	 * @return array{content:string,changed:int}
	 */
	public static function convert_content( $content ) {
		$blocks  = parse_blocks( (string) $content );
		$changed = self::convert_blocks( $blocks );
		return array( 'content' => $changed ? serialize_blocks( $blocks ) : (string) $content, 'changed' => $changed );
	}

	/**
	 * What visitors get from a piece of content (blocks rendered, no theme or the_content filters).
	 *
	 * @param string $content Content.
	 * @return string
	 */
	public static function render( $content ) {
		return do_blocks( (string) $content );
	}

	/**
	 * Do two pieces of content give visitors the same HTML, byte for byte? Each side is rendered from the same
	 * per-request state of the shortcodes that number their copies on a page: a booking form of another plugin may draw
	 * itself as "booking", the second one on the same page as "booking-2", and so on, so two renders in one
	 * request would always differ by that number, and a page with a booking form was never converted. Their counters
	 * are put back to where they were before each render (and after both), so both renders see the page as a visitor
	 * does; nothing else is masked or left out. A pair that differs is rendered once more from the same state only when
	 * the clock crossed a second during it (a form that stamps the current second); a pair that differs within one
	 * second is a real difference, at once.
	 *
	 * @param string $a Content.
	 * @param string $b Content.
	 * @return bool
	 */
	public static function same_page( $a, $b ) {
		$state = self::counters();
		for ( $try = 0; $try < 2; $try++ ) {
			$t0  = time();
			$one = self::render( $a );
			self::put_back( $state );
			$two = self::render( $b );
			self::put_back( $state );
			if ( $one === $two || self::without_counters( $one ) === self::without_counters( $two ) ) {
				return true;
			}
			if ( time() === $t0 ) {
				return false; // Both rendered within the same second: the difference is real (no second to retry for).
			}
		}
		return false;
	}

	/**
	 * WordPress numbers some things anew on every render within one request (wp_unique_id(): "wp-elements-3",
	 * "wp-block-search__input-2"); a second render of the same content gets the next numbers. Those numbers are set
	 * aside when two renders are compared: everything else must be byte-identical.
	 *
	 * @param string $html Rendered HTML.
	 * @return string
	 */
	private static function without_counters( $html ) {
		return (string) preg_replace( '/\b(wp-elements-|wp-block-search__input-|wp-container-[a-z0-9-]*?is-layout-)\d+\b/', '$1#', (string) $html );
	}

	/**
	 * The static properties (per-request counters) of the classes whose shortcodes number their copies on a page, and
	 * their values now.
	 *
	 * @return array[] Each: the property, its value.
	 */
	private static function counters() {
		/**
		 * Classes whose static properties count a shortcode's copies on one page (put back before each render of the
		 * conversion's comparison).
		 *
		 * @param string[] $classes Class names.
		 */
		$classes = (array) apply_filters( 'xaviercode_content_blocks_render_counters', array() );
		$out     = array();
		foreach ( $classes as $class ) {
			if ( ! is_string( $class ) || ! class_exists( $class, false ) ) {
				continue;
			}
			try {
				$ref = new ReflectionClass( $class );
				foreach ( $ref->getProperties( ReflectionProperty::IS_STATIC ) as $prop ) {
					if ( $prop->getDeclaringClass()->getName() !== $ref->getName() ) {
						continue;
					}
					$prop->setAccessible( true );
					$out[] = array( $prop, $prop->getValue() );
				}
			} catch ( \Throwable $e ) {
				continue;
			}
		}
		return $out;
	}

	/**
	 * Put the counters back.
	 *
	 * @param array[] $state From counters().
	 */
	private static function put_back( array $state ) {
		foreach ( $state as $one ) {
			$one[0]->setValue( null, $one[1] );
		}
	}

	/**
	 * Convert one post. Writes only when the rendered page is byte-identical before and after.
	 *
	 * @param int  $post_id Post ID.
	 * @param bool $write   False = check only.
	 * @return array{status:string,changed:int}
	 */
	public static function convert_post( $post_id, $write = true ) {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return array( 'status' => 'missing', 'changed' => 0 );
		}
		$old = (string) $post->post_content;
		$res = self::convert_content( $old );
		if ( ! $res['changed'] ) {
			return array( 'status' => 'nothing to convert', 'changed' => 0 );
		}
		if ( ! self::same_page( $old, $res['content'] ) ) {
			return array( 'status' => 'skipped: the page would change', 'changed' => $res['changed'] );
		}
		$check = self::convert_content( $res['content'] );
		if ( $check['changed'] ) {
			return array( 'status' => 'skipped: conversion incomplete', 'changed' => $res['changed'] );
		}
		if ( ! $write ) {
			return array( 'status' => 'ready', 'changed' => $res['changed'] );
		}
		if ( '' === (string) get_post_meta( $post_id, self::BACKUP, true ) ) {
			update_post_meta( $post_id, self::BACKUP, wp_slash( $old ) );
			update_post_meta( $post_id, self::BACKUP_AT, time() );
		}
		if ( wp_revisions_enabled( $post ) ) {
			wp_save_post_revision( $post_id );
		}
		global $wpdb;
		$wpdb->update( $wpdb->posts, array( 'post_content' => $res['content'] ), array( 'ID' => $post_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- direct, so no content filter can touch the HTML.
		clean_post_cache( $post_id );
		Xaviercode_Content_Blocks_Legacy::forget_presence();
		$after = (string) get_post_field( 'post_content', $post_id );
		if ( ! self::same_page( $after, $old ) ) {
			$wpdb->update( $wpdb->posts, array( 'post_content' => $old ), array( 'ID' => $post_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			clean_post_cache( $post_id );
			return array( 'status' => 'put back: the saved page differed', 'changed' => 0 );
		}
		return array( 'status' => 'converted', 'changed' => $res['changed'] );
	}

	/**
	 * Give a post back to Otter. Not edited since the conversion: the content from before it, exactly, with Otter's
	 * own saved CSS. Edited since (or made with Xaviercode layout blocks later): the CURRENT content turned back into
	 * Otter's blocks, so the owner's latest text, links and settings stay on the page, with the CSS that goes with
	 * them; the content from before the conversion is kept in post meta _xaviercode_legacy_original and a revision.
	 * If that cannot be done exactly (the page would look different), the content from before the conversion comes
	 * back and the edited version is kept in a revision and in post meta _xaviercode_legacy_edited.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	public static function restore_post( $post_id ) {
		$old = (string) get_post_meta( $post_id, self::BACKUP, true );
		$now = (string) get_post_field( 'post_content', $post_id, 'raw' );
		$edited = '' === $old ? false !== strpos( $now, 'wp:xaviercode/legacy-' ) : self::edited_since_conversion( $post_id );
		if ( '' === $old && ! $edited ) {
			return false;
		}
		$post = get_post( $post_id );
		global $wpdb;
		if ( $edited ) {
			$back = self::unconvert_content( $now );
			if ( $back['changed'] && false === strpos( $back['content'], 'wp:xaviercode/legacy-' ) && self::same_page( $back['content'], $now ) ) {
				if ( $post && wp_revisions_enabled( $post ) ) {
					wp_save_post_revision( $post_id );
				}
				if ( '' !== $old ) {
					update_post_meta( $post_id, self::ORIGINAL, wp_slash( $old ) );
				}
				$wpdb->update( $wpdb->posts, array( 'post_content' => $back['content'] ), array( 'ID' => $post_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				clean_post_cache( $post_id );
				if ( self::same_page( (string) get_post_field( 'post_content', $post_id, 'raw' ), $now ) ) {
					// WordPress.org edition: Otter's saved CSS was never changed here, it stays as Otter saved it.
					delete_post_meta( $post_id, self::CSS_BACKUP );
					delete_post_meta( $post_id, Xaviercode_Content_Blocks_Legacy::META_CHANGED );
					delete_post_meta( $post_id, self::BACKUP );
					delete_post_meta( $post_id, self::BACKUP_AT );
					Xaviercode_Content_Blocks_Legacy::forget_presence();
					self::$restored[ $post_id ] = 'edits';
					return true;
				}
				$wpdb->update( $wpdb->posts, array( 'post_content' => $now ), array( 'ID' => $post_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				clean_post_cache( $post_id );
			}
			if ( '' === $old ) {
				self::$restored[ $post_id ] = 'not restored';
				return false;
			}
			// Cannot be carried back exactly: the edits are not thrown away. They stay in a revision and in post meta
			// _xaviercode_legacy_edited (never deleted here), so they can be copied back by hand.
			if ( $post && wp_revisions_enabled( $post ) ) {
				wp_save_post_revision( $post_id );
			}
			update_post_meta( $post_id, self::EDITED, wp_slash( $now ) );
		}
		$wpdb->update( $wpdb->posts, array( 'post_content' => $old ), array( 'ID' => $post_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		clean_post_cache( $post_id );
		// Otter's own CSS back as Otter saved it (when it was changed here), and Otter's CSS file linked again.
		if ( metadata_exists( 'post', $post_id, self::CSS_BACKUP ) ) {
			$css = (string) get_post_meta( $post_id, self::CSS_BACKUP, true );
			delete_post_meta( $post_id, self::CSS_BACKUP ); // First, so keep_otter_css() does not take a new copy.
			delete_post_meta( $post_id, self::BACKUP );
			if ( self::NO_CSS === $css ) {
				delete_post_meta( $post_id, Xaviercode_Content_Blocks_Legacy::META_OTTER );
			} else {
				update_post_meta( $post_id, Xaviercode_Content_Blocks_Legacy::META_OTTER, wp_slash( $css ) );
			}
		}
		delete_post_meta( $post_id, Xaviercode_Content_Blocks_Legacy::META_CHANGED );
		delete_post_meta( $post_id, self::BACKUP );
		delete_post_meta( $post_id, self::BACKUP_AT );
		Xaviercode_Content_Blocks_Legacy::forget_presence();
		self::$restored[ $post_id ] = $edited ? 'edits kept aside' : 'original';
		return true;
	}

	/**
	 * Posts that hold Otter blocks or converted ones (any status except revisions and auto-drafts).
	 *
	 * @return array<int,object>
	 */
	public static function candidates() {
		global $wpdb;
		return $wpdb->get_results( "SELECT ID, post_title, post_type, post_status, post_name FROM {$wpdb->posts} WHERE post_type NOT IN ('revision','customize_changeset') AND post_status <> 'auto-draft' AND ( post_content LIKE '%wp:themeisle-blocks/%' OR post_content LIKE '%wp:xaviercode/legacy-%' ) ORDER BY post_type, ID" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Convert (or check) every candidate.
	 *
	 * @param bool $write False = check only.
	 * @return array<int,array>
	 */
	public static function convert_all( $write = true ) {
		$out           = array();
		self::$skipped = 0;
		foreach ( self::candidates() as $p ) {
			if ( ! self::may_edit( (int) $p->ID ) ) {
				++self::$skipped; // Only the pages this person may edit, as with the single "Convert" button.
				continue;
			}
			$out[ (int) $p->ID ] = self::convert_post( (int) $p->ID, $write );
		}
		return $out;
	}

	/**
	 * Tools > Otter layouts.
	 */
	public static function menu() {
		if ( ! Xaviercode_Content_Blocks_Legacy::site_has_legacy() ) {
			// No Otter content: the screen is still there (to switch the Otter blocks on), without a menu entry; the
			// plugin's row on the Plugins screen links to it. Registered under options.php (no menu shows it): with an
			// empty parent WordPress finds no title for the screen and its admin header passes null to strip_tags().
			add_submenu_page( 'options.php', __( 'Otter layouts', 'xaviercode-content-blocks' ), __( 'Otter layouts', 'xaviercode-content-blocks' ), self::CAP, self::SLUG, array( __CLASS__, 'screen' ) );
			// A link kept from when the screen sat under Tools would now end in "not allowed": send the person on.
			global $pagenow, $plugin_page;
			if ( 'tools.php' === $pagenow && self::SLUG === $plugin_page && current_user_can( self::CAP ) ) {
				wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG ) );
				exit;
			}
			return;
		}
		add_management_page( __( 'Otter layouts', 'xaviercode-content-blocks' ), __( 'Otter layouts', 'xaviercode-content-blocks' ), self::CAP, self::SLUG, array( __CLASS__, 'screen' ) );
	}

	/**
	 * The screen.
	 */
	public static function screen() {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		$s = Xaviercode_Content_Blocks_Legacy::settings();
		echo '<div class="wrap"><h1>' . esc_html__( 'Otter layouts', 'xaviercode-content-blocks' ) . '</h1>';
		$done = (string) get_user_meta( get_current_user_id(), self::DONE, true );
		if ( '' !== $done ) {
			delete_user_meta( get_current_user_id(), self::DONE );
			echo '<div class="notice notice-success"><p>' . esc_html( $done ) . '</p></div>';
		}
		echo '<p>' . esc_html__( 'Pages built with the Otter Blocks plugin keep their look without Otter: this plugin loads the same styles, the same per-page CSS and the same icons. To edit those pages in the block editor, convert their Otter blocks to Xaviercode blocks. The HTML visitors get stays exactly the same. Each page is checked before it is saved, and you can restore it.', 'xaviercode-content-blocks' ) . '</p>';
		if ( Xaviercode_Content_Blocks_Legacy::otter_active() ) {
			echo '<div class="notice notice-info inline"><p>' . esc_html__( 'Otter is active, so it still draws these pages. Switch it off before converting.', 'xaviercode-content-blocks' ) . '</p></div>';
		}
		$nonce = wp_create_nonce( 'xaviercode_otter_layouts' );
		$link  = static function ( $do, $post = 0 ) use ( $nonce ) {
			return admin_url( 'admin-post.php?action=xaviercode_otter_layouts&do=' . $do . ( $post ? '&post=' . (int) $post : '' ) . '&_wpnonce=' . $nonce );
		};
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Page or block', 'xaviercode-content-blocks' ) . '</th><th>' . esc_html__( 'Type', 'xaviercode-content-blocks' ) . '</th><th>' . esc_html__( 'State', 'xaviercode-content-blocks' ) . '</th><th></th></tr></thead><tbody>';
		foreach ( self::candidates() as $p ) {
			if ( ! self::may_edit( (int) $p->ID ) ) {
				continue; // Listed only to people who may edit it (its title included).
			}
			$raw    = false !== strpos( (string) get_post_field( 'post_content', $p->ID ), 'wp:themeisle-blocks/' );
			$backup = '' !== (string) get_post_meta( $p->ID, self::BACKUP, true );
			$state  = $raw ? __( 'Otter blocks', 'xaviercode-content-blocks' ) : __( 'Converted', 'xaviercode-content-blocks' );
			echo '<tr><td>' . esc_html( $p->post_title ? $p->post_title : '#' . $p->ID ) . ' <code>#' . (int) $p->ID . '</code></td><td>' . esc_html( $p->post_type . ' / ' . $p->post_status ) . '</td><td>' . esc_html( $state ) . '</td><td>';
			if ( $raw && ! Xaviercode_Content_Blocks_Legacy::otter_active() ) {
				echo '<a class="button" href="' . esc_url( $link( 'convert', $p->ID ) ) . '">' . esc_html__( 'Convert', 'xaviercode-content-blocks' ) . '</a> ';
			}
			if ( $backup ) {
				echo '<a class="button" href="' . esc_url( $link( 'restore', $p->ID ) ) . '">' . esc_html__( 'Restore', 'xaviercode-content-blocks' ) . '</a>';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table><p>';
		if ( ! Xaviercode_Content_Blocks_Legacy::otter_active() ) {
			echo ( array_filter( self::restorable_ids(), array( __CLASS__, 'may_edit' ) ) ? '<a class="button" href="' . esc_url( $link( 'restore_all' ) ) . '">' . esc_html__( 'Restore all', 'xaviercode-content-blocks' ) . '</a> ' : '' ) . '<a class="button" href="' . esc_url( $link( 'check' ) ) . '">' . esc_html__( 'Check all (changes nothing)', 'xaviercode-content-blocks' ) . '</a> <a class="button button-primary" href="' . esc_url( $link( 'convert_all' ) ) . '">' . esc_html__( 'Convert all', 'xaviercode-content-blocks' ) . '</a>';
		}
		echo '</p>';
		if ( ! current_user_can( 'manage_options' ) ) {
			echo '</div>'; // The settings are an administrator's: only they can save them (handle()).
			return;
		}
		echo '<h2>' . esc_html__( 'Settings', 'xaviercode-content-blocks' ) . '</h2><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="xaviercode_otter_layouts" /><input type="hidden" name="do" value="settings" />';
		wp_nonce_field( 'xaviercode_otter_layouts' );
		echo '<p><label>' . esc_html__( 'Otter layout styles', 'xaviercode-content-blocks' ) . ' <select name="mode">';
		foreach ( array( 'off' => __( 'Off', 'xaviercode-content-blocks' ), 'auto' => __( 'Automatic (when Otter content exists and Otter is off)', 'xaviercode-content-blocks' ), 'on' => __( 'On', 'xaviercode-content-blocks' ) ) as $v => $l ) {
			echo '<option value="' . esc_attr( $v ) . '"' . selected( $s['mode'], $v, false ) . '>' . esc_html( $l ) . '</option>';
		}
		echo '</select></label></p><p><label><input type="checkbox" name="fa_html" value="1"' . checked( (int) $s['fa_html'], 1, false ) . ' /> ' . esc_html__( 'Also load the Font Awesome icons on pages whose HTML blocks use Font Awesome classes (fa-…)', 'xaviercode-content-blocks' ) . '</label></p>';
		echo '<p><label><input type="checkbox" name="conditions" value="1"' . checked( (int) $s['conditions'], 1, false ) . ' /> ' . esc_html__( 'Apply the visibility conditions set on blocks (who, when and on which screens a block shows)', 'xaviercode-content-blocks' ) . '</label></p>';
		echo '<p>' . esc_html__( 'Conditions on user meta, post meta and cookies read only the names listed here, one per line (none by default; a condition on any other name is never met). Everybody who can edit a page can show or hide a block by these values, so list only names whose values are not private. Protected names (starting with _), WordPress\'s own names and cookies, and names holding key, pass, token, secret, session, auth, login, nonce or hash are never read.', 'xaviercode-content-blocks' ) . '</p>';
		foreach ( Xaviercode_Content_Blocks_Legacy_Conditions::lists() as $k => $label ) {
			echo '<p><label for="xaviercode-' . esc_attr( $k ) . '">' . esc_html( $label ) . '</label><br /><textarea class="large-text code" rows="3" id="xaviercode-' . esc_attr( $k ) . '" name="' . esc_attr( $k ) . '">' . esc_textarea( implode( "\n", (array) $s[ $k ] ) ) . '</textarea></p>';
		}
		echo '<h3>' . esc_html__( 'Button defaults', 'xaviercode-content-blocks' ) . '</h3><p>' . esc_html__( 'Used by every Otter button that has no colour of its own. Colours may be theme variables such as var(--nv-primary-accent).', 'xaviercode-content-blocks' ) . '</p><table class="form-table">';
		$gd = self::global_defaults();
		$labels = self::field_labels();
		foreach ( self::GLOBAL_FIELDS as $block => $fields ) {
			foreach ( $fields as $key => $label ) {
				$label = isset( $labels[ $block ][ $key ] ) ? $labels[ $block ][ $key ] : $label;
				$v = isset( $gd[ 'themeisle-blocks/' . $block ][ $key ] ) ? (string) $gd[ 'themeisle-blocks/' . $block ][ $key ] : '';
				echo '<tr><th><label for="gd-' . esc_attr( $block . '-' . $key ) . '">' . esc_html( $label ) . '</label></th><td><input type="text" class="regular-text" id="gd-' . esc_attr( $block . '-' . $key ) . '" name="gd[' . esc_attr( $block ) . '][' . esc_attr( $key ) . ']" value="' . esc_attr( $v ) . '" /></td></tr>';
			}
		}
		echo '</table>';
		Xaviercode_Content_Blocks_Otter_Admin::fields( $s );
		submit_button( __( 'Save settings', 'xaviercode-content-blocks' ) );
		echo '</form></div>';
	}

	/** Button defaults the screen edits (Otter's global defaults; the same option Otter keeps). */
	const GLOBAL_FIELDS = array(
		'button'       => array(
			'color'           => 'Button text colour',
			'background'      => 'Button background',
			'border'          => 'Button border colour',
			'hoverColor'      => 'Button text colour on hover',
			'hoverBackground' => 'Button background on hover',
			'hoverBorder'     => 'Button border colour on hover',
			'borderSize'      => 'Button border width (px)',
			'borderRadius'    => 'Button border radius (px)',
		),
		'button-group' => array(
			'fontSize'         => 'Button font size (px)',
			'fontFamily'       => 'Button font family',
			'fontVariant'      => 'Button font weight',
			'fontStyle'        => 'Button font style (normal, italic)',
			'textTransform'    => 'Button letter case',
			'lineHeight'       => 'Button line height',
			'paddingTopBottom' => 'Button padding top and bottom (px)',
			'paddingLeftRight' => 'Button padding left and right (px)',
		),
	);

	/**
	 * The button defaults' labels, translated (GLOBAL_FIELDS keeps the English ones as the field list).
	 *
	 * @return array<string,array<string,string>>
	 */
	public static function field_labels() {
		return array(
			'button'       => array(
				'color'           => __( 'Button text colour', 'xaviercode-content-blocks' ),
				'background'      => __( 'Button background', 'xaviercode-content-blocks' ),
				'border'          => __( 'Button border colour', 'xaviercode-content-blocks' ),
				'hoverColor'      => __( 'Button text colour on hover', 'xaviercode-content-blocks' ),
				'hoverBackground' => __( 'Button background on hover', 'xaviercode-content-blocks' ),
				'hoverBorder'     => __( 'Button border colour on hover', 'xaviercode-content-blocks' ),
				'borderSize'      => __( 'Button border width (px)', 'xaviercode-content-blocks' ),
				'borderRadius'    => __( 'Button border radius (px)', 'xaviercode-content-blocks' ),
			),
			'button-group' => array(
				'fontSize'         => __( 'Button font size (px)', 'xaviercode-content-blocks' ),
				'fontFamily'       => __( 'Button font family', 'xaviercode-content-blocks' ),
				'fontVariant'      => __( 'Button font weight', 'xaviercode-content-blocks' ),
				'fontStyle'        => __( 'Button font style (normal, italic)', 'xaviercode-content-blocks' ),
				'textTransform'    => __( 'Button letter case', 'xaviercode-content-blocks' ),
				'lineHeight'       => __( 'Button line height', 'xaviercode-content-blocks' ),
				'paddingTopBottom' => __( 'Button padding top and bottom (px)', 'xaviercode-content-blocks' ),
				'paddingLeftRight' => __( 'Button padding left and right (px)', 'xaviercode-content-blocks' ),
			),
		);
	}

	/**
	 * A conversion or restore result in words for the screen (the result codes stay English for code that reads them).
	 *
	 * @param string $status Result code.
	 * @return string
	 */
	public static function status_label( $status ) {
		$words = array(
			'missing'                           => __( 'not found', 'xaviercode-content-blocks' ),
			'nothing to convert'                => __( 'nothing to convert', 'xaviercode-content-blocks' ),
			'skipped: the page would change'    => __( 'left as it is: the page would have changed', 'xaviercode-content-blocks' ),
			'skipped: conversion incomplete'    => __( 'left as it is: not every Otter block could be converted', 'xaviercode-content-blocks' ),
			'ready'                             => __( 'ready to convert', 'xaviercode-content-blocks' ),
			'put back: the saved page differed' => __( 'put back: the saved page differed', 'xaviercode-content-blocks' ),
			'converted'                         => __( 'converted', 'xaviercode-content-blocks' ),
			'original'                          => __( 'restored as it was before the conversion', 'xaviercode-content-blocks' ),
			'edits'                             => __( 'restored with the edits made since the conversion', 'xaviercode-content-blocks' ),
			'edits kept aside'                  => __( 'restored as it was before the conversion. The edits made since could not be carried back and are the latest revision', 'xaviercode-content-blocks' ),
			'not restored'                      => __( 'left as it is: it could not be turned into Otter blocks exactly', 'xaviercode-content-blocks' ),
		);
		return isset( $words[ $status ] ) ? $words[ $status ] : $status;
	}

	/**
	 * Otter's saved global defaults.
	 *
	 * @return array
	 */
	public static function global_defaults() {
		$d = json_decode( (string) get_option( 'themeisle_blocks_settings_global_defaults', '' ), true );
		return is_array( $d ) ? $d : array();
	}

	/**
	 * Save the button defaults (other blocks' defaults in the option are kept as they are).
	 *
	 * @param array $in Posted values.
	 */
	public static function save_global_defaults( $in ) {
		$d = self::global_defaults();
		foreach ( self::GLOBAL_FIELDS as $block => $fields ) {
			$name = 'themeisle-blocks/' . $block;
			foreach ( array_keys( $fields ) as $key ) {
				$v = isset( $in[ $block ][ $key ] ) ? trim( sanitize_text_field( (string) $in[ $block ][ $key ] ) ) : '';
				if ( '' !== $v && ! preg_match( '/^[#a-zA-Z0-9(),.%\s_-]+$/', $v ) ) {
					continue; // Not a colour, size or name: keep what was there.
				}
				if ( '' === $v ) {
					unset( $d[ $name ][ $key ] );
				} else {
					$d[ $name ][ $key ] = is_numeric( $v ) ? $v + 0 : $v;
				}
			}
			if ( isset( $d[ $name ] ) && ! $d[ $name ] ) {
				unset( $d[ $name ] );
			}
		}
		update_option( 'themeisle_blocks_settings_global_defaults', wp_json_encode( $d ) );
	}

	/**
	 * Actions from the screen.
	 */
	public static function handle() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'xaviercode-content-blocks' ), 403 );
		}
		check_admin_referer( 'xaviercode_otter_layouts' );
		$do   = isset( $_REQUEST['do'] ) ? sanitize_key( wp_unslash( $_REQUEST['do'] ) ) : '';
		$post = isset( $_REQUEST['post'] ) ? absint( $_REQUEST['post'] ) : 0;
		$msg  = '';
		if ( 'settings' === $do && current_user_can( 'manage_options' ) ) {
			$s              = Xaviercode_Content_Blocks_Legacy::settings();
			$mode            = isset( $_POST['mode'] ) ? sanitize_key( wp_unslash( $_POST['mode'] ) ) : 'off';
			$s['mode']       = in_array( $mode, array( 'auto', 'on', 'off' ), true ) ? $mode : 'off';
			$s['fa_html']    = empty( $_POST['fa_html'] ) ? 0 : 1;
			$s['conditions'] = empty( $_POST['conditions'] ) ? 0 : 1;
			$s['user_meta_keys'] = Xaviercode_Content_Blocks_Legacy_Conditions::clean_list( 'user_meta_keys', isset( $_POST['user_meta_keys'] ) ? sanitize_textarea_field( wp_unslash( $_POST['user_meta_keys'] ) ) : '' );
			$s['post_meta_keys'] = Xaviercode_Content_Blocks_Legacy_Conditions::clean_list( 'post_meta_keys', isset( $_POST['post_meta_keys'] ) ? sanitize_textarea_field( wp_unslash( $_POST['post_meta_keys'] ) ) : '' );
			$s['cookie_names']   = Xaviercode_Content_Blocks_Legacy_Conditions::clean_list( 'cookie_names', isset( $_POST['cookie_names'] ) ? sanitize_textarea_field( wp_unslash( $_POST['cookie_names'] ) ) : '' );
			$s               = Xaviercode_Content_Blocks_Otter_Admin::save( $s, array() ); // WordPress.org edition: nothing posted is read there.
			Xaviercode_Content_Blocks_Legacy_Css::reset();
			update_option( Xaviercode_Content_Blocks_Legacy::OPTION, $s, true );
			if ( isset( $_POST['gd'] ) && is_array( $_POST['gd'] ) ) {
				self::save_global_defaults( map_deep( wp_unslash( (array) $_POST['gd'] ), 'sanitize_text_field' ) ); // Checked again per field.
			}
			$msg = __( 'Settings saved.', 'xaviercode-content-blocks' );
		} elseif ( 'restore_all' === $do ) {
			/* translators: %d: number of pages */
			$msg   = sprintf( __( '%d restored to Otter\'s blocks.', 'xaviercode-content-blocks' ), self::restore_all() );
			$kept  = array_keys( self::$restored, 'edits', true );
			$aside = array_keys( self::$restored, 'edits kept aside', true );
			if ( $kept ) {
				/* translators: %s: list of page numbers */
				$msg .= ' ' . sprintf( __( 'These keep the edits made since the conversion: %s.', 'xaviercode-content-blocks' ), '#' . implode( ', #', $kept ) );
			}
			if ( $aside ) {
				/* translators: %s: list of page numbers */
				$msg .= ' ' . sprintf( __( 'These were edited since the conversion but could not be given back with the edits. They show the version from before the conversion, and the edited version is their latest revision: %s.', 'xaviercode-content-blocks' ), '#' . implode( ', #', $aside ) );
			}
		} elseif ( Xaviercode_Content_Blocks_Legacy::otter_active() ) {
			$msg = __( 'Otter is active: nothing was converted.', 'xaviercode-content-blocks' );
		} elseif ( 'convert' === $do && $post && self::may_edit( $post ) ) {
			$r   = self::convert_post( $post, true );
			$msg = sprintf( '#%d: %s', $post, self::status_label( $r['status'] ) );
		} elseif ( 'restore' === $do && $post && self::may_edit( $post ) ) {
			$done = self::restore_post( $post );
			$msg  = sprintf( '#%d: %s', $post, isset( self::$restored[ $post ] ) ? self::status_label( self::$restored[ $post ] ) : ( $done ? __( 'restored', 'xaviercode-content-blocks' ) : __( 'nothing to restore', 'xaviercode-content-blocks' ) ) );
		} elseif ( 'check' === $do || 'convert_all' === $do ) {
			$parts = array();
			foreach ( self::convert_all( 'convert_all' === $do ) as $id => $r ) {
				$parts[] = '#' . $id . ' ' . self::status_label( $r['status'] );
			}
			$msg = implode( '; ', $parts );
		}
		if ( in_array( $do, array( 'check', 'convert_all', 'restore_all' ), true ) && self::$skipped ) {
			/* translators: %d: number of pages */
			$msg = trim( $msg . ' ' . sprintf( _n( '%d page you may not edit was left as it is.', '%d pages you may not edit were left as they are.', self::$skipped, 'xaviercode-content-blocks' ), self::$skipped ) );
		}
		$back = wp_get_referer() && false !== strpos( (string) wp_get_referer(), 'post.php' ) ? wp_get_referer() : admin_url( ( Xaviercode_Content_Blocks_Legacy::site_has_legacy() ? 'tools.php' : 'admin.php' ) . '?page=' . self::SLUG );
		if ( '' !== $msg && false === strpos( $back, 'post.php' ) ) {
			// Shown once on the screen, to the person who asked (the result is not carried in the address).
			update_user_meta( get_current_user_id(), self::DONE, $msg );
		}
		wp_safe_redirect( $back );
		exit;
	}
}
