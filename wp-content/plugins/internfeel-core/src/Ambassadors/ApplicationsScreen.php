<?php
/**
 * Ambassadors → Applications: a filterable table with bulk approve and reject, and a detail view with
 * every answer and Approve, Reject or Waitlist (spec "Admin workflow", tab 2).
 *
 * @package InternFeel
 */

declare(strict_types=1);

namespace InternFeel\Ambassadors;

defined( 'ABSPATH' ) || exit;

/**
 * The Applications tab.
 */
final class ApplicationsScreen {

	/**
	 * The table, or one application.
	 */
	public static function render(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- filters and views.
		$detail  = isset( $_GET['application'] ) ? Applications::get( absint( $_GET['application'] ) ) : null;
		$status  = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : 'pending';
		$college = isset( $_GET['college'] ) ? absint( $_GET['college'] ) : 0;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( null !== $detail ) {
			self::render_detail( $detail );
			return;
		}

		$season = Admin::chosen_season();
		if ( null === $season ) {
			echo '<p>' . esc_html__( 'Create a season first.', 'internfeel' ) . '</p>';
			return;
		}
		$status = in_array( $status, Applications::STATUSES, true ) ? $status : '';
		$rows   = Applications::for_season( $season['id'], $status, $college );
		$years  = Applications::years();

		Admin::season_picker( 'applications', $season['id'] );
		?>
		<h2>
			<?php
			/* translators: %s: season name. */
			echo esc_html( sprintf( __( 'Applications for %s', 'internfeel' ), $season['name'] ) );
			?>
		</h2>
		<form method="get" class="if-amb-inline">
			<input type="hidden" name="page" value="<?php echo esc_attr( Admin::SLUG ); ?>">
			<input type="hidden" name="tab" value="applications">
			<input type="hidden" name="season" value="<?php echo esc_attr( (string) $season['id'] ); ?>">
			<label for="if-app-status"><?php esc_html_e( 'Status', 'internfeel' ); ?></label>
			<select id="if-app-status" name="status">
				<option value="all"><?php esc_html_e( 'All', 'internfeel' ); ?></option>
				<?php foreach ( Applications::STATUSES as $key ) : ?>
					<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $key, $status ); ?>><?php echo esc_html( ucfirst( $key ) ); ?></option>
				<?php endforeach; ?>
			</select>
			<label for="if-app-college"><?php esc_html_e( 'College', 'internfeel' ); ?></label>
			<select id="if-app-college" name="college">
				<option value="0"><?php esc_html_e( 'All', 'internfeel' ); ?></option>
				<?php foreach ( array_merge( Colleges::all(), Colleges::all( 'suggested' ) ) as $item ) : ?>
					<option value="<?php echo esc_attr( (string) $item['id'] ); ?>" <?php selected( $item['id'], $college ); ?>><?php echo esc_html( Colleges::label( $item['id'] ) ); ?></option>
				<?php endforeach; ?>
			</select>
			<button class="button" type="submit"><?php esc_html_e( 'Filter', 'internfeel' ); ?></button>
		</form>

		<?php if ( array() === $rows ) : ?>
			<p><?php esc_html_e( 'No applications match.', 'internfeel' ); ?></p>
			<?php return; ?>
		<?php endif; ?>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php Admin::form_fields( 'bulk_applications', 'applications' ); ?>
			<input type="hidden" name="back_season" value="<?php echo esc_attr( (string) $season['id'] ); ?>">
			<input type="hidden" name="back_status" value="<?php echo esc_attr( '' === $status ? 'all' : $status ); ?>">
			<table class="widefat striped">
				<thead>
					<tr>
						<td class="check-column"><span class="screen-reader-text"><?php esc_html_e( 'Select', 'internfeel' ); ?></span></td>
						<th scope="col"><?php esc_html_e( 'Name', 'internfeel' ); ?></th>
						<th scope="col"><?php esc_html_e( 'College', 'internfeel' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Year', 'internfeel' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Reach', 'internfeel' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Applied', 'internfeel' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Status', 'internfeel' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $rows as $row ) : ?>
						<tr>
							<th scope="row" class="check-column">
								<?php if ( 'approved' !== $row['status'] ) : ?>
									<input type="checkbox" name="ids[]" value="<?php echo esc_attr( (string) $row['id'] ); ?>" aria-label="<?php echo esc_attr( $row['full_name'] ); ?>">
								<?php endif; ?>
							</th>
							<td><a href="<?php echo esc_url( Admin::url( 'applications', array( 'application' => $row['id'] ) ) ); ?>"><?php echo esc_html( $row['full_name'] ); ?></a></td>
							<td><?php echo esc_html( Colleges::label( $row['college_id'] ) ); ?><?php echo '' !== $row['college_other'] ? ' <em>(' . esc_html__( 'typed', 'internfeel' ) . ')</em>' : ''; ?></td>
							<td><?php echo esc_html( $years[ $row['year_of_study'] ] ?? $row['year_of_study'] ); ?></td>
							<td><?php echo esc_html( Applications::reaches()[ $row['reach'] ] ?? $row['reach'] ); ?></td>
							<td><?php echo esc_html( Seasons::local( $row['created_at'], 'j M Y' ) ); ?></td>
							<td><?php echo esc_html( ucfirst( $row['status'] ) ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			<p class="if-amb-inline">
				<button class="button button-primary" type="submit" name="decision" value="approve"><?php esc_html_e( 'Approve selected', 'internfeel' ); ?></button>
				<button class="button" type="submit" name="decision" value="reject"><?php esc_html_e( 'Reject selected', 'internfeel' ); ?></button>
			</p>
		</form>
		<?php
	}

