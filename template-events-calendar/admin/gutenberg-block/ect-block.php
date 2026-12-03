<?php
if (!defined('ABSPATH')) {
    exit;
}

//phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
function ect_gutenberg_block_assets() {
	if ( ! is_admin() ) {
		return;
	}

	wp_enqueue_style(
		'ect-block-css',
		plugins_url( '/dist/block.css', __FILE__ ),
		array( 'wp-block-editor' ),
		filemtime( plugin_dir_path( __FILE__ ) . 'dist/block.css' )
	);
}
add_action( 'enqueue_block_assets', 'ect_gutenberg_block_assets' );

/**
 * Frontend layout CSS for the editor live preview only.
 */
function ect_enqueue_editor_preview_styles() {
	if ( ! is_admin() ) {
		return;
	}

	$file = 'ect-common-styles.min.css';
	$path = ECT_PLUGIN_DIR . 'assets/css/' . $file;
	if ( file_exists( $path ) ) {
		wp_enqueue_style( 'ect-common-styles', ECT_PLUGIN_URL . 'assets/css/' . $file, array(), ECT_VERSION, 'all' );
	}
}
add_action( 'enqueue_block_assets', 'ect_enqueue_editor_preview_styles' );

//phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
function ect_gutenberg_scripts() {
	if ( ! is_admin() ) {
		return;
	}

	wp_enqueue_script(
		'ect-block-js',
		plugins_url( '/dist/block.js', __FILE__ ),
		array(
			'wp-i18n',
			'wp-blocks',
			'wp-element',
			'wp-components',
			'wp-block-editor',
			'wp-data',
			'wp-api',
			'wp-api-fetch',
		),
		filemtime( plugin_dir_path( __FILE__ ) . 'dist/block.js' ),
		true
	);
	wp_localize_script( 'ect-block-js', 'ectUrl', array( esc_url( ECT_PLUGIN_URL ) ) );
}
add_action( 'enqueue_block_editor_assets', 'ect_gutenberg_scripts' );

/**
 * Normalize preview attributes to a flat string map.
 *
 * @param mixed $attr Raw attributes.
 * @return array
 */
function ect_normalize_block_attrs( $attr ) {
	if ( ! is_array( $attr ) ) {
		return array();
	}

	$out = array();
	foreach ( $attr as $key => $value ) {
		if ( is_scalar( $value ) || null === $value ) {
			$out[ $key ] = (string) $value;
		}
	}

	return $out;
}

/**
 * Render shortcode HTML for the editor preview.
 *
 * @param array $attr Block attributes.
 * @return string
 */
function ect_render_shortcode_html( $attr ) {
	if ( ! class_exists( 'EventsShortcode' ) || ! function_exists( 'tribe_get_events' ) ) {
		return '<p>' . esc_html__( 'The Events Calendar plugin is required to preview events.', 'template-events-calendar' ) . '</p>';
	}

	$attr = ect_normalize_block_attrs( $attr );
	$atts = array(
		'category'    => sanitize_text_field( $attr['category'] ?? 'all' ),
		'template'    => sanitize_text_field( $attr['template'] ?? 'default' ),
		'style'       => sanitize_text_field( $attr['style'] ?? 'style-1' ),
		'date_format' => sanitize_text_field( $attr['dateformat'] ?? 'default' ),
		'start_date'  => sanitize_text_field( $attr['startDate'] ?? '' ),
		'end_date'    => sanitize_text_field( $attr['endDate'] ?? '' ),
		'limit'       => (string) intval( $attr['limit'] ?? 10 ),
		'order'       => sanitize_text_field( $attr['order'] ?? 'ASC' ),
		'hide-venue'  => sanitize_text_field( $attr['hideVenue'] ?? 'no' ),
		'time'        => sanitize_text_field( $attr['time'] ?? 'future' ),
		'socialshare' => sanitize_text_field( $attr['socialshare'] ?? 'no' ),
	);

	// Pass values as data so the preview can only invoke this plugin's renderer.
	$output = ( new EventsShortcode() )->ect_shortcodes( $atts );

	return ect_preview_sanitize_html( is_string( $output ) ? $output : '' );
}

