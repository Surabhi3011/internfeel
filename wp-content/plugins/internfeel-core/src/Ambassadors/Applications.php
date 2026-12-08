<?php
/**
 * Ambassador applications (spec "Application form"): one per student per season, accepted only
 * while the season's applications are open, then approved, rejected or waitlisted by an admin.
 *
 * @package InternFeel
 */

declare(strict_types=1);

namespace InternFeel\Ambassadors;

use InternFeel\Moderation\Log;
use InternFeel\Support\Rest;

defined( 'ABSPATH' ) || exit;

/**
 * Reads, validates and decides rows in {prefix}if_amb_applications.
 *
 * @phpstan-type Application array{id: int, user_id: int, season_id: int, full_name: string, email: string, whatsapp: string, college_id: int, college_other: string, city: string, course: string, year_of_study: string, graduation_year: int, linkedin_url: string, instagram: string, has_interned: bool, reach: string, why: string, how: string, status: string, admin_note: string, reviewed_by: int, reviewed_at: string, created_at: string}
 */
final class Applications {

	public const STATUSES  = array( 'pending', 'approved', 'rejected', 'waitlisted' );
	public const DECISIONS = array(
		'approve'  => 'approved',
		'reject'   => 'rejected',
		'waitlist' => 'waitlisted',
	);

	/**
	 * Year-of-study choices. PHP turns the numeric keys into integers.
	 *
	 * @return array<int|string, string>
	 */
	public static function years(): array {
		return array(
			'1'   => __( '1st year', 'internfeel' ),
			'2'   => __( '2nd year', 'internfeel' ),
			'3'   => __( '3rd year', 'internfeel' ),
			'4'   => __( '4th year', 'internfeel' ),
			'5'   => __( '5th year', 'internfeel' ),
			'pg1' => __( 'PG 1st year', 'internfeel' ),
			'pg2' => __( 'PG 2nd year', 'internfeel' ),
		);
	}

	/**
	 * Reach choices.
	 *
	 * @return array<string, string>
	 */
	public static function reaches(): array {
		return array(
			'0-10'  => '0–10',
			'11-30' => '11–30',
			'31-60' => '31–60',
			'60+'   => '60+',
		);
	}

