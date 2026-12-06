<?php
/**
 * Breadcrumb trail: Home › section › current page, as a <nav> with an ordered list and
 * schema.org BreadcrumbList markup, so people and machines can both see where a page sits.
 *
 *   [xaviercode_breadcrumb]                 Built from the page automatically.
 *   [xaviercode_breadcrumb]
 *   Home | /
 *   Guides | /guides/
 *   This guide
 *   [/xaviercode_breadcrumb]                Your own trail: "text | address", one per line.
 *
 * A trail typed as JSON ([xaviercode_breadcrumb json='[…]']) is read too.
 *
 * @package Xaviercode_Content_Blocks
 */

defined( 'ABSPATH' ) || exit;

final class Xaviercode_Content_Blocks_Breadcrumb {

	private static function item( $label, $url = '' ) {
		return array(
			'label' => (string) $label,
			'url'   => is_string( $url ) ? $url : '',
		);
	}

	private static function home_label() {
		return __( 'Home', 'xaviercode-content-blocks' );
	}

	/**
	 * A post's title without the "Private:" / "Protected:" prefix WordPress adds: get_the_title() (so the title
	 * goes through WordPress's title filters as before), with the prefix formats set to the bare title while it runs.
	 */
	private static function title( $post ) {
		$post  = get_post( $post );
		$title = '';
		if ( $post ) {
			add_filter( 'protected_title_format', array( __CLASS__, 'bare_title_format' ), PHP_INT_MAX );
			add_filter( 'private_title_format', array( __CLASS__, 'bare_title_format' ), PHP_INT_MAX );
			$title = wp_strip_all_tags( (string) get_the_title( $post ) );
			remove_filter( 'protected_title_format', array( __CLASS__, 'bare_title_format' ), PHP_INT_MAX );
			remove_filter( 'private_title_format', array( __CLASS__, 'bare_title_format' ), PHP_INT_MAX );
		}
		return '' !== trim( $title ) ? $title : __( '(no title)', 'xaviercode-content-blocks' );
	}

	/**
	 * The title alone, for get_the_title()'s "Protected: %s" and "Private: %s" formats (see title()).
	 *
	 * @return string
	 */
	public static function bare_title_format() {
		return '%s';
	}

	private static function term_link( $term ) {
		$link = get_term_link( $term );
		return is_wp_error( $link ) ? '' : $link;
	}

	/** The parent terms of a category (or other nested taxonomy), top first. */
	private static function term_ancestors( WP_Term $term ) {
		$items = array();
		foreach ( array_reverse( get_ancestors( $term->term_id, $term->taxonomy, 'taxonomy' ) ) as $id ) {
			$ancestor = get_term( $id, $term->taxonomy );
			if ( $ancestor instanceof WP_Term ) {
				$items[] = self::item( $ancestor->name, self::term_link( $ancestor ) );
			}
		}
		return $items;
	}

	/** Everything between Home and a post, then the post itself. */
	private static function post_trail( WP_Post $post ) {
		$items = array();
		if ( 'post' === $post->post_type ) {
			$categories = get_the_category( $post->ID );
			if ( $categories && $categories[0] instanceof WP_Term ) {
				$items   = self::term_ancestors( $categories[0] );
				$items[] = self::item( $categories[0]->name, self::term_link( $categories[0] ) );
			}
		} else {
			$type = get_post_type_object( $post->post_type );
			if ( $type && $type->has_archive ) {
				$items[] = self::item( $type->labels->name, (string) get_post_type_archive_link( $post->post_type ) );
			}
			if ( is_post_type_hierarchical( $post->post_type ) ) {
				foreach ( array_reverse( get_post_ancestors( $post ) ) as $ancestor ) {
					// A private or draft parent page must not show up on a public child page.
					if ( is_post_publicly_viewable( $ancestor ) ) {
						$items[] = self::item( self::title( $ancestor ), (string) get_permalink( $ancestor ) );
					}
				}
			}
		}
		$items[] = self::item( self::title( $post ) );
		return $items;
	}