/**
 * Drop executable markup from editor preview HTML.
 *
 * Keeps application/json blocks the layout uses. Does not change the public shortcode.
 *
 * @param string $html Shortcode HTML.
 * @return string
 */
function ect_preview_sanitize_html( $html ) {
	$html = (string) $html;
	$html = preg_replace_callback(
		'#<script\b([^>]*)>(.*?)</script>#is',
		static function ( $matches ) {
			if ( preg_match( '/type\s*=\s*([\'"])application\/(?:json|ld\+json)\1/i', $matches[1] ) ) {
				return $matches[0];
			}
			return '';
		},
		$html
	);
	$html = preg_replace( '/\s+on[a-z0-9_-]+\s*=\s*(?:\'[^\']*\'|"[^"]*"|[^\s>]+)/i', '', (string) $html );

	return is_string( $html ) ? $html : '';
}

/**
 * Strip tags from preview CSS the same way the public page prints custom CSS.
 *
 * @param string $css Generated CSS.
 * @return string
 */
function ect_preview_sanitize_css( $css ) {
	$css = wp_strip_all_tags( (string) $css );
	$css = preg_replace( '/<\s*\/\s*style/i', '', $css );

	return is_string( $css ) ? $css : '';
}

/**
 * Stylesheet files the frontend loads for one template.
 *
 * @param array $attr Normalized block attributes.
 * @return string[]
 */
function ect_preview_layout_stylesheets( $attr ) {
	$template = isset( $attr['template'] ) ? $attr['template'] : 'default';
	$files    = array();

	if ( in_array( $template, array( 'timeline', 'classic-timeline', 'timeline-view' ), true ) ) {
		$files[] = 'ect-timeline.min.css';
	} elseif ( 'minimal-list' === $template ) {
		$files[] = 'ect-minimal-list-view.css';
	} else {
		$files[] = 'ect-list-view.min.css';
	}

	if ( isset( $attr['socialshare'] ) && 'yes' === $attr['socialshare'] ) {
		$files[] = 'ect-sharebutton.min.css';
	}

	return $files;
}

/**
 * Skin CSS injected into the editor preview.
 *
 * @param array $attr Block attributes.
 * @return string
 */
function ect_preview_skin_css( $attr ) {
	$attr             = ect_normalize_block_attrs( $attr );
	$template         = isset( $attr['template'] ) ? sanitize_text_field( $attr['template'] ) : 'default';
	$style            = isset( $attr['style'] ) ? sanitize_text_field( $attr['style'] ) : 'style-1';
	$attr['template'] = $template;
	$attr['style']    = $style;
	$css              = '';

	if ( class_exists( 'EctStyles' ) ) {
		$generated = EctStyles::ect_custom_styles( $template, $style );
		if ( is_string( $generated ) ) {
			$css = $generated;
		}
	}

	$imports = '';
	$base    = ECT_PLUGIN_URL . 'assets/css/';
	foreach ( ect_preview_layout_stylesheets( $attr ) as $file ) {
		$path = ECT_PLUGIN_DIR . 'assets/css/' . $file;
		if ( ! file_exists( $path ) ) {
			continue;
		}
		$imports .= '@import url("' . esc_url_raw( $base . $file ) . '");';
	}

	// ect_custom_styles() queues this font with wp_enqueue_style. The canvas does not print that queue, so the preview imports the same URL.
	$queued = wp_styles();
	if ( isset( $queued->registered['ect-google-font'] ) && ! empty( $queued->registered['ect-google-font']->src ) ) {
		$fonts_url = str_replace( '|', '%7C', $queued->registered['ect-google-font']->src );
		$imports  .= '@import url("' . esc_url_raw( $fonts_url ) . '");';
	}

	return ect_preview_sanitize_css( $imports . $css );
}

/**
 * Editor preview REST route. Does not change the shortcode saved on the page.
 */
