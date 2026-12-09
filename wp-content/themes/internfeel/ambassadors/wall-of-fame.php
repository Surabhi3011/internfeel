<?php
/**
 * Ambassador Wall of Fame (/ambassadors/wall-of-fame/): Silver and Gold ambassadors, Campus Leads,
 * Ambassadors of the Month, Best Experiences of the Month and the Top College, season by season.
 * Ambassadors who opted out are left out. A contributor is named only if they did not post
 * anonymously.
 *
 * @package InternFeel
 */

defined( 'ABSPATH' ) || exit;

use InternFeel\Ambassadors\AmbassadorCertificates;
use InternFeel\Ambassadors\Colleges;
use InternFeel\Ambassadors\Leaderboard;
use InternFeel\Ambassadors\Pages;
use InternFeel\Ambassadors\Rewards;
use InternFeel\Ambassadors\Roster;
use InternFeel\Ambassadors\Seasons;

$if_seasons = array_values( array_filter( Seasons::all(), static fn( array $s ): bool => in_array( $s['status'], array( 'active', 'review', 'closed' ), true ) ) );

/**
 * A fulfilled reward's ambassador, if they are shown publicly.
 *
 * @param array<string, mixed> $reward Reward.
 * @return array<string, mixed>|null
 */
$if_public = static function ( array $reward ): ?array {
	$ambassador = Roster::get( (int) $reward['ambassador_id'] );

	return null === $ambassador || $ambassador['leaderboard_opt_out'] || 'active' !== $ambassador['status'] ? null : $ambassador;
};
$if_month  = static fn( string $ym ): string => 1 === preg_match( '/^\d{4}-\d{2}$/', $ym ) ? (string) wp_date( 'F Y', (int) strtotime( $ym . '-01 12:00:00 UTC' ) ) : $ym;

