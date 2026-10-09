<?php
/**
 * Unit tests for WPAFI Review Notice class.
 *
 * @package WPAFI\Tests\Unit
 */

namespace WPAFI\Tests\Unit;

use Brain\Monkey\Functions;
use ReflectionClass;

/**
 * Test the WPAFI_Review_Notice class functionality.
 */
class ReviewNoticeTest extends TestCase {

	/**
	 * @var \WPAFI_Review_Notice|null
	 */
	private $review_notice;

	/**
	 * Set up test environment.
	 */
	protected function setUp(): void {
		parent::setUp();

		$GLOBALS['wp_test_options'] = [];

		// Mock WordPress functions used by the class.
		Functions\when( 'add_action' )->justReturn( true );

		// Include the class file only once.
		if ( ! class_exists( '\WPAFI_Review_Notice', false ) ) {
			require_once WPAFI_PLUGIN_DIR . 'admin/class-wpafi-review-notice.php';
		}

		// Create instance without calling constructor.
		$reflection          = new ReflectionClass( '\WPAFI_Review_Notice' );
		$this->review_notice = $reflection->newInstanceWithoutConstructor();
	}

	/**
	 * Test increment_assigned_count and get_assigned_count.
	 */
	public function test_increment_and_get_assigned_count(): void {
		$this->assertSame( 0, \WPAFI_Review_Notice::get_assigned_count() );

		\WPAFI_Review_Notice::increment_assigned_count();
		$this->assertSame( 1, \WPAFI_Review_Notice::get_assigned_count() );

		\WPAFI_Review_Notice::increment_assigned_count( 4 );
		$this->assertSame( 5, \WPAFI_Review_Notice::get_assigned_count() );
	}

	/**
	 * Test should_show_notice triggers when assigned count reaches threshold.
	 */
	public function test_should_show_notice_when_value_threshold_met(): void {
		Functions\when( 'get_current_screen' )->justReturn( (object) [ 'base' => 'toplevel_page_wpafi-settings' ] );

		\WPAFI_Review_Notice::increment_assigned_count( 5 );

		$this->assertTrue( $this->review_notice->should_show_notice() );
	}

	/**
	 * Test should_show_notice returns false when below threshold and recent install.
	 */
	public function test_should_show_notice_returns_false_when_under_threshold_and_fresh_install(): void {
		Functions\when( 'get_current_screen' )->justReturn( (object) [ 'base' => 'toplevel_page_wpafi-settings' ] );

		\WPAFI_Review_Notice::increment_assigned_count( 2 );
		$GLOBALS['wp_test_options']['wpafi_install_time'] = time();

		$this->assertFalse( $this->review_notice->should_show_notice() );
	}

	/**
	 * Test should_show_notice fallback triggers after 7 days if rules exist.
	 */
	public function test_should_show_notice_time_fallback_triggers_after_7_days_with_rules(): void {
		Functions\when( 'get_current_screen' )->justReturn( (object) [ 'base' => 'toplevel_page_wpafi-settings' ] );

		$GLOBALS['wp_test_options']['wpafi_install_time'] = time() - ( 8 * 86400 );
		$GLOBALS['wp_test_options']['wpafi_options']      = [
			'wpafi_rules' => [
				[ 'name' => 'Rule 1' ],
			],
		];

		$this->assertTrue( $this->review_notice->should_show_notice() );
	}

	/**
	 * Test should_show_notice fallback does not trigger if no rules configured.
	 */
	public function test_should_show_notice_time_fallback_does_not_trigger_without_rules(): void {
		Functions\when( 'get_current_screen' )->justReturn( (object) [ 'base' => 'toplevel_page_wpafi-settings' ] );

		$GLOBALS['wp_test_options']['wpafi_install_time'] = time() - ( 8 * 86400 );
		$GLOBALS['wp_test_options']['wpafi_options']      = [];

		$this->assertFalse( $this->review_notice->should_show_notice() );
	}

