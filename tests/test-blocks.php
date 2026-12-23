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

	/**
	 * Returns the parameters of the first filter found in the HTML.
	 *
	 * @param string $html      HTML to search.
	 * @param string $attribute Attribute holding the parameters.
	 * @return array<string, mixed>
	 */
	private function get_params( $html, $attribute = 'data-oa-filter-params' ) {
		$processor = new WP_HTML_Tag_Processor( $html );
		while ( $processor->next_tag() ) {
			if ( null !== $processor->get_attribute( $attribute ) ) {
				return json_decode( $processor->get_attribute( $attribute ), true );
			}
		}
		return array();
	}

	/**
	 * Blocks display what their settings panel shows, even when nothing was saved.
	 */
	public function test_filter_blocks_use_the_defaults_of_the_panel() {
		$this->go_to( get_permalink( $this->post_id ) );
		$calendar = '<!-- wp:openagenda/filter {"filter":"calendar","shortcode":"openagenda_filter_calendar"%s} /-->';
		$this->assertSame( 'simpleDateRange', $this->get_params( do_blocks( sprintf( $calendar, '' ) ) )['type'] );
		$this->assertSame( 'dateRange', $this->get_params( do_blocks( sprintf( $calendar, ',"filterSettings":{"type":"dateRange"}' ) ) )['type'] );

		$choice = '<!-- wp:openagenda/filter {"filter":"choice","shortcode":"openagenda_filter_choice","filterSettings":{"field":"city","page_size":""}} /-->';
		$this->assertSame( 10, $this->get_params( do_blocks( $choice ) )['pageSize'] );
	}

	/**
	 * Shortcodes keep their own defaults, for existing sites.
	 */
	public function test_shortcode_defaults_are_unchanged() {
		$this->go_to( get_permalink( $this->post_id ) );
		$this->assertSame( 'dateRange', $this->get_params( do_shortcode( '[openagenda_filter_calendar]' ) )['type'] );
		$this->assertTrue( $this->get_params( do_shortcode( '[openagenda_filter_map]' ) )['searchWithMap'] );
		$this->assertFalse( $this->get_params( do_shortcode( '[openagenda_filter_map map_auto="false"]' ) )['searchWithMap'] );
		$this->assertStringNotContainsString( 'oa-ranges-widget', do_shortcode( '[openagenda_filter_calendar display_ranges="false"]' ) );
	}

	/**
	 * WordPress converts attribute names to lowercase.
	 */
	public function test_documented_camel_case_attributes() {
		$this->go_to( get_permalink( $this->post_id ) );
		$this->assertTrue( $this->get_params( do_shortcode( '[openagenda_filter_search manualSearch="true"]' ) )['manualSearch'] );
		$this->assertFalse( $this->get_params( do_shortcode( '[openagenda_filter_search manualSearch="false"]' ) )['manualSearch'] );
		$this->assertFalse( $this->get_params( do_shortcode( '[openagenda_filter_search]' ) )['manualSearch'] );
		$this->assertSame( 'score', $this->get_params( do_shortcode( '[openagenda_filter_sort defaultValue="score"]' ), 'data-oa-widget-params' )['defaultValue'] );
		$this->assertSame( 'lastTimingWithFeatured.asc', $this->get_params( do_shortcode( '[openagenda_filter_sort]' ), 'data-oa-widget-params' )['defaultValue'] );
	}

	/**
	 * The filter widget form shows the saved setting.
	 */
	public function test_filter_widget_form_shows_display_on_single() {
		$widget = new \OpenAgenda\Filter_Widget( array( 'available_filters' => array() ) );
		foreach ( array(
			'checked'   => array(),
			'unchecked' => array( 'display_on_single' => false ),
		) as $expected => $instance ) {
			ob_start();
			$widget->form( $instance );
			$processor = new WP_HTML_Tag_Processor( ob_get_clean() );
			while ( $processor->next_tag( 'input' ) ) {
				if ( false !== strpos( (string) $processor->get_attribute( 'name' ), '[display_on_single]' ) ) {
					break;
				}
			}
			$this->assertSame( 'checked' === $expected, null !== $processor->get_attribute( 'checked' ) );
		}
	}

	/**
	 * Template tags accept the documented `false` UID, and UIDs as strings.
	 */
	public function test_template_tags_uid() {
		$this->go_to( get_permalink( $this->post_id ) );
		$GLOBALS['openagenda']->the_event();
		$current = openagenda_get_event();
		$other   = $GLOBALS['openagenda']->get_events()[1];
		$this->assertNotSame( $current['uid'], $other['uid'] );
		$this->assertSame( $current['uid'], openagenda_get_event( false )['uid'] );
		$this->assertSame( $other['uid'], openagenda_get_event( $other['uid'] )['uid'] );
		$this->assertSame( $other['uid'], openagenda_get_event( (string) $other['uid'] )['uid'] );
		$this->assertStringContainsString( (string) $current['uid'], openagenda_favorite_badge( false, false ) );
	}

	/**
	 * Only short messages are announced to screen readers.
	 */
	public function test_events_list_is_not_a_live_region() {
		$this->go_to( get_permalink( $this->post_id ) );
		$processor = new WP_HTML_Tag_Processor( do_shortcode( '[openagenda]' ) );
		while ( $processor->next_tag() ) {
			if ( 'oa-wrapper' === $processor->get_attribute( 'data-container-id' ) ) {
				$this->assertNull( $processor->get_attribute( 'role' ) );
			}
			if ( null !== $processor->get_attribute( 'data-oa-status' ) ) {
				$this->assertSame( 'status', $processor->get_attribute( 'role' ) );
				return;
			}
		}
		$this->fail( 'Status region not found.' );
	}

	/**
	 * The legacy location template only links to existing phone numbers.
	 */
	public function test_legacy_location_phone() {
		$this->go_to( get_permalink( $this->post_id ) );
		$agenda = $GLOBALS['openagenda'];
		$agenda->the_event();
		foreach ( array(
			''           => 0,
			'0240000000' => 1,
		) as $phone => $expected ) {
			$set_phone = function ( $value, $field ) use ( $phone ) {
				return 'location.phone' === $field ? $phone : $value;
			};
			add_filter( 'openagenda_field', $set_phone, 10, 2 );
			ob_start();
			include OPENAGENDA_PATH . 'templates/legacy/event-location.php';
			$html = ob_get_clean();
			remove_filter( 'openagenda_field', $set_phone, 10 );
			$this->assertStringContainsString( 'oa-event-location-name', $html );
			$this->assertSame( $expected, substr_count( $html, 'href="tel:' ) );
		}
	}

	/**
	 * Displays the content of the agenda, as in a block template.
	 *
	 * @param string $template Content of the block template.
	 * @param string $display  Value of the "display content" setting.
	 * @return string
	 */
	private function render_in_template( $template, $display ) {
		wp_update_post(
			array(
				'ID'           => $this->post_id,
				'post_content' => 'Introduction',
			)
		);
		update_post_meta( $this->post_id, 'oa-calendar-content-on-archive', $display );
		$this->go_to( get_permalink( $this->post_id ) );
		$GLOBALS['_wp_current_template_content'] = $template; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- WordPress global.
		apply_filters( 'template_include', '' );
		the_post();
		$html = apply_filters( 'the_content', get_the_content() );
		unset( $GLOBALS['_wp_current_template_content'] );
		return $html;
	}

	/**
	 * Templates displaying the events follow the "display content" setting, and list the events once.
	 */
	public function test_templates_displaying_the_events() {
		$pattern_id = self::factory()->post->create(
			array(
				'post_type'    => 'wp_block',
				'post_content' => '<!-- wp:group --><div class="wp-block-group"><!-- wp:openagenda/events /--></div><!-- /wp:group -->',
			)
		);
		$part_id    = self::factory()->post->create(
			array(
				'post_type'    => 'wp_template_part',
				'post_name'    => 'agenda-part',
				'post_content' => sprintf( '<!-- wp:block {"ref":%d} /-->', $pattern_id ),
			)
		);
		wp_set_post_terms( $part_id, get_stylesheet(), 'wp_theme' );
		register_block_pattern(
			'openagenda-tests/events',
			array(
				'title'   => 'Events',
				'content' => '<!-- wp:openagenda/events /-->',
			)
		);

		foreach ( array(
			'<!-- wp:openagenda/events /-->',
			sprintf( '<!-- wp:block {"ref":%d} /-->', $pattern_id ),
			'<!-- wp:template-part {"slug":"agenda-part"} /-->',
			'<!-- wp:pattern {"slug":"openagenda-tests/events"} /-->',
		) as $template ) {
			$html = $this->render_in_template( $template, 'yes' );
			$this->assertStringContainsString( 'Introduction', $html, $template );
			$this->assertStringNotContainsString( 'oa-wrapper', $html, $template );
			$this->assertSame( '', trim( $this->render_in_template( $template, '' ) ), $template );
		}
		unregister_block_pattern( 'openagenda-tests/events' );

		// Other templates get the events from the content.
		$this->assertSame( 1, substr_count( $this->render_in_template( '<!-- wp:post-content /-->', 'yes' ), 'oa-wrapper' ) );
		$this->assertStringContainsString( 'oa-wrapper', $this->render_in_template( '<!-- wp:post-content /-->', '' ) );
	}

	/**
	 * A stray comma does not change the format of the lists sent to the filters.
	 */
	public function test_lists_with_a_stray_comma() {
		$this->go_to( get_permalink( $this->post_id ) );
		$html = do_shortcode( '[openagenda_filter_sort options=",score,,timings.asc"]' );
		$this->assertSame( array( 0, 1 ), array_keys( $this->get_params( $html, 'data-oa-widget-params' )['options'] ) );
		$html = do_shortcode( '[openagenda_filter_ranges static_ranges=",today,,tomorrow"]' );
		$this->assertSame( array( 0, 1 ), array_keys( $this->get_params( $html )['staticRanges'] ) );
	}

	/**
	 * A cleared number of events falls back to the default.
	 */
	public function test_preview_block_with_a_cleared_number_of_events() {
		do_blocks( '<!-- wp:openagenda/preview {"settings":{"uid":"76126842","size":""}} /-->' );
		$this->assertStringContainsString( 'size=3', end( $this->urls ) );
	}

	/**
	 * The editor receives plain text labels.
	 */
	public function test_editor_labels_have_no_entities() {
		$data = wp_scripts()->get_data( 'openagenda-preview-editor-script', 'data' );
		$this->assertStringContainsString( 'openagendaPreviewSettings', $data );
		$this->assertStringNotContainsString( '&nbsp;', $data );
	}

	/**
	 * Unknown events have no empty sharing tags.
	 */
	public function test_unknown_event_has_no_empty_sharing_tags() {
		$empty = function () {
			return array(
				'headers'  => array(),
				'body'     => '{}',
				'response' => array(
					'code'    => 404,
					'message' => 'Not Found',
				),
				'cookies'  => array(),
				'filename' => null,
			);
		};
		add_filter( 'pre_http_request', $empty, 20 );
		$this->go_to( add_query_arg( 'slug', 'unknown', get_permalink( $this->post_id ) ) );
		remove_filter( 'pre_http_request', $empty, 20 );
		$this->assertTrue( $GLOBALS['openagenda']->is_single() );
		ob_start();
		( new \OpenAgenda\Content_Manager() )->wp_head_meta();
		$html = ob_get_clean();
		$this->assertStringContainsString( 'og:title', $html );
		$this->assertStringNotContainsString( 'og:url', $html );
		$this->assertStringNotContainsString( 'og:description', $html );
	}
}