	/**
	 * Apply for the season taking applications. Campus Leads of the previous season are approved at
	 * once as Senior Ambassadors.
	 *
	 * @param int                  $user_id Student.
	 * @param array<string, mixed> $input   Form fields.
	 * @return int|\WP_Error Application ID.
	 */
	public static function apply( int $user_id, array $input ): int|\WP_Error {
		global $wpdb;

		$user   = get_userdata( $user_id );
		$season = Seasons::current();
		if ( ! $user instanceof \WP_User ) {
			return Rest::error( 'if_not_logged_in', __( 'Please log in first.', 'internfeel' ), 401 );
		}
		if ( null === $season || ! Seasons::accepts_applications( $season ) ) {
			return Rest::error( 'if_amb_closed', __( 'Applications are closed right now.', 'internfeel' ), 403 );
		}
		if ( ! EmailCheck::is_verified( $user_id ) ) {
			return Rest::error( 'if_amb_email', __( 'Confirm your email address first.', 'internfeel' ), 403 );
		}
		if ( null !== self::for_user( $user_id, $season['id'] ) ) {
			return Rest::error( 'if_amb_applied', __( 'You have already applied this season.', 'internfeel' ), 409 );
		}

		$row = self::validate( $input );
		if ( is_wp_error( $row ) ) {
			return $row;
		}

		$row    += array(
			'user_id'    => $user_id,
			'season_id'  => $season['id'],
			'email'      => $user->user_email,
			'status'     => 'pending',
			'created_at' => current_time( 'mysql', true ),
		);
		$written = $wpdb->insert( Tables::name( 'amb_applications' ), $row ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the program's own table.
		if ( false === $written ) {
			return Rest::error( 'if_amb_applied', __( 'You have already applied this season.', 'internfeel' ), 409 );
		}
		$id = (int) $wpdb->insert_id;

		/**
		 * An application was received.
		 *
		 * @param int $id Application ID.
		 */
		do_action( 'if_amb_application_received', $id );

		if ( self::was_campus_lead( $user_id, $season['id'] ) ) {
			self::decide( $id, 'approve', 0, __( 'Senior Ambassador: Campus Lead last season.', 'internfeel' ), true );
		}

		return $id;
	}

	/**
	 * Check and clean the form. Returns the columns to store.
	 *
	 * @param array<string, mixed> $input Form fields.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function validate( array $input ): array|\WP_Error {
		$text = static fn( string $key, int $max ): string => mb_substr( trim( sanitize_text_field( (string) ( $input[ $key ] ?? '' ) ) ), 0, $max );
		$long = static fn( string $key ): string => trim( sanitize_textarea_field( (string) ( $input[ $key ] ?? '' ) ) );

		$required = array(
			'full_name' => array( $text( 'full_name', 120 ), __( 'Enter your full name.', 'internfeel' ) ),
			'college'   => array( $text( 'college', 200 ), __( 'Choose or type your college.', 'internfeel' ) ),
			'city'      => array( $text( 'city', 100 ), __( 'Enter your city.', 'internfeel' ) ),
			'course'    => array( $text( 'course', 100 ), __( 'Enter your course or degree.', 'internfeel' ) ),
		);
		foreach ( $required as $field => $pair ) {
			if ( '' === $pair[0] ) {
				return Rest::error( 'if_required', $pair[1], 400, $field );
			}
		}

		$digits = (string) preg_replace( '/\D/', '', (string) ( $input['whatsapp'] ?? '' ) );
		$digits = 12 === strlen( $digits ) && str_starts_with( $digits, '91' ) ? substr( $digits, 2 ) : $digits;
		if ( 1 !== preg_match( '/^[6-9]\d{9}$/', $digits ) ) {
			return Rest::error( 'if_amb_whatsapp', __( 'Enter a 10-digit Indian mobile number.', 'internfeel' ), 400, 'whatsapp' );
		}

		$year = (string) ( $input['year_of_study'] ?? '' );
		if ( ! array_key_exists( $year, self::years() ) ) {
			return Rest::error( 'if_required', __( 'Choose your current year of study.', 'internfeel' ), 400, 'year_of_study' );
		}

		$now        = (int) wp_date( 'Y' );
		$graduation = (int) ( $input['graduation_year'] ?? 0 );
		if ( $graduation < $now || $graduation > $now + 7 ) {
			return Rest::error( 'if_required', __( 'Choose your expected graduation year.', 'internfeel' ), 400, 'graduation_year' );
		}

		$linkedin = esc_url_raw( trim( (string) ( $input['linkedin_url'] ?? '' ) ), array( 'https' ) );
		if ( 1 !== preg_match( '#^https://([a-z]{2,3}\.)?linkedin\.com/#i', $linkedin ) ) {
			return Rest::error( 'if_amb_linkedin', __( 'Enter your LinkedIn profile address, starting https://www.linkedin.com/.', 'internfeel' ), 400, 'linkedin_url' );
		}

		$instagram = ltrim( trim( (string) ( $input['instagram'] ?? '' ) ), '@' );
		if ( '' !== $instagram && 1 !== preg_match( '/^[A-Za-z0-9._]{1,30}$/', $instagram ) ) {
			return Rest::error( 'if_amb_instagram', __( 'Enter your Instagram handle without spaces, such as @yourname.', 'internfeel' ), 400, 'instagram' );
		}

		$interned = (string) ( $input['has_interned'] ?? '' );
		if ( ! in_array( $interned, array( 'yes', 'no' ), true ) ) {
			return Rest::error( 'if_required', __( 'Tell us whether you have done an internship.', 'internfeel' ), 400, 'has_interned' );
		}

		$reach = (string) ( $input['reach'] ?? '' );
		if ( ! array_key_exists( $reach, self::reaches() ) ) {
			return Rest::error( 'if_required', __( 'Choose how many people you can reach.', 'internfeel' ), 400, 'reach' );
		}

		$why = $long( 'why' );
		if ( mb_strlen( $why ) < 50 || mb_strlen( $why ) > 500 ) {
			return Rest::error( 'if_amb_why', __( 'Tell us why in 50 to 500 characters.', 'internfeel' ), 400, 'why' );
		}
		$how = $long( 'how' );
		if ( '' === $how || mb_strlen( $how ) > 500 ) {
			return Rest::error( 'if_amb_how', __( 'Tell us how you will reach people, in up to 500 characters.', 'internfeel' ), 400, 'how' );
		}

		if ( ! in_array( (string) ( $input['agree'] ?? '' ), array( '1', 'on', 'true' ), true ) ) {
			return Rest::error( 'if_amb_agree', __( 'Agree to the Ambassador Guidelines and Terms to apply.', 'internfeel' ), 400, 'agree' );
		}

		list( $college_id, $other ) = self::college( $required['college'][0], $required['city'][0] );
		if ( 0 === $college_id ) {
			return Rest::error( 'if_required', __( 'Choose or type your college.', 'internfeel' ), 400, 'college' );
		}

		return array(
			'full_name'       => $required['full_name'][0],
			'whatsapp'        => '+91' . $digits,
			'college_id'      => $college_id,
			'college_other'   => $other,
			'city'            => $required['city'][0],
			'course'          => $required['course'][0],
			'year_of_study'   => $year,
			'graduation_year' => $graduation,
			'linkedin_url'    => $linkedin,
			'instagram'       => $instagram,
			'has_interned'    => 'yes' === $interned ? 1 : 0,
			'reach'           => $reach,
			'why'             => $why,
			'how'             => $how,
		);
	}

	/**
	 * Match the typed college against the list ("Name" or "Name, City"); anything else becomes a
	 * suggestion for an admin.
	 *
	 * @param string $typed College as typed or picked.
	 * @param string $city  Applicant's city.
	 * @return array{0: int, 1: string} College ID and, for a suggestion, the name typed.
	 */
	private static function college( string $typed, string $city ): array {
		$key = Colleges::key( $typed );
		foreach ( Colleges::all() as $college ) {
			if ( Colleges::key( $college['name'] ) === $key || Colleges::key( Colleges::label( $college['id'] ) ) === $key ) {
				return array( $college['id'], '' );
			}
		}
		$id = Colleges::add( $typed, $city, 'suggested' );

		return array( is_wp_error( $id ) ? 0 : Colleges::resolve( $id ), $typed );
	}

	/**
	 * Approve, reject or waitlist an application. Approving makes the student an ambassador for the
	 * season with a new referral code.
	 *
	 * @param int    $id       Application ID.
	 * @param string $decision approve, reject or waitlist.
	 * @param int    $actor    Admin (0 for an automatic Senior approval).
	 * @param string $note     Optional note, kept for admins.
	 * @param bool   $senior   Whether the new ambassador is a Senior Ambassador.
	 * @return string|\WP_Error A short confirmation.
	 */
	public static function decide( int $id, string $decision, int $actor, string $note = '', bool $senior = false ): string|\WP_Error {
		global $wpdb;

		$application = self::get( $id );
		if ( null === $application ) {
			return Rest::error( 'if_amb_missing', __( 'That application was not found.', 'internfeel' ), 404 );
		}
		if ( ! isset( self::DECISIONS[ $decision ] ) ) {
			return Rest::error( 'if_amb_decision', __( 'Unknown decision.', 'internfeel' ) );
		}
		$status = self::DECISIONS[ $decision ];
		if ( 'approved' === $application['status'] ) {
			return Rest::error( 'if_amb_decided', __( 'This application is already approved.', 'internfeel' ), 409 );
		}

		if ( 'approved' === $status ) {
			$ambassador = Roster::create( $application['user_id'], $application['season_id'], $application['college_id'], $id, $senior, $application['full_name'] );
			if ( is_wp_error( $ambassador ) ) {
				return $ambassador;
			}
		}

		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the program's own table.
			Tables::name( 'amb_applications' ),
			array(
				'status'      => $status,
				'admin_note'  => sanitize_textarea_field( $note ),
				'reviewed_by' => $actor,
				'reviewed_at' => current_time( 'mysql', true ),
			),
			array( 'id' => $id )
		);
		Log::add( $actor, 'amb_application', $id, $decision, '', $note );

		if ( isset( $ambassador ) ) {
			/** This action is documented in src/Ambassadors/AmbassadorsScreen.php */
			do_action( 'if_amb_added', $ambassador );
		}

		/**
		 * An application was decided.
		 *
		 * @param int    $id     Application ID.
		 * @param string $status approved, rejected or waitlisted.
		 */
		do_action( 'if_amb_application_decided', $id, $status );

		$name = $application['full_name'];

		return match ( $status ) {
			/* translators: %s: applicant's name. */
			'approved' => sprintf( __( '%s approved.', 'internfeel' ), $name ),
			/* translators: %s: applicant's name. */
			'rejected' => sprintf( __( '%s rejected.', 'internfeel' ), $name ),
			/* translators: %s: applicant's name. */
			default    => sprintf( __( '%s waitlisted.', 'internfeel' ), $name ),
		};
	}