	/**
	 * Test should_show_notice returns false when snoozed within 14 days.
	 */
	public function test_should_show_notice_returns_false_when_snoozed(): void {
		Functions\when( 'get_current_screen' )->justReturn( (object) [ 'base' => 'toplevel_page_wpafi-settings' ] );

		\WPAFI_Review_Notice::increment_assigned_count( 10 );
		$GLOBALS['wp_test_options']['wpafi_review_remind_later'] = time() - ( 3 * 86400 );

		$this->assertFalse( $this->review_notice->should_show_notice() );
	}

	/**
	 * Test screen restrictions prevent showing on post edit screens.
	 */
	public function test_is_allowed_screen_disallows_post_editing_screens(): void {
		Functions\when( 'get_current_screen' )->justReturn( (object) [ 'base' => 'post' ] );
		$this->assertFalse( $this->review_notice->is_allowed_screen() );

		Functions\when( 'get_current_screen' )->justReturn( (object) [ 'base' => 'post-new' ] );
		$this->assertFalse( $this->review_notice->is_allowed_screen() );
	}

	/**
	 * Test screen restrictions allow dashboard, posts list, and settings.
	 */
	public function test_is_allowed_screen_allows_dashboard_settings_and_edit(): void {
		Functions\when( 'get_current_screen' )->justReturn( (object) [ 'base' => 'dashboard' ] );
		$this->assertTrue( $this->review_notice->is_allowed_screen() );

		Functions\when( 'get_current_screen' )->justReturn( (object) [ 'base' => 'edit' ] );
		$this->assertTrue( $this->review_notice->is_allowed_screen() );

		Functions\when( 'get_current_screen' )->justReturn( (object) [ 'base' => 'toplevel_page_wpafi-settings' ] );
		$this->assertTrue( $this->review_notice->is_allowed_screen() );
	}

	/**
	 * Test ajax_dismiss marks notice as permanently dismissed.
	 */
	public function test_ajax_dismiss_sets_dismissed_option(): void {
		Functions\when( 'check_ajax_referer' )->justReturn( true );
		Functions\when( 'current_user_can' )->justReturn( true );
		Functions\when( 'wp_send_json_success' )->justReturn( true );

		$this->review_notice->ajax_dismiss();

		$this->assertTrue( $GLOBALS['wp_test_options']['wpafi_review_dismissed'] );
	}

	/**
	 * Test ajax_snooze sets remind later timestamp.
	 */
	public function test_ajax_snooze_sets_remind_later_option(): void {
		Functions\when( 'check_ajax_referer' )->justReturn( true );
		Functions\when( 'current_user_can' )->justReturn( true );
		Functions\when( 'wp_send_json_success' )->justReturn( true );

		$before = time();
		$this->review_notice->ajax_snooze();
		$after  = time();

		$this->assertGreaterThanOrEqual( $before, $GLOBALS['wp_test_options']['wpafi_review_remind_later'] );
		$this->assertLessThanOrEqual( $after, $GLOBALS['wp_test_options']['wpafi_review_remind_later'] );
	}

	/**
	 * Test display_notice outputs two-step sentiment HTML and links.
	 */
	public function test_display_notice_outputs_sentiment_and_links(): void {
		Functions\when( 'wp_create_nonce' )->justReturn( 'test_review_nonce' );
		Functions\when( 'wp_nonce_url' )->returnArg();

		\WPAFI_Review_Notice::increment_assigned_count( 12 );

		ob_start();
		$this->review_notice->display_notice();
		$output = ob_get_clean();

		$this->assertStringContainsString( 'wpafi-review-notice', $output );
		$this->assertStringContainsString( 'Are you enjoying SNY Auto Featured Image?', $output );
		$this->assertStringContainsString( 'automatically assigned 12 featured images', $output );
		$this->assertStringContainsString( 'wpafi-review-step-2a', $output );
		$this->assertStringContainsString( 'Leave a 5-Star Review', $output );
		$this->assertStringContainsString( 'wpafi-review-step-2b', $output );
		$this->assertStringContainsString( 'Open Support Topic', $output );
		$this->assertStringContainsString( 'Remind me later', $output );
	}