add_action(
	'rest_api_init',
	function () {
		register_rest_route(
			'ect/v1',
			'/shortcode-preview',
			array(
				'methods'             => 'POST',
				'permission_callback' => function () {
					return current_user_can( 'edit_posts' );
				},
				'callback'            => function ( $request ) {
					$json  = $request->get_json_params();
					$attrs = array();

					if ( is_array( $json ) && isset( $json['attributes'] ) && is_array( $json['attributes'] ) ) {
						$attrs = $json['attributes'];
					} else {
						$param = $request->get_param( 'attributes' );
						if ( is_array( $param ) ) {
							$attrs = $param;
						}
					}

					$attrs         = ect_normalize_block_attrs( $attrs );
					$preview_limit = isset( $attrs['limit'] ) ? intval( $attrs['limit'] ) : 5;
					$preview_limit = max( 1, min( 5, $preview_limit ) );
					$attrs['limit'] = (string) $preview_limit;

					return rest_ensure_response(
						array(
							'rendered' => ect_render_shortcode_html( $attrs ),
							'styles'   => ect_preview_skin_css( $attrs ),
							'template' => isset( $attrs['template'] ) ? $attrs['template'] : 'default',
							'style'    => isset( $attrs['style'] ) ? $attrs['style'] : 'style-1',
						)
					);
				},
			)
		);
	}
);

/**
 * Block Initializer
 * */
add_action( 'plugins_loaded', function () {
	if ( function_exists( 'register_block_type' ) ) {
		register_block_type(
			'ect/shortcode',
			array(
				'api_version'     => 3,
				'render_callback' => 'ect_block_callback',
				'attributes'      => array(
					'category' => array(
						'type'    => 'string',
						'default' => 'all',
					),
					'template' => array(
						'type'    => 'string',
						'default' => 'default',
					),
					'style' => array(
						'type'    => 'string',
						'default' => 'style-1',
					),
					'dateformat' => array(
						'type'    => 'string',
						'default' => 'default',
					),
					'limit' => array(
						'type'    => 'string',
						'default' => '10',
					),
					'order' => array(
						'type'    => 'string',
						'default' => 'ASC',
					),
					'hideVenue' => array(
						'type'    => 'string',
						'default' => 'no',
					),
					'time' => array(
						'type'    => 'string',
						'default' => 'future',
					),
					'startDate' => array(
						'type'    => 'string',
						'default' => '',
					),
					'endDate' => array(
						'type'    => 'string',
						'default' => '',
					),
					'socialshare' => array(
						'type'    => 'string',
						'default' => 'no',
					),
				),
			)
		);
	}
} );

/**
 * Block Output
 * */
//phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
function ect_block_callback( $attr ) {
    $category    = isset( $attr['category'] )    ? sanitize_text_field( $attr['category'] )    : 'all';
    $template    = isset( $attr['template'] )    ? sanitize_text_field( $attr['template'] )    : 'default';
    $style       = isset( $attr['style'] )       ? sanitize_text_field( $attr['style'] )       : 'style-1';
    $dateformat  = isset( $attr['dateformat'] )  ? sanitize_text_field( $attr['dateformat'] )  : 'default';
    $limit       = isset( $attr['limit'] )       ? intval( $attr['limit'] )                    : 10;
    $order       = isset( $attr['order'] )       ? sanitize_text_field( $attr['order'] )       : 'ASC';
    $hideVenue   = isset( $attr['hideVenue'] )   ? sanitize_text_field( $attr['hideVenue'] )   : 'no';
    $time        = isset( $attr['time'] )        ? sanitize_text_field( $attr['time'] )        : 'future';
    $startDate   = isset( $attr['startDate'] )   ? sanitize_text_field( $attr['startDate'] )   : '';
    $endDate     = isset( $attr['endDate'] )     ? sanitize_text_field( $attr['endDate'] )     : '';
    $socialshare = isset( $attr['socialshare'] ) ? sanitize_text_field( $attr['socialshare'] ) : 'no';

    if ( ! empty( $template ) ) {
        $shortcode_string = '[events-calendar-templates
            category="%s"
            template="%s"
            style="%s" 
            date_format="%s"
            limit="%s"
            order="%s"
            hide-venue="%s"
            time="%s"
            start_date="%s"
            end_date="%s"
            socialshare="%s"]';

        return sprintf(
            $shortcode_string,
            esc_attr( $category ),
            esc_attr( $template ),
            esc_attr( $style ),
            esc_attr( $dateformat ),
            esc_attr( $limit ),
            esc_attr( $order ),
            esc_attr( $hideVenue ),
            esc_attr( $time ),
            esc_attr( $startDate ),
            esc_attr( $endDate ),
            esc_attr( $socialshare )
        );
    }
}
