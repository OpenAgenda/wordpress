<?php
/**
 * Class VisitorInputTest
 *
 * @package Openagenda
 */

/**
 * Checks that visitors cannot request unpublished events.
 */
class VisitorInputTest extends WP_Ajax_UnitTestCase {

	/**
	 * Agenda post ID.
	 *
	 * @var int
	 */
	private $post_id = 0;

	/**
	 * URLs requested from the API.
	 *
	 * @var array<string>
	 */
	private $urls = array();

	/**
	 * Create an agenda and capture API requests.
	 */
	public function setUp(): void {
		parent::setUp();
		require_once OPENAGENDA_PATH . 'inc/admin/class-ajax-handler.php';
		$this->post_id = wp_insert_post(
			array(
				'post_type'   => OPENAGENDA_POST_TYPE_SLUG,
				'post_title'  => 'Agenda',
				'post_status' => 'publish',
				'meta_input'  => array( 'oa-calendar-uid' => '76126842' ),
			)
		);
		add_filter( 'pre_http_request', array( $this, 'capture_request' ), 10, 3 );
	}

	/**
	 * Clean up globals.
	 */
	public function tearDown(): void {
		remove_filter( 'pre_http_request', array( $this, 'capture_request' ), 10 );
		$GLOBALS['openagenda'] = null;
		$_GET                  = array();
		$_REQUEST              = array();
		parent::tearDown();
	}

	/**
	 * Stores the requested URL and stops before any output or redirect.
	 *
	 * @param mixed                $preempt Short-circuit value.
	 * @param array<string, mixed> $args    Request arguments.
	 * @param string               $url     Requested URL.
	 * @throws \RuntimeException Always.
	 */
	public function capture_request( $preempt, $args, $url ) {
		$this->urls[] = $url;
		throw new \RuntimeException( 'captured' );
	}

