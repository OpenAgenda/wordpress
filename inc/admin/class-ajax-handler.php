<?php
/**
 * Ajax Handler
 *
 * Handles all Ajax requests.
 *
 * @package Openagenda
 */

namespace OpenAgenda;

/**
 * Ajax Handler
 *
 * Handles all Ajax requests.
 */
class Ajax_Handler implements Hookable {

	/**
	 * Registers hooks
	 *
	 * @return void
	 */
	public function register_hooks() {
		add_action( 'wp_ajax_update_events', array( $this, 'update_events' ) );
		add_action( 'wp_ajax_nopriv_update_events', array( $this, 'update_events' ) );
		add_action( 'admin_post_get_adjacent_event', array( $this, 'get_adjacent_event' ) );
		add_action( 'admin_post_nopriv_get_adjacent_event', array( $this, 'get_adjacent_event' ) );
	}

	/**
	 * Handles filter AJAX request and returns events HTML
	 *
	 * @return void
	 */
	public function update_events() {
		global $openagenda;
		global $post;

		$post_id = isset( $_REQUEST['postId'] ) ? (int) $_REQUEST['postId'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 0 === $post_id ) {
			wp_send_json_error( new \WP_Error( 'missing-postid', __( 'No post ID was provided.', 'openagenda' ) ) );
		}

		// Visitors can only query published agendas.
		if ( ! openagenda_is_agenda_readable( $post_id ) ) {
			wp_send_json_error( new \WP_Error( 'unreadable-agenda', __( 'This agenda is not available.', 'openagenda' ) ), 403 );
		}

		$uid = (string) get_post_meta( $post_id, 'oa-calendar-uid', true );
		if ( '' === $uid ) {
			wp_send_json_error( new \WP_Error( 'wrong-calendar-id', __( 'The post ID provided does not refer to an agenda.', 'openagenda' ) ) );
		}

		// Setup $post global to allow for basic template tags to work.
		$post = get_post( $post_id ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		setup_postdata( $post );

		// Build query params.
		$query     = array();
		$view      = get_post_meta( $post_id, 'oa-calendar-view', true );
		$page_size = get_post_meta( $post_id, 'oa-calendar-per-page', true ) ? (int) get_post_meta( $post_id, 'oa-calendar-per-page', true ) : (int) get_option( 'posts_per_page' );
		$args      = array(
			'size'      => $page_size,
			'page_size' => $page_size,
			'page'      => isset( $_GET['page'] ) ? (int) $_GET['page'] : 1, // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		);

		// Read GET query param.
		if ( ! empty( $_GET ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$query = array_filter(
				$_GET, // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				function ( $value, $key ) {
					return ! in_array( $key, array( 'nonce', 'action', 'postId', 'view', 'isLoadingMore' ), true );
				},
				ARRAY_FILTER_USE_BOTH
			);
			$query = openagenda_sanitize_visitor_filters( $query, $post_id );
			$args  = array_merge( $args, $query );
		}

		// Merge default filters.
		$prefilters = openagenda_get_pre_filters( $post_id, $query );
		if ( ! empty( $prefilters ) ) {
			$args = array_merge( $args, $prefilters );
		}

		// Send response.
		$options = array(
			'cache'           => false,
			'context'         => true,
			'infinite_scroll' => get_post_meta( $post_id, 'oa-calendar-infinite-scroll', true ) === 'yes',
			'api_key'         => get_post_meta( $post_id, 'oa-calendar-api-key', true ),
		);

		$with_controls   = ! $options['infinite_scroll'];
		$is_loading_more = ! empty( $_GET['isLoadingMore'] ) ? (bool) $_GET['isLoadingMore'] : false; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		$openagenda = new OpenAgenda( $uid, $args, $options );
		$response   = array_merge(
			$openagenda->get_json(),
			array(
				'source' => sanitize_key( $openagenda->get_source() ),
				'html'   => $is_loading_more ? \openagenda_get_events_loop_html() : \openagenda_get_events_html( $view, $with_controls ),
			)
		);

		wp_send_json( $response );
	}


	/**
	 * Handler for event navigation on single event pages.
	 *
	 * @return void
	 */
	public function get_adjacent_event() {
		global $openagenda;
		global $post;

		if ( ! isset( $_GET['nonce'] ) || ! wp_verify_nonce( $_GET['nonce'], 'get_adjacent_event' ) ) {
			wp_die();
		}

		// Read request.
		$referer   = wp_get_referer();
		$context   = openagenda_decode_context();
		$direction = 'next' === $_GET['direction'] ? 'next' : 'previous';
		$uid       = isset( $_GET['uid'] ) ? preg_replace( '/\D/', '', sanitize_text_field( wp_unslash( $_GET['uid'] ) ) ) : '';
		$post_id   = isset( $_GET['post_id'] ) ? (int) $_GET['post_id'] : 0;

		if ( ! $context || '' === $uid ) {
			wp_safe_redirect( $referer );
			exit;
		}

		// Read referer event.
		$event_offset = isset( $context['event_offset'] ) ? (int) $context['event_offset'] : null;
		if ( null === $event_offset ) {
			wp_safe_redirect( $referer );
			exit;
		}

		// Setup $post global to allow for basic template tags to work.
		if ( 0 !== $post_id ) {
			$post = get_post( $post_id ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			setup_postdata( $post );
		}

		// Prepare another query to fetch adjacent event.
		$params  = $context['params'];
		$filters = ! empty( $context['filters'] ) && is_array( $context['filters'] ) ? $context['filters'] : array();

		// The context comes from the URL : only trust the state set by the site for this agenda.
		$agenda_id = openagenda_is_agenda_readable( $post_id ) && get_post_meta( $post_id, 'oa-calendar-uid', true ) === $uid ? $post_id : 0;
		$filters   = openagenda_sanitize_visitor_filters( $filters, $agenda_id );
		if ( 0 !== $agenda_id ) {
			$prefilters = openagenda_get_pre_filters( $agenda_id, $filters );
			if ( isset( $prefilters['state'] ) ) {
				$filters['state'] = $prefilters['state'];
			}
		}

		$from = 'next' === $direction ? (int) $event_offset + 1 : (int) $event_offset - 1;
		if ( 0 >= $from ) {
			$from = 0;
		}

		$args = array_merge(
			array(
				'from'                  => $from,
				'size'                  => 1,
				'longDescriptionFormat' => ! empty( $params['longDescriptionFormat'] ) ? $params['longDescriptionFormat'] : 'markdown',
			),
			$filters
		);

		$options = array(
			'cache'           => false,
			'context'         => false,
			'infinite_scroll' => get_post_meta( get_the_ID(), 'oa-calendar-infinite-scroll', true ) === 'yes',
			'api_key'         => get_post_meta( get_the_ID(), 'oa-calendar-api-key', true ),
		);

		// Fetch the event.
		$openagenda = new OpenAgenda( $uid, $args, $options );
		$event      = $openagenda->get_current_event();

		if ( ! empty( $event ) ) {
			$event_permalink = openagenda_get_field( 'permalink' );

			// Update context.
			$context['event_offset']   = (int) $from;
			$context['page']           = (int) ceil( ( $from + 1 ) / (int) $context['params']['size'] );
			$context['params']['from'] = ( $context['page'] - 1 ) * $context['params']['size'];

			$encoded_context = openagenda_encode_context( $context );
			$event_permalink = add_query_arg( 'context', $encoded_context, $event_permalink );
			wp_safe_redirect( $event_permalink );
			exit;
		}

		wp_safe_redirect( $referer );
		exit;
	}
}
