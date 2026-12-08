<?php
/**
 * Campus Ambassador Program, phase 3: credit on published and verified, the tier check, ambassador
 * certificates and the verify page, the badge, reason categories and fraud
 * (docs/ambassador-program-spec.md, "Build order" phase 3).
 *
 * @package InternFeel
 */

use InternFeel\Ambassadors\AmbassadorCertificates;
use InternFeel\Ambassadors\Badge;
use InternFeel\Ambassadors\Credit;
use InternFeel\Ambassadors\FraudBox;
use InternFeel\Ambassadors\Links;
use InternFeel\Ambassadors\Rewards;
use InternFeel\Ambassadors\Roster;
use InternFeel\Ambassadors\Seasons;
use InternFeel\Ambassadors\Tiers;
use InternFeel\Auth\Roles;
use InternFeel\Fields\Fields;
use InternFeel\Moderation\Decisions;
use InternFeel\Notify\Notify;
use InternFeel\Schema;

/**
 * @covers \InternFeel\Ambassadors\Credit
 * @covers \InternFeel\Ambassadors\Tiers
 * @covers \InternFeel\Ambassadors\AmbassadorCertificates
 * @covers \InternFeel\Ambassadors\Rewards
 * @covers \InternFeel\Ambassadors\Badge
 * @covers \InternFeel\Ambassadors\FraudBox
 */
class AmbassadorsTiersTest extends WP_UnitTestCase {

	private int $admin;
	private int $season;
	private int $ambassador;
	private int $user;

	public function set_up(): void {
		parent::set_up();
		if ( ! registered_meta_key_exists( 'post', '_if_paid', 'post' ) ) {
			Fields::register_meta();
		}
		update_option( Schema::OPTION, 0 );
		Schema::upgrade();
		$this->admin  = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$this->season = $this->season( array( 'bronze' => 2, 'silver' => 3, 'gold' => 4 ), array( 'recommendations' => 1 ) );
		$this->user   = self::factory()->user->create(
			array(
				'role'         => Roles::STUDENT,
				'display_name' => 'Asha Rao',
			)
		);
		$this->ambassador = Roster::create( $this->user, $this->season );
		wp_set_current_user( $this->admin );
	}

	private function season( array $thresholds, array $caps = array() ): int {
		$id = Seasons::save(
			array(
				'name'                  => 'Season 1',
				'applications_open_at'  => wp_date( 'Y-m-d', strtotime( '-40 days' ) ),
				'applications_close_at' => wp_date( 'Y-m-d', strtotime( '-11 days' ) ),
				'starts_at'             => wp_date( 'Y-m-d', strtotime( '-10 days' ) ),
				'ends_at'               => wp_date( 'Y-m-d', strtotime( '+60 days' ) ),
				'review_ends_at'        => wp_date( 'Y-m-d', strtotime( '+74 days' ) ),
				'thresholds'            => $thresholds,
				'caps'                  => $caps + Seasons::DEFAULT_CAPS,
			)
		);
		Seasons::set_status( $id, 'active', 0 );

		return $id;
	}

	/**
	 * A pending experience referred by the ambassador, with proof waiting.
	 */
	private function referred( int $ambassador = 0 ): int {
		$author = self::factory()->user->create( array( 'role' => Roles::STUDENT ) );
		$post   = self::factory()->post->create(
			array(
				'post_status' => 'pending',
				'post_author' => $author,
			)
		);
		update_post_meta( $post, Links::POST_META, $ambassador > 0 ? $ambassador : $this->ambassador );
		update_post_meta( $post, '_if_verification_status', 'pending' );

		return $post;
	}

	/**
	 * Publish and verify an experience through the moderation decisions.
	 */
	private function approve( int $post ): void {
		Decisions::apply( 'approve', $post, $this->admin );
		Decisions::apply( 'verify', $post, $this->admin );
	}

	private function approved_count(): int {
		return Roster::get( $this->ambassador )['approved_count'];
	}

	public function test_a_referred_experience_counts_once_when_published_and_verified(): void {
		$post = $this->referred();

		Decisions::apply( 'approve', $post, $this->admin );
		$this->assertSame( 0, $this->approved_count(), 'Published but not verified yet.' );

		Decisions::apply( 'verify', $post, $this->admin );
		$this->assertSame( 1, $this->approved_count() );

		Decisions::maybe_count_verified( $post );
		Credit::credit( $post );
		$this->assertSame( 1, $this->approved_count(), 'Counted once.' );
		$this->assertStringContainsString( 'first referred experience is live', Notify::all( $this->user )[0]['message'] );
	}

