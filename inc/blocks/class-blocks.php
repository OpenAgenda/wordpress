<?php
/**
 * Blocks class.
 *
 * Register blocks and render callbacks.
 *
 * @since 3.1.0
 * @package Openagenda
 */

namespace OpenAgenda;

/**
 * Blocks class.
 *
 * Register blocks and render callbacks.
 */
class Blocks implements Hookable {
	/**
	 * Blocks settings callback.
	 *
	 * @var \Closure(): array<string, array<string, mixed>>
	 */
	private $get_blocks_settings;

	/**
	 * Whether a block is being rendered for the editor, and not for a visitor or an application reading the REST API.
	 *
	 * @var bool
	 */
	private $is_editor_preview = false;

	/**
	 * Constructor.
	 *
	 * @param array{0: Main, 1: 'get_widgets_settings'} $get_blocks_settings Callback returning widget settings.
	 */
	public function __construct( array $get_blocks_settings ) {
		$this->get_blocks_settings = \Closure::fromCallable( $get_blocks_settings );
	}

	/**
	 * Returns preview widget settings.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function get_preview_settings() {
		$settings         = ( $this->get_blocks_settings )();
		$preview_settings = array_merge(
			array(
				'title' => array(
					'name'    => 'title',
					'label'   => __( 'Title :', 'openagenda' ),
					'type'    => 'text',
					'default' => '',
				),
				'uid'   => array(
					'name'    => 'uid',
					'label'   => __( 'Agenda UID :', 'openagenda' ),
					'type'    => 'text',
					'default' => '',
				),
			),
			$settings['openagenda_preview']['settings'] ?? array()
		);
		return apply_filters( 'openagenda_preview_block_settings', $preview_settings );
	}

	/**
	 * Returns filter widget settings.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function get_filter_settings() {
		$settings = ( $this->get_blocks_settings )();
		unset( $settings['openagenda_preview'] );
		return apply_filters( 'openagenda_filter_block_settings', $settings );
	}

	/**
	 * Registers hooks
	 *
	 * @return void
	 */
	public function register_hooks() {
		add_filter( 'block_categories_all', array( $this, 'register_block_category' ), 10 );
		add_action( 'init', array( $this, 'register_block_types' ) );
		add_filter( 'rest_request_before_callbacks', array( $this, 'start_editor_preview' ), 10, 3 );
		add_filter( 'rest_request_after_callbacks', array( $this, 'end_editor_preview' ), 10, 3 );
	}

	/**
	 * Notes that the editor is requesting the preview of a block.
	 *
	 * @param mixed                 $response Current response, returned as is.
	 * @param array<string, mixed>  $handler  Route handler.
	 * @param \WP_REST_Request|null $request  Request.
	 * @return mixed
	 */
	public function start_editor_preview( $response, $handler = array(), $request = null ) {
		if ( $this->is_block_renderer_request( $request ) ) {
			$this->is_editor_preview = true;
		}
		return $response;
	}

	/**
	 * Notes that the preview of a block is complete.
	 *
	 * @param mixed                 $response Current response, returned as is.
	 * @param array<string, mixed>  $handler  Route handler.
	 * @param \WP_REST_Request|null $request  Request.
	 * @return mixed
	 */
	public function end_editor_preview( $response, $handler = array(), $request = null ) {
		if ( $this->is_block_renderer_request( $request ) ) {
			$this->is_editor_preview = false;
		}
		return $response;
	}

	/**
	 * Tells whether a REST request comes from the block preview of the editor.
	 *
	 * @param \WP_REST_Request|null $request Request.
	 * @return bool
	 */
	private function is_block_renderer_request( $request ) {
		return $request instanceof \WP_REST_Request && 0 === strpos( $request->get_route(), '/wp/v2/block-renderer/' );
	}

	/**
	 * Register custom openagenda category
	 *
	 * @param  array<array<string,mixed>> $categories  Existing categories.
	 * @return  array<array<string,mixed>> $categories
	 */
	public function register_block_category( $categories ) {
		$custom_category = array(
			array(
				'slug'  => 'openagenda',
				'title' => __( 'Openagenda', 'openagenda' ),
				'icon'  => null,
			),
		);
		return array_merge( $categories, $custom_category );
	}

