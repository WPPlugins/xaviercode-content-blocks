<?php
/**
 * Otter layouts: the CSS that the block settings (colours, spacing, widths, backgrounds, borders, shadows, fonts,
 * icons) produce. It uses copies of Otter's own CSS writers (includes/otter-css/, GPL), so a setting changed in the
 * block editor gives the CSS Otter would have written.
 *
 * WordPress.org edition: the CSS is written only from the blocks' settings, each a plain value (no braces, semicolons,
 * angle brackets, backslashes or comments, see safe_attrs()), for every user. Otter's per-block "Custom CSS" is never
 * used, and this plugin never writes Otter's saved CSS (post meta) or Otter's CSS files.
 *
 * @package Xaviercode_Content_Blocks
 */

defined( 'ABSPATH' ) || exit;

/**
 * CSS writer for the six Otter layout blocks.
 */
final class Xaviercode_Content_Blocks_Legacy_Css {

	/** @var array<string,object>|null Otter block name => CSS writer. */
	private static $writers = null;

	/** Every Otter CSS writer, in Otter's order (Base_CSS::autoload_block_classes(), then Otter Pro's): block part => class. */
	const FULL = array(
		'accordion'            => 'Accordion_CSS',
		'advanced-column'      => 'Advanced_Column_CSS',
		'advanced-columns'     => 'Advanced_Columns_CSS',
		'advanced-heading'     => 'Advanced_Heading_CSS',
		'button-group'         => 'Button_Group_CSS',
		'button'               => 'Button_CSS',
		'circle-counter'       => 'Circle_Counter_CSS',
		'countdown'            => 'Countdown_CSS',
		'core-image'           => 'Core_Image_Plugin_CSS',
		'font-awesome-icons'   => 'Font_Awesome_Icons_CSS',
		'google-map'           => 'Google_Map_CSS',
		'icon-list'            => 'Icon_List_CSS',
		'icon-list-item'       => 'Icon_List_Item_CSS',
		'leaflet-map'          => 'Leaflet_Map_CSS',
		'form'                 => 'Form_CSS',
		'form-input'           => 'Form_Input_CSS',
		'form-textarea'        => 'Form_Textarea_CSS',
		'form-multiple-choice' => 'Form_Multiple_Choice_CSS',
		'flip'                 => 'Flip_CSS',
		'progress-bar'         => 'Progress_Bar_CSS',
		'popup'                => 'Popup_CSS',
		'slider'               => 'Slider_CSS',
		'review'               => 'Review_CSS',
		'tabs'                 => 'Tabs_CSS',
		'posts-grid'           => 'Posts_CSS',
		'sharing-icons'        => 'Sharing_Icons_CSS',
		'timeline'             => 'Timeline_CSS',
		'timeline-item'        => 'Timeline_Item_CSS',
		'business-hours'       => 'Business_Hours_CSS',
		'business-hours-item'  => 'Business_Hours_Item_CSS',
		'review-comparison'    => 'Review_Comparison_CSS',
		'form-file'            => 'Form_File_CSS',
		'form-stripe-field'    => 'Form_Stripe_Field_CSS',
		'modal'                => 'Modal_CSS',
	);

	/**
	 * Forget the loaded writers (the module was switched on or off within one request).
	 */
	public static function reset() {
		self::$writers = null;
	}

