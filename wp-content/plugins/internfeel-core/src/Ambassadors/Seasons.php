<?php
/**
 * Ambassador seasons: dates, tier thresholds, caps and status (spec "Program rules").
 *
 * @package InternFeel
 */

declare(strict_types=1);

namespace InternFeel\Ambassadors;

use InternFeel\Moderation\Log;
use InternFeel\Support\Rest;

defined( 'ABSPATH' ) || exit;

/**
 * Seasons live in {prefix}if_amb_seasons. Dates are stored in UTC and entered as dates in the
 * site's time zone: an opening date starts at 00:00 and a closing date ends at 23:59:59.
 *
 * @phpstan-type Season array{id: int, name: string, slug: string, applications_open_at: string, applications_close_at: string, starts_at: string, ends_at: string, review_ends_at: string, status: string, thresholds: array<string, int>, caps: array<string, int>, whatsapp_link: string, created_at: string}
 */
final class Seasons {

	public const STATUSES = array( 'draft', 'applications_open', 'active', 'review', 'closed' );

	public const TIERS = array( 'bronze', 'silver', 'gold' );

	public const DEFAULT_THRESHOLDS = array(
		'bronze' => 5,
		'silver' => 15,
		'gold'   => 30,
	);

	public const DEFAULT_CAPS = array(
		'recommendations' => 10,
		'sessions'        => 5,
		'internships'     => 3,
	);

	/**
	 * The date fields, in the order they must fall, and whether each is an end-of-day date.
	 */
	public const DATES = array(
		'applications_open_at'  => false,
		'applications_close_at' => true,
		'starts_at'             => false,
		'ends_at'               => true,
		'review_ends_at'        => true,
	);