	public function test_rejecting_a_referred_experience_does_nothing_but_record_the_category(): void {
		$post = $this->referred();
		Decisions::apply( 'reject', $post, $this->admin, 'The offer letter is unreadable.', '', '', 'proof_unclear' );

		$this->assertSame( 0, $this->approved_count() );
		$this->assertSame( 'proof_unclear', get_post_meta( $post, Decisions::CATEGORY_META, true ) );
		$this->assertSame( 'not_approved', Credit::referrals( $this->ambassador )[0]['status'] );
		$this->assertSame( 'proof_unclear', Credit::referrals( $this->ambassador )[0]['category'] );

		$other = $this->referred();
		Decisions::apply( 'reject', $other, $this->admin, 'A note' );
		$this->assertSame( 'other', get_post_meta( $other, Decisions::CATEGORY_META, true ), 'No category given: Other.' );
	}

	public function test_each_tier_issues_its_certificate_rewards_and_notification_exactly_once(): void {
		$this->approve( $this->referred() );
		$this->assertSame( 'none', Roster::get( $this->ambassador )['current_tier'] );

		$this->approve( $this->referred() );
		$this->assertSame( 'bronze', Roster::get( $this->ambassador )['current_tier'] );
		$bronze = Tiers::reached( $this->ambassador )['bronze'];
		$this->assertMatchesRegularExpression( AmbassadorCertificates::PATTERN, $bronze );

		$this->approve( $this->referred() );
		$silver = Tiers::reached( $this->ambassador )['silver'];
		$this->assertSame( $silver, AmbassadorCertificates::get( $bronze )['replaced_by'], 'Each new tier replaces the previous certificate.' );

		$this->approve( $this->referred() );
		$this->assertSame( 'gold', Roster::get( $this->ambassador )['current_tier'] );

		// Re-running the check changes nothing.
		Tiers::check( $this->ambassador );
		Tiers::check( $this->ambassador );
		$this->assertCount( 3, AmbassadorCertificates::for_ambassador( $this->ambassador ) );
		$this->assertCount( 3, Tiers::reached( $this->ambassador ) );

		$types = array_column( Rewards::for_ambassador( $this->ambassador ), 'reward_type' );
		sort( $types );
		$this->assertSame( array( 'badge', 'certificate', 'linkedin_recommendation', 'live_sessions', 'spotlight_post', 'wall_of_fame' ), $types );

		$tier_notes = array_filter( array_column( Notify::all( $this->user ), 'message' ), static fn( string $m ): bool => str_contains( $m, 'You’re now a' ) );
		$this->assertCount( 3, $tier_notes );
	}

	public function test_gold_rewards_beyond_the_cap_are_skipped(): void {
		$other = Roster::create( self::factory()->user->create( array( 'role' => Roles::STUDENT ) ), $this->season );
		for ( $i = 0; $i < 4; $i++ ) {
			$this->approve( $this->referred() );
			$this->approve( $this->referred( $other ) );
		}

		$first  = Rewards::find( $this->ambassador, $this->season, 'linkedin_recommendation' );
		$second = array_values( array_filter( Rewards::for_ambassador( $other ), static fn( array $r ): bool => 'linkedin_recommendation' === $r['reward_type'] ) )[0];
		$this->assertSame( 'pending', $first['status'] );
		$this->assertSame( 'skipped', $second['status'], 'The cap is 1 this season.' );
		$this->assertSame( 0, Rewards::remaining( $this->season, 'linkedin_recommendation' ) );
	}

	public function test_the_verify_status_shows_valid_replaced_and_revoked(): void {
		$this->approve( $this->referred() );
		$this->approve( $this->referred() );
		$id     = Tiers::reached( $this->ambassador )['bronze'];
		$status = AmbassadorCertificates::status( strtolower( $id ) );

		$this->assertSame( 'valid', $status['state'] );
		$this->assertSame( 'Asha Rao', $status['name'] );
		$this->assertSame( 'Bronze Ambassador', $status['tier'] );
		$this->assertSame( 'Season 1', $status['season'] );

		AmbassadorCertificates::revoke( $id, 'Test' );
		$this->assertSame( 'revoked', AmbassadorCertificates::status( $id )['state'] );
		$this->assertSame( 'not_found', AmbassadorCertificates::status( 'IF-AMB-S1-AAAAAAAA' )['state'] );
		$this->assertSame( 'not_found', AmbassadorCertificates::status( 'IF-2026-00001' )['state'] );
	}

