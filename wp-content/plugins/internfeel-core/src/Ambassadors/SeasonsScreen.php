<?php
/**
 * Ambassadors → Seasons: create and edit seasons (dates, thresholds, caps, WhatsApp link) and change
 * their status with a confirmation step.
 *
 * @package InternFeel
 */

declare(strict_types=1);

namespace InternFeel\Ambassadors;

use InternFeel\Moderation\Log;

defined( 'ABSPATH' ) || exit;

/**
 * The Seasons tab.
 */
final class SeasonsScreen {

	/**
	 * Labels for each status.
	 *
	 * @return array<string, string>
	 */
	public static function status_labels(): array {
		return array(
			'draft'             => __( 'Draft', 'internfeel' ),
			'applications_open' => __( 'Applications open', 'internfeel' ),
			'active'            => __( 'Active', 'internfeel' ),
			'review'            => __( 'Review', 'internfeel' ),
			'closed'            => __( 'Closed', 'internfeel' ),
		);
	}

	/**
	 * The list of seasons, then the create or edit form.
	 */
	public static function render(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- choosing a season to edit.
		$editing = isset( $_GET['season'] ) ? Seasons::get( absint( $_GET['season'] ) ) : null;
		$labels  = self::status_labels();
		$seasons = Seasons::all();
		?>
		<h2><?php esc_html_e( 'Seasons', 'internfeel' ); ?></h2>
		<?php if ( array() === $seasons ) : ?>
			<p><?php esc_html_e( 'No seasons yet. Create the first one below.', 'internfeel' ); ?></p>
		<?php else : ?>
			<table class="widefat striped">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Season', 'internfeel' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Applications', 'internfeel' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Runs', 'internfeel' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Review ends', 'internfeel' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Bronze / Silver / Gold', 'internfeel' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Status', 'internfeel' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $seasons as $season ) : ?>
						<tr>
							<td><a href="<?php echo esc_url( Admin::url( 'seasons', array( 'season' => $season['id'] ) ) ); ?>"><?php echo esc_html( $season['name'] ); ?></a></td>
							<td><?php echo esc_html( Seasons::local( $season['applications_open_at'] ) . ' – ' . Seasons::local( $season['applications_close_at'] ) ); ?></td>
							<td><?php echo esc_html( Seasons::local( $season['starts_at'] ) . ' – ' . Seasons::local( $season['ends_at'] ) ); ?></td>
							<td><?php echo esc_html( Seasons::local( $season['review_ends_at'] ) ); ?></td>
							<td><?php echo esc_html( implode( ' / ', $season['thresholds'] ) ); ?></td>
							<td><strong><?php echo esc_html( $labels[ $season['status'] ] ?? $season['status'] ); ?></strong></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			<p class="description"><?php esc_html_e( 'Moving a season to Review freezes the leaderboard and works out Campus Leads, the national top 3 and the top college for you to confirm in Rewards. Experiences only earn credit while a season is Active and between its start and end dates.', 'internfeel' ); ?></p>
		<?php endif; ?>

