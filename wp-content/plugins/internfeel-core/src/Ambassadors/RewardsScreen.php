<?php
/**
 * Ambassadors → Rewards (spec "Admin workflow", tab 4): the season's pending rewards with fulfil and
 * skip, the remaining founder-time caps, and the monthly awards.
 *
 * @package InternFeel
 */

declare(strict_types=1);

namespace InternFeel\Ambassadors;

use InternFeel\Moderation\Log;

defined( 'ABSPATH' ) || exit;

/**
 * The Rewards tab.
 */
final class RewardsScreen {

	/**
	 * Caps, the pending queue, the awards forms and the decided rewards.
	 */
	public static function render(): void {
		$season = Admin::chosen_season();
		if ( null === $season ) {
			echo '<p>' . esc_html__( 'Create a season first.', 'internfeel' ) . '</p>';
			return;
		}
		$labels  = Rewards::labels();
		$pending = Rewards::for_season( $season['id'], 'pending' );
		$caps    = array(
			'linkedin_recommendation' => __( 'Recommendations', 'internfeel' ),
			'career_session'          => __( 'Career sessions', 'internfeel' ),
			'intern_offer'            => __( 'Internship offers', 'internfeel' ),
		);

		Admin::season_picker( 'rewards', $season['id'] );
		?>
		<div class="if-amb-cards">
			<?php foreach ( $caps as $type => $label ) : ?>
				<div class="if-amb-card">
					<strong><?php echo esc_html( Rewards::used( $season['id'], $type ) . ' / ' . Rewards::cap( $season['id'], $type ) ); ?></strong>
					<?php
					/* translators: %s: reward, such as "Recommendations". */
					echo esc_html( sprintf( __( '%s used', 'internfeel' ), $label ) );
					?>
				</div>
			<?php endforeach; ?>
		</div>

		<h2>
			<?php
			/* translators: %s: season name. */
			echo esc_html( sprintf( __( 'Waiting in %s', 'internfeel' ), $season['name'] ) );
			?>
		</h2>
		<?php if ( array() === $pending ) : ?>
			<p><?php esc_html_e( 'Nothing waiting.', 'internfeel' ); ?></p>
		<?php else : ?>
			<table class="widefat striped">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Reward', 'internfeel' ); ?></th>
						<th scope="col"><?php esc_html_e( 'For', 'internfeel' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Since', 'internfeel' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Decision', 'internfeel' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $pending as $reward ) : ?>
						<tr>
							<td><?php echo esc_html( $labels[ $reward['reward_type'] ] ?? $reward['reward_type'] ); ?></td>
							<td><?php echo esc_html( self::subject( $reward ) ); ?></td>
							<td><?php echo esc_html( Seasons::local( $reward['created_at'], 'j M Y' ) ); ?></td>
							<td>
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="if-amb-inline">
									<?php Admin::form_fields( 'decide_reward', 'rewards' ); ?>
									<input type="hidden" name="back_season" value="<?php echo esc_attr( (string) $season['id'] ); ?>">
									<input type="hidden" name="reward_id" value="<?php echo esc_attr( (string) $reward['id'] ); ?>">
									<label class="screen-reader-text" for="if-reward-note-<?php echo esc_attr( (string) $reward['id'] ); ?>"><?php esc_html_e( 'Note', 'internfeel' ); ?></label>
									<input id="if-reward-note-<?php echo esc_attr( (string) $reward['id'] ); ?>" name="note" type="text" placeholder="<?php esc_attr_e( 'Note (optional)', 'internfeel' ); ?>">
									<button class="button button-primary" type="submit" name="status" value="fulfilled"><?php esc_html_e( 'Fulfilled', 'internfeel' ); ?></button>
									<button class="button" type="submit" name="status" value="skipped"><?php esc_html_e( 'Skip', 'internfeel' ); ?></button>
								</form>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>

		<?php self::render_awards( $season ); ?>

		<h2><?php esc_html_e( 'Decided', 'internfeel' ); ?></h2>
		<?php
		$decided = array_merge( Rewards::for_season( $season['id'], 'fulfilled' ), Rewards::for_season( $season['id'], 'skipped' ) );
		if ( array() === $decided ) {
			echo '<p>' . esc_html__( 'Nothing yet.', 'internfeel' ) . '</p>';
			return;
		}
		?>
		<ul>
			<?php foreach ( $decided as $reward ) : ?>
				<li>
					<?php
					echo esc_html(
						sprintf(
							/* translators: 1: reward, 2: who it is for, 3: fulfilled or skipped, 4: note. */
							__( '%1$s · %2$s · %3$s %4$s', 'internfeel' ),
							$labels[ $reward['reward_type'] ] ?? $reward['reward_type'],
							self::subject( $reward ),
							$reward['status'],
							'' === $reward['note'] ? '' : '(' . $reward['note'] . ')'
						)
					);
					?>
				</li>
			<?php endforeach; ?>
		</ul>
		<?php
	}

