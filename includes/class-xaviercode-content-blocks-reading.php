<?php
/**
 * Reading options: a small panel a visitor opens to read the page more easily. Larger text, higher contrast,
 * underlined links, paused animations and a plainer font. Each choice is kept in that visitor's own browser
 * (localStorage), so no cookie is set and nothing reaches the server.
 *
 * It changes only how the page looks for the visitor who asks: classes on the <html> element and the plugin's own
 * style sheet. It does not change the page's words, roles or labels, and it adds nothing for screen readers to read
 * in place of the page. It helps visitors read the page. It is not a way to make a page accessible.
 *
 * Off until switched on under Settings > Reading: a button in a corner of every page, or only where the shortcode
 * [xaviercode_reading_options] is placed. No outside script is loaded.
 *
 * @package Xaviercode_Content_Blocks
 */

defined( 'ABSPATH' ) || exit;

final class Xaviercode_Content_Blocks_Reading {

	const OPT    = 'xaviercode_content_blocks_reading';
	const HANDLE = 'xaviercode-content-blocks-reading';
	const KEY    = 'xaviercode-reading-options';

	/** @var bool The panel was drawn on this page (by the shortcode or the corner button). */
	private static $drawn = false;

	/** The choices a visitor can make: key => label. */
	public static function choices() {
		return array(
			'larger'    => __( 'Larger text', 'xaviercode-content-blocks' ),
			'contrast'  => __( 'Higher contrast', 'xaviercode-content-blocks' ),
			'underline' => __( 'Underline links', 'xaviercode-content-blocks' ),
			'pause'     => __( 'Pause animations', 'xaviercode-content-blocks' ),
			'font'      => __( 'Readable font', 'xaviercode-content-blocks' ),
		);
	}