	/**
	 * Test maybe_display_notice returns early for non-admin users.
	 */
	public function test_maybe_display_notice_returns_for_non_admin(): void {
		Functions\when( 'current_user_can' )->justReturn( false );

		ob_start();
		$this->review_notice->maybe_display_notice();
		$output = ob_get_clean();

		$this->assertEmpty( $output );
	}

	/**
	 * Test handle_notice_actions returns early when no action set.
	 */
	public function test_handle_notice_actions_returns_when_no_action(): void {
		$_GET = [];

		$this->review_notice->handle_notice_actions();

		$this->assertTrue( true );
	}

	/**
	 * Test handle_notice_actions returns when nonce is invalid.
	 */
	public function test_handle_notice_actions_returns_for_invalid_nonce(): void {
		$_GET['wpafi_review_action'] = 'dismiss';
		$_GET['_wpnonce']            = 'invalid_nonce';

		Functions\when( 'sanitize_text_field' )->alias( function( $str ) {
			return trim( strip_tags( $str ) );
		} );
		Functions\when( 'wp_unslash' )->alias( function( $str ) {
			return $str;
		} );
		Functions\when( 'wp_verify_nonce' )->justReturn( false );

		$this->review_notice->handle_notice_actions();

		unset( $_GET['wpafi_review_action'], $_GET['_wpnonce'] );

		$this->assertTrue( true );
	}

	/**
	 * Test handle_notice_actions returns when user lacks capability.
	 */
	public function test_handle_notice_actions_returns_for_non_admin(): void {
		$_GET['wpafi_review_action'] = 'dismiss';
		$_GET['_wpnonce']            = 'valid_nonce';

		Functions\when( 'sanitize_text_field' )->alias( function( $str ) {
			return trim( strip_tags( $str ) );
		} );
		Functions\when( 'wp_unslash' )->alias( function( $str ) {
			return $str;
		} );
		Functions\when( 'wp_verify_nonce' )->justReturn( true );
		Functions\when( 'current_user_can' )->justReturn( false );

		$this->review_notice->handle_notice_actions();

		unset( $_GET['wpafi_review_action'], $_GET['_wpnonce'] );

		$this->assertTrue( true );
	}

	/**
	 * Test notice_styles outputs CSS.
	 */
	public function test_notice_styles_outputs_css(): void {
		ob_start();
		$this->review_notice->notice_styles();
		$output = ob_get_clean();

		$this->assertStringContainsString( '<style>', $output );
		$this->assertStringContainsString( '.wpafi-review-notice', $output );
		$this->assertStringContainsString( '</style>', $output );
	}

	/**
	 * Test class has expected structure.
	 */
	public function test_class_has_expected_structure(): void {
		$reflection = new ReflectionClass( '\WPAFI_Review_Notice' );

		$this->assertTrue( $reflection->hasMethod( 'maybe_display_notice' ) );
		$this->assertTrue( $reflection->hasMethod( 'handle_notice_actions' ) );
		$this->assertTrue( $reflection->hasMethod( 'notice_styles' ) );
		$this->assertTrue( $reflection->hasMethod( 'should_show_notice' ) );
		$this->assertTrue( $reflection->hasMethod( 'is_allowed_screen' ) );
		$this->assertTrue( $reflection->hasMethod( 'increment_assigned_count' ) );
		$this->assertTrue( $reflection->hasMethod( 'get_assigned_count' ) );
		$this->assertTrue( $reflection->hasMethod( 'ajax_dismiss' ) );
		$this->assertTrue( $reflection->hasMethod( 'ajax_snooze' ) );
	}
}
