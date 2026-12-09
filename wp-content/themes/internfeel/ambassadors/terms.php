<?php
/**
 * Ambassador program terms (/ambassadors/terms/), the spec's summary. To be reviewed before launch;
 * this is not legal advice.
 *
 * @package InternFeel
 */

defined( 'ABSPATH' ) || exit;

use InternFeel\Ambassadors\Pages;

$if_terms = array(
	__( 'The Ambassador role is voluntary and unpaid. It is not employment, and ambassadors do not represent InternFeel in any official or legal capacity.', 'internfeel' ),
	__( 'Only experiences approved by InternFeel moderation during the season count. Moderation decisions are final.', 'internfeel' ),
	__( 'InternFeel may change thresholds, rewards or season dates. Changes are announced on the program page and do not remove tiers already earned.', 'internfeel' ),
	__( 'Founder-time rewards (LinkedIn recommendations, 1:1 sessions, internships) are limited and go to top performers in rank order.', 'internfeel' ),
	__( 'Fraud, fake proof, harassment or misuse of the InternFeel name leads to removal and revoked certificates.', 'internfeel' ),
	__( 'Contributor anonymity is absolute: ambassadors never get access to who wrote an anonymous experience, its text before publishing, or any proof.', 'internfeel' ),
	__( 'Ambassador name, college and count may appear on the public leaderboard and Wall of Fame unless the ambassador opts out.', 'internfeel' ),
);

get_header();
?>
<article class="if-container if-legal">
	<p class="small"><a href="<?php echo esc_url( Pages::url() ); ?>">← <?php esc_html_e( 'Campus Ambassador Program', 'internfeel' ); ?></a></p>
	<h1 class="heading-1"><?php esc_html_e( 'Ambassador program terms', 'internfeel' ); ?></h1>
	<div class="if-legal__body">
		<ol>
			<?php foreach ( $if_terms as $if_term ) : ?>
				<li><?php echo esc_html( $if_term ); ?></li>
			<?php endforeach; ?>
			<li>
				<?php
				printf(
					/* translators: %s: link to the privacy policy. */
					esc_html__( 'Ambassador data is handled per the InternFeel %s.', 'internfeel' ),
					'<a href="' . esc_url( home_url( '/privacy-policy/' ) ) . '">' . esc_html__( 'privacy policy', 'internfeel' ) . '</a>'
				);
				?>
			</li>
		</ol>
		<p><?php esc_html_e( 'Questions: contact@internfeel.com.', 'internfeel' ); ?></p>
	</div>
</article>
<?php
get_footer();
