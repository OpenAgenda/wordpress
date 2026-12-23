<?php
/**
 * Class for handling request to OpenAgenda API.
 *
 * @package Openagenda
 */

namespace OpenAgenda;

/**
 * Class for handling request to OpenAgenda API.
 */
class OpenAgenda {

	/**
	 * Base API URL
	 *
	 * @var  string $base_api_url
	 */
	protected $base_api_url = 'https://api.openagenda.com/v2';

	/**
	 * Base Exports URL
	 *
	 * @var  string $base_exports_url
	 */
	protected $base_exports_url = 'https://openagenda.com';

	/**
	 * User API Key
	 *
	 * @var  string $api_key
	 */
	protected $api_key = '';

	/**
	 * Calendar id
	 *
	 * @var  string $uid
	 */
	protected $uid = '';

	/**
	 * Calendar post id
	 *
	 * @var int $post_id
	 */
	protected $post_id = 0;

	/**
	 * Source of data
	 *
	 * @var  string $source
	 */
	protected $source = '';

	/**
	 * Arguments
	 *
	 * @var  array<string, mixed> $args
	 */
	protected $args = array();

	/**
	 * Agenda options
	 *
	 * @var  array<string, mixed> $options
	 */
	protected $options = array();

	/**
	 * Agenda settings and schema
	 *
	 * @var  array<string, mixed> $settings
	 */
	protected $settings = array();

	/**
	 * Query params
	 *
	 * @var  array<string, mixed> $params
	 */
	protected $params = array();

	/**
	 * Query filters
	 *
	 * @var  array<string, mixed> $filters
	 */
	protected $filters = array();

	/**
	 * Index when looping
	 *
	 * @var  int $index
	 */
	protected $index = 0;

	/**
	 * Number of events per page
	 *
	 * @var  int $size
	 */
	protected $size = 6;

	/**
	 * Number of total events
	 *
	 * @var  int $total
	 */
	protected $total = 0;

	/**
	 * Offset
	 *
	 * @var  int $offset
	 */
	protected $offset = 0;

	/**
	 * Current page
	 *
	 * @var  int $page
	 */
	protected $page = 1;

	/**
	 * Total number of pages
	 *
	 * @var  int $total_pages
	 */
	protected $total_pages = 1;

	/**
	 * Events count
	 *
	 * @var  int $count
	 */
	protected $count = 0;

	/**
	 * Raw response
	 *
	 * @var  array<string, mixed>|\WP_Error|null $raw_response
	 */
	protected $raw_response = null;

	/**
	 * Errors
	 *
	 * @var  list<\WP_Error> $errors
	 */
	protected $errors = array();

	/**
	 * Debug
	 *
	 * @var  bool $debug
	 */
	protected $debug = false;

	/**
	 * Parsed JSON response
	 *
	 * @var  array<string, mixed> $json
	 */
	protected $json = array();

	/**
	 * Queried events
	 *
	 * @var  list<array<string, mixed>> $events
	 */
	protected $events = array();

	/**
	 * Current event in the loop
	 *
	 * @var  array<string, mixed>|null $event
	 */
	protected $event = null;

	/**
	 * Context data
	 *
	 * @var  array<string, mixed>|null $context
	 */
	protected $context = null;

	/**
	 * Is the query for a list of events ?
	 *
	 * @var  bool  $is_archive
	 */
	protected $is_archive = true;

	/**
	 * Is the query for a single event ?
	 *
	 * @var  bool  $is_single
	 */
	protected $is_single = false;

	/**
	 * Is the query to preview another agenda ?
	 *
	 * @var  bool  $is_preview
	 */
	protected $is_preview = false;

