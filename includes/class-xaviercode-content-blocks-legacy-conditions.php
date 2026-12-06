<?php
/**
 * Otter layouts: Otter's visibility conditions ("otterConditions") keep working without Otter.
 *
 * Otter lets any block carry visibility rules: groups of conditions; a block shows when every condition of at least
 * one group is met (an empty list shows always). Screen-size conditions do not remove the block: they add Otter's
 * o-hide-on-mobile / tablet / desktop classes and Otter's small stylesheet. This class applies the same rules, with
 * Otter's own attribute format, to every block that carries them (Otter's blocks, their Xaviercode copies, and core
 * blocks). The conditions Otter Pro added are done here too, following Otter Pro's settings. A condition this
 * website cannot check (Stripe, WooCommerce or LearnDash not installed, or a visitor's country with no lookup
 * configured) counts as met, as Otter does when it cannot check one; the filter xaviercode_content_blocks_condition
 * can decide it instead.
 *
 * Conditions on a logged-in visitor's user meta, the page's post meta (custom fields) and cookies read only the names
 * an administrator lists on Tools > Otter layouts (none by default), never a protected name, a WordPress sign-in,
 * role or session name, or one that holds a key, password or token. Any other name is "not met" whatever the
 * visitor's data, so a block (or an outside image in it) cannot be used to learn anything about the visitor.
 *
 * @package Xaviercode_Content_Blocks
 */

defined( 'ABSPATH' ) || exit;

/**
 * Visibility conditions.
 */
final class Xaviercode_Content_Blocks_Legacy_Conditions {

	/** @var bool Otter's hide-on stylesheet already queued. */
	private static $hide_css = false;

	/**
	 * Hooks (only when the module works).
	 */
	public static function init() {
		add_filter( 'render_block', array( __CLASS__, 'render' ), 999, 2 );
		add_action( 'wp_loaded', array( __CLASS__, 'add_attribute' ), 999 );
	}

	/**
	 * Is the conditions feature on? (Its switch is on Tools > Otter layouts.)
	 *
	 * @return bool
	 */
	public static function enabled() {
		return (bool) Xaviercode_Content_Blocks_Legacy::settings()['conditions'];
	}

	/**
	 * Every block type accepts the attribute, so the block editor keeps the rules when a page is saved.
	 */
	public static function add_attribute() {
		if ( ! self::enabled() ) {
			return;
		}
		foreach ( WP_Block_Type_Registry::get_instance()->get_all_registered() as $type ) {
			if ( ! isset( $type->attributes['otterConditions'] ) ) {
				$type->attributes['otterConditions'] = array(
					'type'    => 'array',
					'default' => array(),
				);
			}
		}
	}

	/**
	 * The rules a block carries (Otter's attribute, or kept inside a Xaviercode copy).
	 *
	 * @param array $block Block.
	 * @return array
	 */
	public static function rules_of( $block ) {
		$a = isset( $block['attrs'] ) && is_array( $block['attrs'] ) ? $block['attrs'] : array();
		if ( isset( $a['otterConditions'] ) && is_array( $a['otterConditions'] ) ) {
			return $a['otterConditions'];
		}
		if ( 0 === strpos( (string) ( $block['blockName'] ?? '' ), 'xaviercode/legacy-' ) && isset( $a['otter'] ) ) {
			$o = json_decode( wp_json_encode( $a['otter'] ), true );
			if ( is_array( $o ) && isset( $o['otterConditions'] ) && is_array( $o['otterConditions'] ) ) {
				return $o['otterConditions'];
			}
		}
		return array();
	}

	/**
	 * Apply the rules (Otter's Block_Conditions::render_blocks()).
	 *
	 * @param string $content Block HTML.
	 * @param array  $block   Block.
	 * @return string
	 */
	public static function render( $content, $block ) {
		// Otter skipped every REST request, so a block meant for signed-in members (or one role) was readable by
		// anyone in /wp-json/wp/v2/pages/<id>. Here only people who can edit content get it unfiltered (the block
		// editor needs the full HTML); everybody else gets the same as on the page. With a post being read, that is
		// people who can edit that post. A request to admin-ajax.php (a theme's "load more", open to visitors too)
		// is treated the same way, not as an admin screen.
		if ( ! self::enabled() || ( is_admin() && ! wp_doing_ajax() ) || ( ( wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) && self::can_edit_here() ) ) {
			return $content;
		}
		$rules = self::rules_of( $block );
		if ( ! $rules ) {
			return $content;
		}
		if ( false === self::evaluate_collection( $rules ) ) {
			return '';
		}
		$hide = self::hide_condition( $rules );
		if ( $hide ) {
			$new = self::add_hide_classes( $hide, $content );
			if ( is_string( $new ) ) {
				if ( ! self::$hide_css ) {
					self::$hide_css = true;
					add_action( 'wp_footer', array( __CLASS__, 'hide_css' ) );
				}
				return $new;
			}
		}
		return $content;
	}

