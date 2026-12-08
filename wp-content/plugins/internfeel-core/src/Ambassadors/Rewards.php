<?php
/**
 * The rewards queue (spec "Tiers and rewards", "Admin workflow" tab 4): one row per reward per
 * ambassador, pending until an admin marks it fulfilled or skipped. Founder-time rewards are capped
 * per season.
 *
 * @package InternFeel
 */

declare(strict_types=1);

namespace InternFeel\Ambassadors;

use InternFeel\Support\Rest;

defined( 'ABSPATH' ) || exit;

/**
 * Rows in {prefix}if_amb_rewards.
 *
 * @phpstan-type Reward array{id: int, ambassador_id: int, season_id: int, reward_type: string, status: string, subject: string, note: string, created_at: string, fulfilled_at: string}
 */
final class Rewards {

	public const TYPES = array(
		'certificate',
		'badge',
		'wall_of_fame',
		'live_sessions',
		'linkedin_recommendation',
		'spotlight_post',
		'campus_lead',
		'career_session',
		'intern_offer',
		'ambassador_of_month',
		'best_experience',
		'top_college',
	);

	/**
	 * Capped reward types and the season cap that limits each.
	 */
	public const CAPPED = array(
		'linkedin_recommendation' => 'recommendations',
		'career_session'          => 'sessions',
		'intern_offer'            => 'internships',
	);

	/**
	 * Labels for each type.
	 *
	 * @return array<string, string>
	 */
	public static function labels(): array {
		return array(
			'certificate'             => __( 'Ambassador certificate', 'internfeel' ),
			'badge'                   => __( 'Verified Ambassador badge', 'internfeel' ),
			'wall_of_fame'            => __( 'Wall of Fame', 'internfeel' ),
			'live_sessions'           => __( 'Monthly live sessions access', 'internfeel' ),
			'linkedin_recommendation' => __( 'LinkedIn recommendation', 'internfeel' ),
			'spotlight_post'          => __( 'Spotlight post', 'internfeel' ),
			'campus_lead'             => __( 'Campus Lead', 'internfeel' ),
			'career_session'          => __( '1:1 career session', 'internfeel' ),
			'intern_offer'            => __( 'InternFeel internship offer', 'internfeel' ),
			'ambassador_of_month'     => __( 'Ambassador of the Month', 'internfeel' ),
			'best_experience'         => __( 'Best Experience of the Month', 'internfeel' ),
			'top_college'             => __( 'Top College of the Season', 'internfeel' ),
		);
	}

	/**
	 * Add a reward row. A capped reward beyond its season's cap is added as skipped, with a note.
	 * Tier rewards are added once per ambassador; a repeat returns the existing row.
	 *
	 * @param int    $ambassador_id Ambassador (0 for a college award).
	 * @param int    $season_id     Season.
	 * @param string $type          One of self::TYPES.
	 * @param string $status        pending or fulfilled.
	 * @param string $subject       What it is about, such as a month or a college.
	 * @return int|\WP_Error Reward ID.
	 */
	public static function add( int $ambassador_id, int $season_id, string $type, string $status = 'pending', string $subject = '' ): int|\WP_Error {
		global $wpdb;

		if ( ! in_array( $type, self::TYPES, true ) ) {
			return Rest::error( 'if_reward_type', __( 'Unknown reward.', 'internfeel' ) );
		}
		$existing = self::find( $ambassador_id, $season_id, $type, $subject );
		if ( null !== $existing ) {
			return $existing['id'];
		}

		$note = '';
		if ( isset( self::CAPPED[ $type ] ) && 'pending' === $status && self::remaining( $season_id, $type ) <= 0 ) {
			$status = 'skipped';
			$note   = __( 'Season cap reached.', 'internfeel' );
		}

		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the program's own table.
			Tables::name( 'amb_rewards' ),
			array(
				'ambassador_id' => $ambassador_id,
				'season_id'     => $season_id,
				'reward_type'   => $type,
				'status'        => $status,
				'subject'       => $subject,
				'note'          => $note,
				'created_at'    => current_time( 'mysql', true ),
				'fulfilled_at'  => 'fulfilled' === $status ? current_time( 'mysql', true ) : null,
			)
		);

