<?php
/**
 * The season-end job (spec "Season end job"): when a season moves to Review it freezes the
 * leaderboard and proposes Campus Leads, the national top 3 and the Top College as pending rewards
 * for an admin to confirm. It runs again when the season closes; nothing is added twice.
 *
 * @package InternFeel
 */

declare(strict_types=1);

namespace InternFeel\Ambassadors;

use InternFeel\Moderation\Log;

defined( 'ABSPATH' ) || exit;

/**
 * Campus Lead: rank 1 at their college with at least the Gold threshold. Founder-time rewards
 * (career sessions, internship offers) are proposed in rank order and skipped beyond the cap.
 */
final class SeasonEnd {

	/**
	 * React to a season's status change.
	 *
	 * @param int    $season_id Season.
	 * @param string $status    New status.
	 * @param string $old       Previous status.
	 */
	public static function on_status( int $season_id, string $status, string $old ): void {
		if ( in_array( $status, array( 'review', 'closed' ), true ) ) {
			Leaderboard::freeze( $season_id );
			self::run( $season_id );
		} elseif ( in_array( $old, array( 'review', 'closed' ), true ) ) {
			Leaderboard::unfreeze( $season_id );
		}
	}

	/**
	 * Propose the season's honours.
	 *
	 * @param int $season_id Season.
	 * @return array{campus_leads: list<int>, top: list<int>, top_college: int} Ambassador IDs, and the college ID (0 if none).
	 */
	public static function run( int $season_id ): array {
		$season = Seasons::get( $season_id );
		$result = array(
			'campus_leads' => array(),
			'top'          => array(),
			'top_college'  => 0,
		);
		if ( null === $season ) {
			return $result;
		}

		$rows    = Leaderboard::standings( $season_id );
		$minimum = $season['thresholds']['gold'];

		foreach ( $rows as $row ) {
			if ( 1 === $row['college_rank'] && 0 !== $row['college_id'] && $row['approved'] >= $minimum ) {
				Rewards::add( $row['ambassador_id'], $season_id, 'campus_lead' );
				Rewards::add( $row['ambassador_id'], $season_id, 'career_session' );
				$result['campus_leads'][] = $row['ambassador_id'];
			}
		}

		foreach ( array_slice( $rows, 0, 3 ) as $row ) {
			if ( $row['approved'] > 0 ) {
				Rewards::add( $row['ambassador_id'], $season_id, 'intern_offer' );
				$result['top'][] = $row['ambassador_id'];
			}
		}

		$colleges = Leaderboard::colleges( $season_id );
		if ( array() !== $colleges && $colleges[0]['approved'] > 0 ) {
			Rewards::add( 0, $season_id, 'top_college', 'pending', (string) $colleges[0]['college_id'] );
			$result['top_college'] = $colleges[0]['college_id'];
		}

		Log::add( 0, 'amb_season', $season_id, 'season_end', '', (string) wp_json_encode( $result ) );

		return $result;
	}
}