	/**
	 * Can the current user edit what is being read (the post, or with no post, any content)?
	 *
	 * @return bool
	 */
	private static function can_edit_here() {
		$id = (int) get_the_ID();
		return $id ? current_user_can( 'edit_post', $id ) : current_user_can( 'edit_posts' );
	}

	/**
	 * Otter's screen-size stylesheet.
	 */
	public static function hide_css() {
		Xaviercode_Content_Blocks_Legacy::print_style( '@layer theme, base, components, utilities;@media (max-width:768px){@layer utilities{.o-hide-on-mobile:is(.o-hide-on-mobile,#_){display:none!important}}}@media (min-width:769px) and (max-width:1024px){@layer utilities{.o-hide-on-tablet:is(.o-hide-on-tablet,#_){display:none!important}}}@media (min-width:1025px){@layer utilities{.o-hide-on-desktop:is(.o-hide-on-desktop,#_){display:none!important}}}', 'o-condition-hide' );
	}

	/**
	 * Groups: shown when one group has all its conditions met; empty groups are skipped.
	 *
	 * @param array $collection Groups.
	 * @return bool
	 */
	public static function evaluate_collection( $collection ) {
		$display = true;
		foreach ( (array) $collection as $group ) {
			if ( ! is_array( $group ) || 0 === count( $group ) ) {
				continue;
			}
			$visibility = true;
			foreach ( $group as $condition ) {
				if ( ! self::evaluate( is_array( $condition ) ? $condition : array() ) ) {
					$visibility = false;
				}
			}
			if ( $visibility ) {
				return true;
			}
			$display = false;
		}
		return $display;
	}

	/**
	 * First screen-size condition.
	 *
	 * @param array $collection Groups.
	 * @return array|false
	 */
	public static function hide_condition( $collection ) {
		foreach ( (array) $collection as $group ) {
			foreach ( (array) $group as $c ) {
				if ( is_array( $c ) && ! empty( $c['type'] ) && ! empty( $c['screen_sizes'] ) ) {
					return $c;
				}
			}
		}
		return false;
	}

	/**
	 * Add Otter's hide classes to the block's first element (Otter's should_add_hide_css_class()).
	 *
	 * @param array  $condition Condition.
	 * @param string $content   HTML.
	 * @return string|false
	 */
	public static function add_hide_classes( $condition, $content ) {
		$sizes = (array) $condition['screen_sizes'];
		$cls   = '';
		foreach ( array( 'mobile', 'tablet', 'desktop' ) as $s ) {
			if ( in_array( $s, $sizes, true ) ) {
				$cls .= ' o-hide-on-' . $s;
			}
		}
		$cls = ltrim( $cls );
		if ( '' === $cls || ! preg_match( '/<[^>]+>/', $content, $m ) ) {
			return false;
		}
		$node = $m[0];
		if ( false !== strpos( $node, 'class="' ) ) {
			$at = strpos( $content, 'class="' );
			return substr( $content, 0, $at ) . 'class="' . $cls . ' ' . substr( $content, $at + 7 );
		}
		if ( false !== strpos( $node, "class='" ) ) {
			$at = strpos( $content, "class='" );
			return substr( $content, 0, $at ) . "class='" . $cls . ' ' . substr( $content, $at + 7 );
		}
		return str_replace( $node, preg_replace( '/>$/', ' class="' . $cls . '">', $node ), $content );
	}