	/**
	 * Register custom OpenAgenda blocks.
	 *
	 * @return void
	 */
	public function register_block_types() {
		register_block_type(
			OPENAGENDA_PATH . 'assets/blocks/events',
			array(
				'render_callback' => array( $this, 'render_events_block' ),
			)
		);

		register_block_type(
			OPENAGENDA_PATH . 'assets/blocks/filter',
			array(
				'render_callback' => array( $this, 'render_filter_block' ),
			)
		);
		wp_localize_script( 'openagenda-filter-editor-script', 'openagendaFilters', $this->decode_labels( $this->get_filter_settings() ) );

		register_block_type(
			OPENAGENDA_PATH . 'assets/blocks/preview',
			array(
				'render_callback' => array( $this, 'render_preview_block' ),
			)
		);
		wp_localize_script( 'openagenda-preview-editor-script', 'openagendaPreviewSettings', $this->decode_labels( $this->get_preview_settings() ) );

		// The editor scripts need to know which post type holds the agendas.
		foreach ( array( 'events', 'filter' ) as $block ) {
			wp_add_inline_script( "openagenda-{$block}-editor-script", 'window.openagendaPostType = ' . wp_json_encode( OPENAGENDA_POST_TYPE_SLUG ) . ';', 'before' );
		}
	}

	/**
	 * Decodes the HTML entities of the settings, as the editor displays them as plain text.
	 *
	 * @param array<string, array<string, mixed>> $settings Block settings.
	 * @return array<string, array<string, mixed>>
	 */
	private function decode_labels( $settings ) {
		array_walk_recursive(
			$settings,
			function ( &$value ) {
				if ( is_string( $value ) ) {
					$value = html_entity_decode( $value, ENT_QUOTES, 'UTF-8' );
				}
			}
		);
		return $settings;
	}