		<?php if ( null !== $editing ) : ?>
			<?php self::render_status( $editing ); ?>
		<?php endif; ?>
		<?php self::render_form( $editing ); ?>
		<?php
	}

	/**
	 * Change a season's status, with an "I'm sure" tick.
	 *
	 * @param array<string, mixed> $season Season.
	 */
	private static function render_status( array $season ): void {
		$labels = self::status_labels();
		?>
		<h2>
			<?php
			/* translators: %s: season name. */
			echo esc_html( sprintf( __( '%s status', 'internfeel' ), (string) $season['name'] ) );
			?>
		</h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="if-amb-inline">
			<?php Admin::form_fields( 'season_status', 'seasons' ); ?>
			<input type="hidden" name="season_id" value="<?php echo esc_attr( (string) $season['id'] ); ?>">
			<input type="hidden" name="back_season" value="<?php echo esc_attr( (string) $season['id'] ); ?>">
			<label for="if-season-status"><?php esc_html_e( 'New status', 'internfeel' ); ?></label>
			<select id="if-season-status" name="status">
				<?php foreach ( $labels as $key => $label ) : ?>
					<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $key, $season['status'] ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
			<label><input type="checkbox" name="confirm" value="1" required> <?php esc_html_e( 'I’m sure', 'internfeel' ); ?></label>
			<button class="button button-primary" type="submit"><?php esc_html_e( 'Change status', 'internfeel' ); ?></button>
		</form>
		<?php
	}

	/**
	 * Create or edit a season.
	 *
	 * @param array<string, mixed>|null $season Season being edited, or null for a new one.
	 */
	private static function render_form( ?array $season ): void {
		$value      = static fn( string $key ): string => null === $season ? '' : Seasons::local( (string) $season[ $key ] );
		$thresholds = null === $season ? Seasons::DEFAULT_THRESHOLDS : (array) $season['thresholds'];
		$caps       = null === $season ? Seasons::DEFAULT_CAPS : (array) $season['caps'];
		$dates      = array(
			'applications_open_at'  => __( 'Applications open', 'internfeel' ),
			'applications_close_at' => __( 'Applications close', 'internfeel' ),
			'starts_at'             => __( 'Season starts', 'internfeel' ),
			'ends_at'               => __( 'Season ends', 'internfeel' ),
			'review_ends_at'        => __( 'Review ends', 'internfeel' ),
		);
		$tiers      = array(
			'bronze' => __( 'Bronze threshold', 'internfeel' ),
			'silver' => __( 'Silver threshold', 'internfeel' ),
			'gold'   => __( 'Gold threshold', 'internfeel' ),
		);
		$cap_labels = array(
			'recommendations' => __( 'LinkedIn recommendations', 'internfeel' ),
			'sessions'        => __( 'Campus Lead sessions', 'internfeel' ),
			'internships'     => __( 'Internship offers', 'internfeel' ),
		);
		?>
		<h2><?php echo null === $season ? esc_html__( 'New season', 'internfeel' ) : esc_html( sprintf( /* translators: %s: season name. */ __( 'Edit %s', 'internfeel' ), (string) $season['name'] ) ); ?></h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php Admin::form_fields( 'save_season', 'seasons' ); ?>
			<input type="hidden" name="season_id" value="<?php echo esc_attr( null === $season ? '0' : (string) $season['id'] ); ?>">
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="if-season-name"><?php esc_html_e( 'Name', 'internfeel' ); ?></label></th>
					<td><input id="if-season-name" name="name" type="text" class="regular-text" required value="<?php echo esc_attr( null === $season ? '' : (string) $season['name'] ); ?>" placeholder="Season 1"></td>
				</tr>
				<?php foreach ( $dates as $key => $label ) : ?>
					<tr>
						<th scope="row"><label for="if-season-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label></th>
						<td><input id="if-season-<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( $key ); ?>" type="date" required value="<?php echo esc_attr( $value( $key ) ); ?>"></td>
					</tr>
				<?php endforeach; ?>
				<?php foreach ( $tiers as $key => $label ) : ?>
					<tr>
						<th scope="row"><label for="if-threshold-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label></th>
						<td><input id="if-threshold-<?php echo esc_attr( $key ); ?>" name="thresholds[<?php echo esc_attr( $key ); ?>]" type="number" min="1" required value="<?php echo esc_attr( (string) $thresholds[ $key ] ); ?>"> <?php esc_html_e( 'approved experiences', 'internfeel' ); ?></td>
					</tr>
				<?php endforeach; ?>
				<?php foreach ( $cap_labels as $key => $label ) : ?>
					<tr>
						<th scope="row"><label for="if-cap-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label></th>
						<td><input id="if-cap-<?php echo esc_attr( $key ); ?>" name="caps[<?php echo esc_attr( $key ); ?>]" type="number" min="0" required value="<?php echo esc_attr( (string) $caps[ $key ] ); ?>"> <?php esc_html_e( 'per season', 'internfeel' ); ?></td>
					</tr>
				<?php endforeach; ?>
				<tr>
					<th scope="row"><label for="if-season-whatsapp"><?php esc_html_e( 'WhatsApp community invite link', 'internfeel' ); ?></label></th>
					<td><input id="if-season-whatsapp" name="whatsapp_link" type="url" class="regular-text" value="<?php echo esc_attr( null === $season ? '' : (string) $season['whatsapp_link'] ); ?>" placeholder="https://chat.whatsapp.com/…">
						<p class="description"><?php esc_html_e( 'Shown to this season’s ambassadors on their dashboard only.', 'internfeel' ); ?></p></td>
				</tr>
			</table>
			<p class="description"><?php esc_html_e( 'Dates are in the site’s time zone. Opening dates start at 00:00; closing dates end at 23:59.', 'internfeel' ); ?></p>
			<?php submit_button( null === $season ? __( 'Create season', 'internfeel' ) : __( 'Save season', 'internfeel' ) ); ?>
		</form>
		<?php
	}

	/**
	 * Save the form.
	 *
	 * @param array<string, mixed> $post  Unslashed form input.
	 * @param int                  $actor Admin.
	 * @return string|\WP_Error
	 */
	public static function save( array $post, int $actor ): string|\WP_Error {
		$id     = absint( $post['season_id'] ?? 0 );
		$result = Seasons::save( $post, $id );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		Log::add( $actor, 'amb_season', $result, 0 === $id ? 'create' : 'edit' );

		return 0 === $id ? __( 'Season created as a draft.', 'internfeel' ) : __( 'Season saved.', 'internfeel' );
	}

	/**
	 * Change a season's status, once the admin has ticked "I'm sure".
	 *
	 * @param array<string, mixed> $post  Unslashed form input.
	 * @param int                  $actor Admin.
	 * @return string|\WP_Error
	 */
	public static function status( array $post, int $actor ): string|\WP_Error {
		if ( empty( $post['confirm'] ) ) {
			return new \WP_Error( 'if_confirm', __( 'Tick “I’m sure” to change a season’s status.', 'internfeel' ) );
		}
		$status = sanitize_key( (string) ( $post['status'] ?? '' ) );
		$result = Seasons::set_status( absint( $post['season_id'] ?? 0 ), $status, $actor );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		/* translators: %s: status, such as "Active". */
		return sprintf( __( 'Season is now %s.', 'internfeel' ), self::status_labels()[ $status ] ?? $status );
	}
}
