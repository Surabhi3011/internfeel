<?php
/**
 * Campus Ambassador Program, phase 6: the weekly update, the season reminder, the rejection digest,
 * season start and results, and the admin overview (docs/ambassador-program-spec.md, "Build order"
 * phase 6). All are dashboard notifications (plan.md section 4).
 *
 * @package InternFeel
 */

use InternFeel\Ambassadors\Engagement;
use InternFeel\Ambassadors\Links;
use InternFeel\Ambassadors\OverviewScreen;
use InternFeel\Ambassadors\Roster;
use InternFeel\Ambassadors\Seasons;
use InternFeel\Auth\Roles;
use InternFeel\Fields\Fields;
use InternFeel\Moderation\Decisions;
use InternFeel\Notify\Notify;
use InternFeel\Schema;

/**
 * @covers \InternFeel\Ambassadors\Engagement
 * @covers \InternFeel\Ambassadors\OverviewScreen
 */
class AmbassadorsEngagementTest extends WP_UnitTestCase {

	private int $admin;

	public function set_up(): void {
		parent::set_up();
		if ( ! registered_meta_key_exists( 'post', '_if_paid', 'post' ) ) {
			Fields::register_meta();
		}
		update_option( Schema::OPTION, 0 );
		Schema::upgrade();
		$this->admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $this->admin );
	}

	private function season( string $ends = '+60 days', string $status = 'active' ): int {
		$id = Seasons::save(
			array(
				'name'                  => 'Season 1',
				'applications_open_at'  => wp_date( 'Y-m-d', strtotime( '-40 days' ) ),
				'applications_close_at' => wp_date( 'Y-m-d', strtotime( '-11 days' ) ),
				'starts_at'             => wp_date( 'Y-m-d', strtotime( '-10 days' ) ),
				'ends_at'               => wp_date( 'Y-m-d', strtotime( $ends ) ),
				'review_ends_at'        => wp_date( 'Y-m-d', strtotime( $ends . ' +14 days' ) ),
			)
		);
		Seasons::set_status( $id, $status, $this->admin );

		return $id;
	}

	private function ambassador( int $season ): array {
		$id = Roster::create( self::factory()->user->create( array( 'role' => Roles::STUDENT ) ), $season );

		return Roster::get( $id );
	}

	private function referred( int $ambassador ): int {
		$post = self::factory()->post->create(
			array(
				'post_status' => 'pending',
				'post_author' => self::factory()->user->create( array( 'role' => Roles::STUDENT ) ),
			)
		);
		update_post_meta( $post, Links::POST_META, $ambassador );
		update_post_meta( $post, '_if_verification_status', 'pending' );

		return $post;
	}

	private function messages( int $user ): array {
		return array_column( Notify::all( $user ), 'message' );
	}

	/**
	 * Next Monday at 10:00 in the site's time zone.
	 */
	private function monday(): int {
		return ( new DateTimeImmutable( 'next monday 10:00', wp_timezone() ) )->getTimestamp();
	}

	public function test_the_daily_run_is_scheduled(): void {
		Engagement::schedule();
		$this->assertNotFalse( wp_next_scheduled( Engagement::EVENT ) );
	}

	public function test_rejections_are_batched_into_one_daily_digest_with_categories_only(): void {
		$season     = $this->season();
		$ambassador = $this->ambassador( $season );
		Decisions::apply( 'reject', $this->referred( $ambassador['id'] ), $this->admin, 'Blurry letter', '', '', 'proof_unclear' );
		Decisions::apply( 'reject', $this->referred( $ambassador['id'] ), $this->admin, 'Blurry again', '', '', 'proof_unclear' );
		Decisions::apply( 'reject', $this->referred( $ambassador['id'] ), $this->admin, 'Seen before', '', '', 'duplicate' );
		$this->assertSame( array(), $this->messages( $ambassador['user_id'] ), 'Nothing until the daily run.' );

		Engagement::daily( strtotime( 'tomorrow 09:00' ) );

		$messages = $this->messages( $ambassador['user_id'] );
		$this->assertCount( 1, $messages );
		$this->assertStringContainsString( '3 experiences you referred weren’t approved', $messages[0] );
		$this->assertStringContainsString( 'Proof unclear ×2, Duplicate', $messages[0] );
		$this->assertStringNotContainsString( 'Blurry', $messages[0], 'Never the moderator’s note.' );

		Engagement::daily( strtotime( 'tomorrow 09:00' ) );
		$this->assertCount( 1, $this->messages( $ambassador['user_id'] ), 'The queue was cleared.' );
	}

	public function test_the_weekly_update_goes_to_active_ambassadors_who_have_not_opted_out(): void {
		$season  = $this->season();
		$keen    = $this->ambassador( $season );
		$quiet   = $this->ambassador( $season );
		$removed = $this->ambassador( $season );
		update_user_meta( $quiet['user_id'], Engagement::OPT_OUT_META, '1' );
		Roster::remove( $removed['id'], 'Spam', $this->admin );
		$before = count( $this->messages( $removed['user_id'] ) );

		$post = $this->referred( $keen['id'] );
		Decisions::apply( 'approve', $post, $this->admin );
		Decisions::apply( 'verify', $post, $this->admin );

		Engagement::daily( $this->monday() );

		$weekly = array_values( array_filter( $this->messages( $keen['user_id'] ), static fn( string $m ): bool => str_starts_with( $m, 'Your week on InternFeel' ) ) );
		$this->assertCount( 1, $weekly );
		$this->assertStringContainsString( '1 approved this week, 1 in total, rank 1. 4 more for Bronze.', $weekly[0] );
		$this->assertSame( array(), $this->messages( $quiet['user_id'] ) );
		$this->assertCount( $before, $this->messages( $removed['user_id'] ) );

		// Not on other days, and once a week.
		Engagement::daily( $this->monday() + DAY_IN_SECONDS );
		Engagement::daily( $this->monday() + HOUR_IN_SECONDS );
		$this->assertCount( 1, array_filter( $this->messages( $keen['user_id'] ), static fn( string $m ): bool => str_starts_with( $m, 'Your week' ) ) );
	}

	public function test_the_14_day_reminder_is_sent_once_and_honours_the_opt_out(): void {
		$season = $this->season( '+10 days' );
		$keen   = $this->ambassador( $season );
		$quiet  = $this->ambassador( $season );
		update_user_meta( $quiet['user_id'], Engagement::OPT_OUT_META, '1' );

		Engagement::daily( strtotime( 'tomorrow 09:00' ) );
		Engagement::daily( strtotime( 'tomorrow 09:00' ) + DAY_IN_SECONDS );

		$reminders = array_filter( $this->messages( $keen['user_id'] ), static fn( string $m ): bool => str_contains( $m, 'days left in Season 1' ) );
		$this->assertCount( 1, $reminders );
		$this->assertSame( array(), $this->messages( $quiet['user_id'] ) );
	}

	public function test_season_start_and_results_reach_every_ambassador(): void {
		$season     = $this->season( '+60 days', 'applications_open' );
		$ambassador = $this->ambassador( $season );

		Seasons::set_status( $season, 'active', $this->admin );
		$this->assertStringContainsString( 'Season 1 is live: start sharing!', $this->messages( $ambassador['user_id'] )[0] );

		Seasons::set_status( $season, 'review', $this->admin );
		Seasons::set_status( $season, 'closed', $this->admin );
		$this->assertStringContainsString( 'Season 1 results are in: you finished as Ambassador with 0 approved experiences.', $this->messages( $ambassador['user_id'] )[0] );
	}

	public function test_the_updates_setting_is_saved_from_the_dashboard(): void {
		$season     = $this->season();
		$ambassador = $this->ambassador( $season );
		wp_set_current_user( $ambassador['user_id'] );
		$request = new WP_REST_Request( 'POST', '/internfeel/v1/ambassadors/settings' );

		$request->set_body_params( array() );
		rest_do_request( $request );
		$this->assertSame( '1', get_user_meta( $ambassador['user_id'], Engagement::OPT_OUT_META, true ) );

		$request->set_body_params( array( 'updates' => '1' ) );
		rest_do_request( $request );
		$this->assertSame( '', get_user_meta( $ambassador['user_id'], Engagement::OPT_OUT_META, true ) );
	}

	public function test_the_overview_counts_the_season(): void {
		$season = $this->season();
		$a      = $this->ambassador( $season );
		$b      = $this->ambassador( $season );
		$post   = $this->referred( $a['id'] );
		Decisions::apply( 'approve', $post, $this->admin );
		Decisions::apply( 'verify', $post, $this->admin );
		Decisions::apply( 'reject', $this->referred( $b['id'] ), $this->admin, 'No', '', '', 'duplicate' );
		Links::record( $a['id'], 'click' );

		$stats = OverviewScreen::stats( $season );
		$this->assertSame( 2, $stats['ambassadors'] );
		$this->assertSame( 1, $stats['clicks'] );
		$this->assertSame( 2, $stats['submitted'] );
		$this->assertSame( 1, $stats['approved'] );
		$this->assertSame( 0.5, $stats['rate'] );
		$this->assertSame( 2, $stats['tiers']['none'] );

		$daily = OverviewScreen::daily( $season );
		$this->assertSame( 1, $daily[ wp_date( 'Y-m-d' ) ] );
		$this->assertSame( 1, array_sum( $daily ) );
	}

	public function test_deleting_an_account_removes_program_data(): void {
		require_once ABSPATH . 'wp-admin/includes/user.php';
		global $wpdb;

		$season     = $this->season();
		$ambassador = $this->ambassador( $season );
		$wpdb->insert(
			\InternFeel\Ambassadors\Tables::name( 'amb_applications' ),
			array(
				'user_id'         => $ambassador['user_id'],
				'season_id'       => $season,
				'full_name'       => 'Asha Rao',
				'email'           => 'asha@example.com',
				'whatsapp'        => '+919876543210',
				'city'            => 'Pune',
				'course'          => 'BBA',
				'year_of_study'   => '2',
				'graduation_year' => 2028,
				'linkedin_url'    => 'https://www.linkedin.com/in/x',
				'reach'           => '0-10',
				'why'             => 'Because',
				'how'             => 'Groups',
				'status'          => 'approved',
				'created_at'      => current_time( 'mysql', true ),
			)
		);
		$export = \InternFeel\Ambassadors\Privacy::export( get_userdata( $ambassador['user_id'] )->user_email );
		$this->assertStringContainsString( '+919876543210', (string) wp_json_encode( $export ) );

		wp_delete_user( $ambassador['user_id'] );

		$this->assertNull( \InternFeel\Ambassadors\Applications::for_user( $ambassador['user_id'], $season ) );
		$row = Roster::get( $ambassador['id'] );
		$this->assertSame( 'removed', $row['status'] );
		$this->assertTrue( $row['leaderboard_opt_out'] );
	}
}
