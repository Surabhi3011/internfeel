<?php
/**
 * Ambassadors: one row per student per season, with their referral code (spec "Data model").
 *
 * @package InternFeel
 */

declare(strict_types=1);

namespace InternFeel\Ambassadors;

use InternFeel\Fields\Fields;
use InternFeel\Moderation\Log;
use InternFeel\Support\Rest;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes {prefix}if_ambassadors.
 *
 * @phpstan-type Ambassador array{id: int, user_id: int, season_id: int, application_id: int, college_id: int, referral_code: string, status: string, is_senior: bool, leaderboard_opt_out: bool, current_tier: string, approved_count: int, last_credit_at: string, flagged: bool, removed_reason: string, removed_at: string, note: string, created_at: string}
 */
final class Roster {

	/**
	 * Letters and digits for codes, without ones that are easy to confuse (0/o, 1/l/i).
	 */
	private const ALPHABET = 'abcdefghjkmnpqrstuvwxyz23456789';

	/**
	 * Add a student to a season as an active ambassador, with a new referral code.
	 *
	 * @param int    $user_id        Student.
	 * @param int    $season_id      Season.
	 * @param int    $college_id     College (from the college list), or 0.
	 * @param int    $application_id Application that was approved, or 0 when an admin adds them.
	 * @param bool   $is_senior      Senior Ambassador (last season's Campus Lead).
	 * @param string $name           Name to build the code from (the application's); defaults to the profile's.
	 * @return int|\WP_Error The ambassador ID.
	 */
	public static function create( int $user_id, int $season_id, int $college_id = 0, int $application_id = 0, bool $is_senior = false, string $name = '' ): int|\WP_Error {
		global $wpdb;

		if ( ! get_userdata( $user_id ) instanceof \WP_User ) {
			return Rest::error( 'if_amb_user', __( 'That student was not found.', 'internfeel' ), 404 );
		}
		if ( null === Seasons::get( $season_id ) ) {
			return Rest::error( 'if_season_missing', __( 'That season was not found.', 'internfeel' ), 404 );
		}
		$existing = self::for_user( $user_id, $season_id );
		if ( null !== $existing ) {
			return $existing['id'];
		}

		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the program's own table.
			Tables::name( 'ambassadors' ),
			array(
				'user_id'        => $user_id,
				'season_id'      => $season_id,
				'application_id' => $application_id,
				'college_id'     => $college_id,
				'referral_code'  => self::new_code( $user_id, $name ),
				'status'         => 'active',
				'is_senior'      => $is_senior ? 1 : 0,
				'created_at'     => current_time( 'mysql', true ),
			)
		);

