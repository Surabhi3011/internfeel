<?php
/**
 * Campus Ambassador Program, phase 2: applications, email confirmation, the college list and
 * admin decisions (docs/ambassador-program-spec.md, "Build order" phase 2).
 *
 * @package InternFeel
 */

use InternFeel\Ambassadors\Applications;
use InternFeel\Ambassadors\Colleges;
use InternFeel\Ambassadors\EmailCheck;
use InternFeel\Ambassadors\Roster;
use InternFeel\Ambassadors\Seasons;
use InternFeel\Ambassadors\Tables;
use InternFeel\Auth\Roles;
use InternFeel\Fields\Fields;
use InternFeel\Notify\Notify;
use InternFeel\Schema;

/**
 * @covers \InternFeel\Ambassadors\Applications
 * @covers \InternFeel\Ambassadors\EmailCheck
 * @covers \InternFeel\Ambassadors\Colleges
 * @covers \InternFeel\Ambassadors\Notices
 */
class AmbassadorsApplicationsTest extends WP_UnitTestCase {

	private int $admin;

	public function set_up(): void {
		parent::set_up();
		if ( ! registered_meta_key_exists( 'post', '_if_paid', 'post' ) ) {
			Fields::register_meta();
		}
		update_option( Schema::OPTION, 0 );
		Schema::upgrade();
		$this->admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
	}

	/**
	 * A season with the given status and start date (days from today).
	 */
	private function season( string $status, int $start_days = 20 ): int {
		$start = time() + $start_days * DAY_IN_SECONDS;
		$id    = Seasons::save(
			array(
				'name'                  => 'Season ' . $start_days,
				'applications_open_at'  => wp_date( 'Y-m-d', $start - 15 * DAY_IN_SECONDS ),
				'applications_close_at' => wp_date( 'Y-m-d', $start - DAY_IN_SECONDS ),
				'starts_at'             => wp_date( 'Y-m-d', $start ),
				'ends_at'               => wp_date( 'Y-m-d', $start + 70 * DAY_IN_SECONDS ),
				'review_ends_at'        => wp_date( 'Y-m-d', $start + 84 * DAY_IN_SECONDS ),
			)
		);
		Seasons::set_status( $id, $status, $this->admin );

		return $id;
	}

	private function verified_student(): int {
		$user = self::factory()->user->create(
			array(
				'role'       => Roles::STUDENT,
				'user_email' => 'student' . wp_rand() . '@example.com',
			)
		);
		update_user_meta( $user, EmailCheck::VERIFIED_META, get_userdata( $user )->user_email );

		return $user;
	}

	/**
	 * A complete, valid form.
	 *
	 * @return array<string, string>
	 */
	private function form( array $changes = array() ): array {
		return array_merge(
			array(
				'full_name'       => 'Asha Rao',
				'whatsapp'        => '+91 98765 43210',
				'college'         => 'IIT Bombay',
				'city'            => 'Mumbai',
				'course'          => 'B.Tech CSE',
				'year_of_study'   => '3',
				'graduation_year' => (string) ( (int) wp_date( 'Y' ) + 1 ),
				'linkedin_url'    => 'https://www.linkedin.com/in/asha-example',
				'instagram'       => '@asha.rao',
				'has_interned'    => 'no',
				'reach'           => '11-30',
				'why'             => str_repeat( 'I want juniors to know what internships are really like. ', 2 ),
				'how'             => 'Class groups, the coding club and seniors in my hostel.',
				'agree'           => '1',
			),
			$changes
		);
	}

	private function notices( int $user ): array {
		return array_column( Notify::all( $user ), 'message' );
	}

