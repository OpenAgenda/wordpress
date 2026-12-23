<?php
/**
 * Class for handling shortcodes content.
 *
 * @package Openagenda
 */

namespace OpenAgenda;

/**
 * Class for handling shortcodes content.
 */
class Shortcodes implements Hookable {

	/**
	 * Shortcodes to register
	 *
	 * @var array<string,array{0: $this, 1: string}> $shortcodes
	 */
	protected $shortcodes = array();

	/**
	 * Constructor
	 */
	public function __construct() {
		$this->shortcodes = array(
			'openagenda'                 => array( $this, 'openagenda' ),
			'openagenda_preview'         => array( $this, 'openagenda_filter_preview' ),
			'openagenda_filter_active'   => array( $this, 'openagenda_filter_active' ),
			'openagenda_filter_total'    => array( $this, 'openagenda_filter_total' ),
			'openagenda_filter_choice'   => array( $this, 'openagenda_filter_choice' ),
			'openagenda_filter_tags'     => array( $this, 'openagenda_filter_tags' ),
			'openagenda_filter_calendar' => array( $this, 'openagenda_filter_calendar' ),
			'openagenda_filter_ranges'   => array( $this, 'openagenda_filter_ranges' ),
			'openagenda_filter_map'      => array( $this, 'openagenda_filter_map' ),
			'openagenda_filter_preview'  => array( $this, 'openagenda_filter_preview' ),
			'openagenda_filter_relative' => array( $this, 'openagenda_filter_relative' ),
			'openagenda_filter_search'   => array( $this, 'openagenda_filter_search' ),
			'openagenda_filter_sort'     => array( $this, 'openagenda_filter_sort' ),
			'openagenda_filter_submit'   => array( $this, 'openagenda_filter_submit' ),
		);
	}

	/**
	 * Returns the shortcodes to register
	 *
	 * @return  array<string,array{0: $this, 1: string}>
	 */
	public function get_shortcodes() {
		return apply_filters( 'openagenda_shortcodes', $this->shortcodes );
	}


	/**
	 * Registers hooks
	 *
	 * @return void
	 */
	public function register_hooks() {
		foreach ( $this->get_shortcodes() as $slug => $callback ) {
			add_shortcode( sanitize_title( $slug ), $callback );
		}
	}


