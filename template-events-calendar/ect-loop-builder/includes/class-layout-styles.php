<?php
/**
 * Per-layout stylesheet detection and registration.
 *
 * @package ELB
 */

defined( 'ABSPATH' ) || exit;

final class ELB_Layout_Styles { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedClassFound -- Events Loop Builder public API uses the ELB_ prefix.

	/**
	 * Per-style stylesheet (assets/css/layouts/{key}.css) => card classes that select it.
	 * Shared rules stay in frontend.css; each file holds only one style's own rules.
	 * Grid (grid-1/grid-2) and list-2 ("Modern List") are Pro-only — a separate plugin, never
	 * active alongside this one — so Free ships no Pro template, markup, or CSS at all for them.
	 */
	const LAYOUT_STYLES = [
		'list-1' => [ 'elb-card--list-1', 'elb-card--horizontal-magazine', 'elb-card__body--list-1', 'elb-card__media-col', 'elb-card__details-col' ],
		'list-3' => [ 'elb-card--list-3', 'elb-card--timeline', 'elb-card__date-col--list-3', 'elb-card__media-col--list-3', 'elb-card__body--list-3' ],
		'list-4' => [ 'elb-card--list-4', 'elb-card--minimal', 'elb-card__date-col--list-4', 'elb-card__body--list-4' ],
	];

	/** @var array<string,bool> Layout style keys already enqueued. */
	private static array $layouts_done = [];

	/** @var array<int,bool> Reusable-block IDs already scanned for layout classes. */
	private static array $seen_refs = [];

	/**
	 * Get layout keys that have been enqueued so far in this request.
	 *
	 * @return string[]
	 */
	public static function get_enqueued_layout_keys(): array {
		return array_keys( self::$layouts_done );
	}

	/**
	 * Enqueue one layout stylesheet, once per request.
	 *
	 * @param string $key Layout key from LAYOUT_STYLES.
	 */
	private static function enqueue_layout_key( string $key ): void {
		if ( isset( self::$layouts_done[ $key ] ) || ! isset( self::LAYOUT_STYLES[ $key ] ) ) {
			return;
		}
		self::$layouts_done[ $key ] = true;
		wp_enqueue_style( 'elb-layout-' . $key );
		self::print_inline_after( 'elb-layout-' . $key );
	}

	/**
	 * Enqueue the per-style stylesheet(s) whose card classes appear in $haystack.
	 *
	 * @param string $haystack Block className attribute or rendered opening tag.
	 */
	public static function enqueue_layout_styles_for( string $haystack ): void {
		// Card classes (elb-card--*) and the layout's column classes (elb-card__*) both pull in its stylesheet.
		if ( '' === $haystack || false === strpos( $haystack, 'elb-card' ) ) {
			return;
		}
		foreach ( self::LAYOUT_STYLES as $key => $classes ) {
			if ( isset( self::$layouts_done[ $key ] ) ) {
				continue;
			}
			foreach ( $classes as $class ) {
				if ( preg_match( '/(?<![\\w-])' . preg_quote( $class, '/' ) . '(?![\\w-])/', $haystack ) ) {
					self::enqueue_layout_key( $key );
					break;
				}
			}
		}
	}

	/**
	 * Enqueue only the layouts selected in saved block content.
	 *
	 * Walks the parsed tree, including reusable blocks, and reads saved layout
	 * attributes and HTML classes. Layout snapshots remain inactive.
	 *
	 * @param string $content Post or reusable-block content.
	 * @param int    $depth   Recursion depth for nested reusable blocks.
	 */
	public static function enqueue_layouts_in_content( string $content, int $depth = 0 ): void {
		if ( '' === $content || $depth > 5 || ! function_exists( 'parse_blocks' ) ) {
			return;
		}
		if ( false === strpos( $content, 'elb/' ) && false === strpos( $content, 'wp:block' ) ) {
			return;
		}
		self::enqueue_layouts_in_blocks( parse_blocks( $content ), $depth );
	}

	/**
	 * @param array<int,array<string,mixed>> $blocks Parsed blocks.
	 * @param int                            $depth  Recursion depth for nested reusable blocks.
	 */
	private static function enqueue_layouts_in_blocks( array $blocks, int $depth ): void {
		foreach ( $blocks as $block ) {
			if ( ! is_array( $block ) ) {
				continue;
			}
			$attrs = isset( $block['attrs'] ) && is_array( $block['attrs'] ) ? $block['attrs'] : [];
			$style = $attrs['layoutStyle'] ?? '';
			if ( is_string( $style ) && isset( self::LAYOUT_STYLES[ $style ] ) ) {
				self::enqueue_layout_key( $style );
			}
			if ( isset( $attrs['className'] ) && is_string( $attrs['className'] ) ) {
				self::enqueue_layout_styles_for( $attrs['className'] );
			}
			// Older layouts may only have the card classes in their saved HTML.
			$html = $block['innerHTML'] ?? '';
			if ( false !== strpos( $html, 'elb-card' ) ) {
				$tags = new WP_HTML_Tag_Processor( $html );
				while ( $tags->next_tag() ) {
					$classes = $tags->get_attribute( 'class' );
					if ( is_string( $classes ) ) {
						self::enqueue_layout_styles_for( $classes );
					}
				}
			}
			if ( 'core/block' === ( $block['blockName'] ?? '' ) && $depth < 5 ) {
				$ref_id = isset( $attrs['ref'] ) ? (int) $attrs['ref'] : 0;
				if ( $ref_id && ! isset( self::$seen_refs[ $ref_id ] ) ) {
					self::$seen_refs[ $ref_id ] = true;
					$ref    = get_post( $ref_id );
					if ( $ref instanceof WP_Post && 'wp_block' === $ref->post_type ) {
						self::enqueue_layouts_in_content( (string) $ref->post_content, $depth + 1 );
					}
				}
			}
			if ( ! empty( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
				self::enqueue_layouts_in_blocks( $block['innerBlocks'], $depth );
			}
		}
	}

	/**
	 * Make a stylesheet enqueued after the inline handles were registered still
	 * print before them, so generated CSS keeps overriding it.
	 *
	 * @param string   $handle Enqueued stylesheet handle.
	 * @param string[] $skip   Inline handles that must keep printing before $handle.
	 */
	public static function print_inline_after( string $handle, array $skip = [] ): void {
		// Every handle, not just the first: one already printed in the head no longer orders the rest.
		foreach ( array_keys( ELB_Inline_Css::INLINE_HANDLES ) as $inline ) {
			if ( ! in_array( $inline, $skip, true ) ) {
				self::add_style_dep( $inline, $handle );
			}
		}
	}

	/**
	 * Make a registered stylesheet depend on another one (no-op when unregistered or already set).
	 *
	 * @param string $handle Registered style handle.
	 * @param string $dep    Handle it must print after.
	 */
	public static function add_style_dep( string $handle, string $dep ): void {
		$style = wp_styles()->query( $handle, 'registered' );
		if ( $style && ! in_array( $dep, $style->deps, true ) ) {
			$style->deps[] = $dep;
		}
	}
}