	public function test_certificate_ids_are_random_not_sequential(): void {
		$ids = array();
		for ( $i = 0; $i < 20; $i++ ) {
			$ids[] = AmbassadorCertificates::issue( $this->ambassador, 'bronze' );
		}
		$this->assertCount( 20, array_unique( $ids ) );
		foreach ( $ids as $id ) {
			$this->assertMatchesRegularExpression( '/^IF-AMB-S' . $this->season . '-[A-Z2-9]{8}$/', $id );
		}
	}

	public function test_fraud_removal_takes_the_credit_back_and_drops_a_tier(): void {
		$posts = array( $this->referred(), $this->referred(), $this->referred() );
		foreach ( $posts as $post ) {
			$this->approve( $post );
		}
		$bronze = Tiers::reached( $this->ambassador )['bronze'];
		$silver = Tiers::reached( $this->ambassador )['silver'];
		$this->assertSame( 'silver', Roster::get( $this->ambassador )['current_tier'] );

		$this->assertTrue( FraudBox::remove( $posts[0], $this->admin ) );

		$row = Roster::get( $this->ambassador );
		$this->assertSame( 2, $row['approved_count'] );
		$this->assertSame( 'bronze', $row['current_tier'] );
		$this->assertTrue( $row['flagged'], 'Fraud flags the ambassador.' );
		$this->assertSame( 'revoked', AmbassadorCertificates::status( $silver )['state'] );
		$this->assertSame( $bronze, AmbassadorCertificates::current( $this->ambassador )['id'], 'Bronze is current again.' );
		$this->assertSame( 'removed', get_post_status( $posts[0] ) );
		$this->assertStringContainsString( 'dropped below Silver Ambassador', Notify::all( $this->admin )[0]['message'] );

		// Reaching Silver again issues a new certificate.
		$this->approve( $this->referred() );
		$this->assertNotSame( $silver, Tiers::reached( $this->ambassador )['silver'] );
	}

	public function test_rejecting_for_fraud_flags_the_referring_ambassador(): void {
		$post = $this->referred();
		Decisions::apply( 'reject', $post, $this->admin, 'Forged offer letter.', '', '', 'fraud' );

		$this->assertTrue( Roster::get( $this->ambassador )['flagged'] );
	}

	public function test_removing_an_ambassador_revokes_their_certificates_and_badge(): void {
		$this->approve( $this->referred() );
		$this->approve( $this->referred() );
		$badge = Badge::for_user( $this->user );
		$this->assertSame( 'Verified Ambassador – Season 1', $badge['label'] );
		$this->assertStringContainsString( '/verify/IF-AMB-', $badge['url'] );

		Roster::remove( $this->ambassador, 'Fake accounts', $this->admin );

		$this->assertNull( AmbassadorCertificates::current( $this->ambassador ) );
		$this->assertNull( Badge::for_user( $this->user ) );
		$this->assertStringContainsString( 'Fake accounts', Notify::all( $this->user )[0]['message'] );
	}

	public function test_no_credit_once_the_season_is_closed(): void {
		Seasons::set_status( $this->season, 'closed', $this->admin );
		$this->approve( $this->referred() );

		$this->assertSame( 0, $this->approved_count() );
	}

	public function test_credit_in_the_review_window_still_counts(): void {
		$post = $this->referred();
		Seasons::set_status( $this->season, 'review', $this->admin );
		$this->approve( $post );

		$this->assertSame( 1, $this->approved_count() );
	}

	public function test_the_ambassadors_own_or_unreferred_experiences_never_count(): void {
		$own = self::factory()->post->create(
			array(
				'post_status' => 'pending',
				'post_author' => $this->user,
			)
		);
		update_post_meta( $own, Links::POST_META, 0 );
		update_post_meta( $own, '_if_verification_status', 'pending' );
		$this->approve( $own );

		$this->assertSame( 0, $this->approved_count() );
	}

	public function test_the_ambassador_certificate_renders_as_a_pdf(): void {
		$this->approve( $this->referred() );
		$this->approve( $this->referred() );
		$id = Tiers::reached( $this->ambassador )['bronze'];

		$path = AmbassadorCertificates::file( $id );
		$this->assertIsString( $path, is_wp_error( $path ) ? $path->get_error_message() : '' );
		$this->assertStringStartsWith( '%PDF-', (string) file_get_contents( $path ) );

		AmbassadorCertificates::revoke( $id, 'Test' );
		$this->assertWPError( AmbassadorCertificates::file( $id ), 'A revoked certificate cannot be downloaded.' );
	}
}