	/**
	 * Constructor
	 *
	 * @param  string                    $uid   UID of the calendar.
	 * @param  array<string, mixed>      $args  Array of arguments.
	 * @param  array<string, mixed>|bool $options  Array of options, or legacy cache setting.
	 * @param  bool                      $use_context  Whether to use context (Deprecated. Value passed in $options).
	 */
	public function __construct( $uid, $args = array(), $options = array(), $use_context = true ) {
		$settings      = get_option( 'openagenda_general_settings' );
		$this->uid     = (string) $uid;
		$this->api_key = ! empty( $settings['openagenda_api_key'] ) ? $settings['openagenda_api_key'] : '';
		$this->debug   = ( defined( 'WP_DEBUG' ) && WP_DEBUG ) || ( defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG );

		$this->options = $this->parse_options( $options, $use_context );
		if ( ! empty( $this->get_option( 'api_key' ) ) ) {
			$this->api_key = $this->get_option( 'api_key' );
		}
		if ( isset( $options['post_id'] ) && 0 !== (int) $options['post_id'] ) {
			$this->post_id = (int) $options['post_id'];
		}

		$this->args         = $this->parse_args( $args );
		$this->raw_response = $this->request();
		$this->json         = $this->parse_response();

		if ( $this->is_single() ) {
			// The JSON is also sent to the browser in AJAX responses.
			if ( ! empty( $this->json['event'] ) && ! $this->has_allowed_state( $this->json['event'] ) ) {
				$this->json = array();
			}
			$this->events = ! empty( $this->json['event'] ) ? array( $this->json['event'] ) : array();
			$this->total  = count( $this->events );
		} else {
			$this->events = ! empty( $this->json['events'] ) && is_array( $this->json['events'] ) ? $this->json['events'] : array();
			$this->total  = ! empty( $this->json['total'] ) ? (int) $this->json['total'] : 0;
		}

		$this->event       = ! empty( $this->get_events() ) ? $this->get_events()[0] : null;
		$this->count       = count( $this->get_events() );
		$page_size         = ! empty( $args['page_size'] ) ? (int) $args['page_size'] : (int) get_option( 'posts_per_page' );
		$this->total_pages = (int) ceil( $this->total / $page_size );

		$this->set_context();
		$this->maybe_cache();
	}


	/**
	 * Tells whether a single event can be displayed.
	 *
	 * The API returns single events whatever their state when the key gives access to unpublished events.
	 *
	 * @param  array<string, mixed> $event Event returned by the API.
	 * @return bool  True for published events, and for the states requested by the site.
	 */
	private function has_allowed_state( $event ) {
		$filters = $this->get_filters();
		$states  = isset( $filters['state'] ) ? array_map( 'intval', (array) $filters['state'] ) : array( 2 );
		return ! isset( $event['state'] ) || in_array( (int) $event['state'], $states, true );
	}


	/**
	 * Returns the calendar uid.
	 *
	 * @return string
	 */
	public function get_uid() {
		return $this->uid;
	}


	/**
	 * Returns the calendar post id.
	 *
	 * @return int
	 */
	public function get_post_id() {
		return (int) $this->post_id;
	}


	/**
	 * Returns the user API key.
	 *
	 * @return string
	 */
	public function get_api_key() {
		return $this->api_key;
	}


	/**
	 * Returns the current page.
	 *
	 * @return int
	 */
	public function get_current_page() {
		return $this->page;
	}


	/**
	 * Returns the total number of events.
	 *
	 * @return int
	 */
	public function get_total() {
		return $this->total;
	}


	/**
	 * Returns the number of events per request.
	 *
	 * @return int
	 */
	public function get_size() {
		return $this->size;
	}


	/**
	 * Returns the total number of pages.
	 *
	 * @return int
	 */
	public function get_total_pages() {
		return $this->total_pages;
	}


	/**
	 * Returns query_arguments
	 *
	 * @return array<string, mixed>
	 */
	public function get_args() {
		return apply_filters( 'openagenda_request_args', $this->args, $this->uid );
	}


	/**
	 * Returns query params
	 *
	 * @return array<string, mixed>
	 */
	public function get_params() {
		return apply_filters( 'openagenda_params', $this->params, $this->uid );
	}


	/**
	 * Returns query filters
	 *
	 * @return array<string, mixed>
	 */
	public function get_filters() {
		return apply_filters( 'openagenda_filters', $this->filters, $this->uid );
	}


