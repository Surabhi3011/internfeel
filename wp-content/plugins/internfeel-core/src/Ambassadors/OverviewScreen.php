<?php
/**
 * Ambassadors → Overview (spec "Admin workflow", tab 5): the season's numbers and a chart of
 * experiences approved each day.
 *
 * @package InternFeel
 */

declare(strict_types=1);

namespace InternFeel\Ambassadors;

defined( 'ABSPATH' ) || exit;

/**
 * The Overview tab.
 */
final class OverviewScreen {

	/**
	 * The season's numbers.
	 *
	 * @param int $season_id Season.
	 * @return array{ambassadors: int, colleges: int, clicks: int, signups: int, submitted: int, approved: int, rate: float|null, tiers: array<string, int>}
	 */
	public static function stats( int $season_id ): array {
		$stats    = array(
			'ambassadors' => 0,
			'colleges'    => 0,
			'clicks'      => 0,
			'signups'     => 0,
			'submitted'   => 0,
			'approved'    => 0,
			'rate'        => null,
			'tiers'       => array(
				'none'   => 0,
				'bronze' => 0,
				'silver' => 0,
				'gold'   => 0,
			),
		);
		$colleges = array();
		$decided  = 0;
		foreach ( Roster::for_season( $season_id, 'active' ) as $ambassador ) {
			$summary = Credit::summary( $ambassador['id'] );
			++$stats['ambassadors'];
			$stats['clicks']        += $summary['clicks'];
			$stats['signups']       += $summary['signups'];
			$stats['submitted']     += $summary['submitted'];
			$stats['approved']      += $ambassador['approved_count'];
			$decided                += $summary['approved'] + $summary['not_approved'];
			$tier                    = $ambassador['current_tier'];
			$stats['tiers'][ $tier ] = ( $stats['tiers'][ $tier ] ?? 0 ) + 1;
			if ( $ambassador['college_id'] > 0 ) {
				$colleges[ Colleges::resolve( $ambassador['college_id'] ) ] = true;
			}
		}
		$stats['colleges'] = count( $colleges );
		$stats['rate']     = $decided > 0 ? $stats['approved'] / $decided : null;

		return $stats;
	}

