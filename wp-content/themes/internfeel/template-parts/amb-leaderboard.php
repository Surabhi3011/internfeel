<?php
/**
 * Leaderboard tables: ambassadors (display name, college, approved) and colleges. Used on
 * /ambassadors/leaderboard/ (all) and on the landing page (top 5, with a link to the rest).
 * Ambassadors who opted out are left out; they still count toward their college.
 *
 * @package InternFeel
 */

defined( 'ABSPATH' ) || exit;

use InternFeel\Ambassadors\Leaderboard;
use InternFeel\Ambassadors\Pages;

/**
 * From the caller.
 *
 * @var array{season: array{id: int, name: string}, limit?: int} $args
 */
$if_season   = $args['season'];
$if_limit    = (int) ( $args['limit'] ?? 0 );
$if_people   = array_values( array_filter( Leaderboard::public_rows( $if_season['id'] ), static fn( array $row ): bool => $row['approved'] > 0 ) );
$if_colleges = array_values( array_filter( Leaderboard::colleges( $if_season['id'] ), static fn( array $row ): bool => $row['approved'] > 0 ) );
if ( $if_limit > 0 ) {
	$if_people   = array_slice( $if_people, 0, $if_limit );
	$if_colleges = array_slice( $if_colleges, 0, $if_limit );
}
if ( array() === $if_people && array() === $if_colleges ) {
	if ( 0 === $if_limit ) {
		echo '<div class="if-container"><p>' . esc_html__( 'No approved experiences yet this season. Check back soon.', 'internfeel' ) . '</p></div>';
	}
	return;
}
?>
<section class="if-container if-amb__section if-amb-board" aria-labelledby="if-amb-board-<?php echo esc_attr( (string) $if_limit ); ?>">
	<?php if ( $if_limit > 0 ) : ?>
		<h2 class="heading-2" id="if-amb-board-<?php echo esc_attr( (string) $if_limit ); ?>"><?php esc_html_e( 'Leaderboard', 'internfeel' ); ?></h2>
	<?php else : ?>
		<h2 class="screen-reader-text" id="if-amb-board-0"><?php esc_html_e( 'Rankings', 'internfeel' ); ?></h2>
	<?php endif; ?>
	<div class="if-amb-board__tables">
		<div class="if-dash__table-wrap">
			<table class="if-dash__table">
				<caption class="heading-3"><?php esc_html_e( 'Top ambassadors', 'internfeel' ); ?></caption>
				<thead><tr><th scope="col">#</th><th scope="col"><?php esc_html_e( 'Ambassador', 'internfeel' ); ?></th><th scope="col"><?php esc_html_e( 'College', 'internfeel' ); ?></th><th scope="col"><?php esc_html_e( 'Approved', 'internfeel' ); ?></th></tr></thead>
				<tbody>
					<?php foreach ( $if_people as $if_index => $if_row ) : ?>
						<tr><td class="mono"><?php echo esc_html( (string) ( $if_index + 1 ) ); ?></td><td><?php echo esc_html( $if_row['name'] ); ?></td><td><?php echo esc_html( $if_row['college'] ); ?></td><td class="mono"><?php echo esc_html( number_format_i18n( $if_row['approved'] ) ); ?></td></tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<div class="if-dash__table-wrap">
			<table class="if-dash__table">
				<caption class="heading-3"><?php esc_html_e( 'Top colleges', 'internfeel' ); ?></caption>
				<thead><tr><th scope="col">#</th><th scope="col"><?php esc_html_e( 'College', 'internfeel' ); ?></th><th scope="col"><?php esc_html_e( 'Ambassadors', 'internfeel' ); ?></th><th scope="col"><?php esc_html_e( 'Approved', 'internfeel' ); ?></th></tr></thead>
				<tbody>
					<?php foreach ( $if_colleges as $if_row ) : ?>
						<tr><td class="mono"><?php echo esc_html( (string) $if_row['rank'] ); ?></td><td><?php echo esc_html( $if_row['college'] ); ?></td><td class="mono"><?php echo esc_html( number_format_i18n( $if_row['ambassadors'] ) ); ?></td><td class="mono"><?php echo esc_html( number_format_i18n( $if_row['approved'] ) ); ?></td></tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	</div>
	<?php if ( $if_limit > 0 ) : ?>
		<p><a href="<?php echo esc_url( Pages::url( 'leaderboard' ) ); ?>"><?php esc_html_e( 'See the full leaderboard', 'internfeel' ); ?></a></p>
	<?php endif; ?>
</section>
