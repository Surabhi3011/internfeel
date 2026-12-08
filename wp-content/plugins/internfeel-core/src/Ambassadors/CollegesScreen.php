<?php
/**
 * Ambassadors → Colleges: the college list, and colleges typed under "Other" waiting to be accepted
 * or merged into one already listed.
 *
 * @package InternFeel
 */

declare(strict_types=1);

namespace InternFeel\Ambassadors;

use InternFeel\Moderation\Log;

defined( 'ABSPATH' ) || exit;

/**
 * The Colleges tab.
 */
final class CollegesScreen {

	/**
	 * Suggestions, the add form and the list.
	 */
	public static function render(): void {
		$suggested = Colleges::all( 'suggested' );
		$active    = Colleges::all();
		?>
		<h2><?php esc_html_e( 'Typed under “Other”', 'internfeel' ); ?></h2>
		<?php if ( array() === $suggested ) : ?>
			<p><?php esc_html_e( 'Nothing waiting.', 'internfeel' ); ?></p>
		<?php else : ?>
			<table class="widefat striped">
				<thead><tr><th scope="col"><?php esc_html_e( 'College', 'internfeel' ); ?></th><th scope="col"><?php esc_html_e( 'Decision', 'internfeel' ); ?></th></tr></thead>
				<tbody>
					<?php foreach ( $suggested as $college ) : ?>
						<tr>
							<td><?php echo esc_html( Colleges::label( $college['id'] ) ); ?></td>
							<td>
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="if-amb-inline">
									<?php Admin::form_fields( 'college', 'colleges' ); ?>
									<input type="hidden" name="college_id" value="<?php echo esc_attr( (string) $college['id'] ); ?>">
									<button class="button" type="submit" name="decision" value="accept"><?php esc_html_e( 'Add to the list', 'internfeel' ); ?></button>
									<label for="if-merge-<?php echo esc_attr( (string) $college['id'] ); ?>"><?php esc_html_e( 'or merge into', 'internfeel' ); ?></label>
									<select id="if-merge-<?php echo esc_attr( (string) $college['id'] ); ?>" name="into">
										<option value="0">—</option>
										<?php foreach ( $active as $item ) : ?>
											<option value="<?php echo esc_attr( (string) $item['id'] ); ?>"><?php echo esc_html( Colleges::label( $item['id'] ) ); ?></option>
										<?php endforeach; ?>
									</select>
									<button class="button" type="submit" name="decision" value="merge"><?php esc_html_e( 'Merge', 'internfeel' ); ?></button>
								</form>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>

		<h2><?php esc_html_e( 'Add a college', 'internfeel' ); ?></h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="if-amb-inline">
			<?php Admin::form_fields( 'college', 'colleges' ); ?>
			<input type="hidden" name="decision" value="add">
			<label for="if-college-name"><?php esc_html_e( 'Name', 'internfeel' ); ?></label>
			<input id="if-college-name" name="name" type="text" required class="regular-text">
			<label for="if-college-city"><?php esc_html_e( 'City', 'internfeel' ); ?></label>
			<input id="if-college-city" name="city" type="text">
			<button class="button button-primary" type="submit"><?php esc_html_e( 'Add', 'internfeel' ); ?></button>
		</form>

		<h2>
			<?php
			/* translators: %d: number of colleges. */
			echo esc_html( sprintf( __( 'The list (%d)', 'internfeel' ), count( $active ) ) );
			?>
		</h2>
		<ul>
			<?php foreach ( $active as $college ) : ?>
				<li><?php echo esc_html( Colleges::label( $college['id'] ) ); ?></li>
			<?php endforeach; ?>
		</ul>
		<?php
	}

	/**
	 * Add, accept or merge.
	 *
	 * @param array<string, mixed> $post  Unslashed form input.
	 * @param int                  $actor Admin.
	 * @return string|\WP_Error
	 */
	public static function handle( array $post, int $actor ): string|\WP_Error {
		$decision = sanitize_key( (string) ( $post['decision'] ?? '' ) );
		$id       = absint( $post['college_id'] ?? 0 );

		if ( 'add' === $decision ) {
			$new = Colleges::add( (string) ( $post['name'] ?? '' ), (string) ( $post['city'] ?? '' ) );
			if ( is_wp_error( $new ) ) {
				return $new;
			}
			Colleges::accept( $new );
			Log::add( $actor, 'amb_college', $new, 'add' );

			return __( 'College added.', 'internfeel' );
		}
		if ( 'accept' === $decision ) {
			Colleges::accept( $id );
			Log::add( $actor, 'amb_college', $id, 'accept' );

			return __( 'College added to the list.', 'internfeel' );
		}
		$merged = Colleges::merge( $id, absint( $post['into'] ?? 0 ) );
		if ( is_wp_error( $merged ) ) {
			return $merged;
		}
		Log::add( $actor, 'amb_college', $id, 'merge', (string) absint( $post['into'] ?? 0 ) );

		return __( 'Colleges merged.', 'internfeel' );
	}
}