	/**
	 * Returns options
	 *
	 * @return array<string, mixed>
	 */
	public function get_options() {
		return apply_filters( 'openagenda_options', $this->options, $this->uid );
	}


	/**
	 * Returns an option value
	 *
	 * @param   string $key  Option key.
	 * @return  mixed  $value
	 */
	public function get_option( $key ) {
		$options = $this->get_options();
		$option  = ! empty( $options[ $key ] ) ? $options[ $key ] : false;
		return $option;
	}


	/**
	 * Returns events
	 *
	 * @return list<array<string, mixed>>
	 */
	public function get_events() {
		return apply_filters( 'openagenda_events', $this->events, $this->uid );
	}


	/**
	 * Returns the current event in the loop.
	 *
	 * @return array<string, mixed>|null
	 */
	public function get_current_event() {
		return $this->event;
	}


	/**
	 * Returns the raw response.
	 *
	 * @return array<string, mixed>|\WP_Error|null
	 */
	public function get_raw_response() {
		return $this->raw_response;
	}


	/**
	 * Returns the JSON reponse.
	 *
	 * @return array<string, mixed>
	 */
	public function get_json() {
		return ! empty( $this->json ) ? $this->json : array();
	}


	/**
	 * Returns the source.
	 *
	 * @return string
	 */
	public function get_source() {
		return $this->source;
	}


	/**
	 * Returns whether to allow for embedded content.
	 *
	 * @return mixed
	 */
	public function include_embeds() {
		return apply_filters( 'openagenda_include_embeds', $this->get_option( 'include_embeds' ), $this->uid );
	}


	/**
	 * Returns whether infinite scroll should be used
	 *
	 * @return mixed
	 */
	public function uses_infinite_scroll() {
		return apply_filters( 'openagenda_infinite_scroll', $this->get_option( 'infinite_scroll' ), $this->uid );
	}


	/**
	 * Returns whether we're on a listing page or not.
	 *
	 * @return  bool  $is_archive
	 */
	public function is_archive() {
		return apply_filters( 'openagenda_is_archive', $this->is_archive, $this->uid );
	}


	/**
	 * Returns whether we're on a single page
	 *
	 * @return  bool  $is_single
	 */
	public function is_single() {
		return apply_filters( 'openagenda_is_single', $this->is_single, $this->uid );
	}


	/**
	 * Returns whether we're previewing another agenda
	 *
	 * @return  bool  $is_preview
	 */
	public function is_preview() {
		$this->is_preview = $this->get_option( 'is_preview' );
		return apply_filters( 'openagenda_is_preview', $this->is_preview, $this->uid );
	}


	/**
	 * Retrieve the longDescription field format
	 *
	 * @return string
	 */
	public function get_longDescription_format() { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid
		return $this->get_option( 'include_embeds' ) ? 'HTMLWithEmbeds' : 'markdown';
	}


	/**
	 * Retrieve an array of supported exports formats
	 *
	 * @return  array<string, string> $formats
	 */
	public function get_exports_formats() {
		$formats = array(
			'xlsx' => __( 'XLSX', 'openagenda' ),
			'json' => __( 'JSON', 'openagenda' ),
			'rss'  => __( 'RSS', 'openagenda' ),
		);
		return apply_filters( 'openagenda_exports_formats', $formats, $this->uid );
	}


	/**
	 * Returns the Base export URL.
	 *
	 * @param   string $format           Format to get export in.
	 * @return  string  $base_export_url  URL to the root events export, based on UID.
	 */
	public function get_export_url( $format = 'json' ) {
		$base_export_url = sprintf( '%s/agendas/%s/events.v2.%s', $this->base_exports_url, $this->uid, sanitize_title( $format ) );
		return $base_export_url;
	}


	/**
	 * Returns the base API URL.
	 *
	 * @param  string $slug Slug of the event, if a single event is requested.
	 * @return  string  $base_API_url  URL to the root events export, based on UID.
	 */
	public function get_api_url( $slug = '' ) {
		$base_api_url = sprintf( '%s/agendas/%s/events', $this->base_api_url, $this->uid );
		if ( $this->is_single() && '' !== $slug ) {
			$base_api_url = sprintf( '%s/agendas/%s/events/slug/%s', $this->base_api_url, $this->uid, rawurlencode( sanitize_text_field( $slug ) ) );
		}
		return $base_api_url;
	}


