<?php
/**
 * Class InstallTest
 *
 * @package Openagenda
 */

/**
 * Tests the choice of the post type on new and existing sites.
 */
class InstallTest extends WP_UnitTestCase {

	/**
	 * Start from a site without any trace of the plugin.
	 */
	public function setUp(): void {
		parent::setUp();
		delete_option( 'openagenda_version' );
		delete_option( 'openagenda_general_settings' );
		delete_option( 'openagenda_post_type_slug' );
	}

	/**
	 * Sites and the post type they should use.
	 *
	 * @return array<string, array{0: string, 1: bool, 2: string}>
	 */
	public function sites() {
		return array(
			'new site'                             => array( '', false, 'oa-agenda' ),
			'reinstalled with 3.1.0 agendas'       => array( 'oa-agenda', false, 'oa-agenda' ),
			'existing agendas from before 3.1.0'   => array( 'oa-calendar', false, 'oa-calendar' ),
			'configured before 3.1.0, no agenda'   => array( '', true, 'oa-calendar' ),
			'configured, with agendas from before' => array( 'oa-calendar', true, 'oa-calendar' ),
		);
	}

	/**
	 * The post type matches the agendas already on the site.
	 *
	 * @dataProvider sites
	 * @param string $post_type  Post type of the existing agendas.
	 * @param bool   $configured Whether the plugin was configured.
	 * @param string $expected   Expected post type.
	 */
	public function test_post_type( $post_type, $configured, $expected ) {
		if ( '' !== $post_type ) {
			wp_insert_post(
				array(
					'post_type'   => $post_type,
					'post_title'  => 'Agenda',
					'post_status' => 'publish',
				)
			);
		}
		if ( $configured ) {
			update_option( 'openagenda_version', '3.0.2' );
			update_option( 'openagenda_general_settings', array( 'openagenda_api_key' => 'key' ) );
		}
		openagenda_update_version();
		$this->assertSame( $expected, get_option( 'openagenda_post_type_slug' ) );
	}

	/**
	 * WordPress rebuilds the URL rules after the new post type is chosen.
	 */
	public function test_url_rules_are_rebuilt_on_new_sites() {
		update_option( 'openagenda_version', '3.0.2' );
		update_option( 'rewrite_rules', array( 'old' => 'rule' ) );
		openagenda_update_version();
		$this->assertFalse( get_option( 'rewrite_rules' ) );
	}

	/**
	 * Existing sites keep their URL rules, which tell the prefix in use.
	 */
	public function test_url_rules_are_kept_on_existing_sites() {
		update_option( 'openagenda_version', '3.0.2' );
		update_option( 'openagenda_general_settings', array( 'openagenda_api_key' => 'key' ) );
		update_option( 'rewrite_rules', array( 'old' => 'rule' ) );
		openagenda_update_version();
		$this->assertSame( array( 'old' => 'rule' ), get_option( 'rewrite_rules' ) );
	}

	/**
	 * The default color depends on the templates, and never replaces the color chosen for the site.
	 *
	 * @dataProvider main_color_data_provider
	 * @param bool   $legacy   Whether the site uses the legacy templates.
	 * @param string $color    Color chosen in the Customizer, if any.
	 * @param string $expected Color printed in the page.
	 */
	public function test_main_color( $legacy, $color, $expected ) {
		update_option( 'openagenda_general_settings', array( 'openagenda_use_legacy_templates' => $legacy ) );
		if ( $color ) {
			update_option( 'openagenda_customizer', array( 'main_color' => $color ) );
		} else {
			delete_option( 'openagenda_customizer' );
		}
		ob_start();
		( new \OpenAgenda\Main() )->wp_head();
		$this->assertStringContainsString( "--oa-main-color: {$expected} ", ob_get_clean() );
	}

	/**
	 * Templates, chosen color and expected color.
	 *
	 * @return array<string, array{0: bool, 1: string, 2: string}>
	 */
	public function main_color_data_provider() {
		return array(
			'new templates'               => array( false, '', '#1d77ce' ),
			'legacy templates'            => array( true, '', '#41acdd' ),
			'new templates, own color'    => array( false, '#aa0000', '#aa0000' ),
			'legacy templates, own color' => array( true, '#aa0000', '#aa0000' ),
		);
	}
}