get_header();
?>
<div class="if-amb">
	<div class="if-container if-amb__section">
		<p class="small"><a href="<?php echo esc_url( Pages::url() ); ?>">← <?php esc_html_e( 'Campus Ambassador Program', 'internfeel' ); ?></a></p>
		<h1 class="heading-1"><?php esc_html_e( 'Ambassador Wall of Fame', 'internfeel' ); ?></h1>
		<p class="body-lg"><?php esc_html_e( 'The students who helped their campuses share real internship experiences.', 'internfeel' ); ?></p>
		<?php if ( array() === $if_seasons ) : ?>
			<p><?php esc_html_e( 'The first names go up once Season 1 is under way.', 'internfeel' ); ?></p>
		<?php endif; ?>
	</div>

	<?php foreach ( $if_seasons as $if_season ) : ?>
		<?php
		$if_stars = array_values( array_filter( Leaderboard::public_rows( $if_season['id'] ), static fn( array $row ): bool => in_array( $row['tier'], array( 'silver', 'gold' ), true ) ) );
		$if_done  = Rewards::for_season( $if_season['id'], 'fulfilled' );
		$if_of    = static fn( string $type ): array => array_values( array_filter( $if_done, static fn( array $r ): bool => $type === $r['reward_type'] ) );
		$if_leads = $if_of( 'campus_lead' );
		$if_aotm  = $if_of( 'ambassador_of_month' );
		$if_best  = $if_of( 'best_experience' );
		$if_top   = $if_of( 'top_college' );
		if ( array() === $if_stars && array() === $if_done ) {
			continue;
		}
		?>
		<section class="if-container if-amb__section" aria-labelledby="if-wof-<?php echo esc_attr( (string) $if_season['id'] ); ?>">
			<h2 class="heading-2" id="if-wof-<?php echo esc_attr( (string) $if_season['id'] ); ?>"><?php echo esc_html( $if_season['name'] . ' · ' . Seasons::local( $if_season['starts_at'], 'M Y' ) . ' – ' . Seasons::local( $if_season['ends_at'], 'M Y' ) ); ?></h2>

			<?php foreach ( $if_top as $if_reward ) : ?>
				<p class="if-amb-wof__top">
					<?php
					/* translators: %s: college. */
					echo esc_html( sprintf( __( 'Top College of the Season: %s', 'internfeel' ), Colleges::label( (int) $if_reward['subject'] ) ) );
					?>
				</p>
			<?php endforeach; ?>

			<?php if ( array() !== $if_leads ) : ?>
				<h3 class="heading-3"><?php esc_html_e( 'Campus Leads', 'internfeel' ); ?></h3>
				<ul class="if-amb-wof">
					<?php foreach ( $if_leads as $if_reward ) : ?>
						<?php $if_amb = $if_public( $if_reward ); ?>
						<?php if ( null !== $if_amb ) : ?>
							<li><strong><?php echo esc_html( Roster::name( $if_amb['user_id'] ) ); ?></strong><span><?php echo esc_html( Colleges::label( $if_amb['college_id'] ) ); ?></span></li>
						<?php endif; ?>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>

			<?php if ( array() !== $if_aotm ) : ?>
				<h3 class="heading-3"><?php esc_html_e( 'Ambassadors of the Month', 'internfeel' ); ?></h3>
				<ul class="if-amb-wof">
					<?php foreach ( $if_aotm as $if_reward ) : ?>
						<?php $if_amb = $if_public( $if_reward ); ?>
						<?php if ( null !== $if_amb ) : ?>
							<li><strong><?php echo esc_html( Roster::name( $if_amb['user_id'] ) ); ?></strong><span><?php echo esc_html( Colleges::label( $if_amb['college_id'] ) . ' · ' . $if_month( $if_reward['subject'] ) ); ?></span></li>
						<?php endif; ?>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>

			<?php if ( array() !== $if_best ) : ?>
				<h3 class="heading-3"><?php esc_html_e( 'Best Experiences of the Month', 'internfeel' ); ?></h3>
				<ul class="if-amb-wof">
					<?php foreach ( $if_best as $if_reward ) : ?>
						<?php
						list( $if_ym, $if_post ) = array_pad( explode( ':', $if_reward['subject'] ), 2, '0' );
						$if_post                 = (int) $if_post;
						if ( 'publish' !== get_post_status( $if_post ) ) {
							continue;
						}
						$if_amb    = $if_public( $if_reward );
						$if_anon   = (bool) get_post_meta( $if_post, '_if_is_anonymous', true );
						$if_author = $if_anon ? '' : (string) get_the_author_meta( 'display_name', (int) get_post_field( 'post_author', $if_post ) );
						?>
						<li>
							<a href="<?php echo esc_url( (string) get_permalink( $if_post ) ); ?>"><strong><?php echo esc_html( get_the_title( $if_post ) ); ?></strong></a>
							<span>
								<?php
								$if_credit = array_filter(
									array(
										$if_month( $if_ym ),
										'' === $if_author ? '' : sprintf( /* translators: %s: contributor's name. */ __( 'by %s', 'internfeel' ), $if_author ),
										null === $if_amb ? '' : sprintf( /* translators: %s: ambassador's name. */ __( 'shared through %s', 'internfeel' ), Roster::name( $if_amb['user_id'] ) ),
									)
								);
								echo esc_html( implode( ' · ', $if_credit ) );
								?>
							</span>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>

			<?php if ( array() !== $if_stars ) : ?>
				<h3 class="heading-3"><?php esc_html_e( 'Silver and Gold Ambassadors', 'internfeel' ); ?></h3>
				<ul class="if-amb-wof">
					<?php foreach ( $if_stars as $if_row ) : ?>
						<li><strong><?php echo esc_html( $if_row['name'] ); ?></strong><span><?php echo esc_html( $if_row['college'] . ' · ' . AmbassadorCertificates::tier_label( $if_row['tier'] ) ); ?></span></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</section>
	<?php endforeach; ?>
</div>
<?php
get_footer();