	/**
	 * Returns a usable request URL
	 * Finalizes the request URL by adding user API key and other params.
	 *
	 * @param   string $export Export format, if request is for an export.
	 * @return  string  $url     URL for the export event.
	 */
	public function get_request_url( $export = '' ) {

		// Get the base url.
		$args    = $this->get_args();
		$params  = $this->get_params();
		$filters = $this->get_filters();
		$slug    = ! empty( $args['slug'] ) ? $args['slug'] : false;
		$url     = ! empty( $export ) ? $this->get_export_url( $export ) : $this->get_api_url( $slug );

		// Remove slug and context from params.
		unset( $filters['context'] );
		if ( $slug ) {
			unset( $filters['slug'] );
			$params['detailed'] = 1;
		}

		// Add params and filters.
		$string = http_build_query( array_merge( $params, $filters ) );
		if ( ! empty( $string ) ) {
			$url .= sprintf( '?%s', $string );
		}

		return apply_filters( 'openagenda_request_url', $url, $this->uid, $args, $export );
	}


	/**
	 * Parses options
	 *
	 * @param   array<string, mixed>|bool $options If boolean, then a deprecated constructor is used.
	 * @param   bool                      $use_context  If provided, then a deprecated constructor is used.
	 * @return  array<string, mixed> $options
	 */
	public function parse_options( $options = array(), $use_context = true ) {
		$settings = get_option( 'openagenda_general_settings' );

		$defaults = array(
			'is_preview'      => false,
			'cache'           => true,
			'context'         => true,
			'infinite_scroll' => false,
			'include_usage'   => ! empty( $settings ) && isset( $settings['openagenda_allow_usage_stats_collection'] ) ? (bool) $settings['openagenda_allow_usage_stats_collection'] : true,
			'include_embeds'  => ! empty( $settings ) && isset( $settings['openagenda_include_embeds'] ) ? (bool) $settings['openagenda_include_embeds'] : true,
			'api_key'         => '',
			'post_id'         => 0,
		);

		// Check deprecated call to class constructor.
		if ( ! is_array( $options ) ) {
			$options = array(
				'cache'   => (bool) $options,
				'context' => (bool) $use_context,
			);
		}

		$options = wp_parse_args( $options, $defaults );
		return $options;
	}

	/**
	 * Parse query arguments
	 *
	 * @param  array<string, mixed> $args Arguments to parse.
	 * @return  array<string, mixed> Parsed arguments.
	 */
	public function parse_args( $args = array() ) {
		$defaults         = $this->get_default_params();
		$args             = array_filter(
			wp_parse_args( $args, $defaults ),
			function ( $value ) {
				return '' !== $value;
			}
		);
		$this->is_single  = ! empty( $args['slug'] );
		$this->is_archive = ! $this->is_single;
		$this->page       = ! empty( $args['page'] ) ? (int) $args['page'] : 1;
		$this->size       = $this->is_single() ? 1 : max( 1, min( 300, (int) $args['size'] ) );
		$this->offset     = ( $this->page - 1 ) * $this->size;
		if ( $this->page > 1 ) {
			$args['from'] = (int) $this->offset;
		}
		if ( $this->is_single() ) {
			$args['size'] = 1;
		}
		if ( isset( $args['search'] ) ) {
			$args['search'] = stripslashes( $args['search'] );
		}
		unset( $args['page_size'] );
		unset( $args['page'] );
		unset( $args['id'] );

		$this->params  = $this->extract_params( $args );
		$this->filters = $this->extract_filters( $args );
		return $args;
	}