	/**
	 * Experiences that started counting each day of the season, oldest first.
	 *
	 * @param int $season_id Season.
	 * @return array<string, int> Y-m-d (site time) => count.
	 */
	public static function daily( int $season_id ): array {
		global $wpdb;

		$season = Seasons::get( $season_id );
		$ids    = array_column( Roster::for_season( $season_id ), 'id' );
		if ( null === $season || array() === $ids ) {
			return array();
		}

		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$sql          = "SELECT t.meta_value FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} a ON a.post_id = p.ID AND a.meta_key = %s AND a.meta_value IN ({$placeholders}) JOIN {$wpdb->postmeta} c ON c.post_id = p.ID AND c.meta_key = %s AND c.meta_value = '1' JOIN {$wpdb->postmeta} t ON t.post_id = p.ID AND t.meta_key = %s WHERE p.post_status = 'publish'";
		$rows         = $wpdb->get_col( $wpdb->prepare( $sql, Links::POST_META, ...array_merge( $ids, array( Credit::META, Credit::AT_META ) ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- one season's counted experiences; $sql holds only placeholders.

		$days  = array();
		$start = Seasons::timestamp( $season['starts_at'] );
		$end   = min( time(), Seasons::timestamp( $season['review_ends_at'] ) );
		for ( $day = $start; $day <= $end; $day += DAY_IN_SECONDS ) {
			$days[ (string) wp_date( 'Y-m-d', $day ) ] = 0;
		}
		foreach ( $rows as $at ) {
			$key = (string) wp_date( 'Y-m-d', Seasons::timestamp( (string) $at ) );
			if ( isset( $days[ $key ] ) ) {
				++$days[ $key ];
			}
		}

		return $days;
	}

	/**
	 * The tab.
	 */
	public static function render(): void {
		$season = Admin::chosen_season();
		if ( null === $season ) {
			echo '<p>' . esc_html__( 'Create a season first.', 'internfeel' ) . '</p>';
			return;
		}
		$stats = self::stats( $season['id'] );
		$days  = self::daily( $season['id'] );
		$max   = array() === $days ? 1 : max( 1, ...array_values( $days ) );
		$cards = array(
			__( 'Active ambassadors', 'internfeel' ) => (string) $stats['ambassadors'],
			__( 'Colleges covered', 'internfeel' )   => (string) $stats['colleges'],
			__( 'Link clicks', 'internfeel' )        => (string) $stats['clicks'],
			__( 'Sign-ups', 'internfeel' )           => (string) $stats['signups'],
			__( 'Submissions', 'internfeel' )        => (string) $stats['submitted'],
			__( 'Approved', 'internfeel' )           => (string) $stats['approved'],
			__( 'Approval rate', 'internfeel' )      => null === $stats['rate'] ? '—' : round( $stats['rate'] * 100 ) . '%',
		);

		Admin::season_picker( 'overview', $season['id'] );
		?>
		<h2><?php echo esc_html( $season['name'] . ' · ' . ( SeasonsScreen::status_labels()[ $season['status'] ] ?? $season['status'] ) ); ?></h2>
		<div class="if-amb-cards">
			<?php foreach ( $cards as $label => $value ) : ?>
				<div class="if-amb-card"><strong><?php echo esc_html( $value ); ?></strong><?php echo esc_html( $label ); ?></div>
			<?php endforeach; ?>
		</div>
		<p>
			<?php
			echo esc_html(
				sprintf(
					/* translators: 1-4: number of ambassadors in each tier. */
					__( 'Ambassadors per tier: none %1$d · Bronze %2$d · Silver %3$d · Gold %4$d', 'internfeel' ),
					$stats['tiers']['none'],
					$stats['tiers']['bronze'],
					$stats['tiers']['silver'],
					$stats['tiers']['gold']
				)
			);
			?>
		</p>

		<h2><?php esc_html_e( 'Approved each day', 'internfeel' ); ?></h2>
		<?php if ( array() === $days ) : ?>
			<p><?php esc_html_e( 'The chart starts when the season does.', 'internfeel' ); ?></p>
		<?php else : ?>
			<div class="if-amb-chart" role="img" aria-label="<?php echo esc_attr( sprintf( /* translators: %d: total approved. */ __( 'Approved experiences per day, %d in total', 'internfeel' ), array_sum( $days ) ) ); ?>">
				<?php foreach ( $days as $day => $count ) : ?>
					<span title="<?php echo esc_attr( $day . ': ' . $count ); ?>" style="height: <?php echo esc_attr( (string) max( 2, (int) round( $count / $max * 120 ) ) ); ?>px"></span>
				<?php endforeach; ?>
			</div>
			<p class="description"><?php echo esc_html( array_key_first( $days ) . ' – ' . array_key_last( $days ) . ' · ' . sprintf( /* translators: %d: highest daily count. */ __( 'tallest bar: %d', 'internfeel' ), $max ) ); ?></p>
			<details>
				<summary><?php esc_html_e( 'As a table', 'internfeel' ); ?></summary>
				<table class="widefat striped" style="max-width: 24rem;">
					<thead><tr><th scope="col"><?php esc_html_e( 'Day', 'internfeel' ); ?></th><th scope="col"><?php esc_html_e( 'Approved', 'internfeel' ); ?></th></tr></thead>
					<tbody>
						<?php foreach ( array_filter( $days ) as $day => $count ) : ?>
							<tr><td><?php echo esc_html( $day ); ?></td><td><?php echo esc_html( (string) $count ); ?></td></tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</details>
		<?php endif; ?>
		<style>
			.if-amb-chart { display: flex; align-items: flex-end; gap: 2px; height: 124px; padding: 2px; overflow-x: auto; background: #fff; border: 1px solid #c3c4c7; }
			.if-amb-chart span { flex: 0 0 8px; background: #297777; }
		</style>
		<?php
	}
}