		return (int) $wpdb->insert_id;
	}

	/**
	 * One ambassador.
	 *
	 * @param int $id Ambassador ID.
	 * @return array<string, mixed>|null
	 * @phpstan-return Ambassador|null
	 */
	public static function get( int $id ): ?array {
		return self::one( 'id = %d', $id );
	}

	/**
	 * The ambassador a referral code belongs to.
	 *
	 * @param string $code Referral code.
	 * @return array<string, mixed>|null
	 * @phpstan-return Ambassador|null
	 */
	public static function by_code( string $code ): ?array {
		$code = self::clean_code( $code );

		return '' === $code ? null : self::one( 'referral_code = %s', $code );
	}

	/**
	 * A student's ambassador row in one season, or in their latest season.
	 *
	 * @param int $user_id   Student.
	 * @param int $season_id Season, or 0 for the latest.
	 * @return array<string, mixed>|null
	 * @phpstan-return Ambassador|null
	 */
	public static function for_user( int $user_id, int $season_id = 0 ): ?array {
		return $season_id > 0
			? self::one( 'user_id = %d AND season_id = %d', $user_id, $season_id )
			: self::one( 'user_id = %d ORDER BY season_id DESC', $user_id );
	}

	/**
	 * A season's ambassadors, oldest first.
	 *
	 * @param int    $season_id Season.
	 * @param string $status    active, removed, or '' for both.
	 * @return list<array<string, mixed>>
	 * @phpstan-return list<Ambassador>
	 */
	public static function for_season( int $season_id, string $status = '' ): array {
		global $wpdb;

		$table = Tables::name( 'ambassadors' );
		$rows  = '' === $status
			? $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE season_id = %d ORDER BY id", $season_id ), ARRAY_A ) // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the program's own table.
			: $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE season_id = %d AND status = %s ORDER BY id", $season_id, $status ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the program's own table.

		return array_values( array_map( array( self::class, 'decode' ), is_array( $rows ) ? $rows : array() ) );
	}

	/**
	 * Change columns on an ambassador row.
	 *
	 * @param int                  $id      Ambassador ID.
	 * @param array<string, mixed> $columns Columns and values.
	 */
	public static function update( int $id, array $columns ): void {
		global $wpdb;

		$wpdb->update( Tables::name( 'ambassadors' ), $columns, array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the program's own table.
	}

	/**
	 * Remove an ambassador from the program (logged). Their certificates are revoked by listeners on
	 * if_amb_removed.
	 *
	 * @param int    $id     Ambassador ID.
	 * @param string $reason Why; shown to the ambassador.
	 * @param int    $actor  Admin.
	 * @return true|\WP_Error
	 */
	public static function remove( int $id, string $reason, int $actor ): true|\WP_Error {
		$ambassador = self::get( $id );
		if ( null === $ambassador ) {
			return Rest::error( 'if_amb_missing', __( 'That ambassador was not found.', 'internfeel' ), 404 );
		}
		$reason = sanitize_text_field( $reason );
		if ( '' === $reason ) {
			return Rest::error( 'if_amb_reason', __( 'Give a reason for the removal.', 'internfeel' ), 400, 'reason' );
		}
		if ( 'removed' === $ambassador['status'] ) {
			return true;
		}

		self::update(
			$id,
			array(
				'status'         => 'removed',
				'removed_reason' => $reason,
				'removed_at'     => current_time( 'mysql', true ),
			)
		);
		Log::add( $actor, 'ambassador', $id, 'remove', $reason );

		/**
		 * An ambassador was removed from the program.
		 *
		 * @param int    $id     Ambassador ID.
		 * @param string $reason Why.
		 */
		do_action( 'if_amb_removed', $id, $reason );

		return true;
	}

	/**
	 * The shareable link for a code.
	 *
	 * @param string $code Referral code.
	 * @return string
	 */
	public static function link( string $code ): string {
		return home_url( '/r/a/' . rawurlencode( $code ) . '/' );
	}

	/**
	 * The name shown for an ambassador: their display name, else full name.
	 *
	 * @param int $user_id Student.
	 * @return string
	 */
	public static function name( int $user_id ): string {
		$user = get_userdata( $user_id );
		if ( ! $user instanceof \WP_User ) {
			return '';
		}
		$name = trim( $user->display_name );

		return '' === $name ? trim( (string) get_user_meta( $user_id, Fields::PREFIX . 'full_name', true ) ) : $name;
	}

	/**
	 * A referral code as typed in a link: lower case letters, digits and hyphens only.
	 *
	 * @param string $code Raw code.
	 * @return string
	 */
	public static function clean_code( string $code ): string {
		$code = strtolower( trim( $code ) );

		return 1 === preg_match( '/^[a-z0-9-]{4,40}$/', $code ) ? $code : '';
	}

	/**
	 * A new, unused code: the student's first name and four random characters, such as "asha-7k3q".
	 *
	 * @param int    $user_id Student.
	 * @param string $name    Name to use, or '' for the profile's.
	 * @return string
	 */
	private static function new_code( int $user_id, string $name = '' ): string {
		if ( '' === trim( $name ) ) {
			$full = (string) get_user_meta( $user_id, Fields::PREFIX . 'full_name', true );
			$name = '' === trim( $full ) ? self::name( $user_id ) : $full;
		}
		$first = sanitize_title( remove_accents( (string) strtok( trim( $name ), ' ' ) ) );
		$first = substr( (string) preg_replace( '/[^a-z0-9]/', '', $first ), 0, 12 );
		$first = '' === $first ? 'amb' : $first;

		do {
			$suffix = '';
			for ( $i = 0; $i < 4; $i++ ) {
				$suffix .= self::ALPHABET[ random_int( 0, strlen( self::ALPHABET ) - 1 ) ];
			}
			$code = $first . '-' . $suffix;
		} while ( null !== self::by_code( $code ) );

		return $code;
	}

	/**
	 * One row by a prepared condition.
	 *
	 * @param string     $where  SQL condition with placeholders.
	 * @param int|string ...$args Values.
	 * @return array<string, mixed>|null
	 * @phpstan-return Ambassador|null
	 */
	private static function one( string $where, int|string ...$args ): ?array {
		global $wpdb;

		$table = Tables::name( 'ambassadors' );
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE {$where} LIMIT 1", ...$args ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- the program's own table; $where is a constant in this class.

		return is_array( $row ) ? self::decode( $row ) : null;
	}

	/**
	 * A database row as an ambassador.
	 *
	 * @param array<string, mixed> $row Row.
	 * @return array<string, mixed>
	 * @phpstan-return Ambassador
	 */
	private static function decode( array $row ): array {
		return array(
			'id'                  => (int) $row['id'],
			'user_id'             => (int) $row['user_id'],
			'season_id'           => (int) $row['season_id'],
			'application_id'      => (int) $row['application_id'],
			'college_id'          => (int) $row['college_id'],
			'referral_code'       => (string) $row['referral_code'],
			'status'              => (string) $row['status'],
			'is_senior'           => (bool) (int) $row['is_senior'],
			'leaderboard_opt_out' => (bool) (int) $row['leaderboard_opt_out'],
			'current_tier'        => (string) $row['current_tier'],
			'approved_count'      => (int) $row['approved_count'],
			'last_credit_at'      => (string) ( $row['last_credit_at'] ?? '' ),
			'flagged'             => (bool) (int) $row['flagged'],
			'removed_reason'      => (string) $row['removed_reason'],
			'removed_at'          => (string) ( $row['removed_at'] ?? '' ),
			'note'                => (string) ( $row['note'] ?? '' ),
			'created_at'          => (string) $row['created_at'],
		);
	}
}