	/**
	 * Whether a student was confirmed as Campus Lead in the season before this one.
	 *
	 * @param int $user_id   Student.
	 * @param int $season_id The new season.
	 * @return bool
	 */
	public static function was_campus_lead( int $user_id, int $season_id ): bool {
		global $wpdb;

		$season = Seasons::get( $season_id );
		if ( null === $season ) {
			return false;
		}
		$previous = null;
		foreach ( Seasons::all() as $other ) {
			if ( $other['id'] !== $season_id && $other['starts_at'] < $season['starts_at'] ) {
				$previous = $other;
				break;
			}
		}
		if ( null === $previous ) {
			return false;
		}

		$ambassadors = Tables::name( 'ambassadors' );
		$rewards     = Tables::name( 'amb_rewards' );

		return (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the program's own tables.
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$rewards} r JOIN {$ambassadors} a ON a.id = r.ambassador_id WHERE a.user_id = %d AND r.season_id = %d AND r.reward_type = 'campus_lead' AND r.status = 'fulfilled'", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names.
				$user_id,
				$previous['id']
			)
		) > 0;
	}

	/**
	 * One application.
	 *
	 * @param int $id Application ID.
	 * @return array<string, mixed>|null
	 * @phpstan-return Application|null
	 */
	public static function get( int $id ): ?array {
		global $wpdb;

		$table = Tables::name( 'amb_applications' );
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the program's own table.

		return is_array( $row ) ? self::decode( $row ) : null;
	}

	/**
	 * A student's application in a season.
	 *
	 * @param int $user_id   Student.
	 * @param int $season_id Season.
	 * @return array<string, mixed>|null
	 * @phpstan-return Application|null
	 */
	public static function for_user( int $user_id, int $season_id ): ?array {
		global $wpdb;

		$table = Tables::name( 'amb_applications' );
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE user_id = %d AND season_id = %d", $user_id, $season_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the program's own table.

		return is_array( $row ) ? self::decode( $row ) : null;
	}

	/**
	 * A season's applications, oldest first, optionally by status and college.
	 *
	 * @param int    $season_id  Season.
	 * @param string $status     Status, or '' for all.
	 * @param int    $college_id College, or 0 for all.
	 * @return list<array<string, mixed>>
	 * @phpstan-return list<Application>
	 */
	public static function for_season( int $season_id, string $status = '', int $college_id = 0 ): array {
		global $wpdb;

		$table = Tables::name( 'amb_applications' );
		$rows  = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the program's own table.
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE season_id = %d AND ( %s = '' OR status = %s ) AND ( %d = 0 OR college_id = %d ) ORDER BY created_at, id", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name.
				$season_id,
				$status,
				$status,
				$college_id,
				$college_id
			),
			ARRAY_A
		);

		return array_values( array_map( array( self::class, 'decode' ), is_array( $rows ) ? $rows : array() ) );
	}

	/**
	 * A row as an application.
	 *
	 * @param array<string, mixed> $row Row.
	 * @return array<string, mixed>
	 * @phpstan-return Application
	 */
	private static function decode( array $row ): array {
		return array(
			'id'              => (int) $row['id'],
			'user_id'         => (int) $row['user_id'],
			'season_id'       => (int) $row['season_id'],
			'full_name'       => (string) $row['full_name'],
			'email'           => (string) $row['email'],
			'whatsapp'        => (string) $row['whatsapp'],
			'college_id'      => (int) $row['college_id'],
			'college_other'   => (string) $row['college_other'],
			'city'            => (string) $row['city'],
			'course'          => (string) $row['course'],
			'year_of_study'   => (string) $row['year_of_study'],
			'graduation_year' => (int) $row['graduation_year'],
			'linkedin_url'    => (string) $row['linkedin_url'],
			'instagram'       => (string) $row['instagram'],
			'has_interned'    => (bool) (int) $row['has_interned'],
			'reach'           => (string) $row['reach'],
			'why'             => (string) $row['why'],
			'how'             => (string) $row['how'],
			'status'          => (string) $row['status'],
			'admin_note'      => (string) ( $row['admin_note'] ?? '' ),
			'reviewed_by'     => (int) $row['reviewed_by'],
			'reviewed_at'     => (string) ( $row['reviewed_at'] ?? '' ),
			'created_at'      => (string) $row['created_at'],
		);
	}
}