		return (int) $wpdb->insert_id;
	}

	/**
	 * Mark a reward fulfilled or skipped. Fulfilling a capped reward is refused once the cap is used.
	 *
	 * @param int    $id     Reward ID.
	 * @param string $status fulfilled or skipped.
	 * @param string $note   Note.
	 * @return true|\WP_Error
	 */
	public static function decide( int $id, string $status, string $note = '' ): true|\WP_Error {
		global $wpdb;

		$reward = self::get( $id );
		if ( null === $reward ) {
			return Rest::error( 'if_reward_missing', __( 'That reward was not found.', 'internfeel' ), 404 );
		}
		if ( ! in_array( $status, array( 'fulfilled', 'skipped', 'pending' ), true ) ) {
			return Rest::error( 'if_reward_status', __( 'Unknown reward status.', 'internfeel' ) );
		}
		if ( 'fulfilled' === $status && 'fulfilled' !== $reward['status'] && isset( self::CAPPED[ $reward['reward_type'] ] ) && self::used( $reward['season_id'], $reward['reward_type'] ) >= self::cap( $reward['season_id'], $reward['reward_type'] ) ) {
			return Rest::error( 'if_reward_cap', __( 'This season’s cap for that reward is used up.', 'internfeel' ), 409 );
		}

		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the program's own table.
			Tables::name( 'amb_rewards' ),
			array(
				'status'       => $status,
				'note'         => sanitize_textarea_field( $note ),
				'fulfilled_at' => 'fulfilled' === $status ? current_time( 'mysql', true ) : null,
			),
			array( 'id' => $id )
		);

		return true;
	}

	/**
	 * The season's cap for a capped reward type.
	 *
	 * @param int    $season_id Season.
	 * @param string $type      Reward type.
	 * @return int
	 */
	public static function cap( int $season_id, string $type ): int {
		$season = Seasons::get( $season_id );

		return null === $season || ! isset( self::CAPPED[ $type ] ) ? 0 : (int) $season['caps'][ self::CAPPED[ $type ] ];
	}

	/**
	 * How many of a capped reward are fulfilled this season.
	 *
	 * @param int    $season_id Season.
	 * @param string $type      Reward type.
	 * @return int
	 */
	public static function used( int $season_id, string $type ): int {
		global $wpdb;

		$table = Tables::name( 'amb_rewards' );

		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE season_id = %d AND reward_type = %s AND status = 'fulfilled'", $season_id, $type ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the program's own table.
	}

	/**
	 * How many more of a capped reward can still be given: the cap less those fulfilled or pending.
	 *
	 * @param int    $season_id Season.
	 * @param string $type      Reward type.
	 * @return int
	 */
	public static function remaining( int $season_id, string $type ): int {
		global $wpdb;

		$table = Tables::name( 'amb_rewards' );
		$taken = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE season_id = %d AND reward_type = %s AND status IN ('fulfilled','pending')", $season_id, $type ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the program's own table.

		return self::cap( $season_id, $type ) - $taken;
	}

	/**
	 * Skip an ambassador's pending rewards of some types (when a tier is lost or they are removed).
	 *
	 * @param int      $ambassador_id Ambassador.
	 * @param string[] $types         Reward types; empty for all.
	 * @param string   $note          Why.
	 */
	public static function skip_pending( int $ambassador_id, array $types, string $note ): void {
		foreach ( self::for_ambassador( $ambassador_id ) as $reward ) {
			if ( 'pending' === $reward['status'] && ( array() === $types || in_array( $reward['reward_type'], $types, true ) ) ) {
				self::decide( $reward['id'], 'skipped', $note );
			}
		}
	}

	/**
	 * One reward.
	 *
	 * @param int $id Reward ID.
	 * @return array<string, mixed>|null
	 * @phpstan-return Reward|null
	 */
	public static function get( int $id ): ?array {
		global $wpdb;

		$table = Tables::name( 'amb_rewards' );
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the program's own table.

		return is_array( $row ) ? self::decode( $row ) : null;
	}

	/**
	 * An ambassador's rewards, oldest first.
	 *
	 * @param int $ambassador_id Ambassador.
	 * @return list<array<string, mixed>>
	 * @phpstan-return list<Reward>
	 */
	public static function for_ambassador( int $ambassador_id ): array {
		global $wpdb;

		$table = Tables::name( 'amb_rewards' );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE ambassador_id = %d ORDER BY id", $ambassador_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the program's own table.

		return array_values( array_map( array( self::class, 'decode' ), is_array( $rows ) ? $rows : array() ) );
	}

	/**
	 * A season's rewards with one status, oldest first.
	 *
	 * @param int    $season_id Season.
	 * @param string $status    pending, fulfilled or skipped.
	 * @return list<array<string, mixed>>
	 * @phpstan-return list<Reward>
	 */
	public static function for_season( int $season_id, string $status ): array {
		global $wpdb;

		$table = Tables::name( 'amb_rewards' );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE season_id = %d AND status = %s ORDER BY id", $season_id, $status ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the program's own table.

		return array_values( array_map( array( self::class, 'decode' ), is_array( $rows ) ? $rows : array() ) );
	}

	/**
	 * A reward of one type for an ambassador and subject in a season, not skipped.
	 *
	 * @param int    $ambassador_id Ambassador.
	 * @param int    $season_id     Season.
	 * @param string $type          Reward type.
	 * @param string $subject       Subject.
	 * @return array<string, mixed>|null
	 * @phpstan-return Reward|null
	 */
	public static function find( int $ambassador_id, int $season_id, string $type, string $subject = '' ): ?array {
		global $wpdb;

		$table = Tables::name( 'amb_rewards' );
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE ambassador_id = %d AND season_id = %d AND reward_type = %s AND subject = %s AND status <> 'skipped' LIMIT 1", $ambassador_id, $season_id, $type, $subject ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the program's own table.

		return is_array( $row ) ? self::decode( $row ) : null;
	}

	/**
	 * A row as a reward.
	 *
	 * @param array<string, mixed> $row Row.
	 * @return array<string, mixed>
	 * @phpstan-return Reward
	 */
	private static function decode( array $row ): array {
		return array(
			'id'            => (int) $row['id'],
			'ambassador_id' => (int) $row['ambassador_id'],
			'season_id'     => (int) $row['season_id'],
			'reward_type'   => (string) $row['reward_type'],
			'status'        => (string) $row['status'],
			'subject'       => (string) $row['subject'],
			'note'          => (string) ( $row['note'] ?? '' ),
			'created_at'    => (string) $row['created_at'],
			'fulfilled_at'  => (string) ( $row['fulfilled_at'] ?? '' ),
		);
	}
}