	/**
	 * Hooks (only when the module works).
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/**
	 * Load the copied writers.
	 *
	 * @return array<string,object>
	 */
	public static function writers() {
		if ( null !== self::$writers ) {
			return self::$writers;
		}
		$dir = XAVIERCODE_CONTENT_BLOCKS_DIR . 'includes/otter-css/';
		require_once $dir . 'class-base-css.php';
		require_once $dir . 'class-css-utility.php';
		require_once $dir . 'blocks/class-shared-css.php';
		self::$writers = array();
		// Otter's order (it decides the order of the button defaults).
		$files = array(
			'advanced-column'    => 'Advanced_Column_CSS',
			'advanced-columns'   => 'Advanced_Columns_CSS',
			'advanced-heading'   => 'Advanced_Heading_CSS',
			'button-group'       => 'Button_Group_CSS',
			'button'             => 'Button_CSS',
			'font-awesome-icons' => 'Font_Awesome_Icons_CSS',
		);
		if ( class_exists( 'Xaviercode_Content_Blocks_Otter', false ) && Xaviercode_Content_Blocks_Otter::enabled() ) {
			$files = self::FULL; // Every Otter block's writer, in Otter's order (Free, then Pro).
		}
		foreach ( $files as $part => $class ) {
			require_once $dir . 'blocks/class-' . strtolower( str_replace( '_', '-', substr( $class, 0, -4 ) ) ) . '-css.php';
			$fq                     = '\\Xaviercode\\ContentBlocks\\Otter\\Blocks\\' . $class;
			self::$writers[ $part ] = new $fq();
		}
		return self::$writers;
	}

	/**
	 * Otter name part of a block (themeisle-blocks/x or xaviercode/legacy-y), or ''.
	 *
	 * @param string $name Block name.
	 * @return string
	 */
	public static function part_of( $name ) {
		$name = (string) $name;
		if ( 0 === strpos( $name, 'themeisle-blocks/' ) ) {
			$p = substr( $name, 17 );
			return isset( Xaviercode_Content_Blocks_Otter::all_blocks()[ $p ] ) ? $p : '';
		}
		$p = array_search( $name, Xaviercode_Content_Blocks_Otter::all_blocks(), true );
		return false === $p ? '' : $p;
	}

	/**
	 * A block as Otter's writer expects it: Otter's name and Otter's attributes.
	 *
	 * @param array $block Parsed block.
	 * @return array|null
	 */
	public static function as_otter( $block ) {
		$part = self::part_of( $block['blockName'] ?? '' );
		if ( '' === $part ) {
			return null;
		}
		$attrs = isset( $block['attrs'] ) && is_array( $block['attrs'] ) ? $block['attrs'] : array();
		if ( 0 === strpos( (string) $block['blockName'], 'xaviercode/' ) ) {
			$attrs = isset( $attrs['otter'] ) ? json_decode( wp_json_encode( $attrs['otter'] ), true ) : array();
			$attrs = is_array( $attrs ) ? $attrs : array();
		}
		return array(
			'blockName'   => 'themeisle-blocks/' . $part,
			'attrs'       => $attrs,
			'innerBlocks' => array(),
		);
	}

	/**
	 * Block settings without anything that is not a plain CSS value: "Custom CSS" is dropped, and so is any value
	 * holding { } ; < > \ or a comment.
	 *
	 * @param mixed $attrs Attributes.
	 * @return mixed
	 */
	public static function safe_attrs( $attrs ) {
		if ( is_string( $attrs ) ) {
			return preg_match( '~[{};<>\\\\]|/\*|\*/~', $attrs ) ? null : $attrs;
		}
		if ( ! is_array( $attrs ) ) {
			return $attrs;
		}
		$out = array();
		foreach ( $attrs as $k => $v ) {
			if ( 'customCSS' === $k || 'hasCustomCSS' === $k ) {
				continue;
			}
			$v = self::safe_attrs( $v );
			if ( null !== $v ) {
				$out[ $k ] = $v;
			}
		}
		return $out;
	}

	/**
	 * Is this a plain id (letters, digits, - and _ only), safe as the start of a CSS selector?
	 *
	 * @param mixed $id Id.
	 * @return bool
	 */
	public static function plain_id( $id ) {
		return is_string( $id ) && 1 === preg_match( '/^[A-Za-z0-9_-]+$/', $id );
	}