	/**
	 * Award Ambassador of the Month and Best Experience of the Month.
	 *
	 * @param array<string, mixed> $season Season.
	 * @phpstan-param array{id: int} $season
	 */
	private static function render_awards( array $season ): void {
		$ambassadors = Roster::for_season( $season['id'], 'active' );
		$experiences = array();
		foreach ( $ambassadors as $ambassador ) {
			foreach ( Credit::referrals( $ambassador['id'] ) as $referral ) {
				if ( 'approved' === $referral['status'] ) {
					$experiences[ $referral['id'] ] = Roster::name( $ambassador['user_id'] );
				}
			}
		}
		?>
		<h2><?php esc_html_e( 'Monthly awards', 'internfeel' ); ?></h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="if-amb-inline">
			<?php Admin::form_fields( 'award', 'rewards' ); ?>
			<input type="hidden" name="back_season" value="<?php echo esc_attr( (string) $season['id'] ); ?>">
			<input type="hidden" name="season_id" value="<?php echo esc_attr( (string) $season['id'] ); ?>">
			<input type="hidden" name="type" value="ambassador_of_month">
			<label for="if-award-amb"><?php esc_html_e( 'Ambassador of the Month', 'internfeel' ); ?></label>
			<select id="if-award-amb" name="ambassador_id" required>
				<option value=""><?php esc_html_e( 'Choose', 'internfeel' ); ?></option>
				<?php foreach ( $ambassadors as $ambassador ) : ?>
					<option value="<?php echo esc_attr( (string) $ambassador['id'] ); ?>"><?php echo esc_html( Roster::name( $ambassador['user_id'] ) . ' · ' . Colleges::label( $ambassador['college_id'] ) ); ?></option>
				<?php endforeach; ?>
			</select>
			<label for="if-award-amb-month"><?php esc_html_e( 'Month', 'internfeel' ); ?></label>
			<input id="if-award-amb-month" name="month" type="month" required value="<?php echo esc_attr( wp_date( 'Y-m' ) ); ?>">
			<button class="button button-primary" type="submit"><?php esc_html_e( 'Award', 'internfeel' ); ?></button>
		</form>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="if-amb-inline">
			<?php Admin::form_fields( 'award', 'rewards' ); ?>
			<input type="hidden" name="back_season" value="<?php echo esc_attr( (string) $season['id'] ); ?>">
			<input type="hidden" name="season_id" value="<?php echo esc_attr( (string) $season['id'] ); ?>">
			<input type="hidden" name="type" value="best_experience">
			<label for="if-award-exp"><?php esc_html_e( 'Best Experience of the Month', 'internfeel' ); ?></label>
			<select id="if-award-exp" name="post_id" required>
				<option value=""><?php esc_html_e( 'Choose an approved, ambassador-referred experience', 'internfeel' ); ?></option>
				<?php foreach ( $experiences as $post_id => $name ) : ?>
					<option value="<?php echo esc_attr( (string) $post_id ); ?>"><?php echo esc_html( get_the_title( $post_id ) . ' · ' . $name ); ?></option>
				<?php endforeach; ?>
			</select>
			<label for="if-award-exp-month"><?php esc_html_e( 'Month', 'internfeel' ); ?></label>
			<input id="if-award-exp-month" name="month" type="month" required value="<?php echo esc_attr( wp_date( 'Y-m' ) ); ?>">
			<button class="button button-primary" type="submit"><?php esc_html_e( 'Award', 'internfeel' ); ?></button>
		</form>
		<?php
	}

