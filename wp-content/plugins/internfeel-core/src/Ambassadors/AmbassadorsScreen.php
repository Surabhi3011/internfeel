<?php
/**
 * Ambassadors → Ambassadors: everyone in a season, their link and counts; add someone by email,
 * remove someone with a reason.
 *
 * @package InternFeel
 */

declare(strict_types=1);

namespace InternFeel\Ambassadors;

use InternFeel\Moderation\Log;

defined( 'ABSPATH' ) || exit;

/**
 * The Ambassadors tab.
 */
final class AmbassadorsScreen {

	/**
	 * The table and the forms.
	 */
	public static function render(): void {
		$season = Admin::chosen_season();
		if ( null === $season ) {
			echo '<p>' . esc_html__( 'Create a season first.', 'internfeel' ) . '</p>';
			return;
		}

		$rows = Roster::for_season( $season['id'] );
		Admin::season_picker( 'ambassadors', $season['id'] );
		?>
		<h2>
			<?php
			/* translators: %s: season name. */
			echo esc_html( sprintf( __( 'Ambassadors in %s', 'internfeel' ), $season['name'] ) );
			?>
		</h2>
		<?php
		/**
		 * Above the ambassadors table: export links and the like.
		 *
		 * @param array<string, mixed> $season Season shown.
		 */
		do_action( 'if_amb_admin_ambassadors_top', $season );
		?>
		<?php if ( array() === $rows ) : ?>
			<p><?php esc_html_e( 'No ambassadors in this season yet.', 'internfeel' ); ?></p>
		<?php else : ?>
			<table class="widefat striped">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Name', 'internfeel' ); ?></th>
						<th scope="col"><?php esc_html_e( 'College', 'internfeel' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Link', 'internfeel' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Tier', 'internfeel' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Clicks', 'internfeel' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Sign-ups', 'internfeel' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Approved', 'internfeel' ); ?></th>
						<?php
						/**
						 * Extra column headings.
						 */
						do_action( 'if_amb_admin_ambassadors_head' );
						?>
						<th scope="col"><?php esc_html_e( 'Status', 'internfeel' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $rows as $row ) : ?>
						<tr>
							<td>
								<a href="<?php echo esc_url( get_edit_user_link( $row['user_id'] ) ); ?>"><?php echo esc_html( Roster::name( $row['user_id'] ) ); ?></a>
								<?php if ( $row['is_senior'] ) : ?>
									<br><em><?php esc_html_e( 'Senior Ambassador', 'internfeel' ); ?></em>
								<?php endif; ?>
								<?php if ( $row['flagged'] ) : ?>
									<br><span class="if-amb-flag"><?php esc_html_e( 'Flagged for review', 'internfeel' ); ?></span>
								<?php endif; ?>
							</td>
							<td><?php echo esc_html( Colleges::label( $row['college_id'] ) ); ?></td>
							<td><code><?php echo esc_html( $row['referral_code'] ); ?></code></td>
							<td><?php echo esc_html( ucfirst( $row['current_tier'] ) ); ?></td>
							<td><?php echo esc_html( number_format_i18n( Links::count( $row['id'], 'click' ) ) ); ?></td>
							<td><?php echo esc_html( number_format_i18n( Links::count( $row['id'], 'signup' ) ) ); ?></td>
							<td><?php echo esc_html( number_format_i18n( $row['approved_count'] ) ); ?></td>
							<?php
							/**
							 * Extra columns for one ambassador.
							 *
							 * @param array<string, mixed> $row Ambassador.
							 */
							do_action( 'if_amb_admin_ambassadors_row', $row );
							?>
							<td>
								<?php if ( 'removed' === $row['status'] ) : ?>
									<?php
									/* translators: %s: reason. */
									echo esc_html( sprintf( __( 'Removed: %s', 'internfeel' ), $row['removed_reason'] ) );
									?>
								<?php else : ?>
									<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="if-amb-inline">
										<?php Admin::form_fields( 'remove_ambassador', 'ambassadors' ); ?>
										<input type="hidden" name="back_season" value="<?php echo esc_attr( (string) $season['id'] ); ?>">
										<input type="hidden" name="ambassador_id" value="<?php echo esc_attr( (string) $row['id'] ); ?>">
										<label class="screen-reader-text" for="if-remove-<?php echo esc_attr( (string) $row['id'] ); ?>"><?php esc_html_e( 'Reason for removal', 'internfeel' ); ?></label>
										<input id="if-remove-<?php echo esc_attr( (string) $row['id'] ); ?>" name="reason" type="text" required placeholder="<?php esc_attr_e( 'Reason for removal', 'internfeel' ); ?>">
										<button class="button button-link-delete" type="submit"><?php esc_html_e( 'Remove', 'internfeel' ); ?></button>
									</form>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>

		<h2><?php esc_html_e( 'Add an ambassador', 'internfeel' ); ?></h2>
		<p><?php esc_html_e( 'Applications are the usual way in. Use this for someone you have approved outside the form.', 'internfeel' ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="if-amb-inline">
			<?php Admin::form_fields( 'add_ambassador', 'ambassadors' ); ?>
			<input type="hidden" name="season_id" value="<?php echo esc_attr( (string) $season['id'] ); ?>">
			<input type="hidden" name="back_season" value="<?php echo esc_attr( (string) $season['id'] ); ?>">
			<label for="if-amb-email"><?php esc_html_e( 'Student’s email', 'internfeel' ); ?></label>
			<input id="if-amb-email" name="email" type="email" required class="regular-text">
			<button class="button button-primary" type="submit"><?php esc_html_e( 'Add to this season', 'internfeel' ); ?></button>
		</form>
		<?php
	}

	/**
	 * Add a student by email.
	 *
	 * @param array<string, mixed> $post  Unslashed form input.
	 * @param int                  $actor Admin.
	 * @return string|\WP_Error
	 */
	public static function add( array $post, int $actor ): string|\WP_Error {
		$user = get_user_by( 'email', sanitize_email( (string) ( $post['email'] ?? '' ) ) );
		if ( ! $user instanceof \WP_User ) {
			return new \WP_Error( 'if_amb_user', __( 'No account uses that email.', 'internfeel' ) );
		}
		$id = Roster::create( $user->ID, absint( $post['season_id'] ?? 0 ) );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		Log::add( $actor, 'ambassador', $id, 'add' );

		/**
		 * An ambassador was added or approved.
		 *
		 * @param int $id Ambassador ID.
		 */
		do_action( 'if_amb_added', $id );

		/* translators: %s: student's name. */
		return sprintf( __( '%s is now an ambassador.', 'internfeel' ), Roster::name( $user->ID ) );
	}

	/**
	 * Remove an ambassador with a reason.
	 *
	 * @param array<string, mixed> $post  Unslashed form input.
	 * @param int                  $actor Admin.
	 * @return string|\WP_Error
	 */
	public static function remove( array $post, int $actor ): string|\WP_Error {
		$result = Roster::remove( absint( $post['ambassador_id'] ?? 0 ), (string) ( $post['reason'] ?? '' ), $actor );

		return is_wp_error( $result ) ? $result : __( 'Ambassador removed and logged.', 'internfeel' );
	}
}