	public function test_a_student_applies_once_while_applications_are_open(): void {
		$season = $this->season( 'applications_open' );
		$user   = $this->verified_student();

		$id = Applications::apply( $user, $this->form() );
		$this->assertIsInt( $id );

		$application = Applications::get( $id );
		$this->assertSame( 'pending', $application['status'] );
		$this->assertSame( $season, $application['season_id'] );
		$this->assertSame( '+919876543210', $application['whatsapp'] );
		$this->assertSame( 'asha.rao', $application['instagram'] );
		$this->assertSame( get_userdata( $user )->user_email, $application['email'] );
		$this->assertStringContainsString( 'We got your InternFeel Ambassador application', $this->notices( $user )[0] );

		$again = Applications::apply( $user, $this->form() );
		$this->assertWPError( $again );
		$this->assertSame( 'if_amb_applied', $again->get_error_code() );
	}

	public function test_applications_are_refused_when_closed_or_the_email_is_not_confirmed(): void {
		$this->season( 'active', -5 );
		$this->assertSame( 'if_amb_closed', Applications::apply( $this->verified_student(), $this->form() )->get_error_code() );

		$this->season( 'applications_open', 40 );
		$unverified = self::factory()->user->create( array( 'role' => Roles::STUDENT ) );
		$this->assertSame( 'if_amb_email', Applications::apply( $unverified, $this->form() )->get_error_code() );
	}

	public function test_every_field_is_checked(): void {
		$this->season( 'applications_open' );
		$cases = array(
			'whatsapp'        => array( 'whatsapp' => '12345' ),
			'linkedin_url'    => array( 'linkedin_url' => 'https://example.com/me' ),
			'why'             => array( 'why' => 'Too short.' ),
			'how'             => array( 'how' => '' ),
			'year_of_study'   => array( 'year_of_study' => '9' ),
			'graduation_year' => array( 'graduation_year' => '1999' ),
			'reach'           => array( 'reach' => 'lots' ),
			'has_interned'    => array( 'has_interned' => '' ),
			'instagram'       => array( 'instagram' => 'not a handle' ),
			'agree'           => array( 'agree' => '' ),
			'full_name'       => array( 'full_name' => '' ),
			'college'         => array( 'college' => '' ),
		);
		foreach ( $cases as $field => $change ) {
			$error = Applications::validate( $this->form( $change ) );
			$this->assertWPError( $error, $field );
			$this->assertSame( $field, $error->get_error_data()['field'] ?? '', $field );
		}
	}

	public function test_a_listed_college_is_matched_and_others_become_suggestions(): void {
		$listed = Colleges::add( 'IIT Bombay', 'Mumbai' );

		$row = Applications::validate( $this->form( array( 'college' => 'IIT Bombay, Mumbai' ) ) );
		$this->assertSame( $listed, $row['college_id'] );
		$this->assertSame( '', $row['college_other'] );

		$row = Applications::validate( $this->form( array( 'college' => 'IITB' ) ) );
		$this->assertNotSame( $listed, $row['college_id'] );
		$this->assertSame( 'suggested', Colleges::get( $row['college_id'] )['status'] );
		$this->assertSame( 'IITB', $row['college_other'] );

		$this->assertTrue( Colleges::merge( $row['college_id'], $listed ) );
		$this->assertSame( $listed, Colleges::resolve( $row['college_id'] ) );
		$this->assertSame( 'IIT Bombay, Mumbai', Colleges::label( $row['college_id'] ) );
	}

	public function test_approving_creates_an_ambassador_with_a_code_and_a_welcome_notification(): void {
		$season = $this->season( 'applications_open' );
		$user   = $this->verified_student();
		$id     = Applications::apply( $user, $this->form() );

		$this->assertIsString( Applications::decide( $id, 'approve', $this->admin, 'Strong reach' ) );

		$ambassador = Roster::for_user( $user, $season );
		$this->assertNotNull( $ambassador );
		$this->assertSame( 'active', $ambassador['status'] );
		$this->assertSame( $id, $ambassador['application_id'] );
		$this->assertMatchesRegularExpression( '/^asha-[a-z2-9]{4}$/', $ambassador['referral_code'] );
		$this->assertSame( 'approved', Applications::get( $id )['status'] );
		$this->assertStringContainsString( '/r/a/' . $ambassador['referral_code'] . '/', $this->notices( $user )[0] );

		$this->assertWPError( Applications::decide( $id, 'reject', $this->admin ), 'An approved application stays approved.' );
	}