	/**
	 * The trail for the page being viewed, or for one post when $post_id is given (the editor
	 * preview).
	 */
	public static function auto_items( $post_id = 0 ) {
		$home = self::item( self::home_label(), home_url( '/' ) );
		$post = $post_id ? get_post( $post_id ) : null;

		if ( $post instanceof WP_Post ) {
			if ( 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_on_front' ) === (int) $post->ID ) {
				return array( self::item( self::home_label() ) );
			}
			return array_merge( array( $home ), self::post_trail( $post ) );
		}
		if ( Xaviercode_Content_Blocks::is_editor_preview() ) {
			// Editing a site template: there is no single page yet, so show what the trail looks like.
			return array( $home, self::item( __( 'Current page', 'xaviercode-content-blocks' ) ) );
		}
		if ( is_front_page() ) {
			return array( self::item( self::home_label() ) );
		}

		$items  = array( $home );
		$object = get_queried_object();
		if ( is_home() ) {
			$items[] = self::item( $object instanceof WP_Post ? self::title( $object ) : __( 'Latest posts', 'xaviercode-content-blocks' ) );
		} elseif ( is_singular() && $object instanceof WP_Post ) {
			$items = array_merge( $items, self::post_trail( $object ) );
		} elseif ( ( is_category() || is_tag() || is_tax() ) && $object instanceof WP_Term ) {
			$items   = array_merge( $items, self::term_ancestors( $object ) );
			$items[] = self::item( $object->name );
		} elseif ( is_post_type_archive() ) {
			$items[] = self::item( (string) post_type_archive_title( '', false ) );
		} elseif ( is_search() ) {
			/* translators: %s: what the visitor searched for */
			$items[] = self::item( sprintf( __( 'Search results for "%s"', 'xaviercode-content-blocks' ), get_search_query( false ) ) );
		} elseif ( is_404() ) {
			$items[] = self::item( __( 'Page not found', 'xaviercode-content-blocks' ) );
		} elseif ( is_archive() ) {
			$items[] = self::item( wp_strip_all_tags( (string) get_the_archive_title() ) );
		}
		return $items;
	}

	/**
	 * @param array  $items              Each array( 'label' => …, 'url' => … ); the last one is the current page.
	 * @param string $wrapper_attributes Attributes for the <nav>, already escaped.
	 * @param string $source             'auto' or 'custom', passed to the filter.
	 * @return string HTML, or '' when there is nothing to show.
	 */
	public static function render( $items, $wrapper_attributes = 'class="xaviercode-breadcrumb"', $source = 'custom' ) {
		$items = is_array( $items ) ? $items : array();

		/**
		 * Change the breadcrumb trail before it is drawn.
		 *
		 * @param array  $items  Each array( 'label' => string, 'url' => string ). The last one is the current page.
		 * @param string $source 'auto' when built from the page, 'custom' when typed in.
		 */
		$items = apply_filters( 'xaviercode_content_blocks_breadcrumb_items', $items, $source );

		$clean = array();
		foreach ( (array) $items as $item ) {
			$label = is_array( $item ) && isset( $item['label'] ) && is_scalar( $item['label'] ) ? trim( (string) $item['label'] ) : '';
			$url   = is_array( $item ) && isset( $item['url'] ) && is_scalar( $item['url'] ) ? esc_url( trim( (string) $item['url'] ) ) : '';
			if ( '' !== $label ) {
				$clean[] = array( $label, $url );
			}
		}
		if ( ! $clean ) {
			return '';
		}

		/**
		 * Whether to add schema.org BreadcrumbList markup. Turn off if another plugin already
		 * describes the breadcrumb for search engines.
		 *
		 * @param bool $schema Default true.
		 */
		$schema = (bool) apply_filters( 'xaviercode_content_blocks_breadcrumb_schema', true );
		$last   = count( $clean ) - 1;
		$out    = '<nav ' . $wrapper_attributes . ' aria-label="' . esc_attr__( 'Breadcrumb', 'xaviercode-content-blocks' ) . '">';
		$out   .= $schema ? '<ol itemscope itemtype="https://schema.org/BreadcrumbList">' : '<ol>';
		foreach ( $clean as $i => $entry ) {
			list( $label, $url ) = $entry;
			$current = $i === $last ? ' aria-current="page"' : '';
			$name    = $schema ? '<span itemprop="name">' . esc_html( $label ) . '</span>' : esc_html( $label );
			$out    .= $schema ? '<li itemprop="itemListElement" itemscope itemtype="https://schema.org/ListItem">' : '<li>';
			if ( '' !== $url ) {
				$out .= '<a href="' . $url . '"' . ( $schema ? ' itemprop="item"' : '' ) . $current . '>' . $name . '</a>';
			} else {
				$out .= '<span' . $current . '>' . $name . '</span>';
			}
			$out .= $schema ? '<meta itemprop="position" content="' . ( $i + 1 ) . '">' : '';
			$out .= '</li>';
		}
		return $out . '</ol></nav>';
	}