	/**
	 * One condition.
	 *
	 * @param array $c Condition.
	 * @return bool
	 */
	public static function evaluate( $c ) {
		if ( ! isset( $c['type'] ) ) {
			return true;
		}
		$vis  = isset( $c['visibility'] ) ? (bool) $c['visibility'] : true;
		$flip = static function ( $r ) use ( $vis ) {
			return $vis ? $r : ! $r;
		};
		switch ( $c['type'] ) {
			case 'loggedInUser':
				return is_user_logged_in();
			case 'loggedOutUser':
				return ! is_user_logged_in();
			case 'userRoles':
				if ( isset( $c['roles'] ) ) {
					return $flip( (bool) array_intersect( (array) $c['roles'], (array) wp_get_current_user()->roles ) );
				}
				break;
			case 'postAuthor':
				if ( isset( $c['authors'] ) ) {
					$u = get_user_by( 'id', (int) get_the_author_meta( 'ID' ) );
					return $flip( $u && in_array( $u->user_login, (array) $c['authors'], true ) );
				}
				break;
			case 'postType':
				if ( isset( $c['post_types'] ) ) {
					return $flip( in_array( get_post_type(), (array) $c['post_types'], true ) );
				}
				break;
			case 'postCategory':
				if ( isset( $c['categories'] ) ) {
					$used = wp_list_pluck( (array) get_the_category(), 'slug' );
					return $flip( array_values( array_intersect( (array) $c['categories'], $used ) ) === array_values( (array) $c['categories'] ) );
				}
				break;
			case 'postTag':
				if ( isset( $c['tags'] ) ) {
					return $flip( has_tag( $c['tags'] ) );
				}
				break;
			case 'screenSize':
				return true;
			case 'postMeta':
				if ( ! empty( $c['meta_key'] ) ) {
					if ( ! self::allowed( 'post_meta_keys', $c['meta_key'] ) ) {
						return false; // Not a name an administrator listed: never read, and the same for every visitor.
					}
					$v = get_post_meta( (int) get_the_ID(), (string) $c['meta_key'], true );
					return $flip( self::compare( $v, $c['meta_compare'] ?? 'is_true', $c['meta_value'] ?? '' ) );
				}
				break;
			case 'loggedInUserMeta':
				if ( ! empty( $c['meta_key'] ) ) {
					if ( ! self::allowed( 'user_meta_keys', $c['meta_key'] ) || ! is_user_logged_in() ) {
						return false;
					}
					$v = get_user_meta( get_current_user_id(), (string) $c['meta_key'], true );
					return $flip( self::compare( $v, $c['meta_compare'] ?? 'is_true', $c['meta_value'] ?? '' ) );
				}
				break;
			case 'cookie':
				if ( ! empty( $c['cookie_key'] ) ) {
					if ( ! self::allowed( 'cookie_names', $c['cookie_key'] ) ) {
						return false;
					}
					$key = (string) $c['cookie_key'];
					$v   = isset( $_COOKIE[ $key ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ $key ] ) ) : null;
					return $flip( null !== $v && self::compare( $v, $c['cookie_compare'] ?? 'is_true', $c['cookie_value'] ?? '' ) );
				}
				break;
			case 'queryString':
				if ( ! empty( $c['query_string'] ) ) {
					return $flip( self::query_matches( (string) $c['query_string'], (string) ( $c['match'] ?? 'any' ) ) );
				}
				break;
			case 'dateRange':
				$now   = current_datetime()->getTimestamp();
				$start = ! empty( $c['start_date'] ) ? self::when( $c['start_date'] ) : null;
				$end   = ! empty( $c['end_date'] ) ? self::when( $c['end_date'] ) : null;
				if ( null !== $start || null !== $end ) {
					return $flip( ( null === $start || $now >= $start ) && ( null === $end || $now <= $end ) );
				}
				break;
			case 'dateRecurring':
				if ( ! empty( $c['days'] ) ) {
					return $flip( in_array( strtolower( current_datetime()->format( 'l' ) ), array_map( 'strtolower', (array) $c['days'] ), true ) );
				}
				break;
			case 'timeRecurring':
				if ( ! empty( $c['start_time'] ) || ! empty( $c['end_time'] ) ) {
					$now   = current_datetime()->format( 'H:i' );
					$start = ! empty( $c['start_time'] ) ? substr( (string) $c['start_time'], 0, 5 ) : '00:00';
					$end   = ! empty( $c['end_time'] ) ? substr( (string) $c['end_time'], 0, 5 ) : '23:59';
					$in    = $start <= $end ? ( $now >= $start && $now <= $end ) : ( $now >= $start || $now <= $end );
					return $flip( $in );
				}
				break;
			case 'wooProductsInCart':
			case 'wooTotalCartValue':
			case 'wooPurchaseHistory':
			case 'wooTotalSpent':
				if ( function_exists( 'WC' ) ) {
					return $flip( self::woo( $c ) );
				}
				break;
		}
		/**
		 * Decide a condition this plugin cannot check here (Stripe, LearnDash, country, WooCommerce taxonomies...).
		 * Default true, as Otter. (Otter's own filter for this, otter_blocks_evaluate_condition, is not run in the
		 * WordPress.org edition: only Otter's code listens to it, and this edition has none.)
		 *
		 * @param bool  $show       Show the block.
		 * @param array $condition  Otter's condition.
		 * @param bool  $visibility Otter's "show when met" flag.
		 */
		return (bool) apply_filters( 'xaviercode_content_blocks_condition', true, $c, $vis );
	}

	/**
	 * The lists of names conditions may read (settings keys) and their labels on Tools > Otter layouts.
	 *
	 * @return array<string,string>
	 */
	public static function lists() {
		return array(
			'user_meta_keys' => __( 'User meta names (of the logged-in visitor)', 'xaviercode-content-blocks' ),
			'post_meta_keys' => __( 'Post meta names (custom fields of the page)', 'xaviercode-content-blocks' ),
			'cookie_names'   => __( 'Cookie names', 'xaviercode-content-blocks' ),
		);
	}

	/**
	 * May a condition read this name? Only a name an administrator listed, and never a refused one.
	 *
	 * @param string $list user_meta_keys, post_meta_keys or cookie_names.
	 * @param mixed  $name The name the condition asks for.
	 * @return bool
	 */
	public static function allowed( $list, $name ) {
		$name = is_scalar( $name ) ? (string) $name : '';
		if ( '' === $name || self::refused( $list, $name ) ) {
			return false;
		}
		$s = Xaviercode_Content_Blocks_Legacy::settings();
		return isset( $s[ $list ] ) && in_array( $name, (array) $s[ $list ], true );
	}

	/**
	 * Names never read, even when listed: anything but letters, digits, _ - and . (or longer than 190 characters),
	 * protected names (starting with _), WordPress's own names (starting with wp_ or wp-, a user's roles, level and
	 * screen settings, sign-in sessions, WordPress's cookies) and any name that holds a key, password, token, secret,
	 * session, sign-in, nonce or hash.
	 *
	 * @param string $list user_meta_keys, post_meta_keys or cookie_names.
	 * @param string $name Name.
	 * @return bool
	 */
	public static function refused( $list, $name ) {
		global $wpdb;
		$n = strtolower( (string) $name );
		if ( ! preg_match( '/^[a-z0-9_.\-]{1,190}$/', $n ) || '_' === $n[0] ) {
			return true;
		}
		$prefixes = array( 'wp_', 'wp-', strtolower( $wpdb->base_prefix ) );
		if ( 'cookie_names' === $list ) {
			$prefixes = array_merge( $prefixes, array( 'wordpress', 'comment_author', 'phpsessid' ) );
		}
		foreach ( $prefixes as $p ) {
			if ( '' !== $p && 0 === strpos( $n, $p ) ) {
				return true;
			}
		}
		foreach ( array( 'key', 'pass', 'pwd', 'token', 'secret', 'session', 'auth', 'login', 'nonce', 'hash', 'capabilities', 'user_level', 'user-settings' ) as $word ) {
			if ( false !== strpos( $n, $word ) ) {
				return true;
			}
		}
		if ( 'cookie_names' !== $list && is_protected_meta( (string) $name, 'user_meta_keys' === $list ? 'user' : 'post' ) ) {
			return true;
		}
		return false;
	}

	/**
	 * A list as typed on Tools > Otter layouts (one name per line or separated by commas): the names that may be
	 * read, each once, at most 50.
	 *
	 * @param string $list user_meta_keys, post_meta_keys or cookie_names.
	 * @param string $text Text.
	 * @return string[]
	 */
	public static function clean_list( $list, $text ) {
		$out = array();
		foreach ( preg_split( '/[\s,]+/', (string) $text ) as $name ) {
			$name = trim( $name );
			if ( '' !== $name && ! self::refused( $list, $name ) && ! in_array( $name, $out, true ) ) {
				$out[] = $name;
			}
		}
		return array_slice( $out, 0, 50 );
	}

	/**
	 * Otter's compare operators.
	 *
	 * @param mixed  $value   Value.
	 * @param string $compare is_true, is_false, is_empty, if_equals, if_contains.
	 * @param string $target  Value to compare with.
	 * @return bool
	 */
	public static function compare( $value, $compare, $target ) {
		$s = is_scalar( $value ) ? (string) $value : wp_json_encode( $value );
		switch ( $compare ) {
			case 'is_false':
				return in_array( strtolower( $s ), array( '', '0', 'false', 'no', 'off' ), true );
			case 'is_empty':
				return '' === $s;
			case 'if_equals':
				return (string) $target === $s;
			case 'if_contains':
				return '' !== (string) $target && false !== strpos( $s, (string) $target );
			case 'is_true':
			default:
				return in_array( strtolower( $s ), array( '1', 'true', 'yes', 'on' ), true );
		}
	}

	/**
	 * Query string lines ("key" or "key=value"), any or all must be in the address.
	 *
	 * @param string $lines Lines.
	 * @param string $match any|all.
	 * @return bool
	 */
	public static function query_matches( $lines, $match ) {
		$want = array_filter( array_map( 'trim', explode( "\n", str_replace( "\r", '', $lines ) ) ) );
		if ( ! $want ) {
			return true;
		}
		$hits = 0;
		foreach ( $want as $line ) {
			$line = ltrim( $line, '?&' );
			$kv   = explode( '=', $line, 2 );
			$key  = $kv[0];
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only, decides visibility.
			$has = isset( $_GET[ $key ] ) && ( ! isset( $kv[1] ) || sanitize_text_field( wp_unslash( (string) $_GET[ $key ] ) ) === urldecode( $kv[1] ) );
			$hits += $has ? 1 : 0;
		}
		return 'all' === $match ? count( $want ) === $hits : $hits > 0;
	}

	/**
	 * A date (as the editor stores it) in this website's time zone.
	 *
	 * @param string $s Date.
	 * @return int|null
	 */
	private static function when( $s ) {
		try {
			$d = new DateTimeImmutable( (string) $s, wp_timezone() );
			return $d->getTimestamp();
		} catch ( Exception $e ) {
			return null;
		}
	}

	/**
	 * WooCommerce conditions (only when WooCommerce runs).
	 *
	 * @param array $c Condition.
	 * @return bool
	 */
	private static function woo( $c ) {
		$wc = WC();
		switch ( $c['type'] ) {
			case 'wooProductsInCart':
				if ( ! $wc->cart ) {
					return false;
				}
				$ids = array_map( 'intval', (array) ( $c['product_ids'] ?? $c['products'] ?? array() ) );
				foreach ( $wc->cart->get_cart() as $item ) {
					if ( in_array( (int) $item['product_id'], $ids, true ) ) {
						return true;
					}
				}
				return false;
			case 'wooTotalCartValue':
				if ( ! $wc->cart ) {
					return false;
				}
				$total = (float) $wc->cart->get_subtotal();
				return self::num_compare( $total, $c['compare'] ?? '>=', (float) ( $c['value'] ?? 0 ) );
			case 'wooTotalSpent':
				$total = is_user_logged_in() && function_exists( 'wc_get_customer_total_spent' ) ? (float) wc_get_customer_total_spent( get_current_user_id() ) : 0.0;
				return self::num_compare( $total, $c['compare'] ?? '>=', (float) ( $c['value'] ?? 0 ) );
			case 'wooPurchaseHistory':
				if ( ! is_user_logged_in() || ! function_exists( 'wc_customer_bought_product' ) ) {
					return false;
				}
				$u = wp_get_current_user();
				foreach ( (array) ( $c['product_ids'] ?? $c['products'] ?? array() ) as $pid ) {
					if ( wc_customer_bought_product( $u->user_email, $u->ID, (int) $pid ) ) {
						return true;
					}
				}
				return false;
		}
		return true;
	}

	/**
	 * Number comparison.
	 *
	 * @param float  $a  Value.
	 * @param string $op Operator.
	 * @param float  $b  Other.
	 * @return bool
	 */
	private static function num_compare( $a, $op, $b ) {
		switch ( $op ) {
			case '>':
			case 'greater_than':
				return $a > $b;
			case '<':
			case 'less_than':
				return $a < $b;
			case '<=':
			case 'less_than_or_equal':
				return $a <= $b;
			default:
				return $a >= $b;
		}
	}
}
