<?php
/**
 * Class RestTest
 *
 * @package Openagenda
 */

/**
 * Tests for the agendas read through the REST API, by the editor or by other applications.
 *
 * WordPress recognizes REST requests with a constant, so each test has its own process.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class RestTest extends WP_UnitTestCase {

	/**
	 * URLs requested from the API.
	 *
	 * @var array<string>
	 */
	private $urls = array();

	/**
	 * Mock the API.
	 */
	public function setUp(): void {
		parent::setUp();
		if ( ! defined( 'REST_REQUEST' ) ) {
			define( 'REST_REQUEST', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- WordPress constant.
		}
		// PHPUnit reads the log of a separate process as an error.
		ini_set( 'error_log', '/dev/null' ); // phpcs:ignore WordPress.PHP.IniSet.Risky
		$GLOBALS['openagenda'] = null;
		add_filter( 'pre_http_request', array( $this, 'mock_api' ), 10, 3 );
	}

	/**
	 * Returns one event, named after the agenda.
	 *
	 * @param mixed                $preempt Short-circuit value.
	 * @param array<string, mixed> $args    Request arguments.
	 * @param string               $url     Requested URL.
	 * @return array<string, mixed>
	 */
	public function mock_api( $preempt, $args, $url ) {
		$this->urls[]               = urldecode( $url );
		$body                       = json_decode( file_get_contents( OPENAGENDA_PATH . 'tests/sample-data/events.json' ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Read a local test fixture.
		$body['events']             = array_slice( $body['events'], 0, 1 );
		$body['total']              = 1;
		$uid                        = preg_match( '#/agendas/(\d+)#', $url, $matches ) ? $matches[1] : '';
		$body['events'][0]['title'] = array(
			'en' => "Event of $uid",
			'fr' => "Event of $uid",
		);
		return array(
			'headers'  => array(),
			'body'     => wp_json_encode( $body ),
			'response' => array(
				'code'    => 200,
				'message' => 'OK',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	}

	/**
	 * Creates an agenda.
	 *
	 * @param string               $uid  Agenda UID.
	 * @param array<string, mixed> $args Post arguments.
	 * @return int
	 */
	private function create_agenda( $uid, $args = array() ) {
		return self::factory()->post->create(
			array_merge(
				array(
					'post_type'    => OPENAGENDA_POST_TYPE_SLUG,
					'post_name'    => 'agenda-' . $uid,
					'post_content' => '<!-- wp:openagenda/events /-->',
					'meta_input'   => array( 'oa-calendar-uid' => $uid ),
				),
				$args
			)
		);
	}

	/**
	 * Runs a REST request.
	 *
	 * @param string               $route  Route.
	 * @param array<string, mixed> $params Parameters.
	 * @return array<mixed>
	 */
	private function request( $route, $params = array() ) {
		$_GET    = $params;
		$request = new WP_REST_Request( 'GET', $route );
		$request->set_query_params( $params );
		return rest_do_request( $request )->get_data();
	}

	/**
	 * Requests the preview of the Events block.
	 *
	 * @param int $post_id Agenda to preview.
	 * @return string
	 */
	private function preview( $post_id ) {
		$data = $this->request(
			'/wp/v2/block-renderer/openagenda/events',
			array(
				'context'    => 'edit',
				'attributes' => array( 'postId' => $post_id ),
			)
		);
		return $data['rendered'] ?? '';
	}

	/**
	 * The preview only shows the agendas that the user can read.
	 */
	public function test_preview_requires_a_readable_agenda() {
		$private = $this->create_agenda( '111', array( 'post_status' => 'private' ) );
		$draft   = $this->create_agenda( '222', array( 'post_status' => 'draft' ) );
		$public  = $this->create_agenda( '333' );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'contributor' ) ) );
		$this->assertStringNotContainsString( 'Event of', $this->preview( $private ) );
		$this->assertStringNotContainsString( 'Event of', $this->preview( $draft ) );
		$this->assertSame( array(), $this->urls );
		$this->assertStringContainsString( 'Event of 333', $this->preview( $public ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertStringContainsString( 'Event of 111', $this->preview( $private ) );
		$this->assertStringContainsString( 'Event of 222', $this->preview( $draft ) );
	}

	/**
	 * Links are only disabled in the editor, and the preview leaves no agenda behind.
	 */
	public function test_links_are_only_disabled_in_the_editor() {
		$post_id = $this->create_agenda( '111' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertStringNotContainsString( 'href=', $this->preview( $post_id ) );
		$this->assertNull( $GLOBALS['openagenda'] );

		$data = $this->request( sprintf( '/wp/v2/%s/%d', OPENAGENDA_POST_TYPE_SLUG, $post_id ) );
		$this->assertStringContainsString( 'Event of 111', $data['content']['rendered'] );
		$this->assertStringContainsString( 'href=', $data['content']['rendered'] );
	}

	/**
	 * Each agenda has its own events, with blocks and with shortcodes.
	 */
	public function test_each_agenda_has_its_own_events() {
		foreach ( array( '<!-- wp:openagenda/events /-->', '[openagenda]' ) as $content ) {
			$ids = array(
				'111' => $this->create_agenda( '111', array( 'post_content' => $content ) ),
				'222' => $this->create_agenda( '222', array( 'post_content' => $content ) ),
			);
			foreach ( $this->request( '/wp/v2/' . OPENAGENDA_POST_TYPE_SLUG, array( 'include' => array_values( $ids ) ) ) as $item ) {
				$uid = array_search( $item['id'], $ids, true );
				$this->assertStringContainsString( "Event of $uid", $item['content']['rendered'] );
				$this->assertSame( 1, substr_count( $item['content']['rendered'], 'data-container-id="oa-wrapper"' ) );
			}
		}
	}

	/**
	 * REST parameters do not filter the events.
	 */
	public function test_rest_parameters_are_not_event_filters() {
		$this->create_agenda( '111' );
		$this->create_agenda( '222', array( 'post_content' => 'Agenda [openagenda]' ) );
		$data = $this->request(
			'/wp/v2/' . OPENAGENDA_POST_TYPE_SLUG,
			array(
				'slug'   => array( 'agenda-111', 'agenda-222' ),
				'search' => 'agenda',
			)
		);
		foreach ( $this->urls as $url ) {
			$this->assertStringNotContainsString( 'search', $url );
			$this->assertStringNotContainsString( 'slug/', $url );
		}
		$this->assertNotEmpty( $data );
		$this->assertNotEmpty( $this->urls );
	}

	/**
	 * Only the editor shows a sample agenda on ordinary pages.
	 */
	public function test_ordinary_pages_have_no_sample_agenda() {
		$this->create_agenda( '111' );
		$page_id = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_content' => '<!-- wp:openagenda/events /-->',
			)
		);
		$data    = $this->request( '/wp/v2/pages/' . $page_id );
		$this->assertStringNotContainsString( 'Event of', $data['content']['rendered'] );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertStringContainsString( 'Event of 111', $this->preview( 0 ) );
	}

	/**
	 * The preview of a filter uses the chosen agenda.
	 */
	public function test_filter_preview_uses_the_chosen_agenda() {
		$chosen = $this->create_agenda( '111', array( 'post_date' => '2020-01-01 00:00:00' ) );
		$this->create_agenda( '222' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->request(
			'/wp/v2/block-renderer/openagenda/filter',
			array(
				'context'    => 'edit',
				'attributes' => array(
					'filter'    => 'search',
					'shortcode' => 'openagenda_filter_search',
					'postId'    => $chosen,
				),
			)
		);
		$this->assertCount( 1, $this->urls );
		$this->assertStringContainsString( '/agendas/111/', $this->urls[0] );
	}
}