	public function test_rejecting_and_waitlisting_notify_without_creating_an_ambassador(): void {
		$season = $this->season( 'applications_open' );
		$first  = $this->verified_student();
		$second = $this->verified_student();
		$a      = Applications::apply( $first, $this->form() );
		$b      = Applications::apply( $second, $this->form() );

		Applications::decide( $a, 'reject', $this->admin );
		Applications::decide( $b, 'waitlist', $this->admin );

		$this->assertNull( Roster::for_user( $first, $season ) );
		$this->assertNull( Roster::for_user( $second, $season ) );
		$this->assertStringContainsString( 'apply again next season', $this->notices( $first )[0] );
		$this->assertStringContainsString( 'waitlist', $this->notices( $second )[0] );

		// A waitlisted applicant can still be approved later.
		Applications::decide( $b, 'approve', $this->admin );
		$this->assertNotNull( Roster::for_user( $second, $season ) );
	}

	public function test_last_seasons_campus_lead_is_approved_at_once_as_senior(): void {
		global $wpdb;

		$old  = $this->season( 'closed', -200 );
		$user = $this->verified_student();
		$lead = Roster::create( $user, $old );
		$wpdb->insert(
			Tables::name( 'amb_rewards' ),
			array(
				'ambassador_id' => $lead,
				'season_id'     => $old,
				'reward_type'   => 'campus_lead',
				'status'        => 'fulfilled',
				'created_at'    => current_time( 'mysql', true ),
			)
		);

		$new = $this->season( 'applications_open', 30 );
		$id  = Applications::apply( $user, $this->form() );

		$this->assertSame( 'approved', Applications::get( $id )['status'] );
		$this->assertTrue( Roster::for_user( $user, $new )['is_senior'] );
	}

	public function test_the_email_link_confirms_the_address_once(): void {
		$user = self::factory()->user->create(
			array(
				'role'       => Roles::STUDENT,
				'user_email' => 'confirm.me@example.com',
			)
		);
		reset_phpmailer_instance();

		$link = EmailCheck::send( $user );
		$this->assertIsString( $link );
		$mail = tests_retrieve_phpmailer_instance()->get_sent();
		$this->assertSame( 'confirm.me@example.com', $mail->to[0][0] );
		$this->assertStringContainsString( $link, $mail->body );

		parse_str( (string) wp_parse_url( $link, PHP_URL_QUERY ), $query );
		$this->assertFalse( EmailCheck::confirm( $user, 'wrong-token' ) );
		$this->assertFalse( EmailCheck::is_verified( $user ) );
		$this->assertTrue( EmailCheck::confirm( $user, $query[ EmailCheck::QUERY_ARG ] ) );
		$this->assertTrue( EmailCheck::is_verified( $user ) );
		$this->assertFalse( EmailCheck::confirm( $user, $query[ EmailCheck::QUERY_ARG ] ), 'Single use.' );

		// Changing the email address needs a new confirmation.
		wp_update_user(
			array(
				'ID'         => $user,
				'user_email' => 'new.address@example.com',
			)
		);
		$this->assertFalse( EmailCheck::is_verified( $user ) );
	}

	public function test_the_application_routes_need_a_signed_in_student(): void {
		$this->season( 'applications_open' );
		$request = new WP_REST_Request( 'POST', '/internfeel/v1/ambassadors/apply' );
		$request->set_body_params( $this->form() );
		$this->assertSame( 401, rest_do_request( $request )->get_status() );

		wp_set_current_user( $this->verified_student() );
		$this->assertSame( 201, rest_do_request( $request )->get_status() );
	}
}
