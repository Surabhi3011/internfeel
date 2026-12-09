<?php
/**
 * Ambassador leaderboard (/ambassadors/leaderboard/): the current season's ambassadors and colleges,
 * or a past season with ?season={slug}. Frozen once a season moves to review.
 *
 * @package InternFeel
 */

defined( 'ABSPATH' ) || exit;

use InternFeel\Ambassadors\Leaderboard;
use InternFeel\Ambassadors\Pages;
use InternFeel\Ambassadors\Seasons;

$if_seasons = array_values( array_filter( Seasons::all(), static fn( array $s ): bool => in_array( $s['status'], array( 'active', 'review', 'closed' ), true ) ) );
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- choosing a season to view.
$if_slug   = isset( $_GET['season'] ) ? sanitize_title( wp_unslash( $_GET['season'] ) ) : '';
$if_season = $if_seasons[0] ?? null;
foreach ( $if_seasons as $if_item ) {
	if ( $if_item['slug'] === $if_slug ) {
		$if_season = $if_item;
	}
}

get_header();
?>
<div class="if-amb">
	<div class="if-container if-amb__section">
		<p class="small"><a href="<?php echo esc_url( Pages::url() ); ?>">← <?php esc_html_e( 'Campus Ambassador Program', 'internfeel' ); ?></a></p>
		<h1 class="heading-1"><?php esc_html_e( 'Ambassador leaderboard', 'internfeel' ); ?></h1>
		<?php if ( null === $if_season ) : ?>
			<p><?php esc_html_e( 'The leaderboard opens when the first season starts.', 'internfeel' ); ?></p>
		<?php else : ?>
			<p>
				<?php
				$if_note = 'active' === $if_season['status']
					/* translators: %s: season name. */
					? __( '%s, live. Approved experiences only.', 'internfeel' )
					/* translators: %s: season name. */
					: __( '%s, final standings.', 'internfeel' );
				echo esc_html( sprintf( $if_note, $if_season['name'] ) );
				?>
			</p>
			<?php if ( count( $if_seasons ) > 1 ) : ?>
				<nav class="if-segment" aria-label="<?php esc_attr_e( 'Seasons', 'internfeel' ); ?>">
					<?php foreach ( $if_seasons as $if_item ) : ?>
						<a href="<?php echo esc_url( add_query_arg( 'season', $if_item['slug'], Pages::url( 'leaderboard' ) ) ); ?>" <?php echo $if_item['id'] === $if_season['id'] ? 'aria-current="page"' : ''; ?>><?php echo esc_html( $if_item['name'] ); ?></a>
					<?php endforeach; ?>
				</nav>
			<?php endif; ?>
		<?php endif; ?>
	</div>
	<?php
	if ( null !== $if_season ) {
		get_template_part( 'template-parts/amb-leaderboard', null, array( 'season' => $if_season ) );
	}
	?>
</div>
<?php
get_footer();