	/**
	 * One application with every answer.
	 *
	 * @param array<string, mixed> $application Application.
	 */
	private static function render_detail( array $application ): void {
		$years   = Applications::years();
		$answers = array(
			__( 'Full name', 'internfeel' )              => $application['full_name'],
			__( 'Email', 'internfeel' )                  => $application['email'] . ( EmailCheck::is_verified( (int) $application['user_id'] ) ? ' ✓' : '' ),
			__( 'WhatsApp', 'internfeel' )               => $application['whatsapp'],
			__( 'College', 'internfeel' )                => Colleges::label( (int) $application['college_id'] ) . ( '' !== $application['college_other'] ? ' (' . __( 'typed under Other: ', 'internfeel' ) . $application['college_other'] . ')' : '' ),
			__( 'City', 'internfeel' )                   => $application['city'],
			__( 'Course', 'internfeel' )                 => $application['course'],
			__( 'Year of study', 'internfeel' )          => $years[ $application['year_of_study'] ] ?? $application['year_of_study'],
			__( 'Graduation year', 'internfeel' )        => (string) $application['graduation_year'],
			__( 'LinkedIn', 'internfeel' )               => $application['linkedin_url'],
			__( 'Instagram', 'internfeel' )              => '' === $application['instagram'] ? '—' : '@' . $application['instagram'],
			__( 'Has done an internship', 'internfeel' ) => $application['has_interned'] ? __( 'Yes', 'internfeel' ) : __( 'No', 'internfeel' ),
			__( 'Can reach this season', 'internfeel' )  => Applications::reaches()[ $application['reach'] ] ?? $application['reach'],
			__( 'Why they want to be an ambassador', 'internfeel' ) => $application['why'],
			__( 'How they will reach people', 'internfeel' ) => $application['how'],
			__( 'Status', 'internfeel' )                 => ucfirst( (string) $application['status'] ) . ( '' !== $application['admin_note'] ? ' — ' . $application['admin_note'] : '' ),
		);
		?>
		<p><a href="<?php echo esc_url( Admin::url( 'applications', array( 'season' => $application['season_id'] ) ) ); ?>">← <?php esc_html_e( 'All applications', 'internfeel' ); ?></a></p>
		<h2><?php echo esc_html( (string) $application['full_name'] ); ?></h2>
		<table class="form-table" role="presentation">
			<?php foreach ( $answers as $label => $value ) : ?>
				<tr>
					<th scope="row"><?php echo esc_html( $label ); ?></th>
					<td>
						<?php if ( str_starts_with( (string) $value, 'https://' ) ) : ?>
							<a href="<?php echo esc_url( (string) $value ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( (string) $value ); ?></a>
						<?php else : ?>
							<?php echo nl2br( esc_html( (string) $value ) ); ?>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
		</table>
		<?php if ( 'approved' !== $application['status'] ) : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php Admin::form_fields( 'decide_application', 'applications' ); ?>
				<input type="hidden" name="application_id" value="<?php echo esc_attr( (string) $application['id'] ); ?>">
				<input type="hidden" name="back_season" value="<?php echo esc_attr( (string) $application['season_id'] ); ?>">
				<p>
					<label for="if-app-note"><?php esc_html_e( 'Note (optional, for admins only)', 'internfeel' ); ?></label><br>
					<textarea id="if-app-note" name="note" rows="2" class="large-text"></textarea>
				</p>
				<p class="if-amb-inline">
					<button class="button button-primary" type="submit" name="decision" value="approve"><?php esc_html_e( 'Approve', 'internfeel' ); ?></button>
					<button class="button" type="submit" name="decision" value="waitlist"><?php esc_html_e( 'Waitlist', 'internfeel' ); ?></button>
					<button class="button button-link-delete" type="submit" name="decision" value="reject"><?php esc_html_e( 'Reject', 'internfeel' ); ?></button>
				</p>
			</form>
		<?php endif; ?>
		<?php
	}

	/**
	 * Decide one application.
	 *
	 * @param array<string, mixed> $post  Unslashed form input.
	 * @param int                  $actor Admin.
	 * @return string|\WP_Error
	 */
	public static function decide( array $post, int $actor ): string|\WP_Error {
		return Applications::decide( absint( $post['application_id'] ?? 0 ), sanitize_key( (string) ( $post['decision'] ?? '' ) ), $actor, (string) ( $post['note'] ?? '' ) );
	}

	/**
	 * Approve or reject the ticked applications.
	 *
	 * @param array<string, mixed> $post  Unslashed form input.
	 * @param int                  $actor Admin.
	 * @return string|\WP_Error
	 */
	public static function bulk( array $post, int $actor ): string|\WP_Error {
		$decision = sanitize_key( (string) ( $post['decision'] ?? '' ) );
		$ids      = array_map( 'absint', (array) ( $post['ids'] ?? array() ) );
		if ( array() === $ids || ! in_array( $decision, array( 'approve', 'reject' ), true ) ) {
			return new \WP_Error( 'if_amb_bulk', __( 'Tick at least one application.', 'internfeel' ) );
		}
		$done = 0;
		foreach ( $ids as $id ) {
			if ( ! is_wp_error( Applications::decide( $id, $decision, $actor ) ) ) {
				++$done;
			}
		}

		return 'approve' === $decision
			/* translators: %d: number of applications. */
			? sprintf( _n( '%d application approved.', '%d applications approved.', $done, 'internfeel' ), $done )
			/* translators: %d: number of applications. */
			: sprintf( _n( '%d application rejected.', '%d applications rejected.', $done, 'internfeel' ), $done );
	}
}
