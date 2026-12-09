<?php
/**
 * Campus Ambassador Program, phase 4: what the ambassador dashboard may show, its share kit, its
 * settings and the ranks it prints (docs/ambassador-program-spec.md, "Build order" phase 4).
 *
 * @package InternFeel
 */

use InternFeel\Ambassadors\Colleges;
use InternFeel\Ambassadors\Credit;
use InternFeel\Ambassadors\Leaderboard;
use InternFeel\Ambassadors\Links;
use InternFeel\Ambassadors\Roster;
use InternFeel\Ambassadors\Seasons;
use InternFeel\Ambassadors\ShareKit;
use InternFeel\Auth\Roles;
use InternFeel\Fields\Fields;
use InternFeel\Moderation\Decisions;
use InternFeel\Schema;

/**
 * @covers \InternFeel\Ambassadors\Credit::referrals
 * @covers \InternFeel\Ambassadors\Credit::summary
 * @covers \InternFeel\Ambassadors\ShareKit
 * @covers \InternFeel\Ambassadors\Leaderboard
 * @covers \InternFeel\Ambassadors\Api::settings
 */
class AmbassadorsDashboardTest extends WP_UnitTestCase {

	private int $admin;
	private int $season;

	public function set_up(): void {
		parent::set_up();
		if ( ! registered_meta_key_exists( 'post', '_if_paid', 'post' ) ) {
			Fields::register_meta();
		}
		update_option( Schema::OPTION, 0 );
		Schema::upgrade();
		$this->admin  = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$this->season = Seasons::save(
			array(
				'name'                  => 'Season 1',
				'applications_open_at'  => wp_date( 'Y-m-d', strtotime( '-40 days' ) ),
				'applications_close_at' => wp_date( 'Y-m-d', strtotime( '-11 days' ) ),
				'starts_at'             => wp_date( 'Y-m-d', strtotime( '-10 days' ) ),
				'ends_at'               => wp_date( 'Y-m-d', strtotime( '+60 days' ) ),
				'review_ends_at'        => wp_date( 'Y-m-d', strtotime( '+74 days' ) ),
			)
		);
		Seasons::set_status( $this->season, 'active', $this->admin );
		wp_set_current_user( $this->admin );
	}

	private function ambassador( int $college = 0 ): int {
		$user = self::factory()->user->create( array( 'role' => Roles::STUDENT ) );

		return Roster::create( $user, $this->season, $college );
	}

	/**
	 * A referred experience: approved (published and verified), rejected or pending.
	 */
	private function referral( int $ambassador, string $outcome, bool $anonymous = false ): int {
		$author = self::factory()->user->create(
			array(
				'role'         => Roles::STUDENT,
				'display_name' => 'Secret Author',
			)
		);
		$post   = self::factory()->post->create(
			array(
				'post_status'  => 'pending',
				'post_author'  => $author,
				'post_title'   => 'My internship at Secret Corp',
				'post_content' => 'Private story text',
			)
		);
		update_post_meta( $post, Links::POST_META, $ambassador );
		update_post_meta( $post, Links::POST_AT_META, current_time( 'mysql', true ) );
		update_post_meta( $post, '_if_verification_status', 'pending' );
		update_post_meta( $post, '_if_is_anonymous', $anonymous ? '1' : '' );

		if ( 'approved' === $outcome ) {
			Decisions::apply( 'approve', $post, $this->admin );
			Decisions::apply( 'verify', $post, $this->admin );
		} elseif ( 'rejected' === $outcome ) {
			Decisions::apply( 'reject', $post, $this->admin, 'Blurry offer letter', '', '', 'proof_unclear' );
		}

		return $post;
	}

	public function test_the_referral_list_carries_only_date_status_and_reason(): void {
		$ambassador = $this->ambassador();
		$this->referral( $ambassador, 'approved', true );
		$this->referral( $ambassador, 'rejected' );
		$this->referral( $ambassador, 'pending' );

		$rows = Credit::referrals( $ambassador );
		$this->assertCount( 3, $rows );
		foreach ( $rows as $row ) {
			$this->assertSame( array( 'id', 'submitted', 'status', 'category', 'anonymous' ), array_keys( $row ) );
			$this->assertStringNotContainsString( 'Secret', (string) wp_json_encode( $row ) );
		}
		$statuses = array_column( $rows, 'status' );
		sort( $statuses );
		$this->assertSame( array( 'approved', 'not_approved', 'pending' ), $statuses );
		$this->assertContains( true, array_column( $rows, 'anonymous' ), 'Anonymous ones are marked, to show "Anonymous contributor".' );
		$this->assertContains( 'proof_unclear', array_column( $rows, 'category' ) );

		$summary = Credit::summary( $ambassador );
		$this->assertSame( 3, $summary['submitted'] );
		$this->assertSame( 1, $summary['approved'] );
		$this->assertSame( 1, $summary['pending'] );
		$this->assertSame( 1, $summary['not_approved'] );
		$this->assertSame( 0.5, $summary['rate'] );
	}