	/**
	 * CSS of one block on its own (no inner blocks), uncompressed, as Otter's cycle writes it.
	 *
	 * @param array $block Parsed block.
	 * @param bool  $safe  Kept for the callers. WordPress.org edition: safe_attrs() is always used.
	 * @return string
	 */
	public static function block_css( $block, $safe = true ) {
		$safe = true;
		$b    = self::as_otter( $block );
		if ( null === $b ) {
			$a   = isset( $block['attrs'] ) && is_array( $block['attrs'] ) ? $block['attrs'] : array();
			$css = '';
			// Otter's image shadow on WordPress's own image block (only with all Otter blocks on).
			if ( 'core/image' === ( $block['blockName'] ?? '' ) && isset( $a['boxShadow'] ) && isset( self::writers()['core-image'] ) ) {
				$img = $block + array( 'innerHTML' => '' );
				if ( $safe ) {
					$img['attrs'] = self::safe_attrs( $a );
					// The writer takes its selector from the id in the image's HTML (its own pattern): a plain id only.
					if ( preg_match( '/<[figure\/div].*id="([^"]*?)".*>/m', (string) $img['innerHTML'], $m ) && ! self::plain_id( $m[1] ) ) {
						$img['innerHTML'] = '';
					}
				}
				$css = (string) self::writers()['core-image']->render_css( $img );
			}
			return $css;
		}
		if ( $safe ) {
			$b['attrs'] = self::safe_attrs( $b['attrs'] );
			// The block's id is the start of every selector Otter writes for it: anything but a plain id (or none,
			// which makes Otter write the selectors without it) would let its settings style other elements.
			if ( ! isset( $b['attrs']['id'] ) || ! self::plain_id( $b['attrs']['id'] ) ) {
				return '';
			}
		}
		$all = self::writers();
		$w   = $all[ substr( $b['blockName'], 17 ) ] ?? null; // Some Otter blocks have no CSS of their own (items, nonce).
		return null !== $w ? (string) $w->render_css( $b ) : '';
	}