	/**
	 * Openagenda shortcode callback function
	 *
	 * @param   array<string,string> $atts     Array of attributes passed to the shortcode.
	 * @param   string               $content  Content if enclosing shortcode. Defaults to null.
	 * @param   string               $tag      Name of the shortcode.
	 * @return  string $html     HTML to display.
	 */
	public function openagenda( $atts = array(), $content = null, $tag = 'openagenda' ) {
		global $openagenda;

		// Parse shortcode attributes.
		$post_id = get_the_ID();
		$atts    = shortcode_atts(
			array(
				'uid'             => get_post_meta( $post_id, 'oa-calendar-uid', true ),
				'view'            => get_post_meta( $post_id, 'oa-calendar-view', true ) ? sanitize_title( get_post_meta( $post_id, 'oa-calendar-view', true ) ) : 'list',
				'size'            => get_post_meta( $post_id, 'oa-calendar-per-page', true ) ? (int) get_post_meta( $post_id, 'oa-calendar-per-page', true ) : (int) get_option( 'posts_per_page' ),
				'infinite_scroll' => get_post_meta( $post_id, 'oa-calendar-infinite-scroll', true ) === 'yes',
				'api_key'         => get_post_meta( $post_id, 'oa-calendar-api-key', true ),
			),
			$atts,
			$tag
		);

		if ( empty( $atts['uid'] ) ) {
			return sprintf( '<p>%s</p>', __( 'Please provide a valid agenda UID to display in the agenda settings.', 'openagenda' ) );
		}

		// Assets are only loaded on agenda pages. Block previews are rendered in REST requests.
		if ( ! is_singular( OPENAGENDA_POST_TYPE_SLUG ) && ! wp_is_serving_rest_request() ) {
			return sprintf( '<p>%s</p>', __( 'This page is not an agenda page. Events may not display as expected.', 'openagenda' ) );
		}

		if ( ! $openagenda ) {
			$args = array(
				'size'      => (int) $atts['size'],
				'page_size' => (int) $atts['size'],
				'page'      => ! empty( get_query_var( 'oa-page' ) ) ? (int) get_query_var( 'oa-page' ) : 1,
				'slug'      => ! empty( get_query_var( 'oa-slug' ) ) ? sanitize_text_field( get_query_var( 'oa-slug' ) ) : '',
			);

			// If using infinite scroll, archive page number will always be 1.
			if ( $atts['infinite_scroll'] ) {
				$args['size'] *= $args['page'];
				$args['page']  = 1;
			}

			// Merge filters in URL. The parameters of REST requests are not event filters.
			if ( ! empty( $_GET ) && ! wp_is_serving_rest_request() ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$args = array_merge( $args, openagenda_sanitize_visitor_filters( $_GET, (int) $post_id ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			}

			// Merge default filters.
			$prefilters = openagenda_get_pre_filters( $post_id, $args );
			if ( ! empty( $prefilters ) ) {
				$args = array_merge( $args, $prefilters );
			}

			$options = array(
				'infinite_scroll' => $atts['infinite_scroll'],
				'api_key'         => $atts['api_key'],
			);

			$openagenda = new OpenAgenda( $atts['uid'], $args, $options );
		}

		$list_header = \openagenda_is_archive() ? \openagenda_get_list_header_html( $atts['view'] ) : '';
		$event_html  = \openagenda_get_events_html( $atts['view'], ! $atts['infinite_scroll'] );

		// Only short messages are announced to screen readers, not the whole list.
		$html = sprintf( '%s<div data-container-id="oa-wrapper">%s</div><div class="oa-sr-text" role="status" data-oa-status></div>', $list_header, $event_html );
		return apply_filters( 'openagenda_events_html', $html, $atts );
	}


	/**
	 * Callback function to display active filters.
	 *
	 * @param   array<string,string> $atts     Array of attributes passed to the shortcode.
	 * @param   string               $content  Content if enclosing shortcode. Defaults to null.
	 * @param   string               $tag      Name of the shortcode.
	 * @return  string  $html     HTML to display.
	 */
	public function openagenda_filter_active( $atts = array(), $content = null, $tag = 'openagenda_filter_active' ) {
		global $openagenda;
		if ( ! $openagenda ) {
			return '';
		}
		$uid = $openagenda->get_uid();

		$defaults = array(
			'id'                => 'active-filters',
			'title'             => _x( 'Active filters', 'Filter name', 'openagenda' ),
			'display_on_single' => true,
			'dropdown'          => false,
		);
		$atts     = shortcode_atts( $defaults, $atts, 'openagenda_filter_active' );

		$params = array( 'name' => 'activeFilters' );
		$filter = sprintf( '<div class="oa-widget oa-active-filters-widget" data-oa-widget="%s" data-oa-widget-params="%s"></div>', esc_attr( $atts['id'] ), esc_attr( wp_json_encode( $params ) ) );

		$display_in_dropdown = ! in_array( $atts['dropdown'], array( 'false', '0', '', 'off', 0, false ), true );
		if ( $display_in_dropdown ) {
			$filter = $this->wrap_in_dropdown( $filter, $atts );
		}

		$display_on_single = ! in_array( $atts['display_on_single'], array( 'false', '0', '', 'off', 0, false ), true );
		if ( $openagenda->is_single() && ! $display_on_single ) {
			$filter = '';
		}

		return apply_filters( 'openagenda_filter_active', $filter, $uid, $atts );
	}

	/**
	 * Callback function to display event totals.
	 *
	 * @param   array<string,string> $atts     Array of attributes passed to the shortcode.
	 * @param   string               $content  Content if enclosing shortcode. Defaults to null.
	 * @param   string               $tag      Name of the shortcode.
	 * @return  string  $html     HTML to display.
	 */
	public function openagenda_filter_total( $atts = array(), $content = null, $tag = 'openagenda_filter_total' ) {
		global $openagenda;
		if ( ! $openagenda ) {
			return '';
		}
		$uid = $openagenda->get_uid();

		$defaults = array(
			'id'                => 'total',
			'title'             => _x( 'Events total', 'Filter name', 'openagenda' ),
			'dropdown'          => false,
			'display_on_single' => true,
		);
		$atts     = shortcode_atts( $defaults, $atts, 'openagenda_filter_total' );

		$default_message = sprintf(
			'{total, plural, =0 {%s} one {%s} other {%s}}',
			_x( 'No event found', 'Total filter message when no events found', 'openagenda' ),
			_x( '{total} event', 'Total filter message when 1 event found. Keep {total} placeholder.', 'openagenda' ),
			_x( '{total} events', 'Total filter message when multiple event found. Keep {total} placeholder.', 'openagenda' )
		);

		$params = array(
			'name'    => 'total',
			'message' => array(
				'id'             => 'eventsTotal',
				'defaultMessage' => apply_filters( 'openagenda_filter_total_messages', $default_message ),
			),
		);

		$filter = sprintf( '<div role="status" class="oa-widget oa-events-total-widget" data-oa-widget="%s" data-oa-widget-params="%s"></div>', esc_attr( $atts['id'] ), esc_attr( wp_json_encode( $params ) ) );

		$display_in_dropdown = ! in_array( $atts['dropdown'], array( 'false', '0', '', 'off', 0, false ), true );
		if ( $display_in_dropdown ) {
			$filter = $this->wrap_in_dropdown( $filter, $atts );
		}

		$display_on_single = ! in_array( $atts['display_on_single'], array( 'false', '0', '', 'off', 0, false ), true );
		if ( $openagenda->is_single() && ! $display_on_single ) {
			$filter = '';
		}

		return apply_filters( 'openagenda_filter_total', $filter, $uid, $atts );
	}


	/**
	 * Callback function to display choice filter.
	 *
	 * @param   array<string,string> $atts     Array of attributes passed to the shortcode.
	 * @param   string               $content  Content if enclosing shortcode. Defaults to null.
	 * @param   string               $tag      Name of the shortcode.
	 * @return  string  $html     HTML to display.
	 */
	public function openagenda_filter_choice( $atts = array(), $content = null, $tag = 'openagenda_filter_choice' ) {
		global $openagenda;
		if ( ! $openagenda ) {
			return '';
		}
		$uid = $openagenda->get_uid();

		$defaults = array(
			'id'                => 'choice',
			'title'             => _x( 'Choice', 'Filter name', 'openagenda' ),
			'dropdown'          => false,
			'display_on_single' => true,
			'field'             => '',
			'additional_field'  => '',
			'page_size'         => 10,
			'sort'              => '',
		);
		$atts     = shortcode_atts( $defaults, $atts, 'openagenda_filter_choice' );

		$filter = '';
		if ( ! empty( $atts['field'] ) ) {
			$inner_html = '';
			$params     = array(
				'type'     => 'choice',
				'tag'      => 'label',
				'name'     => sanitize_text_field( $atts['field'] ),
				'pageSize' => (int) $atts['page_size'],
				'sort'     => sanitize_text_field( $atts['sort'] ),
			);
			if ( 'additional_field' === $atts['field'] && ! empty( $atts['additional_field'] ) ) {
				$params['name']        = sanitize_text_field( $atts['additional_field'] );
				$params['labelKey']    = 'label';
				$params['aggregation'] = array(
					'type'  => 'additionalFields',
					'field' => sanitize_text_field( $atts['additional_field'] ),
					'size'  => 2000,
				);
			}
			if ( 'favorites' === $atts['field'] ) {
				$params['type']              = 'favorites';
				$params['agendaUid']         = $uid;
				$params['activeFilterLabel'] = __( 'Favorites', 'openagenda' );
				$params['exclusive']         = true;
				$inner_html                  = sprintf(
					'<div class="checkbox inactive">
                        <label class="oa" for="%1$s">
                            <input id="%1$s" name="%1$s" type="checkbox">
                            %2$s
                        </label>
                    </div>',
					esc_attr( 'favorites-' . $uid ),
					esc_html__( 'Favorites', 'openagenda' )
				);
			}

			$filter = sprintf( '<div class="oa-widget oa-choice-widget" data-oa-filter="%s" data-oa-filter-params="%s">%s</div>', esc_attr( $atts['id'] ), esc_attr( wp_json_encode( $params ) ), $inner_html );
		}

		$display_in_dropdown = ! in_array( $atts['dropdown'], array( 'false', '0', '', 'off', 0, false ), true );
		if ( $display_in_dropdown ) {
			$filter = $this->wrap_in_dropdown( $filter, $atts );
		}

		$display_on_single = ! in_array( $atts['display_on_single'], array( 'false', '0', '', 'off', 0, false ), true );
		if ( $openagenda->is_single() && ! $display_on_single ) {
			$filter = '';
		}

		return apply_filters( 'openagenda_filter_choice', $filter, $uid, $atts );
	}

	/**
	 * Callback function to display former tags filter.
	 * Displays a choice widget with keywords param
	 *
	 * @param   array<string,string> $atts     Array of attributes passed to the shortcode.
	 * @param   string               $content  Content if enclosing shortcode. Defaults to null.
	 * @param   string               $tag      Name of the shortcode.
	 * @return  string  $html     HTML to display.
	 */
	public function openagenda_filter_tags( $atts = array(), $content = null, $tag = 'openagenda_filter_tags' ) {
		$defaults = array(
			'id'                => 'choice',
			'title'             => _x( 'Keywords', 'Filter name', 'openagenda' ),
			'dropdown'          => false,
			'display_on_single' => true,
			'field'             => 'keyword',
			'additional_field'  => '',
			'page_size'         => 10,
		);
		$atts     = shortcode_atts( $defaults, $atts, 'openagenda_filter_tags' );
		return $this->openagenda_filter_choice( $atts );
	}


	/**
	 * Callback function to display Calendar.
	 *
	 * @param   array<string,string> $atts     Array of attributes passed to the shortcode.
	 * @param   string               $content  Content if enclosing shortcode. Defaults to null.
	 * @param   string               $tag      Name of the shortcode.
	 * @return  string  $html     HTML to display.
	 */
	public function openagenda_filter_calendar( $atts = array(), $content = null, $tag = 'openagenda_filter_calendar' ) {
		global $openagenda;
		if ( ! $openagenda ) {
			return '';
		}
		$uid = $openagenda->get_uid();

		$defaults = array(
			'id'                => 'date-range',
			'title'             => _x( 'Date', 'Filter name', 'openagenda' ),
			'dropdown'          => false,
			'display_on_single' => true,
			'display_ranges'    => false,
			'ranges'            => array(),
			'type'              => 'dateRange',
		);
		$atts     = shortcode_atts( $defaults, $atts, 'openagenda_filter_calendar' );

		$params = array(
			'type'            => $atts['type'],
			'name'            => 'timings',
			'dateFormat'      => get_option( 'date_format' ),
			'dateFormatStyle' => 'php',
		);

		$ranges_filter = ! in_array( $atts['display_ranges'], array( 'false', '0', '', 'off', 0, false ), true ) ? $this->openagenda_filter_ranges(
			array(
				'static_ranges' => $atts['ranges'],
				'id'            => 'calendar-defined-ranges',
			)
		) : '';

		$type_class = empty( $atts['type'] ) ? '' : sprintf( 'oa-calendar-widget-%s', sanitize_title( $atts['type'] ) );
		$filter     = sprintf( '<div class="oa-widget oa-calendar-widget %s" data-oa-filter="%s" data-oa-filter-params="%s"></div>%s', esc_attr( $type_class ), esc_attr( $atts['id'] ), esc_attr( wp_json_encode( $params ) ), $ranges_filter );

		$display_in_dropdown = ! in_array( $atts['dropdown'], array( 'false', '0', '', 'off', 0, false ), true );
		if ( $display_in_dropdown ) {
			$filter = $this->wrap_in_dropdown( $filter, $atts );
		}

		$display_on_single = ! in_array( $atts['display_on_single'], array( 'false', '0', '', 'off', 0, false ), true );
		if ( $openagenda->is_single() && ! $display_on_single ) {
			$filter = '';
		}

		return apply_filters( 'openagenda_filter_calendar', $filter, $uid, $atts );
	}

	/**
	 * Callback function to display Defined Ranges.
	 *
	 * @param   array<string,string> $atts     Array of attributes passed to the shortcode.
	 * @param   string               $content  Content if enclosing shortcode. Defaults to null.
	 * @param   string               $tag      Name of the shortcode.
	 * @return  string  $html     HTML to display.
	 */
	public function openagenda_filter_ranges( $atts = array(), $content = null, $tag = 'openagenda_filter_ranges' ) {
		global $openagenda;
		if ( ! $openagenda ) {
			return '';
		}
		$uid = $openagenda->get_uid();

		$defaults = array(
			'id'                => 'defined-ranges',
			'title'             => _x( 'Defined Ranges', 'Filter name', 'openagenda' ),
			'dropdown'          => false,
			'display_on_single' => true,
			'static_ranges'     => '',
		);
		$atts     = shortcode_atts( $defaults, $atts, 'openagenda_filter_ranges' );

		$params = array(
			'type' => 'definedRange',
			'name' => 'timings',
		);

		$ranges = ! empty( $atts['static_ranges'] ) ? array_values( array_filter( array_map( 'trim', explode( ',', $atts['static_ranges'] ) ) ) ) : array();
		if ( ! empty( $ranges ) ) {
			$params['staticRanges'] = $ranges;
		}

		$filter = sprintf( '<div class="oa-widget oa-ranges-widget" data-oa-filter="%s" data-oa-filter-params="%s"></div>', esc_attr( $atts['id'] ), esc_attr( wp_json_encode( $params ) ) );

		$display_in_dropdown = ! in_array( $atts['dropdown'], array( 'false', '0', '', 'off', 0, false ), true );
		if ( $display_in_dropdown ) {
			$filter = $this->wrap_in_dropdown( $filter, $atts );
		}

		$display_on_single = ! in_array( $atts['display_on_single'], array( 'false', '0', '', 'off', 0, false ), true );
		if ( $openagenda->is_single() && ! $display_on_single ) {
			$filter = '';
		}

		return apply_filters( 'openagenda_filter_ranges', $filter, $uid, $atts );
	}


	/**
	 * Callback function to display Map.
	 *
	 * @param   array<string,string> $atts     Array of attributes passed to the shortcode.
	 * @param   string               $content  Content if enclosing shortcode. Defaults to null.
	 * @param   string               $tag      Name of the shortcode.
	 * @return  string  $html     HTML to display.
	 */
	public function openagenda_filter_map( $atts = array(), $content = null, $tag = 'openagenda_filter_map' ) {
		global $openagenda;
		if ( ! $openagenda ) {
			return '';
		}
		$uid = $openagenda->get_uid();

		$settings            = get_option( 'openagenda_integrations_settings' );
		$default_tiles       = ! empty( $settings['openagenda_map_tiles_link'] ) ? $settings['openagenda_map_tiles_link'] : 'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png';
		$default_attribution = ! empty( $settings['openagenda_map_tiles_attribution_link'] ) ? $settings['openagenda_map_tiles_attribution_link'] : sprintf( '<a href="%s">%s</a>', 'https://www.openstreetmap.org/copyright', __( 'OpenStreetMap contributors', 'openagenda' ) );

		$defaults = array(
			'id'                => 'map',
			'title'             => _x( 'Map', 'Filter name', 'openagenda' ),
			'dropdown'          => false,
			'display_on_single' => true,
			'map_tiles_link'    => $default_tiles,
			'map_attribution'   => $default_attribution,
			'map_zoom'          => 12,
			'map_auto'          => true,
			'map_auto_message'  => __( 'Search while moving the map', 'openagenda' ),
			'map_longitude'     => '',
			'map_latitude'      => '',
		);
		$atts     = shortcode_atts( $defaults, $atts, 'openagenda_filter_map' );

		$params = array(
			'type'            => 'map',
			'name'            => 'geo',
			'tileUrl'         => $atts['map_tiles_link'],
			'tileAttribution' => $atts['map_attribution'],
			'searchWithMap'   => ! in_array( $atts['map_auto'], array( 'false', '0', '', 'off', 0, false ), true ),
			'searchMessage'   => $atts['map_auto_message'],
		);

		$filter = sprintf(
			'<div class="oa-widget oa-map-widget map-container" data-oa-filter="%s" data-oa-filter-params="%s"></div>',
			esc_attr( $atts['id'] ),
			esc_attr( wp_json_encode( $params ) )
		);

		$display_in_dropdown = ! in_array( $atts['dropdown'], array( 'false', '0', '', 'off', 0, false ), true );
		if ( $display_in_dropdown ) {
			$filter = $this->wrap_in_dropdown( $filter, $atts );
		}

		$display_on_single = ! in_array( $atts['display_on_single'], array( 'false', '0', '', 'off', 0, false ), true );
		if ( $openagenda->is_single() && ! $display_on_single ) {
			$filter = '';
		} else {
			wp_enqueue_style( 'oa-leaflet' );
		}

		return apply_filters( 'openagenda_filter_map', $filter, $uid, $atts );
	}

	/**
	 * Callback function to display preview.
	 *
	 * @param   array<string,string> $atts     Array of attributes passed to the shortcode.
	 * @param   string               $content  Content if enclosing shortcode. Defaults to null.
	 * @param   string               $tag      Name of the shortcode.
	 * @return  string  $html     HTML to display.
	 */
	public function openagenda_filter_preview( $atts = array(), $content = null, $tag = 'openagenda_filter_preview' ) {
		global $openagenda;

		$defaults = array(
			'id'      => 'preview',
			'uid'     => '',
			'size'    => 3,
			'view'    => 'list',
			'filters' => '',
			'sort'    => 'lastTimingWithFeatured.asc',
			'links'   => '',
			'api_key' => '',
			'post_id' => '',
		);
		$atts     = shortcode_atts( $defaults, $atts, 'openagenda_filter_preview' );

		// Parse args and filters. A cleared number is not a number of events to display.
		$args = array(
			'size' => '' === $atts['size'] ? $defaults['size'] : (int) $atts['size'],
			'sort' => $atts['sort'],
		);

		$filters = array();
		parse_str( trim( str_replace( 'q.', '', urldecode( $atts['filters'] ) ), '?' ), $filters );
		if ( $filters ) {
			$args = array_merge( $args, $filters );
		}

		// Parse options.
		$options = array(
			'is_preview' => true,
			'cache'      => false,
			'context'    => false,
			'api_key'    => $atts['api_key'],
			'post_id'    => (int) $atts['post_id'],
		);

		// If we're on a events page, backup the main events.
		openagenda_save();
		$openagenda = new OpenAgenda( $atts['uid'], $args, $options );
		ob_start();
		include openagenda_get_template( 'preview-loop' );
		$filter = ob_get_clean();

		if ( openagenda_should_enqueue_styles() ) {
			$stylesheet = openagenda_use_legacy_templates() ? 'openagenda-legacy' : 'openagenda-main';
			wp_enqueue_style( $stylesheet );
		}

		openagenda_reset();
		return apply_filters( 'openagenda_filter_preview', $filter, $atts );
	}


	/**
	 * Callback function to display relative widget.
	 *
	 * @param   array<string,string> $atts     Array of attributes passed to the shortcode.
	 * @param   string               $content  Content if enclosing shortcode. Defaults to null.
	 * @param   string               $tag      Name of the shortcode.
	 * @return  string  $html     HTML to display.
	 */
	public function openagenda_filter_relative( $atts = array(), $content = null, $tag = 'openagenda_filter_relative' ) {
		global $openagenda;
		if ( ! $openagenda ) {
			return '';
		}
		$uid = $openagenda->get_uid();

		$defaults = array(
			'id'                => 'relative',
			'title'             => _x( 'Upcoming', 'Filter name', 'openagenda' ),
			'dropdown'          => false,
			'display_on_single' => true,
		);
		$atts     = shortcode_atts( $defaults, $atts, 'openagenda_filter_relative' );

		$params = array(
			'type' => 'choice',
			'name' => 'relative',
		);

		$filter = sprintf( '<div class="oa-widget oa-relative-widget" data-oa-filter="%s" data-oa-filter-params="%s"></div>', esc_attr( $atts['id'] ), esc_attr( wp_json_encode( $params ) ) );

		$display_in_dropdown = ! in_array( $atts['dropdown'], array( 'false', '0', '', 'off', 0, false ), true );
		if ( $display_in_dropdown ) {
			$filter = $this->wrap_in_dropdown( $filter, $atts );
		}

		$display_on_single = ! in_array( $atts['display_on_single'], array( 'false', '0', '', 'off', 0, false ), true );
		if ( $openagenda->is_single() && ! $display_on_single ) {
			$filter = '';
		}

		return apply_filters( 'openagenda_filter_relative', $filter, $uid, $atts );
	}


	/**
	 * Callback function to display search widget.
	 *
	 * @param   array<string,string> $atts     Array of attributes passed to the shortcode.
	 * @param   string               $content  Content if enclosing shortcode. Defaults to null.
	 * @param   string               $tag      Name of the shortcode.
	 * @return  string  $html     HTML to display.
	 */
	public function openagenda_filter_search( $atts = array(), $content = null, $tag = 'openagenda_filter_search' ) {
		global $openagenda;
		if ( ! $openagenda ) {
			return '';
		}
		$uid = $openagenda->get_uid();

		$defaults = array(
			'id'                => 'search',
			'title'             => _x( 'Search', 'Filter name', 'openagenda' ),
			'manualSearch'      => false,
			'dropdown'          => false,
			'display_on_single' => true,
			'placeholder'       => '',
		);
		$atts     = shortcode_atts( $defaults, $this->restore_attribute_case( $atts, 'manualSearch' ), 'openagenda_filter_search' );

		$params = array(
			'type'         => 'search',
			'name'         => 'search',
			'placeholder'  => $atts['placeholder'],
			'manualSearch' => ! in_array( $atts['manualSearch'], array( 'false', '0', '', 'off', 0, false ), true ),
		);

		$filter = sprintf(
			'<div class="oa-widget oa-search-widget" data-oa-filter="%s" data-oa-filter-params="%s"></div>',
			esc_attr( $atts['id'] ),
			esc_attr( wp_json_encode( $params ) )
		);

		$display_in_dropdown = ! in_array( $atts['dropdown'], array( 'false', '0', '', 'off', 0, false ), true );
		if ( $display_in_dropdown ) {
			$filter = $this->wrap_in_dropdown( $filter, $atts );
		}

		$display_on_single = ! in_array( $atts['display_on_single'], array( 'false', '0', '', 'off', 0, false ), true );
		if ( $openagenda->is_single() && ! $display_on_single ) {
			$filter = '';
		}

		return apply_filters( 'openagenda_filter_search', $filter, $uid, $atts );
	}

	/**
	 * Callback function to display sort widget.
	 *
	 * @since   3.0.3
	 * @param   array<string,string> $atts     Array of attributes passed to the shortcode.
	 * @param   string               $content  Content if enclosing shortcode. Defaults to null.
	 * @param   string               $tag      Name of the shortcode.
	 * @return  string  $html     HTML to display.
	 */
	public function openagenda_filter_sort( $atts = array(), $content = null, $tag = 'openagenda_filter_sort' ) {
		global $openagenda;
		if ( ! $openagenda ) {
			return '';
		}
		$uid     = $openagenda->get_uid();
		$filters = $openagenda->get_filters();
		$sort    = $filters['sort'] ?? null;

		$defaults = array(
			'id'                => 'sort',
			'title'             => _x( 'Sort', 'Filter name', 'openagenda' ),
			'dropdown'          => false,
			'display_on_single' => true,
			'options'           => 'score,lastTimingWithFeatured.asc,timingsWithFeatured.asc',
			'defaultValue'      => $sort ?? 'lastTimingWithFeatured.asc',
		);
		$atts     = shortcode_atts( $defaults, $this->restore_attribute_case( $atts, 'defaultValue' ), 'openagenda_filter_sort' );

		$params = array(
			'type'         => 'sort',
			'name'         => 'sort',
			'defaultValue' => $atts['defaultValue'],
		);

		$options = array_values( array_filter( array_map( 'trim', explode( ',', $atts['options'] ) ) ) );
		if ( ! empty( $options ) ) {
			$params['options'] = $options;
		} else {
			$params['options'] = array( 'score', 'lastTimingWithFeatured.asc', 'timingsWithFeatured.asc' );
		}

		$filter = sprintf(
			'<div class="oa-widget oa-sort-widget" data-oa-widget="%s" data-oa-widget-params="%s"></div>',
			esc_attr( $atts['id'] ),
			esc_attr( wp_json_encode( $params ) )
		);

		$display_in_dropdown = ! in_array( $atts['dropdown'], array( 'false', '0', '', 'off', 0, false ), true );
		if ( $display_in_dropdown ) {
			$filter = $this->wrap_in_dropdown( $filter, $atts );
		}

		$display_on_single = ! in_array( $atts['display_on_single'], array( 'false', '0', '', 'off', 0, false ), true );
		if ( $openagenda->is_single() && ! $display_on_single ) {
			$filter = '';
		}

		return apply_filters( 'openagenda_filter_sort', $filter, $uid, $atts );
	}


	/**
	 * Callback function to display submit widget.
	 *
	 * @since   3.0.3
	 * @param   array<string,string> $atts     Array of attributes passed to the shortcode.
	 * @param   string               $content  Content if enclosing shortcode. Defaults to null.
	 * @param   string               $tag      Name of the shortcode.
	 * @return  string  $html     HTML to display.
	 */
	public function openagenda_filter_submit( $atts = array(), $content = null, $tag = 'openagenda_filter_submit' ) {
		global $openagenda;
		if ( ! $openagenda ) {
			return '';
		}
		$uid           = $openagenda->get_uid();
		$settings      = get_option( 'openagenda_general_settings' );
		$manual_submit = isset( $settings['openagenda_manual_submit'] ) ? (bool) $settings['openagenda_manual_submit'] : true;

		$defaults = array(
			'id'                => 'submit',
			'title'             => _x( 'Submit', 'Filter name', 'openagenda' ),
			'dropdown'          => false,
			'display_on_single' => true,
			'button_label'      => __( 'Refresh events', 'openagenda' ),
		);
		$atts     = shortcode_atts( $defaults, $atts, 'openagenda_filter_submit' );

		if ( $manual_submit ) {
			$filter = sprintf( '<div class="oa-widget oa-submit-widget"><button type="submit" class="oa-button">%s</button></div>', esc_html( $atts['button_label'] ) );
		} else {
			$filter = '';
		}

		$display_on_single = ! in_array( $atts['display_on_single'], array( 'false', '0', '', 'off', 0, false ), true );
		if ( $openagenda->is_single() && ! $display_on_single ) {
			$filter = '';
		}

		return apply_filters( 'openagenda_filter_submit', $filter, $uid, $atts );
	}

	/**
	 * Restores the case of a documented attribute, as WordPress converts attribute names to lowercase.
	 *
	 * @param  array<string,string>|string $atts Attributes passed to the shortcode.
	 * @param  string                      $name Documented attribute name.
	 * @return array<string,string>
	 */
	private function restore_attribute_case( $atts, $name ) {
		$atts      = (array) $atts;
		$lowercase = strtolower( $name );
		if ( isset( $atts[ $lowercase ] ) && ! isset( $atts[ $name ] ) ) {
			$atts[ $name ] = $atts[ $lowercase ];
		}
		return $atts;
	}

	/**
	 * Wraps a widget in a <details> tag if the display option is set.
	 *
	 * @param  string               $html  Filter HTML.
	 * @param  array<string,string> $atts  Filter attributes.
	 * @return  string  $html
	 */
	public function wrap_in_dropdown( $html, $atts = array() ) {
		$html = sprintf( '<details class="oa-widget-details"><summary class="oa-widget-summary">%s</summary>%s</details>', $atts['title'], $html );
		return apply_filters( 'openagenda_wrapped_widget', $html, $atts );
	}
}
