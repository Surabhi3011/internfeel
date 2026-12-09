<?php
/**
 * Season rankings (spec "Leaderboard" and "Tie-breakers"): by approved experiences, then approval
 * rate, then who reached their count first. Everyone active is ranked; opting out only hides an
 * ambassador from the public pages.
 *
 * @package InternFeel
 */

declare(strict_types=1);

namespace InternFeel\Ambassadors;

defined( 'ABSPATH' ) || exit;

/**
 * Live standings, and a frozen snapshot once the season moves to review.
 *
 * @phpstan-type Standing array{ambassador_id: int, user_id: int, name: string, college_id: int, college: string, approved: int, rate: float, reached_at: string, opt_out: bool, tier: string, rank: int, college_rank: int}
 */
final class Leaderboard {

	public const SNAPSHOT_OPTION = 'if_amb_snapshot_';

	/**
	 * Standings for a season: the frozen snapshot once there is one, else live.
	 *
	 * @param int $season_id Season.
	 * @return list<array<string, mixed>>
	 * @phpstan-return list<Standing>
	 */
	public static function standings( int $season_id ): array {
		$snapshot = get_option( self::SNAPSHOT_OPTION . $season_id );
		if ( is_array( $snapshot ) && isset( $snapshot['rows'] ) && is_array( $snapshot['rows'] ) ) {
			/**
			 * The frozen rows.
			 *
			 * @phpstan-var list<Standing> $rows
			 */
			$rows = $snapshot['rows'];

			return $rows;
		}

		return self::live( $season_id );
	}

	/**
	 * Live standings for a season, computed now.
	 *
	 * @param int $season_id Season.
	 * @return list<array<string, mixed>>
	 * @phpstan-return list<Standing>
	 */
	public static function live( int $season_id ): array {
		$rows = array();
		foreach ( Roster::for_season( $season_id, 'active' ) as $ambassador ) {
			$summary = Credit::summary( $ambassador['id'] );
			$rows[]  = array(
				'ambassador_id' => $ambassador['id'],
				'user_id'       => $ambassador['user_id'],
				'name'          => Roster::name( $ambassador['user_id'] ),
				'college_id'    => Colleges::resolve( $ambassador['college_id'] ),
				'college'       => Colleges::label( $ambassador['college_id'] ),
				'approved'      => $ambassador['approved_count'],
				'rate'          => (float) ( $summary['rate'] ?? 0.0 ),
				'reached_at'    => $ambassador['last_credit_at'],
				'opt_out'       => $ambassador['leaderboard_opt_out'],
				'tier'          => $ambassador['current_tier'],
				'rank'          => 0,
				'college_rank'  => 0,
			);
		}

		usort( $rows, array( self::class, 'compare' ) );

		$per_college = array();
		foreach ( $rows as $index => $row ) {
			$rows[ $index ]['rank']         = $index + 1;
			$college                        = $row['college_id'];
			$per_college[ $college ]        = ( $per_college[ $college ] ?? 0 ) + 1;
			$rows[ $index ]['college_rank'] = $per_college[ $college ];
		}

		return $rows;
	}

	/**
	 * The tie-breakers: more approved, then a higher approval rate, then reaching the count earlier.
	 *
	 * @param array<string, mixed> $a One standing.
	 * @param array<string, mixed> $b Another.
	 * @phpstan-param Standing $a
	 * @phpstan-param Standing $b
	 * @return int
	 */
	public static function compare( array $a, array $b ): int {
		if ( $a['approved'] !== $b['approved'] ) {
			return $b['approved'] <=> $a['approved'];
		}
		if ( abs( $a['rate'] - $b['rate'] ) > 0.0001 ) {
			return $b['rate'] <=> $a['rate'];
		}
		// Nobody credited yet sorts last; then earlier first.
		$at = '' === $a['reached_at'] ? '9999' : $a['reached_at'];
		$bt = '' === $b['reached_at'] ? '9999' : $b['reached_at'];

		return 0 !== ( $at <=> $bt ) ? $at <=> $bt : $a['ambassador_id'] <=> $b['ambassador_id'];
	}

	/**
	 * One ambassador's standing.
	 *
	 * @param int $ambassador_id Ambassador.
	 * @return array<string, mixed>|null
	 * @phpstan-return Standing|null
	 */
	public static function for_ambassador( int $ambassador_id ): ?array {
		$ambassador = Roster::get( $ambassador_id );
		if ( null === $ambassador ) {
			return null;
		}
		foreach ( self::standings( $ambassador['season_id'] ) as $row ) {
			if ( $row['ambassador_id'] === $ambassador_id ) {
				return $row;
			}
		}

		return null;
	}

	/**
	 * Colleges ranked by their ambassadors' total approved experiences (opted-out ambassadors still
	 * count toward their college's total).
	 *
	 * @param int $season_id Season.
	 * @return list<array{college_id: int, college: string, approved: int, ambassadors: int, rank: int}>
	 */
	public static function colleges( int $season_id ): array {
		$totals = array();
		foreach ( self::standings( $season_id ) as $row ) {
			if ( 0 === $row['college_id'] ) {
				continue;
			}
			$id = $row['college_id'];
			if ( ! isset( $totals[ $id ] ) ) {
				$totals[ $id ] = array(
					'college_id'  => $id,
					'college'     => $row['college'],
					'approved'    => 0,
					'ambassadors' => 0,
					'rank'        => 0,
				);
			}
			$totals[ $id ]['approved'] += $row['approved'];
			++$totals[ $id ]['ambassadors'];
		}
		$totals = array_values( $totals );
		usort( $totals, static fn( array $a, array $b ): int => $a['approved'] !== $b['approved'] ? $b['approved'] <=> $a['approved'] : strcmp( $a['college'], $b['college'] ) );
		foreach ( $totals as $index => $total ) {
			$totals[ $index ]['rank'] = $index + 1;
		}

		return $totals;
	}

	/**
	 * Public rows: without opted-out ambassadors.
	 *
	 * @param int $season_id Season.
	 * @return list<array<string, mixed>>
	 * @phpstan-return list<Standing>
	 */
	public static function public_rows( int $season_id ): array {
		// The opt-out is read live, so it applies to a frozen snapshot too.
		return array_values(
			array_filter(
				self::standings( $season_id ),
				static function ( array $row ): bool {
					$ambassador = Roster::get( $row['ambassador_id'] );

					return null !== $ambassador && ! $ambassador['leaderboard_opt_out'] && 'active' === $ambassador['status'];
				}
			)
		);
	}

	/**
	 * Freeze the standings for a season (run when it moves to review, and again when it closes).
	 *
	 * @param int $season_id Season.
	 */
	public static function freeze( int $season_id ): void {
		update_option(
			self::SNAPSHOT_OPTION . $season_id,
			array(
				'frozen_at' => current_time( 'mysql', true ),
				'rows'      => self::live( $season_id ),
			),
			false
		);
	}

	/**
	 * Drop a frozen snapshot (a season moved back to active).
	 *
	 * @param int $season_id Season.
	 */
	public static function unfreeze( int $season_id ): void {
		delete_option( self::SNAPSHOT_OPTION . $season_id );
	}
}
