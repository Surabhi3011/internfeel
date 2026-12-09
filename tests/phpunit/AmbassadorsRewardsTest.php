<?php
/**
 * Campus Ambassador Program, phase 5: the public leaderboard, the season-end job and the rewards
 * queue (docs/ambassador-program-spec.md, "Build order" phase 5).
 *
 * @package InternFeel
 */

use InternFeel\Ambassadors\Colleges;
use InternFeel\Ambassadors\Leaderboard;
use InternFeel\Ambassadors\Links;
use InternFeel\Ambassadors\Rewards;
use InternFeel\Ambassadors\RewardsScreen;
use InternFeel\Ambassadors\Roster;
use InternFeel\Ambassadors\SeasonEnd;
use InternFeel\Ambassadors\Seasons;
use InternFeel\Auth\Roles;
use InternFeel\Fields\Fields;
use InternFeel\Moderation\Decisions;
use InternFeel\Schema;

/**
 * @covers \InternFeel\Ambassadors\Leaderboard
 * @covers \InternFeel\Ambassadors\SeasonEnd
 * @covers \InternFeel\Ambassadors\Rewards
 * @covers \InternFeel\Ambassadors\RewardsScreen
 */
class AmbassadorsRewardsTest extends WP_UnitTestCase {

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
				'thresholds'            => array(
					'bronze' => 1,
					'silver' => 2,
					'gold'   => 3,
				),
				'caps'                  => array(
					'recommendations' => 10,
					'sessions'        => 1,
					'internships'     => 2,
				),
			)
		);
		Seasons::set_status( $this->season, 'active', $this->admin );
		wp_set_current_user( $this->admin );
	}

	private function ambassador( int $college ): int {
		return Roster::create( self::factory()->user->create( array( 'role' => Roles::STUDENT ) ), $this->season, $college );
	}

	/**
	 * Give an ambassador this many approved (published and verified) referrals.
	 */
	private function approved( int $ambassador, int $count ): int {
		$post = 0;
		for ( $i = 0; $i < $count; $i++ ) {
			$post = self::factory()->post->create(
				array(
					'post_status' => 'pending',
					'post_author' => self::factory()->user->create( array( 'role' => Roles::STUDENT ) ),
				)
			);
			update_post_meta( $post, Links::POST_META, $ambassador );
			update_post_meta( $post, '_if_verification_status', 'pending' );
			Decisions::apply( 'approve', $post, $this->admin );
			Decisions::apply( 'verify', $post, $this->admin );
		}

		return $post;
	}

	private function rewards( int $ambassador, string $type ): array {
		return array_values( array_filter( Rewards::for_ambassador( $ambassador ), static fn( array $r ): bool => $type === $r['reward_type'] ) );
	}

	public function test_the_public_leaderboard_respects_the_opt_out_but_the_college_still_counts(): void {
		$college = Colleges::add( 'Northwind College', 'Pune' );
		$shown   = $this->ambassador( $college );
		$hidden  = $this->ambassador( $college );
		$this->approved( $shown, 1 );
		$this->approved( $hidden, 2 );
		Roster::update( $hidden, array( 'leaderboard_opt_out' => 1 ) );

		$this->assertSame( array( $shown ), array_column( Leaderboard::public_rows( $this->season ), 'ambassador_id' ) );
		$this->assertSame( array( $hidden, $shown ), array_column( Leaderboard::standings( $this->season ), 'ambassador_id' ), 'Still ranked internally.' );
		$this->assertSame( 3, Leaderboard::colleges( $this->season )[0]['approved'] );
	}

	public function test_the_season_end_job_proposes_campus_leads_the_top_three_and_the_top_college(): void {
		$north = Colleges::add( 'Northwind College', 'Pune' );
		$south = Colleges::add( 'Southbank College', 'Chennai' );
		$a     = $this->ambassador( $north ); // 4 approved: Campus Lead of Northwind, rank 1.
		$b     = $this->ambassador( $north ); // 3: second at Northwind, so not Campus Lead.
		$c     = $this->ambassador( $south ); // 3: Campus Lead of Southbank, but the sessions cap is 1.
		$d     = $this->ambassador( $south ); // 1: below Gold.
		$this->approved( $a, 4 );
		$this->approved( $b, 3 );
		$this->approved( $c, 3 );
		$this->approved( $d, 1 );
		Roster::update( $b, array( 'last_credit_at' => '2027-01-01 00:00:00' ) );
		Roster::update( $c, array( 'last_credit_at' => '2027-01-02 00:00:00' ) );

		Seasons::set_status( $this->season, 'review', $this->admin );

		$this->assertSame( 'pending', $this->rewards( $a, 'campus_lead' )[0]['status'] );
		$this->assertSame( 'pending', $this->rewards( $c, 'campus_lead' )[0]['status'] );
		$this->assertSame( array(), $this->rewards( $b, 'campus_lead' ) );
		$this->assertSame( array(), $this->rewards( $d, 'campus_lead' ) );
		$this->assertSame( 'pending', $this->rewards( $a, 'career_session' )[0]['status'] );
		$this->assertSame( 'skipped', $this->rewards( $c, 'career_session' )[0]['status'], 'Beyond the sessions cap, in rank order.' );

		// Top 3: a, then b (equal with c, but earlier), then c. The internships cap is 2.
		$this->assertSame( 'pending', $this->rewards( $a, 'intern_offer' )[0]['status'] );
		$this->assertSame( 'pending', $this->rewards( $b, 'intern_offer' )[0]['status'] );
		$this->assertSame( 'skipped', $this->rewards( $c, 'intern_offer' )[0]['status'] );

		$top = array_values( array_filter( Rewards::for_season( $this->season, 'pending' ), static fn( array $r ): bool => 'top_college' === $r['reward_type'] ) );
		$this->assertCount( 1, $top );
		$this->assertSame( (string) $north, $top[0]['subject'] );

		// Closing runs it again without duplicates.
		$before = count( Rewards::for_season( $this->season, 'pending' ) );
		Seasons::set_status( $this->season, 'closed', $this->admin );
		$this->assertSame( $before, count( Rewards::for_season( $this->season, 'pending' ) ) );
	}

	public function test_the_leaderboard_is_frozen_in_review(): void {
		$a = $this->ambassador( 0 );
		$this->approved( $a, 1 );
		Seasons::set_status( $this->season, 'review', $this->admin );

		$this->approved( $a, 1 );
		$this->assertSame( 2, Roster::get( $a )['approved_count'], 'Approvals in the review window still count.' );
		$this->assertSame( 1, Leaderboard::standings( $this->season )[0]['approved'], 'The public standings are frozen.' );

		Seasons::set_status( $this->season, 'closed', $this->admin );
		$this->assertSame( 2, Leaderboard::standings( $this->season )[0]['approved'], 'Closing takes the final snapshot.' );
	}

	public function test_fulfilling_beyond_a_cap_is_refused(): void {
		$a = $this->ambassador( 0 );
		$b = $this->ambassador( 0 );
		$x = Rewards::add( $a, $this->season, 'intern_offer' );
		$y = Rewards::add( $b, $this->season, 'intern_offer' );
		$this->assertSame( 0, Rewards::remaining( $this->season, 'intern_offer' ) );

		// The admin lowers the cap after both were proposed.
		$season         = Seasons::get( $this->season );
		$season['caps'] = array( 'internships' => 1 ) + $season['caps'];
		foreach ( array_keys( Seasons::DATES ) as $field ) {
			$season[ $field ] = Seasons::local( $season[ $field ] );
		}
		$this->assertSame( $this->season, Seasons::save( $season, $this->season ) );

		$this->assertTrue( Rewards::decide( $x, 'fulfilled' ) );
		$refused = Rewards::decide( $y, 'fulfilled' );
		$this->assertWPError( $refused );
		$this->assertSame( 'if_reward_cap', $refused->get_error_code() );
		$this->assertTrue( Rewards::decide( $y, 'skipped', 'Cap used' ) );
		$this->assertSame( 1, Rewards::used( $this->season, 'intern_offer' ) );
	}

	public function test_monthly_awards_need_an_approved_referred_experience(): void {
		$a    = $this->ambassador( 0 );
		$post = $this->approved( $a, 1 );

		$this->assertIsString(
			RewardsScreen::award(
				array(
					'type'      => 'best_experience',
					'season_id' => $this->season,
					'post_id'   => $post,
					'month'     => '2027-02',
				),
				$this->admin
			)
		);
		$this->assertSame( '2027-02:' . $post, $this->rewards( $a, 'best_experience' )[0]['subject'] );
		$this->assertSame( 'fulfilled', $this->rewards( $a, 'best_experience' )[0]['status'] );

		$other = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		$this->assertWPError(
			RewardsScreen::award(
				array(
					'type'      => 'best_experience',
					'season_id' => $this->season,
					'post_id'   => $other,
					'month'     => '2027-02',
				),
				$this->admin
			)
		);

		$this->assertIsString(
			RewardsScreen::award(
				array(
					'type'          => 'ambassador_of_month',
					'season_id'     => $this->season,
					'ambassador_id' => $a,
					'month'         => '2027-02',
				),
				$this->admin
			)
		);
		$this->assertSame( '2027-02', $this->rewards( $a, 'ambassador_of_month' )[0]['subject'] );
	}

	public function test_season_end_runs_from_the_status_hook(): void {
		$this->assertNotFalse( has_action( 'if_amb_season_status', array( SeasonEnd::class, 'on_status' ) ) );
	}
}
