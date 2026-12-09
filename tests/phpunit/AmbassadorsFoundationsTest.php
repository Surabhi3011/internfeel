<?php
/**
 * Campus Ambassador Program, phase 1: seasons, ambassador links and attribution
 * (docs/ambassador-program-spec.md, "Build order" phase 1).
 *
 * @package InternFeel
 */

use InternFeel\Ambassadors\Links;
use InternFeel\Ambassadors\Roster;
use InternFeel\Ambassadors\Seasons;
use InternFeel\Ambassadors\Tables;
use InternFeel\Auth\Roles;
use InternFeel\Fields\Fields;
use InternFeel\Invites\Invites;
use InternFeel\Schema;
use InternFeel\Submit\Submit;

/**
 * @covers \InternFeel\Ambassadors\Seasons
 * @covers \InternFeel\Ambassadors\Links
 * @covers \InternFeel\Ambassadors\Roster
 */
class AmbassadorsFoundationsTest extends WP_UnitTestCase {

	private int $admin;

	public function set_up(): void {
		parent::set_up();
		if ( ! registered_meta_key_exists( 'post', '_if_paid', 'post' ) ) {
			Fields::register_meta();
		}
		update_option( Schema::OPTION, 0 );
		Schema::upgrade();
		$this->admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		unset( $_COOKIE[ Links::COOKIE ], $_COOKIE[ Invites::COOKIE ] );
	}