	/**
	 * Create or update a season from form input. Status changes go through set_status().
	 *
	 * @param array<string, mixed> $input Name, dates (Y-m-d, site time), thresholds, caps, WhatsApp link.
	 * @param int                  $id    Season to update, or 0 to create one as a draft.
	 * @return int|\WP_Error The season ID.
	 */
	public static function save( array $input, int $id = 0 ): int|\WP_Error {
		global $wpdb;

		$name = sanitize_text_field( (string) ( $input['name'] ?? '' ) );
		if ( '' === $name ) {
			return Rest::error( 'if_season_name', __( 'Give the season a name, such as Season 1.', 'internfeel' ), 400, 'name' );
		}

		$row      = array( 'name' => $name );
		$previous = '';
		foreach ( self::DATES as $field => $end_of_day ) {
			$utc = self::to_utc( (string) ( $input[ $field ] ?? '' ), $end_of_day );
			if ( '' === $utc ) {
				return Rest::error( 'if_season_date', __( 'Enter every date as YYYY-MM-DD.', 'internfeel' ), 400, $field );
			}
			if ( '' !== $previous && $utc < $previous ) {
				return Rest::error( 'if_season_order', __( 'The dates must run in order: applications open, applications close, season starts, season ends, review ends.', 'internfeel' ), 400, $field );
			}
			$row[ $field ] = $utc;
			$previous      = $utc;
		}

		$thresholds = array();
		$last       = 0;
		foreach ( self::TIERS as $tier ) {
			$value = (int) ( $input['thresholds'][ $tier ] ?? self::DEFAULT_THRESHOLDS[ $tier ] );
			if ( $value <= $last ) {
				return Rest::error( 'if_season_thresholds', __( 'Tier thresholds must be above 0 and rise from Bronze to Gold.', 'internfeel' ), 400, 'thresholds' );
			}
			$thresholds[ $tier ] = $value;
			$last                = $value;
		}

		$caps = array();
		foreach ( self::DEFAULT_CAPS as $cap => $default ) {
			$caps[ $cap ] = max( 0, (int) ( $input['caps'][ $cap ] ?? $default ) );
		}

		$link = esc_url_raw( trim( (string) ( $input['whatsapp_link'] ?? '' ) ), array( 'https' ) );

		$row['tier_thresholds'] = (string) wp_json_encode( $thresholds );
		$row['caps']            = (string) wp_json_encode( $caps );
		$row['whatsapp_link']   = $link;

		if ( $id > 0 ) {
			if ( null === self::get( $id ) ) {
				return Rest::error( 'if_season_missing', __( 'That season was not found.', 'internfeel' ), 404 );
			}
			$wpdb->update( Tables::name( 'amb_seasons' ), $row, array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the program's own table.

			return $id;
		}

		$row['slug']       = self::unique_slug( sanitize_title( $name ) );
		$row['status']     = 'draft';
		$row['created_at'] = current_time( 'mysql', true );
		$wpdb->insert( Tables::name( 'amb_seasons' ), $row ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the program's own table.

		return (int) $wpdb->insert_id;
	}

	/**
	 * Move a season to another status. Logged; other parts of the program listen on
	 * if_amb_season_status (moving to review runs the season-end job).
	 *
	 * @param int    $id     Season.
	 * @param string $status One of self::STATUSES.
	 * @param int    $actor  Admin.
	 * @return true|\WP_Error
	 */
	public static function set_status( int $id, string $status, int $actor ): true|\WP_Error {
		global $wpdb;

		$season = self::get( $id );
		if ( null === $season ) {
			return Rest::error( 'if_season_missing', __( 'That season was not found.', 'internfeel' ), 404 );
		}
		if ( ! in_array( $status, self::STATUSES, true ) ) {
			return Rest::error( 'if_season_status', __( 'Unknown season status.', 'internfeel' ) );
		}
		if ( $status === $season['status'] ) {
			return true;
		}

		$wpdb->update( Tables::name( 'amb_seasons' ), array( 'status' => $status ), array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the program's own table.
		Log::add( $actor, 'amb_season', $id, 'status', $status, $season['status'] );

		/**
		 * A season changed status.
		 *
		 * @param int    $id     Season ID.
		 * @param string $status New status.
		 * @param string $old    Previous status.
		 */
		do_action( 'if_amb_season_status', $id, $status, $season['status'] );

		return true;
	}

	/**
	 * One season.
	 *
	 * @param int $id Season ID.
	 * @return array<string, mixed>|null
	 * @phpstan-return Season|null
	 */
	public static function get( int $id ): ?array {
		global $wpdb;

		$table = Tables::name( 'amb_seasons' );
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the program's own table.

		return is_array( $row ) ? self::decode( $row ) : null;
	}

	/**
	 * Every season, newest first.
	 *
	 * @return list<array<string, mixed>>
	 * @phpstan-return list<Season>
	 */
	public static function all(): array {
		global $wpdb;

		$table = Tables::name( 'amb_seasons' );
		$rows  = $wpdb->get_results( "SELECT * FROM {$table} ORDER BY starts_at DESC, id DESC", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the program's own table, no input.

		return array_values( array_map( array( self::class, 'decode' ), is_array( $rows ) ? $rows : array() ) );
	}

	/**
	 * The season the public pages are about: the newest one that is open, running or in review,
	 * else the newest closed one. Drafts are never shown.
	 *
	 * @return array<string, mixed>|null
	 * @phpstan-return Season|null
	 */
	public static function current(): ?array {
		$closed = null;
		foreach ( self::all() as $season ) {
			if ( in_array( $season['status'], array( 'applications_open', 'active', 'review' ), true ) ) {
				return $season;
			}
			if ( null === $closed && 'closed' === $season['status'] ) {
				$closed = $season;
			}
		}

		return $closed;
	}

	/**
	 * Whether an experience submitted now earns ambassador credit in this season: the season is
	 * active and today falls between its start and end.
	 *
	 * @param array<string, mixed> $season Season.
	 * @param int                  $now    Unix time; defaults to now.
	 * @phpstan-param Season $season
	 * @return bool
	 */
	public static function accepts_credit( array $season, int $now = 0 ): bool {
		$now = $now > 0 ? $now : time();

		return 'active' === $season['status']
			&& $now >= self::timestamp( $season['starts_at'] )
			&& $now <= self::timestamp( $season['ends_at'] );
	}

	/**
	 * Whether a season takes applications now.
	 *
	 * @param array<string, mixed> $season Season.
	 * @phpstan-param Season $season
	 * @return bool
	 */
	public static function accepts_applications( array $season ): bool {
		return 'applications_open' === $season['status'];
	}

	/**
	 * A UTC datetime as a Unix time.
	 *
	 * @param string $utc Y-m-d H:i:s in UTC.
	 * @return int
	 */
	public static function timestamp( string $utc ): int {
		return (int) strtotime( $utc . ' UTC' );
	}

	/**
	 * A UTC datetime as a date in the site's time zone (Y-m-d), for forms.
	 *
	 * @param string $utc    Y-m-d H:i:s in UTC.
	 * @param string $format PHP date format.
	 * @return string
	 */
	public static function local( string $utc, string $format = 'Y-m-d' ): string {
		return '' === $utc ? '' : wp_date( $format, self::timestamp( $utc ) );
	}

	/**
	 * A Y-m-d date in the site's time zone as a UTC datetime at the start or end of that day.
	 *
	 * @param string $date       Y-m-d.
	 * @param bool   $end_of_day Whether to take 23:59:59 instead of 00:00:00.
	 * @return string Y-m-d H:i:s in UTC, or '' when the date is not valid.
	 */
	public static function to_utc( string $date, bool $end_of_day ): string {
		if ( 1 !== preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			return '';
		}
		$local = \DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $date . ( $end_of_day ? ' 23:59:59' : ' 00:00:00' ), wp_timezone() );
		if ( false === $local || $local->format( 'Y-m-d' ) !== $date ) {
			return '';
		}

		return $local->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
	}

	/**
	 * A slug not used by another season.
	 *
	 * @param string $slug Wanted slug.
	 * @return string
	 */
	private static function unique_slug( string $slug ): string {
		global $wpdb;

		$slug  = '' === $slug ? 'season' : $slug;
		$table = Tables::name( 'amb_seasons' );
		$try   = $slug;
		$n     = 2;
		while ( null !== $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE slug = %s", $try ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the program's own table.
			$try = $slug . '-' . $n;
			++$n;
		}

		return $try;
	}

	/**
	 * A database row as a season.
	 *
	 * @param array<string, mixed> $row Row.
	 * @return array<string, mixed>
	 * @phpstan-return Season
	 */
	private static function decode( array $row ): array {
		$thresholds = json_decode( (string) ( $row['tier_thresholds'] ?? '' ), true );
		$caps       = json_decode( (string) ( $row['caps'] ?? '' ), true );

		$tiers = array();
		foreach ( self::DEFAULT_THRESHOLDS as $tier => $default ) {
			$tiers[ $tier ] = is_array( $thresholds ) && isset( $thresholds[ $tier ] ) ? (int) $thresholds[ $tier ] : $default;
		}
		$limits = array();
		foreach ( self::DEFAULT_CAPS as $cap => $default ) {
			$limits[ $cap ] = is_array( $caps ) && isset( $caps[ $cap ] ) ? (int) $caps[ $cap ] : $default;
		}

		return array(
			'id'                    => (int) $row['id'],
			'name'                  => (string) $row['name'],
			'slug'                  => (string) $row['slug'],
			'applications_open_at'  => (string) $row['applications_open_at'],
			'applications_close_at' => (string) $row['applications_close_at'],
			'starts_at'             => (string) $row['starts_at'],
			'ends_at'               => (string) $row['ends_at'],
			'review_ends_at'        => (string) $row['review_ends_at'],
			'status'                => (string) $row['status'],
			'thresholds'            => $tiers,
			'caps'                  => $limits,
			'whatsapp_link'         => (string) ( $row['whatsapp_link'] ?? '' ),
			'created_at'            => (string) $row['created_at'],
		);
	}
}
