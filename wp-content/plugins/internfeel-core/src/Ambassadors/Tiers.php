<?php
/**
 * The tier check (spec "Tier check"), run on every credit and every revocation: each newly reached
 * tier gets one tier event, a certificate, its reward rows and a notification; a tier the count has
 * fallen below loses its certificate, and admins are told.
 *
 * @package InternFeel
 */

declare(strict_types=1);

namespace InternFeel\Ambassadors;

use InternFeel\Moderation\Log;
use InternFeel\Notify\Notify;

defined( 'ABSPATH' ) || exit;

/**
 * Tier events live in {prefix}if_amb_tier_events, one per ambassador and tier.
 */
final class Tiers {

	/**
	 * Rewards each tier adds, and whether they are granted at once (fulfilled) or wait for an admin.
	 */
	private const REWARDS = array(
		'bronze' => array(
			'certificate' => 'fulfilled',
			'badge'       => 'fulfilled',
		),
		'silver' => array(
			'wall_of_fame'  => 'fulfilled',
			'live_sessions' => 'pending',
		),
		'gold'   => array(
			'linkedin_recommendation' => 'pending',
			'spotlight_post'          => 'pending',
		),
	);

	/**
	 * Compare the ambassador's count with their season's thresholds and act on any change.
	 *
	 * @param int $ambassador_id Ambassador.
	 * @return string The tier now held: none, bronze, silver or gold.
	 */
	public static function check( int $ambassador_id ): string {
		$ambassador = Roster::get( $ambassador_id );
		$season     = null === $ambassador ? null : Seasons::get( $ambassador['season_id'] );
		if ( null === $ambassador || null === $season ) {
			return 'none';
		}

		$count   = $ambassador['approved_count'];
		$current = 'none';
		$held    = self::reached( $ambassador_id );

		// Lose tiers from the top down, so the certificate they replaced becomes current again.
		foreach ( array_reverse( Seasons::TIERS ) as $tier ) {
			if ( isset( $held[ $tier ] ) && $count < $season['thresholds'][ $tier ] ) {
				self::lose( $ambassador, $tier, $held[ $tier ] );
			}
		}

		foreach ( Seasons::TIERS as $tier ) {
			if ( $count < $season['thresholds'][ $tier ] ) {
				break;
			}
			$current = $tier;
			if ( ! isset( $held[ $tier ] ) && 'active' === $ambassador['status'] ) {
				self::reach( $ambassador, $season, $tier );
			}
		}

		if ( 'removed' !== $ambassador['status'] ) {
			Roster::update( $ambassador_id, array( 'current_tier' => $current ) );
		}

		return $current;
	}

	/**
	 * The tiers an ambassador holds, with each one's certificate ID.
	 *
	 * @param int $ambassador_id Ambassador.
	 * @return array<string, string> tier => certificate ID.
	 */
	public static function reached( int $ambassador_id ): array {
		global $wpdb;

		$table = Tables::name( 'amb_tier_events' );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT tier, certificate_id FROM {$table} WHERE ambassador_id = %d", $ambassador_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the program's own table.
		$held  = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$held[ (string) $row['tier'] ] = (string) $row['certificate_id'];
		}

		return $held;
	}

	/**
	 * A tier reached for the first time.
	 *
	 * @param array<string, mixed> $ambassador Ambassador.
	 * @param array<string, mixed> $season     Season.
	 * @param string               $tier       Tier.
	 * @phpstan-param array{id: int, user_id: int, season_id: int} $ambassador
	 * @phpstan-param array{id: int, name: string, thresholds: array<string, int>} $season
	 */
	private static function reach( array $ambassador, array $season, string $tier ): void {
		global $wpdb;

		// The unique key on (ambassador, tier) makes a second, simultaneous check a no-op.
		$written = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the program's own table.
			Tables::name( 'amb_tier_events' ),
			array(
				'ambassador_id' => $ambassador['id'],
				'tier'          => $tier,
				'reached_at'    => current_time( 'mysql', true ),
			)
		);
		if ( false === $written ) {
			return;
		}
		// Read the event's ID now: issuing the certificate runs another insert.
		$event = (int) $wpdb->insert_id;

		$certificate = AmbassadorCertificates::issue( $ambassador['id'], $tier );
		$wpdb->update( Tables::name( 'amb_tier_events' ), array( 'certificate_id' => $certificate ), array( 'id' => $event ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the program's own table.

		foreach ( self::REWARDS[ $tier ] as $type => $status ) {
			Rewards::add( $ambassador['id'], $ambassador['season_id'], $type, $status );
		}

		$next    = array(
			'bronze' => 'silver',
			'silver' => 'gold',
		)[ $tier ] ?? '';
		$message = sprintf(
			/* translators: 1: tier, such as "Silver Ambassador"; 2: certificate ID. */
			__( 'You’re now a %1$s! Your certificate %2$s is on your ambassador dashboard.', 'internfeel' ),
			AmbassadorCertificates::tier_label( $tier ),
			$certificate
		);
		if ( '' !== $next ) {
			$message .= ' ' . sprintf(
				/* translators: 1: approved experiences needed, 2: next tier. */
				__( 'Next: %1$d approved experiences for %2$s.', 'internfeel' ),
				$season['thresholds'][ $next ],
				AmbassadorCertificates::tier_label( $next )
			);
		}
		Notices::send( $ambassador['user_id'], $message, Pages::url( 'dashboard' ), 'tier:' . $ambassador['id'] . ':' . $tier . ':' . $certificate );

		/**
		 * An ambassador reached a tier.
		 *
		 * @param int    $id          Ambassador ID.
		 * @param string $tier        bronze, silver or gold.
		 * @param string $certificate Certificate ID.
		 */
		do_action( 'if_amb_tier_reached', $ambassador['id'], $tier, $certificate );
	}

	/**
	 * A tier lost because the count fell below it: revoke its certificate, skip its pending rewards,
	 * forget the tier event (so reaching it again issues a new certificate) and tell the admins.
	 *
	 * @param array<string, mixed> $ambassador  Ambassador.
	 * @param string               $tier        Tier.
	 * @param string               $certificate Its certificate ID.
	 * @phpstan-param array{id: int, user_id: int} $ambassador
	 */
	private static function lose( array $ambassador, string $tier, string $certificate ): void {
		global $wpdb;

		AmbassadorCertificates::revoke( $certificate, __( 'The approved count fell below this tier after an experience was removed.', 'internfeel' ) );
		Rewards::skip_pending( $ambassador['id'], array_keys( self::REWARDS[ $tier ] ), __( 'Tier lost.', 'internfeel' ) );
		$wpdb->delete( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the program's own table.
			Tables::name( 'amb_tier_events' ),
			array(
				'ambassador_id' => $ambassador['id'],
				'tier'          => $tier,
			)
		);
		Log::add( 0, 'ambassador', $ambassador['id'], 'tier_lost', $tier, $certificate );

		$name = Roster::name( $ambassador['user_id'] );
		foreach ( get_users(
			array(
				'role'   => 'administrator',
				'fields' => 'ID',
			)
		) as $admin ) {
			Notify::add(
				(int) $admin,
				Notices::TYPE,
				/* translators: 1: ambassador's name, 2: tier, 3: certificate ID. */
				sprintf( __( '%1$s dropped below %2$s after a referred experience was removed. Certificate %3$s was revoked.', 'internfeel' ), $name, AmbassadorCertificates::tier_label( $tier ), $certificate ),
				Admin::url( 'ambassadors' ),
				'amb:lost:' . $ambassador['id'] . ':' . $tier . ':' . $certificate
			);
		}
	}
}