	/**
	 * Initializes the agenda globals for a calendar post or editor preview.
	 *
	 * @param int $post_id Optional calendar post ID.
	 * @return \WP_Post|null Agenda post or null if not loaded.
	 */
	public function init_editor_agenda( $post_id = 0 ) {
		global $post;
		global $openagenda;

		if ( 0 === (int) $post_id && isset( $post->ID ) && OPENAGENDA_POST_TYPE_SLUG === get_post_type( $post ) ) {
			$post_id = (int) $post->ID;
		}

		if ( 0 === (int) $post_id && $this->is_editor_preview ) {
			$post_id = $this->get_editor_sample_agenda_post_id();
		}

		if ( 0 === (int) $post_id ) {
			return null;
		}

		$agenda = get_post( $post_id );
		if ( ! $agenda || OPENAGENDA_POST_TYPE_SLUG !== get_post_type( $agenda ) ) {
			return null;
		}

		// The agenda to preview comes from the request. Public pages are not concerned.
		if ( $this->is_editor_preview && ! openagenda_is_agenda_readable( (int) $post_id ) ) {
			return null;
		}

		$uid = (string) get_post_meta( $post_id, 'oa-calendar-uid', true );
		if ( '' === $uid ) {
			return null;
		}

		$post      = $agenda; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$page_size = get_post_meta( $post_id, 'oa-calendar-per-page', true ) ? (int) get_post_meta( $post_id, 'oa-calendar-per-page', true ) : (int) get_option( 'posts_per_page' );
		$args      = array(
			'size'      => $page_size,
			'page_size' => $page_size,
			'page'      => ! empty( get_query_var( 'oa-page' ) ) ? (int) get_query_var( 'oa-page' ) : 1,
			'slug'      => ! empty( get_query_var( 'oa-slug' ) ) ? sanitize_text_field( get_query_var( 'oa-slug' ) ) : '',
		);

		// The parameters of REST requests are not event filters.
		if ( ! empty( $_GET ) && ! wp_is_serving_rest_request() ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$args = array_merge( $args, openagenda_sanitize_visitor_filters( $_GET, (int) $post_id ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}

		$prefilters = openagenda_get_pre_filters( $post_id, $args );
		if ( ! empty( $prefilters ) ) {
			$args = array_merge( $args, $prefilters );
		}

		$options    = array(
			'infinite_scroll' => false,
			'api_key'         => get_post_meta( $post_id, 'oa-calendar-api-key', true ),
			'post_id'         => $post_id,
		);
		$openagenda = new OpenAgenda( $uid, $args, $options );
		setup_postdata( $post );
		return $post;
	}

	/**
	 * Gets the first registered agenda to display in site editor.
	 *
	 * @return int First available agenda post ID, or zero when none exists.
	 */
	public function get_editor_sample_agenda_post_id() {
		$agenda_post_id = 0;
		$args           = array(
			'post_type'   => OPENAGENDA_POST_TYPE_SLUG,
			'numberposts' => 1,
			'fields'      => 'ids',
		);
		$agendas        = get_posts( $args );
		if ( ! empty( $agendas ) ) {
			$agenda_post_id = $agendas[0];
		}
		return $agenda_post_id;
	}

	/**
	 * Disables links in block previews.
	 *
	 * @param string $html Block markup.
	 * @return string Updated block markup.
	 */
	private function disable_links( $html ) {
		if ( ! class_exists( '\WP_HTML_Tag_Processor' ) ) {
			return $html;
		}

		$processor = new \WP_HTML_Tag_Processor( $html );
		while ( $processor->next_tag( array( 'tag_name' => 'A' ) ) ) {
			$processor->remove_attribute( 'href' );
			$processor->remove_attribute( 'target' );
			$processor->remove_attribute( 'tabindex' );
			$processor->set_attribute( 'aria-disabled', 'true' );
		}

		return $processor->get_updated_html();
	}

	/**
	 * Renders the Events block with the OpenAgenda shortcode.
	 *
	 * @param array<string,mixed> $attributes  Array of block attributes.
	 * @param string              $content     Inner block content.
	 * @param \WP_Block|null      $block       Block instance.
	 * @return string Block markup.
	 */
	public function render_events_block( $attributes = array(), $content = '', $block = null ) {
		if ( $this->is_editor_preview ) {
			$globals            = $this->start_agenda_preview( $attributes );
			$wrapper_attributes = get_block_wrapper_attributes( array( 'class' => 'single-oa-calendar' ) );
			if ( ! class_exists( '\WP_HTML_Tag_Processor' ) ) {
				// Older WordPress versions lack the HTML tag processor.
				$wrapper_attributes = sprintf( '%s inert', $wrapper_attributes );
			}
			$html = sprintf( '<div %s>%s</div>', $wrapper_attributes, do_shortcode( '[openagenda]' ) );
			$html = $this->disable_links( $html );
			$this->restore_globals( $globals );
			return apply_filters( 'openagenda_render_events_block', $html, $attributes, $content, $block );
		}

		$wrapper_attributes = get_block_wrapper_attributes();
		$html               = sprintf( '<div %s>%s</div>', $wrapper_attributes, do_shortcode( '[openagenda]' ) );
		return apply_filters( 'openagenda_render_events_block', $html, $attributes, $content, $block );
	}

	/**
	 * Loads the agenda to preview in the editor.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @return array{post: \WP_Post|null, openagenda: OpenAgenda|null} Globals to restore after the preview.
	 */
	private function start_agenda_preview( $attributes ) {
		global $post;
		global $openagenda;

		$globals    = array(
			'post'       => $post,
			'openagenda' => $openagenda,
		);
		$openagenda = null;
		$this->init_editor_agenda( ! empty( $attributes['postId'] ) ? absint( $attributes['postId'] ) : 0 );
		return $globals;
	}

	/**
	 * Restores the globals replaced by a preview.
	 *
	 * @param array{post: \WP_Post|null, openagenda: OpenAgenda|null} $globals Globals to restore.
	 * @return void
	 */
	private function restore_globals( $globals ) {
		global $post;
		global $openagenda;

		$openagenda = $globals['openagenda'];
		$post       = $globals['post']; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		if ( $post ) {
			setup_postdata( $post );
		}
	}

	/**
	 * Renders the Filter block with its corresponding shortcode.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @param string               $content    Inner block content.
	 * @param \WP_Block|null       $block      Block instance.
	 * @return string Block markup.
	 */
	public function render_filter_block( $attributes = array(), $content = '', $block = null ) {
		global $openagenda;

		$shortcode = ! empty( $attributes['shortcode'] ) ? sanitize_key( $attributes['shortcode'] ) : '';

		if ( '' === $shortcode || ! shortcode_exists( $shortcode ) ) {
			return '';
		}

		$globals = null;
		if ( $this->is_editor_preview ) {
			$globals = $this->start_agenda_preview( $attributes );
		} elseif ( ! $openagenda ) {
			// Agenda pages already have their agenda.
			$this->init_editor_agenda();
		}

		$settings = ! empty( $attributes['filterSettings'] ) && is_array( $attributes['filterSettings'] ) ? $attributes['filterSettings'] : array();
		$settings = $this->add_default_filter_settings( $settings, $shortcode );
		$atts     = \openagenda_get_shortcode_attributes( $settings );
		$content  = do_shortcode( sprintf( '[%1$s %2$s]', $shortcode, $atts ), true );
		if ( null !== $globals ) {
			$this->restore_globals( $globals );
		}
		$wrapper_attributes = get_block_wrapper_attributes( array( 'class' => sprintf( 'wp-block-openagenda-filter-%s', sanitize_title( $attributes['filter'] ) ) ) );
		$html               = sprintf( '<div %s>%s</div>', $wrapper_attributes, $content );
		return apply_filters( 'openagenda_render_filter_block', $html, $attributes, $content, $block );
	}

	/**
	 * Completes the block settings with the defaults displayed in the editor, which may differ from those of the shortcode.
	 *
	 * @param array<string, mixed> $settings  Settings saved in the block.
	 * @param string               $shortcode Name of the filter shortcode.
	 * @return array<string, mixed>
	 */
	private function add_default_filter_settings( $settings, $shortcode ) {
		$filters = $this->get_filter_settings();
		foreach ( $filters[ $shortcode ]['settings'] ?? array() as $key => $field ) {
			$name = $field['name'] ?? $key;
			// A cleared number is not a number of options to display.
			$is_missing = ! isset( $settings[ $name ] ) || ( '' === $settings[ $name ] && 'number' === ( $field['type'] ?? '' ) );
			if ( $is_missing && isset( $field['default'] ) ) {
				$settings[ $name ] = $field['default'];
			}
		}
		return $settings;
	}

	/**
	 * Renders the Preview block with its corresponding shortcode.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @param string               $content    Inner block content.
	 * @param \WP_Block|null       $block      Block instance.
	 * @return string Block markup.
	 */
	public function render_preview_block( $attributes = array(), $content = '', $block = null ) {
		$shortcode = 'openagenda_filter_preview';
		if ( ! shortcode_exists( $shortcode ) ) {
			return '';
		}

		$settings          = ! empty( $attributes['settings'] ) && is_array( $attributes['settings'] ) ? $attributes['settings'] : array();
		$settings['links'] = ! empty( $settings['links'] ) ? 'oa' : '';

		// Encode filters to avoid brackets issues with do_shortcode().
		$settings['filters'] = ! empty( $settings['filters'] ) ? rawurlencode( $settings['filters'] ) : '';

		$atts               = \openagenda_get_shortcode_attributes( $settings );
		$content            = do_shortcode( sprintf( '[%1$s %2$s]', $shortcode, $atts ), true );
		$wrapper_attributes = get_block_wrapper_attributes();
		if ( $this->is_editor_preview && ! class_exists( '\WP_HTML_Tag_Processor' ) ) {
			$wrapper_attributes = sprintf( '%s inert', $wrapper_attributes );
		}
		$html = sprintf( '<div %1$s>%2$s</div>', $wrapper_attributes, $content );
		if ( $this->is_editor_preview ) {
			$html = $this->disable_links( $html );
		}

		return apply_filters( 'openagenda_render_preview_block', $html, $attributes, $content, $block );
	}
}