	public function tear_down(): void {
		unset( $_COOKIE[ Links::COOKIE ], $_COOKIE[ Invites::COOKIE ] );
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	/**
	 * A season running today, set to the given status.
	 */
	private function season( string $status = 'active', string $starts = '-10 days', string $ends = '+60 days' ): int {
		$start = (int) strtotime( $starts );
		$end   = (int) strtotime( $ends );
		$id    = Seasons::save(
			array(
				'name'                  => 'Season 1',
				'applications_open_at'  => wp_date( 'Y-m-d', $start - 30 * DAY_IN_SECONDS ),
				'applications_close_at' => wp_date( 'Y-m-d', $start - DAY_IN_SECONDS ),
				'starts_at'             => wp_date( 'Y-m-d', $start ),
				'ends_at'               => wp_date( 'Y-m-d', $end ),
				'review_ends_at'        => wp_date( 'Y-m-d', $end + 14 * DAY_IN_SECONDS ),
			)
		);
		$this->assertIsInt( $id );
		if ( 'draft' !== $status ) {
			$this->assertTrue( Seasons::set_status( $id, $status, $this->admin ) );
		}

		return $id;
	}

	private function student(): int {
		return self::factory()->user->create(
			array(
				'role'         => Roles::STUDENT,
				'display_name' => 'Asha Rao',
			)
		);
	}

	/**
	 * An active ambassador in a season: [ambassador ID, user ID, code].
	 *
	 * @return array{0: int, 1: int, 2: string}
	 */
	private function ambassador( int $season ): array {
		$user = $this->student();
		$id   = Roster::create( $user, $season );
		$this->assertIsInt( $id );

		return array( $id, $user, Roster::get( $id )['referral_code'] );
	}

	private function submit_as( int $author ): int {
		wp_set_current_user( $author );
		$post = self::factory()->post->create(
			array(
				'post_status' => 'draft',
				'post_author' => $author,
			)
		);
		Submit::submit( $post );

		return $post;
	}

	public function test_schema_creates_the_program_tables(): void {
		global $wpdb;

		foreach ( array( 'amb_seasons', 'ambassadors', 'amb_events', 'amb_colleges', 'amb_applications', 'amb_tier_events', 'amb_certificates', 'amb_rewards', 'amb_notify' ) as $table ) {
			$name = Tables::name( $table );
			$this->assertSame( $name, $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $name ) ), $table );
		}
	}

	public function test_admin_creates_a_season_with_dates_thresholds_and_caps_then_changes_its_status(): void {
		$id = Seasons::save(
			array(
				'name'                  => 'Season 1',
				'applications_open_at'  => '2027-01-01',
				'applications_close_at' => '2027-01-14',
				'starts_at'             => '2027-01-15',
				'ends_at'               => '2027-03-31',
				'review_ends_at'        => '2027-04-14',
				'thresholds'            => array(
					'bronze' => 4,
					'silver' => 12,
					'gold'   => 25,
				),
				'caps'                  => array(
					'recommendations' => 8,
					'sessions'        => 5,
					'internships'     => 2,
				),
				'whatsapp_link'         => 'https://chat.whatsapp.com/example',
			)
		);
		$this->assertIsInt( $id );

		$season = Seasons::get( $id );
		$this->assertSame( 'draft', $season['status'] );
		$this->assertSame( 'season-1', $season['slug'] );
		$this->assertSame(
			array(
				'bronze' => 4,
				'silver' => 12,
				'gold'   => 25,
			),
			$season['thresholds']
		);
		$this->assertSame( 8, $season['caps']['recommendations'] );
		$this->assertSame( '2027-01-15', Seasons::local( $season['starts_at'] ) );
		$this->assertSame( '2027-03-31 23:59', Seasons::local( $season['ends_at'], 'Y-m-d H:i' ) );

		$fired = array();
		add_action(
			'if_amb_season_status',
			static function ( int $season_id, string $status, string $old ) use ( &$fired ): void {
				$fired[] = array( $season_id, $status, $old );
			},
			10,
			3
		);
		$this->assertTrue( Seasons::set_status( $id, 'applications_open', $this->admin ) );
		$this->assertSame( 'applications_open', Seasons::get( $id )['status'] );
		$this->assertSame( array( array( $id, 'applications_open', 'draft' ) ), $fired );
		$this->assertWPError( Seasons::set_status( $id, 'nonsense', $this->admin ) );

		$second = Seasons::save( array( 'name' => 'Season 1' ) + Seasons::get( $id ) );
		$this->assertWPError( $second, 'Dates must be Y-m-d.' );
	}

	public function test_season_dates_must_run_in_order_and_thresholds_must_rise(): void {
		$base = array(
			'name'                  => 'Season 2',
			'applications_open_at'  => '2027-07-15',
			'applications_close_at' => '2027-07-31',
			'starts_at'             => '2027-08-01',
			'ends_at'               => '2027-10-31',
			'review_ends_at'        => '2027-11-14',
		);
		$this->assertIsInt( Seasons::save( $base ) );
		$this->assertWPError( Seasons::save( array( 'ends_at' => '2027-07-01' ) + $base ) );
		$this->assertWPError(
			Seasons::save(
				array(
					'thresholds' => array(
						'bronze' => 5,
						'silver' => 5,
						'gold'   => 30,
					),
				) + $base
			)
		);
		$this->assertWPError( Seasons::save( array( 'name' => '' ) + $base ) );
	}

	public function test_a_link_logs_a_click_sets_the_cookie_and_goes_to_the_share_page(): void {
		$season              = $this->season();
		list( $id, , $code ) = $this->ambassador( $season );

		$target = Links::visit( strtoupper( $code ), 0 );

		$this->assertStringEndsWith( '/submit/', $target );
		$this->assertSame( $code, $_COOKIE[ Links::COOKIE ] );
		$this->assertSame( 1, Links::count( $id, 'click' ) );
		$this->assertStringEndsWith( '/r/a/' . $code . '/', Roster::link( $code ) );
	}

	public function test_an_ambassador_opening_their_own_link_is_not_counted(): void {
		$season                   = $this->season();
		list( $id, $user, $code ) = $this->ambassador( $season );

		Links::visit( $code, $user );

		$this->assertArrayNotHasKey( Links::COOKIE, $_COOKIE );
		$this->assertSame( 0, Links::count( $id, 'click' ) );
	}

	public function test_links_of_removed_ambassadors_and_unknown_codes_do_nothing(): void {
		$season              = $this->season();
		list( $id, , $code ) = $this->ambassador( $season );
		Roster::remove( $id, 'Spam', $this->admin );

		$this->assertStringEndsWith( '/submit/', Links::visit( $code, 0 ) );
		$this->assertStringEndsWith( '/submit/', Links::visit( 'no-such-code', 0 ) );
		$this->assertArrayNotHasKey( Links::COOKIE, $_COOKIE );
		$this->assertSame( 0, Links::count( $id, 'click' ) );
	}

	public function test_a_submission_after_clicking_stores_the_ambassador_once(): void {
		$season              = $this->season();
		list( $id, , $code ) = $this->ambassador( $season );
		$author              = $this->student();

		Links::visit( $code, 0 );
		$post = $this->submit_as( $author );

		$this->assertSame( $id, Links::referred_by( $post ) );
		$this->assertNotSame( '', get_post_meta( $post, Links::POST_AT_META, true ) );

		// A later click on someone else's link does not move an experience already submitted.
		list( $other, , $other_code ) = $this->ambassador( $season );
		Links::visit( $other_code, $author );
		Submit::submit( $post );
		$this->assertSame( $id, Links::referred_by( $post ) );

		// The last link clicked wins for the next experience.
		$next = $this->submit_as( $author );
		$this->assertSame( $other, Links::referred_by( $next ) );
	}

	public function test_a_sign_up_through_the_link_credits_every_later_submission(): void {
		$season              = $this->season();
		list( $id, , $code ) = $this->ambassador( $season );

		Links::visit( $code, 0 );
		$author = $this->student();
		$this->assertSame( $id, (int) get_user_meta( $author, Links::SIGNUP_META, true ) );
		$this->assertSame( 1, Links::count( $id, 'signup' ) );

		unset( $_COOKIE[ Links::COOKIE ] );
		$post = $this->submit_as( $author );
		$this->assertSame( $id, Links::referred_by( $post ) );
	}

	public function test_an_ambassadors_own_submissions_are_never_credited_to_them(): void {
		$season                = $this->season();
		list( , $user, $code ) = $this->ambassador( $season );

		$_COOKIE[ Links::COOKIE ] = $code;
		$post                     = $this->submit_as( $user );

		$this->assertSame( 0, Links::referred_by( $post ) );
	}

	public function test_nothing_is_credited_outside_the_active_season(): void {
		$future                   = $this->season( 'active', '+5 days', '+60 days' );
		list( , , $code )         = $this->ambassador( $future );
		$_COOKIE[ Links::COOKIE ] = $code;
		$this->assertSame( 0, Links::referred_by( $this->submit_as( $this->student() ) ), 'Before the start date.' );

		$review                   = $this->season( 'review', '-60 days', '-2 days' );
		list( , , $late )         = $this->ambassador( $review );
		$_COOKIE[ Links::COOKIE ] = $late;
		$this->assertSame( 0, Links::referred_by( $this->submit_as( $this->student() ) ), 'After the end date.' );
	}

	public function test_student_invites_keep_working_alongside_an_ambassador_link(): void {
		$season              = $this->season();
		list( $id, , $code ) = $this->ambassador( $season );

		$inviter = $this->student();
		Invites::change_credits( $inviter, 1 );
		$invite = Invites::create( $inviter );

		Links::visit( $code, 0 );
		$_COOKIE[ Invites::COOKIE ] = $invite['code'];
		$friend                     = $this->student();

		$this->assertSame( $inviter, (int) get_user_meta( $friend, Fields::PREFIX . 'referred_by_user_id', true ) );
		$this->assertSame( $id, (int) get_user_meta( $friend, Links::SIGNUP_META, true ) );

		$post = $this->submit_as( $friend );
		$this->assertSame( $inviter, (int) get_post_meta( $post, Fields::PREFIX . 'referrer_user_id', true ), 'The student referral records as before.' );
		$this->assertSame( $id, Links::referred_by( $post ), 'The ambassador gets the program credit.' );
	}

	public function test_codes_are_unique_readable_and_case_insensitive(): void {
		$season = $this->season();
		$codes  = array();
		for ( $i = 0; $i < 5; $i++ ) {
			$codes[] = $this->ambassador( $season )[2];
		}
		$this->assertCount( 5, array_unique( $codes ) );
		foreach ( $codes as $code ) {
			$this->assertMatchesRegularExpression( '/^asha-[a-z2-9]{4}$/', $code );
			$this->assertNotNull( Roster::by_code( strtoupper( $code ) ) );
		}
	}
}