	/**
	 * Runs one of the entry points with visitor input.
	 *
	 * @param string               $entry Entry point.
	 * @param array<string, mixed> $input Visitor input.
	 * @return string Requested URL.
	 */
	private function request( $entry, $input ) {
		$GLOBALS['openagenda'] = null;
		$this->urls            = array();
		try {
			switch ( $entry ) {
				case 'page':
					$this->go_to( add_query_arg( $input, get_permalink( $this->post_id ) ) );
					break;
				case 'shortcode':
				case 'block':
					remove_filter( 'pre_http_request', array( $this, 'capture_request' ), 10 );
					add_filter( 'pre_http_request', '__return_empty_array' );
					$this->go_to( get_permalink( $this->post_id ) );
					remove_filter( 'pre_http_request', '__return_empty_array' );
					add_filter( 'pre_http_request', array( $this, 'capture_request' ), 10, 3 );
					$GLOBALS['openagenda'] = null;
					$GLOBALS['post']       = get_post( $this->post_id ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
					$_GET                  = $input;
					if ( 'block' === $entry ) {
						( new \OpenAgenda\Blocks( array( $this, 'entry_points' ) ) )->init_editor_agenda( $this->post_id );
					} else {
						do_shortcode( '[openagenda]' );
					}
					break;
				case 'ajax':
					$_GET     = array_merge( array( 'postId' => $this->post_id ), $input );
					$_REQUEST = $_GET; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
					( new \OpenAgenda\Ajax_Handler() )->update_events();
					break;
				case 'adjacent':
					$context = array(
						'params'       => array( 'size' => 10 ),
						'filters'      => $input,
						'event_offset' => 1,
					);
					$this->adjacent( '76126842', $context );
					break;
			}
		} catch ( \RuntimeException $e ) {
			unset( $e );
		}
		return urldecode( (string) end( $this->urls ) );
	}

	/**
	 * Calls the adjacent event handler.
	 *
	 * @param string               $uid     Agenda UID.
	 * @param array<string, mixed> $context Navigation context.
	 */
	private function adjacent( $uid, $context ) {
		$_GET = array(
			'nonce'     => wp_create_nonce( 'get_adjacent_event' ),
			'context'   => openagenda_encode_context( $context ),
			'direction' => 'next',
			'uid'       => $uid,
			'post_id'   => $this->post_id,
		);
		( new \OpenAgenda\Ajax_Handler() )->get_adjacent_event();
	}

	/**
	 * Entry points that read visitor input.
	 *
	 * @return array<string, array<string>>
	 */
	public function entry_points() {
		return array(
			'page'      => array( 'page' ),
			'shortcode' => array( 'shortcode' ),
			'block'     => array( 'block' ),
			'ajax'      => array( 'ajax' ),
			'adjacent'  => array( 'adjacent' ),
		);
	}

	/**
	 * Visitors cannot set the state filter, other filters still work.
	 *
	 * @dataProvider entry_points
	 * @param string $entry Entry point.
	 */
	public function test_visitor_state_is_ignored( $entry ) {
		$url = $this->request(
			$entry,
			array(
				'state' => array( '0' ),
				'city'  => array( 'Nantes' ),
			)
		);
		$this->assertStringContainsString( 'city[0]=Nantes', $url );
		$this->assertStringNotContainsString( 'state', $url );
	}

	/**
	 * The "display all states" option still applies.
	 *
	 * @dataProvider entry_points
	 * @param string $entry Entry point.
	 */
	public function test_all_states_option_still_applies( $entry ) {
		update_post_meta( $this->post_id, 'oa-calendar-display-all-states', 'yes' );
		$url = $this->request( $entry, array( 'city' => array( 'Nantes' ) ) );
		$this->assertStringContainsString( 'state[0]=-1&state[1]=0&state[2]=1&state[3]=2', $url );
	}

	/**
	 * Integrators can see all states on a draft agenda they can read.
	 *
	 * @dataProvider entry_points
	 * @param string $entry Entry point.
	 */
	public function test_all_states_option_applies_to_drafts_for_editors( $entry ) {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		update_post_meta( $this->post_id, 'oa-calendar-display-all-states', 'yes' );
		wp_update_post(
			array(
				'ID'          => $this->post_id,
				'post_status' => 'draft',
			)
		);
		$url = $this->request( $entry, array( 'city' => array( 'Nantes' ) ) );
		$this->assertStringContainsString( 'state[0]=-1&state[1]=0&state[2]=1&state[3]=2', $url );
	}

	/**
	 * On an agenda displaying all states, events can be filtered by state.
	 *
	 * @dataProvider entry_points
	 * @param string $entry Entry point.
	 */
	public function test_state_filter_works_with_all_states_option( $entry ) {
		update_post_meta( $this->post_id, 'oa-calendar-display-all-states', 'yes' );
		$url = $this->request( $entry, array( 'state' => array( '0' ) ) );
		$this->assertStringContainsString( 'state[0]=0', $url );
		$this->assertStringNotContainsString( 'state[1]', $url );
	}

	/**
	 * A state set in code still applies.
	 *
	 * @dataProvider entry_points
	 * @param string $entry Entry point.
	 */
	public function test_state_set_with_hooks_still_applies( $entry ) {
		$set_state = function ( $filters ) {
			$filters['state'] = array( 0, 1 );
			return $filters;
		};
		foreach ( array( 'openagenda_filters', 'openagenda_pre_filters' ) as $hook ) {
			add_filter( $hook, $set_state );
			$url = $this->request( $entry, array() );
			remove_filter( $hook, $set_state );
			$this->assertStringContainsString( 'state[0]=0&state[1]=1', $url, $hook );
		}
	}

	/**
	 * A state set by the site in the agenda pre-filters still applies.
	 *
	 * @dataProvider entry_points
	 * @param string $entry Entry point.
	 */
	public function test_site_pre_filter_wins_over_visitor( $entry ) {
		update_post_meta( $this->post_id, 'oa-calendar-filters', 'https://openagenda.com/agenda?state=1' );
		$this->assertStringContainsString( 'state=1', $this->request( $entry, array( 'state' => '0' ) ) );
	}

	/**
	 * The event slug cannot add parameters to the request.
	 *
	 * @dataProvider entry_points
	 * @param string $entry Entry point.
	 */
	public function test_slug_cannot_inject_parameters( $entry ) {
		$this->request( $entry, array( 'slug' => '../../events?state=0&x=' ) );
		$this->assertStringNotContainsString( 'state=0', (string) end( $this->urls ) );
	}

	/**
	 * The agenda UID cannot add parameters to the request.
	 */
	public function test_adjacent_uid_cannot_inject_parameters() {
		try {
			$this->adjacent(
				'76126842/events?state=0&x=',
				array(
					'params'       => array( 'size' => 10 ),
					'filters'      => array(),
					'event_offset' => 1,
				)
			);
		} catch ( \RuntimeException $e ) {
			unset( $e );
		}
		$this->assertStringNotContainsString( 'state=0', (string) end( $this->urls ) );
	}

	/**
	 * Event navigation does not use the states of an agenda that is not published.
	 */
	public function test_adjacent_ignores_states_of_a_draft_agenda() {
		update_post_meta( $this->post_id, 'oa-calendar-display-all-states', 'yes' );
		wp_update_post(
			array(
				'ID'          => $this->post_id,
				'post_status' => 'draft',
			)
		);
		$url = $this->request( 'adjacent', array( 'state' => array( '0' ) ) );
		$this->assertNotSame( '', $url );
		$this->assertStringNotContainsString( 'state', $url );
	}

	/**
	 * Visitors cannot read an agenda that is not published, its editors can.
	 */
	public function test_ajax_requires_a_readable_agenda() {
		wp_update_post(
			array(
				'ID'          => $this->post_id,
				'post_status' => 'draft',
			)
		);
		$_GET     = array( 'postId' => $this->post_id );
		$_REQUEST = $_GET; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		try {
			ob_start();
			( new \OpenAgenda\Ajax_Handler() )->update_events();
		} catch ( \Exception $e ) {
			unset( $e );
		}
		$this->assertSame( array(), $this->urls );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertNotSame( '', $this->request( 'ajax', array() ) );
	}

	/**
	 * The page of an event is only displayed when the agenda displays its state.
	 *
	 * @dataProvider single_event_states
	 * @param int    $state      State of the event.
	 * @param string $all_states Whether the agenda displays all states.
	 * @param string $query      Query string sent by the visitor.
	 * @param int    $expected   Number of events displayed.
	 */
	public function test_single_event_state( $state, $all_states, $query, $expected ) {
		update_post_meta( $this->post_id, 'oa-calendar-display-all-states', $all_states );
		$respond = function () use ( $state ) {
			return array(
				'headers'  => array(),
				'body'     => wp_json_encode(
					array(
						'event' => array(
							'uid'   => 1,
							'slug'  => 'sample-event',
							'state' => $state,
							'title' => array( 'fr' => 'Sample' ),
						),
					)
				),
				'response' => array(
					'code'    => 200,
					'message' => 'OK',
				),
				'cookies'  => array(),
				'filename' => null,
			);
		};
		remove_filter( 'pre_http_request', array( $this, 'capture_request' ), 10 );
		add_filter( 'pre_http_request', $respond, 20 );
		$this->go_to( add_query_arg( 'slug', 'sample-event', get_permalink( $this->post_id ) ) . $query );
		remove_filter( 'pre_http_request', $respond, 20 );
		$this->assertTrue( $GLOBALS['openagenda']->is_single() );
		$this->assertCount( $expected, $GLOBALS['openagenda']->get_events() );
		$this->assertSame( 0 === $expected, array() === $GLOBALS['openagenda']->get_json() );
	}

	/**
	 * Event state, agenda setting, visitor query and number of events displayed.
	 *
	 * @return array<string, array{0: int, 1: string, 2: string, 3: int}>
	 */
	public function single_event_states() {
		return array(
			'published'                     => array( 2, 'no', '', 1 ),
			'refused'                       => array( -1, 'no', '', 0 ),
			'to review'                     => array( 0, 'no', '', 0 ),
			'ready to publish'              => array( 1, 'no', '', 0 ),
			'refused, asked by the visitor' => array( -1, 'no', '&state[]=-1', 0 ),
			'refused, all states'           => array( -1, 'yes', '', 1 ),
			'to review, all states'         => array( 0, 'yes', '', 1 ),
			'published, all states'         => array( 2, 'yes', '', 1 ),
		);
	}
}