	/**
	 * CSS of a block list, depth first (Otter's cycle_through_static_blocks()).
	 *
	 * @param array $blocks Parsed blocks.
	 * @return string
	 */
	public static function blocks_css( $blocks ) {
		$css = '';
		foreach ( $blocks as $block ) {
			$css .= self::block_css( $block );
			if ( ! empty( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
				$css .= self::blocks_css( $block['innerBlocks'] );
			}
		}
		return $css;
	}

	/**
	 * Otter's compression step (kses strip, then the CSS minifier Otter bundles).
	 *
	 * @param string $css CSS.
	 * @return string Slashed, as Otter passed it to update_post_meta().
	 */
	public static function compress( $css ) {
		if ( '' === trim( (string) $css ) ) {
			return '';
		}
		$dir = XAVIERCODE_CONTENT_BLOCKS_DIR . 'includes/otter-css/cssmin/';
		require_once $dir . 'Utils.php';
		require_once $dir . 'Colors.php';
		require_once $dir . 'Minifier.php';
		$m = new \Xaviercode\ContentBlocks\CssMin\Minifier();
		$m->setMemoryLimit( '256M' );
		$m->setMaxExecutionTime( 120 );
		$m->setPcreBacktrackLimit( 3000000 );
		$m->setPcreRecursionLimit( 150000 );
		return $m->run( htmlspecialchars_decode( wp_filter_nohtml_kses( (string) $css ) ) );
	}

	/**
	 * Compressed CSS for a whole content, written from its blocks' settings (unslashed).
	 *
	 * @param string $content Post content.
	 * @return string
	 */
	public static function content_css( $content ) {
		return wp_unslash( self::compress( self::blocks_css( parse_blocks( (string) $content ) ) ) );
	}

	/**
	 * A post's block CSS plus that of the reusable blocks it uses, written from their settings. Kept in the object
	 * cache (or a transient) under the content's hash, so it is written again only when the content changes.
	 *
	 * @param int   $post_id Post ID.
	 * @param array $seen    Reusable blocks already followed.
	 * @return string
	 */
	public static function post_css( $post_id, &$seen = array() ) {
		$post_id = (int) $post_id;
		$content = (string) get_post_field( 'post_content', $post_id, 'raw' );
		if ( '' === $content || ( false === strpos( $content, 'wp:themeisle-blocks/' ) && false === strpos( $content, 'wp:xaviercode/legacy-' ) && false === strpos( $content, 'wp:block' ) ) ) {
			return '';
		}
		$seen[ $post_id ] = true;
		$key              = 'xaviercode_cb_css_' . $post_id;
		$hash             = md5( XAVIERCODE_CONTENT_BLOCKS_VERSION . "\n" . $content );
		$kept             = get_transient( $key );
		if ( is_array( $kept ) && isset( $kept['hash'], $kept['css'] ) && $hash === $kept['hash'] ) {
			$css = (string) $kept['css'];
		} else {
			$css = self::content_css( $content );
			set_transient( $key, array( 'hash' => $hash, 'css' => $css ), WEEK_IN_SECONDS );
		}
		if ( false !== strpos( $content, 'wp:block' ) && preg_match_all( '~<!--\s+wp:block\s+\{[^}]*"ref":(\d+)~', $content, $r ) ) {
			foreach ( $r[1] as $ref ) {
				$ref = (int) $ref;
				if ( ! isset( $seen[ $ref ] ) ) {
					$css .= self::post_css( $ref, $seen );
				}
			}
		}
		return $css;
	}

	/**
	 * Otter's button defaults on every page, from Otter's own saved option (Otter's cycle_through_global_styles()).
	 *
	 * @return string
	 */
	public static function global_css() {
		// WordPress.org edition: Otter's saved defaults must be plain values too (checked as safe_attrs() checks a
		// block's settings), else no button defaults are written.
		$saved = json_decode( (string) get_option( 'themeisle_blocks_settings_global_defaults', '' ), true );
		if ( is_array( $saved ) && self::safe_attrs( $saved ) !== $saved ) {
			return '';
		}
		$css = '';
		foreach ( self::writers() as $w ) {
			if ( method_exists( $w, 'render_global_css' ) ) {
				$css .= (string) $w->render_global_css();
			}
		}
		return $css;
	}

	/**
	 * Every block with its own CSS, keyed by its Otter id (blocks without an id are keyed by position).
	 *
	 * @param array  $blocks Parsed blocks.
	 * @param array  $out    Collected.
	 * @param string $path   Position.
	 * @param bool   $safe   Use safe_attrs().
	 * @return array<string,string> key => compressed CSS of that block alone.
	 */
	public static function per_block( $blocks, &$out = array(), $path = '', $safe = false ) {
		foreach ( $blocks as $i => $block ) {
			$b = self::as_otter( $block );
			if ( null !== $b ) {
				$key         = null !== $b && ! empty( $b['attrs']['id'] ) ? (string) $b['attrs']['id'] : 'pos:' . $path . $i;
				$out[ $key ] = ( $out[ $key ] ?? '' ) . self::block_css( $block, $safe );
			}
			if ( ! empty( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
				self::per_block( $block['innerBlocks'], $out, $path . $i . '.', $safe );
			}
		}
		return $out;
	}

	/**
	 * REST: the CSS of one block's settings, for the editor preview.
	 */
	public static function routes() {
		register_rest_route(
			'xaviercode-content-blocks/v1',
			'/legacy-css',
			array(
				'methods'             => 'POST',
				'permission_callback' => static function () {
					return current_user_can( 'edit_posts' );
				},
				'args'                => array(
					'name'  => array( 'type' => 'string', 'required' => true ),
					'attrs' => array( 'type' => 'object', 'required' => true ),
				),
				'callback'            => static function ( WP_REST_Request $r ) {
					$name = (string) $r['name'];
					if ( '' === self::part_of( $name ) ) {
						return new WP_Error( 'xaviercode_cb_block', __( 'Not an Otter layout block.', 'xaviercode-content-blocks' ), array( 'status' => 400 ) );
					}
					$attrs = (array) $r['attrs'];
					$block = array( 'blockName' => $name, 'attrs' => 0 === strpos( $name, 'xaviercode/' ) ? array( 'otter' => $attrs ) : $attrs, 'innerBlocks' => array() );
					return rest_ensure_response( array( 'css' => Xaviercode_Content_Blocks_Legacy::clean( wp_unslash( self::compress( self::block_css( $block, true ) ) ) ) ) );
				},
			)
		);
	}
}