	/** off | corner | shortcode. */
	public static function mode() {
		$m = get_option( self::OPT, 'off' );
		return in_array( $m, array( 'corner', 'shortcode' ), true ) ? $m : 'off';
	}

	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'settings' ) );
		if ( 'off' === self::mode() ) {
			return; // Nothing else is hooked: every page is as before.
		}
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'wp_head', array( __CLASS__, 'early' ), 1 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'wp_footer', array( __CLASS__, 'corner' ), 5 ); // Before the footer scripts (priority 20), so the script finds the panel.
	}

	/* ------------------------------------------------------------- settings */

	/** One field on Settings > Reading. */
	public static function settings() {
		register_setting(
			'reading',
			self::OPT,
			array(
				'type'              => 'string',
				'default'           => 'off',
				'sanitize_callback' => static function ( $v ) {
					return in_array( $v, array( 'corner', 'shortcode' ), true ) ? $v : 'off';
				},
			)
		);
		add_settings_field( self::OPT, __( 'Reading options for visitors', 'xaviercode-content-blocks' ), array( __CLASS__, 'field' ), 'reading', 'default' );
	}

	public static function field() {
		$m    = self::mode();
		$opts = array(
			'off'       => __( 'Off', 'xaviercode-content-blocks' ),
			'corner'    => __( 'A "Reading options" button in the corner of every page', 'xaviercode-content-blocks' ),
			'shortcode' => __( 'Only where I place [xaviercode_reading_options]', 'xaviercode-content-blocks' ),
		);
		echo '<fieldset><legend class="screen-reader-text">' . esc_html__( 'Reading options for visitors', 'xaviercode-content-blocks' ) . '</legend>';
		foreach ( $opts as $k => $label ) {
			echo '<label><input type="radio" name="' . esc_attr( self::OPT ) . '" value="' . esc_attr( $k ) . '"' . checked( $m, $k, false ) . '> ' . esc_html( $label ) . '</label><br>';
		}
		echo '<p class="description">' . esc_html__( 'A small panel that helps visitors read the page: larger text, higher contrast, underlined links, paused animations and a plainer font. Each visitor\'s choices stay in their own browser. No cookie is set and no outside script is loaded. It does not change how the page works with a screen reader or a keyboard, so keep writing your pages with clear headings, link words and picture descriptions.', 'xaviercode-content-blocks' ) . '</p></fieldset>';
	}

	/* ---------------------------------------------------------------- front */

	public static function register() {
		$url = plugin_dir_url( XAVIERCODE_CONTENT_BLOCKS_FILE );
		$dir = plugin_dir_path( XAVIERCODE_CONTENT_BLOCKS_FILE );
		$ver = static function ( $file ) use ( $dir ) {
			return XAVIERCODE_CONTENT_BLOCKS_VERSION . '-' . (int) @filemtime( $dir . $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a missing file only means no cache-buster.
		};
		wp_register_style( self::HANDLE, $url . 'assets/css/reading.css', array(), $ver( 'assets/css/reading.css' ) );
		wp_register_script( self::HANDLE, $url . 'assets/js/reading.js', array(), $ver( 'assets/js/reading.js' ), true );
		add_shortcode( 'xaviercode_reading_options', array( __CLASS__, 'shortcode' ) );
	}

	/**
	 * Before the page is painted: the visitor's saved choices become classes on <html>, so the page does not first
	 * show without them. A few lines of the plugin's own script, no outside file.
	 */
	public static function early() {
		if ( is_admin() || is_feed() ) {
			return;
		}
		$keys = wp_json_encode( array_keys( self::choices() ) );
		$js   = "(function(){try{var s=JSON.parse(localStorage.getItem('" . esc_js( self::KEY ) . "')||'{}'),k=" . $keys . ",h=document.documentElement;for(var i=0;i<k.length;i++){if(s[k[i]]===true){h.classList.add('xaviercode-ro-'+k[i]);}}}catch(e){}})();";
		wp_print_inline_script_tag( $js, array( 'id' => 'xaviercode-reading-early' ) );
	}

	/** The style sheet on every page, so a visitor's choices carry from page to page. The script where the panel is. */
	public static function enqueue() {
		wp_enqueue_style( self::HANDLE );
		if ( 'corner' === self::mode() ) {
			wp_enqueue_script( self::HANDLE );
		}
	}

	/** The shortcode: the button and panel where it is placed (once per page). */
	public static function shortcode() {
		if ( self::$drawn || is_feed() ) {
			// In a feed a button does nothing, and the page's own panel is still to come.
			return '';
		}
		wp_enqueue_style( self::HANDLE );
		wp_enqueue_script( self::HANDLE );
		return self::panel( 'inline' );
	}

	/** The corner button, on every page (unless the shortcode drew the panel already). */
	public static function corner() {
		if ( 'corner' !== self::mode() || self::$drawn || is_admin() ) {
			return;
		}
		echo wp_kses( self::panel( 'corner' ), self::allowed_html() );
	}

	/**
	 * The tags and attributes the panel uses, for wp_kses() when it is printed.
	 *
	 * @return array
	 */
	public static function allowed_html() {
		return array(
			'span'   => array( 'class' => true, 'id' => true, 'role' => true, 'aria-labelledby' => true, 'aria-hidden' => true, 'hidden' => true, 'data-xaviercode-ro' => true ),
			'button' => array( 'type' => true, 'class' => true, 'aria-expanded' => true, 'aria-controls' => true ),
			'label'  => array( 'class' => true ),
			'input'  => array( 'type' => true, 'value' => true ),
		);
	}

	/**
	 * The button and its panel. The button says what it does in words, tells whether the panel is open
	 * (aria-expanded) and which part it opens (aria-controls). The panel is a labelled group of ordinary check boxes.
	 *
	 * @param string $where corner|inline.
	 * @return string HTML.
	 */
	public static function panel( $where ) {
		self::$drawn = true;
		$id          = 'xaviercode-ro-panel';
		// Spans only (shown as blocks by the style sheet): the shortcode may sit inside a paragraph, where a <div> or a <p>
		// would end the paragraph early.
		$h  = '<span class="xaviercode-ro xaviercode-ro--' . esc_attr( $where ) . '" data-xaviercode-ro="' . esc_attr( self::KEY ) . '">';
		$h .= '<button type="button" class="xaviercode-ro-toggle" aria-expanded="false" aria-controls="' . esc_attr( $id ) . '"><span class="xaviercode-ro-icon" aria-hidden="true">Aa</span> ' . esc_html__( 'Reading options', 'xaviercode-content-blocks' ) . '</button>';
		$h .= '<span class="xaviercode-ro-panel" id="' . esc_attr( $id ) . '" role="group" aria-labelledby="xaviercode-ro-title" hidden>';
		$h .= '<span class="xaviercode-ro-title" id="xaviercode-ro-title">' . esc_html__( 'Reading options', 'xaviercode-content-blocks' ) . '</span>';
		$h .= '<span class="xaviercode-ro-help">' . esc_html__( 'These help you read this page. Your choices stay in this browser.', 'xaviercode-content-blocks' ) . '</span>';
		foreach ( self::choices() as $k => $label ) {
			$h .= '<label class="xaviercode-ro-choice"><input type="checkbox" value="' . esc_attr( $k ) . '"> ' . esc_html( $label ) . '</label>';
		}
		$h .= '<span class="xaviercode-ro-actions"><button type="button" class="xaviercode-ro-reset">' . esc_html__( 'Reset', 'xaviercode-content-blocks' ) . '</button> <button type="button" class="xaviercode-ro-close">' . esc_html__( 'Close', 'xaviercode-content-blocks' ) . '</button></span>';
		$h .= '</span></span>';
		return $h;
	}
}