	public function test_a_low_approval_rate_is_flagged_after_five_submissions(): void {
		$ambassador = $this->ambassador();
		$this->referral( $ambassador, 'approved' );
		for ( $i = 0; $i < 3; $i++ ) {
			$this->referral( $ambassador, 'rejected' );
		}
		$this->assertFalse( Credit::summary( $ambassador )['low_rate'], 'Only 4 submissions.' );

		$this->referral( $ambassador, 'rejected' );
		$this->assertTrue( Credit::summary( $ambassador )['low_rate'] );
	}

	public function test_the_share_kit_fills_in_the_link_and_college(): void {
		$college    = Colleges::add( 'Northwind College', 'Pune' );
		$ambassador = Roster::get( $this->ambassador( $college ) );
		$messages   = ShareKit::messages( $ambassador );
		$link       = Roster::link( $ambassador['referral_code'] );

		$this->assertSame( array( 'whatsapp_group', 'whatsapp_personal', 'linkedin', 'instagram' ), array_keys( $messages ) );
		$this->assertStringContainsString( $link, $messages['whatsapp_group']['text'] );
		$this->assertStringContainsString( 'Northwind College, Pune', $messages['whatsapp_personal']['text'] );
		$this->assertStringContainsString( '{company}', $messages['whatsapp_personal']['text'] );
		$this->assertStringContainsString( 'Season 1', $messages['linkedin']['text'] );
		$this->assertStringStartsWith( 'https://wa.me/?text=', $messages['whatsapp_group']['share'] );

		$qr = ShareKit::qr( $link );
		$this->assertStringStartsWith( 'data:image/', $qr['uri'] );
	}

	public function test_ranks_use_the_tie_breakers_and_colleges(): void {
		$college = Colleges::add( 'Northwind College', 'Pune' );
		$a       = $this->ambassador( $college );
		$b       = $this->ambassador( $college );
		$c       = $this->ambassador();

		// a and b both have 2 approved; a has a better approval rate. c has 1.
		$this->referral( $a, 'approved' );
		$this->referral( $a, 'approved' );
		$this->referral( $b, 'approved' );
		$this->referral( $b, 'approved' );
		$this->referral( $b, 'rejected' );
		$this->referral( $c, 'approved' );

		$ranks = array_column( Leaderboard::live( $this->season ), 'rank', 'ambassador_id' );
		$this->assertSame( array( $a => 1, $b => 2, $c => 3 ), $ranks );
		$this->assertSame( 2, Leaderboard::for_ambassador( $b )['college_rank'] );
		$this->assertSame( 1, Leaderboard::for_ambassador( $c )['college_rank'] );
	}

	public function test_equal_counts_and_rates_go_to_whoever_got_there_first(): void {
		$a = $this->ambassador();
		$b = $this->ambassador();
		$this->referral( $b, 'approved' );
		$this->referral( $a, 'approved' );
		Roster::update( $b, array( 'last_credit_at' => '2027-01-20 10:00:00' ) );
		Roster::update( $a, array( 'last_credit_at' => '2027-01-21 10:00:00' ) );

		$this->assertSame( array( $b, $a ), array_column( Leaderboard::live( $this->season ), 'ambassador_id' ) );
	}

	public function test_settings_save_the_leaderboard_opt_out_for_the_ambassador_only(): void {
		$ambassador = $this->ambassador();
		$request    = new WP_REST_Request( 'POST', '/internfeel/v1/ambassadors/settings' );
		$request->set_body_params( array( 'leaderboard_opt_out' => '1' ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => Roles::STUDENT ) ) );
		$this->assertSame( 403, rest_do_request( $request )->get_status(), 'Not an ambassador.' );

		wp_set_current_user( Roster::get( $ambassador )['user_id'] );
		$this->assertSame( 200, rest_do_request( $request )->get_status() );
		$this->assertTrue( Roster::get( $ambassador )['leaderboard_opt_out'] );

		$request->set_body_params( array() );
		rest_do_request( $request );
		$this->assertFalse( Roster::get( $ambassador )['leaderboard_opt_out'] );
	}
}