	/**
	 * Performs the actual request
	 *
	 * @param  array<string, mixed> $args Request arguments.
	 * @return array<string, mixed>|\WP_Error|false Remote response.
	 */
	public function request( $args = array() ) {

		// Check if the request response is not already cached.
		$cache = get_transient( $this->get_transient_name() );
		if ( ! empty( $cache ) && $this->should_serve_cache() ) {
			$response     = $cache;
			$this->source = 'cache';
		} else {
			$args         = apply_filters(
				'openagenda_remote_request_args',
				array(
					'headers' => array(
						'key' => $this->get_api_key(),
					),
				)
			);
			$response     = wp_safe_remote_get( $this->get_request_url(), $args );
			$this->source = 'request';
			if ( $this->debug ) {
				error_log( sprintf( 'OpenAgenda request URL : %s', $this->get_request_url() ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			}
		}

		if ( is_wp_error( $response ) ) {
			$this->errors[] = $response;
			if ( $this->debug ) {
				error_log( sprintf( 'OpenAgenda request error : %s', sanitize_text_field( $response->get_error_message() ) ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			}
		}

		return $response;
	}


	/**
	 * Parses the raw response to get the JSON
	 *
	 * @return array<string, mixed>
	 */
	public function parse_response() {
		$body = wp_remote_retrieve_body( $this->raw_response );
		$json = json_decode( $body, true );
		if ( null === $json ) {
			$json           = array();
			$this->errors[] = new \WP_Error( 'parsing-error', __( 'There was an error parsing the JSON.', 'openagenda' ), $body );
		}
		return $json;
	}


	/**
	 * Maybe cache the raw reponse.
	 *
	 * @return void
	 */
	public function maybe_cache() {
		if ( $this->should_cache() ) {
			$settings       = get_option( 'openagenda_general_settings' );
			$cache_duration = ! empty( $settings['openagenda_cache_duration'] ) ? (int) $settings['openagenda_cache_duration'] : HOUR_IN_SECONDS;
			set_transient( $this->get_transient_name(), $this->raw_response, $cache_duration );
		}
	}


	/**
	 * Returns the transient in which data should be stored for this request.
	 *
	 * @return  string  $transient_name
	 */
	public function get_transient_name() {
		$suffix         = $this->is_single() ? sanitize_title( $this->get_args()['slug'] ) : 'p' . (int) $this->page;
		$transient_name = sprintf( 'oa-%d-%s', (int) $this->uid, $suffix );
		return $transient_name;
	}


	/**
	 * Returns whether the current request should be cached or not.
	 *
	 * @return  bool  $should_cache
	 */
	public function should_cache() {
		if ( wp_doing_ajax() ) {
			return false;
		}
		if ( 0 === $this->total_pages ) {
			return false;
		}
		if ( ! $this->get_option( 'use_cache' ) ) {
			return false;
		}
		$should_cache = empty( $this->get_filters() ) || $this->is_single();
		return $should_cache;
	}


	/**
	 * Returns whether the current request should be cached or not.
	 *
	 * @return  bool  $should_cache
	 */
	public function should_serve_cache() {
		if ( wp_doing_ajax() ) {
			return false;
		}
		if ( ! $this->get_option( 'use_cache' ) ) {
			return false;
		}
		$should_serve_cache = empty( $this->get_filters() ) || $this->is_single();
		return $should_serve_cache;
	}


	/**
	 * Resets the index
	 *
	 * @return void
	 */
	public function reset_index() {
		$this->index = 0;
	}


	/**
	 * Returns whether there are events to display.
	 *
	 * @return bool
	 */
	public function have_events() {
		return ! empty( $this->events ) && $this->count > 0 && $this->count > $this->index;
	}


	/**
	 * Prepares the event to display.
	 *
	 * @return void
	 */
	public function the_event() {
		$events       = $this->get_events();
		$this->event  = $events[ $this->index ];
		$this->index += 1;
	}


	/**
	 * Returns whether there are pages to go through
	 *
	 * @return bool
	 */
	public function have_pages() {
		return $this->total_pages > 1;
	}


	/**
	 * Returns the offset of the current event in the loop
	 *
	 * @return int
	 */
	public function get_event_offset() {
		$offset       = (int) $this->offset;
		$index        = 0 === (int) $this->index ? 0 : (int) $this->index - 1;
		$event_offset = $offset + $index;
		return $event_offset;
	}


	/**
	 * Returns whether this instance uses context
	 *
	 * @return bool
	 */
	public function use_context() {
		return (bool) $this->get_option( 'context' );
	}


	/**
	 * Gets the navigation context
	 *
	 * @return array<string, mixed>|false
	 */
	public function get_context() {
		if ( ! $this->get_option( 'context' ) ) {
			return false;
		}
		$context = ! empty( $this->context ) ? $this->context : false;
		return $context;
	}


	/**
	 * Sets the navigation context
	 *
	 * @return void
	 */
	public function set_context() {
		if ( ! $this->get_option( 'context' ) ) {
			return;
		}
		if ( $this->is_archive() ) {
			$args          = $this->get_args();
			$params        = $this->get_params();
			$filters       = array_filter(
				$this->get_filters(),
				function ( $value, $key ) {
					return 'aggregations' !== $key;
				},
				ARRAY_FILTER_USE_BOTH
			);
			$this->context = array(
				'params'  => $params,
				'filters' => $filters,
				'page'    => (int) $this->get_current_page(),
				'total'   => (int) $this->get_total(),
			);
		} else {
			$context = openagenda_decode_context();
			if ( $context ) {
				$this->context = $context;
			}
		}
	}

	/**
	 * Extract API params from an array or arguments
	 *
	 * @param   array<string, mixed> $args Array of args.
	 * @return  array<string, mixed> Array of params.
	 */
	public function extract_params( $args = array() ) {
		if ( empty( $args ) ) {
			$args = $this->get_args();
		}
		$params   = array();
		$defaults = array_keys( $this->get_default_params() );
		$params   = array_filter(
			$args,
			function ( $arg, $key ) use ( $defaults ) {
				return in_array( $key, $defaults, true );
			},
			ARRAY_FILTER_USE_BOTH
		);
		return apply_filters( 'openagenda_extracted_params', $params, $args );
	}


	/**
	 * Cleans up an array of api query argument to get only filters
	 *
	 * @param   array<string, mixed> $args Array of args.
	 * @return  array<string, mixed> Array of filters.
	 */
	public function extract_filters( $args ) {
		$filters  = array();
		$defaults = array_keys( $this->get_default_params() );
		$filters  = array_filter(
			$args,
			function ( $value, $key ) use ( $defaults ) {
				return ! in_array( $key, $defaults, true );
			},
			ARRAY_FILTER_USE_BOTH
		);
		return apply_filters( 'openagenda_extracted_filters', $filters, $args );
	}


	/**
	 * Returns default api params keys
	 *
	 * @return array<string, mixed>
	 */
	public function get_default_params() {
		$defaults = array(
			'agendaUid'             => '',
			'detailed'              => '',
			'size'                  => 20,
			'after'                 => '',
			'from'                  => '',
			'longDescriptionFormat' => $this->get_longDescription_format(),
			'includeLabels'         => true,
		);
		if ( $this->get_option( 'include_usage' ) ) {
			$defaults['cms']              = 'wp';
			$defaults['host']             = get_home_url();
			$defaults['uses_site_editor'] = function_exists( 'wp_is_block_theme' ) && wp_is_block_theme();
		}
		return apply_filters( 'openagenda_api_default_params', $defaults );
	}


	/**
	 * Returns agenda settings and schema
	 *
	 * @return array<string, mixed> Settings and schema.
	 */
	public function get_settings() {
		if ( ! $this->settings ) {
			$url      = add_query_arg( 'key', $this->api_key, sprintf( 'https://api.openagenda.com/v2/agendas/%s', $this->uid ) );
			$response = wp_safe_remote_get( $url );
			if ( ! is_wp_error( $response ) ) {
				$body    = wp_remote_retrieve_body( $response );
				$decoded = json_decode( $body, true );
				if ( null !== $decoded ) {
					$this->settings = $decoded;
				}
			}
		}
		return $this->settings;
	}
}