	/**
	 * Who or what a reward is for, in words.
	 *
	 * @param array<string, mixed> $reward Reward.
	 * @phpstan-param array{ambassador_id: int, reward_type: string, subject: string} $reward
	 * @return string
	 */
	public static function subject( array $reward ): string {
		if ( 'top_college' === $reward['reward_type'] ) {
			return Colleges::label( (int) $reward['subject'] );
		}
		$ambassador = Roster::get( $reward['ambassador_id'] );
		$name       = null === $ambassador ? '' : Roster::name( $ambassador['user_id'] ) . ' · ' . Colleges::label( $ambassador['college_id'] );
		if ( 'best_experience' === $reward['reward_type'] ) {
			list( $month, $post_id ) = array_pad( explode( ':', $reward['subject'] ), 2, '' );

			return $name . ' · ' . $month . ' · ' . get_the_title( (int) $post_id );
		}

		return '' === $reward['subject'] ? $name : $name . ' · ' . $reward['subject'];
	}

	/**
	 * Fulfil or skip a reward.
	 *
	 * @param array<string, mixed> $post  Unslashed form input.
	 * @param int                  $actor Admin.
	 * @return string|\WP_Error
	 */
	public static function decide( array $post, int $actor ): string|\WP_Error {
		$id     = absint( $post['reward_id'] ?? 0 );
		$status = sanitize_key( (string) ( $post['status'] ?? '' ) );
		$result = Rewards::decide( $id, $status, (string) ( $post['note'] ?? '' ) );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		Log::add( $actor, 'amb_reward', $id, $status );

		return 'fulfilled' === $status ? __( 'Marked fulfilled.', 'internfeel' ) : __( 'Skipped.', 'internfeel' );
	}

	/**
	 * Give a monthly award (fulfilled at once: it is the admin's own decision).
	 *
	 * @param array<string, mixed> $post  Unslashed form input.
	 * @param int                  $actor Admin.
	 * @return string|\WP_Error
	 */
	public static function award( array $post, int $actor ): string|\WP_Error {
		$type   = sanitize_key( (string) ( $post['type'] ?? '' ) );
		$season = absint( $post['season_id'] ?? 0 );
		$month  = (string) ( $post['month'] ?? '' );
		if ( 1 !== preg_match( '/^\d{4}-\d{2}$/', $month ) ) {
			return new \WP_Error( 'if_award_month', __( 'Choose a month.', 'internfeel' ) );
		}

		if ( 'best_experience' === $type ) {
			$post_id    = absint( $post['post_id'] ?? 0 );
			$ambassador = Roster::get( Links::referred_by( $post_id ) );
			if ( null === $ambassador || 'approved' !== Credit::referral_status( $post_id ) ) {
				return new \WP_Error( 'if_award_experience', __( 'Choose an approved experience an ambassador referred.', 'internfeel' ) );
			}
			$id = Rewards::add( $ambassador['id'], $season, 'best_experience', 'fulfilled', $month . ':' . $post_id );
		} elseif ( 'ambassador_of_month' === $type ) {
			$ambassador = Roster::get( absint( $post['ambassador_id'] ?? 0 ) );
			if ( null === $ambassador ) {
				return new \WP_Error( 'if_award_ambassador', __( 'Choose an ambassador.', 'internfeel' ) );
			}
			$id = Rewards::add( $ambassador['id'], $season, 'ambassador_of_month', 'fulfilled', $month );
		} else {
			return new \WP_Error( 'if_award_type', __( 'Unknown award.', 'internfeel' ) );
		}
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		Log::add( $actor, 'amb_reward', $id, 'award', $type );
		Notices::send(
			$ambassador['user_id'],
			'best_experience' === $type
				? __( 'An experience you referred is InternFeel’s Best Experience of the Month!', 'internfeel' )
				: __( 'You’re InternFeel’s Ambassador of the Month!', 'internfeel' ),
			Pages::url( 'wall-of-fame' ),
			'award:' . $id
		);

		return __( 'Awarded. It shows on the Wall of Fame.', 'internfeel' );
	}
}
