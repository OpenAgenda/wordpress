<?php
/**
 * Class BlocksTest
 *
 * @package Openagenda
 */

/**
 * Tests for the blocks, the attributes they print and the [openagenda] shortcode.
 */
class BlocksTest extends WP_UnitTestCase {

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
	 * Create an agenda and mock the API.
	 */
	public function setUp(): void {
		parent::setUp();
		$GLOBALS['openagenda'] = null;
		$this->post_id         = wp_insert_post( require OPENAGENDA_PATH . 'tests/sample-data/agenda-post.php' );
		add_filter( 'pre_http_request', array( $this, 'mock_api' ), 10, 3 );
	}

	/**
	 * Clean up globals.
	 */
	public function tearDown(): void {
		remove_filter( 'pre_http_request', array( $this, 'mock_api' ), 10 );
		$GLOBALS['openagenda'] = null;
		parent::tearDown();
	}

	/**
	 * Returns sample events.
	 *
	 * @param mixed                $preempt Short-circuit value.
	 * @param array<string, mixed> $args    Request arguments.
	 * @param string               $url     Requested URL.
	 * @return array<string, mixed>
	 */
	public function mock_api( $preempt, $args, $url ) {
		$this->urls[]  = urldecode( $url );
		$body          = json_decode( file_get_contents( OPENAGENDA_PATH . 'tests/sample-data/events.json' ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Read a local test fixture.
		$body['total'] = 100;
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
	 * Filter blocks use the agenda of the page.
	 */
	public function test_filter_blocks_do_not_replace_the_page_agenda() {
		$this->go_to( get_permalink( $this->post_id ) );
		$agenda = $GLOBALS['openagenda'];
		$html   = do_blocks( '<!-- wp:openagenda/filter {"filter":"search","shortcode":"openagenda_filter_search"} /--><!-- wp:openagenda/filter {"filter":"relative","shortcode":"openagenda_filter_relative"} /-->' );
		$this->assertStringContainsString( 'oa-search-widget', $html );
		$this->assertSame( $agenda, $GLOBALS['openagenda'] );
		$this->assertCount( 1, $this->urls );
	}

	/**
	 * Preview block filters can contain brackets.
	 */
	public function test_preview_block_accepts_filters_with_brackets() {
		$html = do_blocks( '<!-- wp:openagenda/preview {"settings":{"uid":"76126842","size":2,"filters":"?relative[]=upcoming\u0026city[]=Paris"}} /-->' );
		$this->assertStringContainsString( 'relative[0]=upcoming&city[0]=Paris', end( $this->urls ) );
		$this->assertStringNotContainsString( '=upcoming', $html );
	}

	/**
	 * Text settings can contain quotes and brackets.
	 */
	public function test_shortcode_attributes_keep_quotes_and_brackets() {
		$this->go_to( get_permalink( $this->post_id ) );
		$attributes = wp_json_encode(
			array(
				'filter'         => 'search',
				'shortcode'      => 'openagenda_filter_search',
				'filterSettings' => array( 'placeholder' => 'Rechercher "jazz" à l\'Île [Nantes]' ),
			)
		);
		$html       = do_blocks( "<!-- wp:openagenda/filter {$attributes} /-->" );
		$processor  = new WP_HTML_Tag_Processor( $html );
		$processor->next_tag( array( 'class_name' => 'oa-search-widget' ) );
		$params = json_decode( $processor->get_attribute( 'data-oa-filter-params' ), true );
		$this->assertSame( 'Rechercher "jazz" à l\'Île [Nantes]', html_entity_decode( $params['placeholder'], ENT_QUOTES ) );
	}

	/**
	 * External links open in a new tab, without access to the page.
	 */
	public function test_external_links_attributes() {
		$html = do_shortcode( '[openagenda_preview uid="76126842" links="oa"]' );
		$this->assertStringContainsString( 'target="_blank" rel="noopener noreferrer"', $html );
		$this->assertStringNotContainsString( '&quot;blank', $html );

		$html = do_shortcode( '[openagenda_preview uid="76126842"]' );
		$this->assertStringNotContainsString( 'target=', $html );
	}

	/**
	 * The current page is exposed to assistive technologies.
	 */
	public function test_pagination_current_page() {
		$this->go_to( get_permalink( $this->post_id ) );
		ob_start();
		openagenda_pagination();
		$html = ob_get_clean();
		$this->assertSame( 1, substr_count( $html, 'aria-current="page"' ) );
		$this->assertSame( 1, substr_count( $html, 'aria-current' ) );
	}

	/**
	 * The [openagenda] shortcode is for agenda pages.
	 */
	public function test_openagenda_shortcode_on_an_ordinary_page() {
		$page_id = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$this->go_to( get_permalink( $page_id ) );
		$html = do_shortcode( '[openagenda uid="76126842"]' );
		$this->assertStringContainsString( 'not an agenda page', $html );
		$this->assertSame( array(), $this->urls );
	}

	/**
	 * The [openagenda] shortcode displays events on agenda pages.
	 */
	public function test_openagenda_shortcode_on_an_agenda_page() {
		$this->go_to( get_permalink( $this->post_id ) );
		$this->assertStringContainsString( 'oa-event-title', do_shortcode( '[openagenda]' ) );
	}
}