	/** Block: xaviercode/breadcrumb. */
	public static function render_block( $attributes, $content = '', $block = null ) {
		$wrapper = get_block_wrapper_attributes( array( 'class' => 'xaviercode-breadcrumb' ) );
		if ( isset( $attributes['source'] ) && 'custom' === $attributes['source'] ) {
			$items = isset( $attributes['items'] ) && is_array( $attributes['items'] ) ? $attributes['items'] : array();
			$html  = self::render( $items, $wrapper, 'custom' );
			return '' !== $html ? $html : Xaviercode_Content_Blocks::notice( __( 'Add at least one link to the breadcrumb trail.', 'xaviercode-content-blocks' ) );
		}
		// In the editor preview the trail is for the post being edited; on the site, for the page being viewed.
		$post_id = 0;
		if ( Xaviercode_Content_Blocks::is_editor_preview() && $block instanceof WP_Block && ! empty( $block->context['postId'] ) ) {
			$post_id = (int) $block->context['postId'];
		}
		return self::render( self::auto_items( $post_id ), $wrapper, 'auto' );
	}

	/** Reads "text | address" lines; a line without an address is plain text (usually the last). */
	public static function from_lines( $text ) {
		$items = array();
		$lines = preg_split( '/\R/u', (string) $text );
		foreach ( is_array( $lines ) ? $lines : array() as $line ) {
			$line = trim( $line );
			if ( '' === $line ) {
				continue;
			}
			$parts   = array_map( 'trim', explode( '|', $line, 2 ) );
			$items[] = self::item( $parts[0], isset( $parts[1] ) ? $parts[1] : '' );
		}
		return $items;
	}

	/** Shortcode: [xaviercode_breadcrumb]. */
	public static function shortcode( $atts, $content = null, $tag = '' ) {
		$atts = is_array( $atts ) ? $atts : array();
		$text = Xaviercode_Content_Blocks::shortcode_text( $content );

		if ( isset( $atts['json'] ) || '[' === substr( $text, 0, 1 ) ) {
			$decoded = json_decode( isset( $atts['json'] ) ? (string) $atts['json'] : $text, true );
			$items   = is_array( $decoded ) ? $decoded : array();
			$source  = 'custom';
		} elseif ( '' !== $text ) {
			$items  = self::from_lines( $text );
			$source = 'custom';
		} else {
			$items  = self::auto_items();
			$source = 'auto';
		}

		$classes = array( 'xaviercode-breadcrumb' );
		$html    = self::render( $items, Xaviercode_Content_Blocks::class_attribute( $classes ), $source );
		if ( '' !== $html ) {
			wp_enqueue_style( Xaviercode_Content_Blocks::STYLE );
		}
		return $html;
	}
}
