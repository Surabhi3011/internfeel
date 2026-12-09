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

	public const EXPORT = 'if_amb_export';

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
			<p><a class="button" href="
			<?php
			echo esc_url(
				wp_nonce_url(
					add_query_arg(
						array(
							'action' => self::EXPORT,
							'season' => $season['id'],
						),
						admin_url( 'admin-post.php' )
					),
					self::EXPORT
				)
			);
			?>
										"><?php esc_html_e( 'Export to CSV', 'internfeel' ); ?></a></p>
			<p class="description"><?php esc_html_e( 'Flagged: a Fraud decision on a referred experience, or under 50% approved with at least 5 submissions. Review these first.', 'internfeel' ); ?></p>
			<div style="overflow-x: auto;">
			<table class="widefat striped">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Name', 'internfeel' ); ?></th>
						<th scope="col"><?php esc_html_e( 'College', 'internfeel' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Code', 'internfeel' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Tier', 'internfeel' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Clicks', 'internfeel' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Sign-ups', 'internfeel' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Approved', 'internfeel' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Pending', 'internfeel' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Rejected', 'internfeel' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Approval rate', 'internfeel' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Last activity', 'internfeel' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Certificate', 'internfeel' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Note', 'internfeel' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Status', 'internfeel' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $rows as $row ) : ?>
						<?php
						$stats       = Credit::summary( $row['id'] );
						$certificate = AmbassadorCertificates::current( $row['id'] );
						?>
						<tr>
							<td>
								<a href="<?php echo esc_url( get_edit_user_link( $row['user_id'] ) ); ?>"><?php echo esc_html( Roster::name( $row['user_id'] ) ); ?></a>
								<?php if ( $row['is_senior'] ) : ?>
									<br><em><?php esc_html_e( 'Senior Ambassador', 'internfeel' ); ?></em>
								<?php endif; ?>
								<?php if ( $row['flagged'] || $stats['low_rate'] ) : ?>
									<br><span class="if-amb-flag"><?php esc_html_e( 'Flagged for review', 'internfeel' ); ?></span>
								<?php endif; ?>
							</td>
							<td><?php echo esc_html( Colleges::label( $row['college_id'] ) ); ?></td>
							<td><code><?php echo esc_html( $row['referral_code'] ); ?></code></td>
							<td><?php echo esc_html( ucfirst( $row['current_tier'] ) ); ?></td>
							<td><?php echo esc_html( number_format_i18n( $stats['clicks'] ) ); ?></td>
							<td><?php echo esc_html( number_format_i18n( $stats['signups'] ) ); ?></td>
							<td><?php echo esc_html( number_format_i18n( $row['approved_count'] ) ); ?></td>
							<td><?php echo esc_html( number_format_i18n( $stats['pending'] ) ); ?></td>
							<td><?php echo esc_html( number_format_i18n( $stats['not_approved'] ) ); ?></td>
							<td class="<?php echo $stats['low_rate'] ? 'if-amb-flag' : ''; ?>"><?php echo null === $stats['rate'] ? '—' : esc_html( (string) round( $stats['rate'] * 100 ) . '%' ); ?></td>
							<td><?php echo '' === $stats['last_activity'] ? '—' : esc_html( Seasons::local( $stats['last_activity'], 'j M' ) ); ?></td>
							<td>
								<?php if ( null !== $certificate ) : ?>
									<code><?php echo esc_html( $certificate['id'] ); ?></code>
									<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="if-amb-inline">
										<?php Admin::form_fields( 'revoke_certificate', 'ambassadors' ); ?>
										<input type="hidden" name="back_season" value="<?php echo esc_attr( (string) $season['id'] ); ?>">
										<input type="hidden" name="certificate" value="<?php echo esc_attr( $certificate['id'] ); ?>">
										<label class="screen-reader-text" for="if-revoke-<?php echo esc_attr( $certificate['id'] ); ?>"><?php esc_html_e( 'Reason for revoking', 'internfeel' ); ?></label>
										<input id="if-revoke-<?php echo esc_attr( $certificate['id'] ); ?>" name="reason" type="text" required placeholder="<?php esc_attr_e( 'Reason', 'internfeel' ); ?>">
										<button class="button button-link-delete" type="submit"><?php esc_html_e( 'Revoke', 'internfeel' ); ?></button>
									</form>
								<?php else : ?>
									—
								<?php endif; ?>
							</td>
							<td>
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="if-amb-inline">
									<?php Admin::form_fields( 'ambassador_note', 'ambassadors' ); ?>
									<input type="hidden" name="back_season" value="<?php echo esc_attr( (string) $season['id'] ); ?>">
									<input type="hidden" name="ambassador_id" value="<?php echo esc_attr( (string) $row['id'] ); ?>">
									<label class="screen-reader-text" for="if-note-<?php echo esc_attr( (string) $row['id'] ); ?>"><?php esc_html_e( 'Note for admins', 'internfeel' ); ?></label>
									<textarea id="if-note-<?php echo esc_attr( (string) $row['id'] ); ?>" name="note" rows="2"><?php echo esc_textarea( $row['note'] ); ?></textarea>
									<button class="button" type="submit"><?php esc_html_e( 'Save', 'internfeel' ); ?></button>
								</form>
							</td>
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
			</div>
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

	/**
	 * Revoke the ambassador's current certificate.
	 *
	 * @param array<string, mixed> $post  Unslashed form input.
	 * @param int                  $actor Admin.
	 * @return string|\WP_Error
	 */
	public static function revoke( array $post, int $actor ): string|\WP_Error {
		$id          = strtoupper( sanitize_text_field( (string) ( $post['certificate'] ?? '' ) ) );
		$reason      = sanitize_text_field( (string) ( $post['reason'] ?? '' ) );
		$certificate = AmbassadorCertificates::get( $id );
		if ( null === $certificate || '' === $reason ) {
			return new \WP_Error( 'if_amb_revoke', __( 'Give a reason to revoke the certificate.', 'internfeel' ) );
		}
		AmbassadorCertificates::revoke( $id, $reason );
		Log::add( $actor, 'ambassador', $certificate['ambassador_id'], 'revoke_certificate', $id, $reason );

		return __( 'Certificate revoked and logged.', 'internfeel' );
	}

	/**
	 * Save an admin note.
	 *
	 * @param array<string, mixed> $post  Unslashed form input.
	 * @param int                  $actor Admin.
	 * @return string|\WP_Error
	 */
	public static function note( array $post, int $actor ): string|\WP_Error {
		$id = absint( $post['ambassador_id'] ?? 0 );
		if ( null === Roster::get( $id ) ) {
			return new \WP_Error( 'if_amb_missing', __( 'That ambassador was not found.', 'internfeel' ) );
		}
		Roster::update( $id, array( 'note' => sanitize_textarea_field( (string) ( $post['note'] ?? '' ) ) ) );
		Log::add( $actor, 'ambassador', $id, 'note' );

		return __( 'Note saved.', 'internfeel' );
	}

	/**
	 * Download a season's ambassadors as CSV. Personal details stay in wp-admin: no phone numbers.
	 */
	public static function export(): void {
		if ( ! current_user_can( \InternFeel\Auth\Roles::MODERATE ) ) {
			wp_die( esc_html__( 'Only admins can do this.', 'internfeel' ), 403 );
		}
		check_admin_referer( self::EXPORT );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked above.
		$season = Seasons::get( isset( $_GET['season'] ) ? absint( $_GET['season'] ) : 0 );
		if ( null === $season ) {
			wp_die( esc_html__( 'That season was not found.', 'internfeel' ), 404 );
		}

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="ambassadors-' . $season['slug'] . '.csv"' );
		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- streaming the download.
		if ( false === $out ) {
			exit;
		}
		fputcsv( $out, array( 'name', 'email', 'college', 'code', 'status', 'tier', 'clicks', 'signups', 'approved', 'pending', 'rejected', 'approval_rate', 'flagged', 'senior', 'joined' ), ',', '"', '' );
		foreach ( Roster::for_season( $season['id'] ) as $row ) {
			$stats = Credit::summary( $row['id'] );
			$user  = get_userdata( $row['user_id'] );
			fputcsv(
				$out,
				array_map(
					array( self::class, 'csv_cell' ),
					array(
						Roster::name( $row['user_id'] ),
						$user instanceof \WP_User ? $user->user_email : '',
						Colleges::label( $row['college_id'] ),
						$row['referral_code'],
						$row['status'],
						$row['current_tier'],
						(string) $stats['clicks'],
						(string) $stats['signups'],
						(string) $row['approved_count'],
						(string) $stats['pending'],
						(string) $stats['not_approved'],
						null === $stats['rate'] ? '' : (string) round( $stats['rate'] * 100 ),
						$row['flagged'] || $stats['low_rate'] ? 'yes' : 'no',
						$row['is_senior'] ? 'yes' : 'no',
						$row['created_at'],
					)
				),
				',',
				'"',
				''
			);
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- streaming the download.
		exit;
	}

	/**
	 * A CSV cell that spreadsheet apps won't run as a formula.
	 *
	 * @param string $value Value.
	 * @return string
	 */
	public static function csv_cell( string $value ): string {
		return '' !== $value && in_array( $value[0], array( '=', '+', '-', '@' ), true ) ? "'" . $value : $value;
	}
}
