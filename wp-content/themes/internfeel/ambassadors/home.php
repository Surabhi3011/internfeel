<?php
/**
 * Campus Ambassador Program landing page (/ambassadors/), with the spec's copy in its section order
 * (docs/ambassador-program-spec.md, "Program landing page copy"). Loaded by
 * InternFeel\Ambassadors\Pages::template().
 *
 * @package InternFeel
 */

defined( 'ABSPATH' ) || exit;

use InternFeel\Ambassadors\Pages;
use InternFeel\Ambassadors\Seasons;

// The status line and the "tell me" form change with the season, and the form carries a nonce.
if_no_page_cache();

$if_season     = Seasons::current();
$if_open       = null !== $if_season && Seasons::accepts_applications( $if_season );
$if_thresholds = null === $if_season ? Seasons::DEFAULT_THRESHOLDS : $if_season['thresholds'];
$if_name       = null === $if_season ? __( 'Season 1', 'internfeel' ) : $if_season['name'];
$if_day        = static fn( string $utc, string $format = 'j M Y' ): string => Seasons::local( $utc, $format );
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a confirmation flag in the URL.
$if_notified = isset( $_GET['notified'] );

$if_tiers = array(
	array(
		'name'    => __( 'Bronze Ambassador', 'internfeel' ),
		/* translators: %d: number of approved experiences. */
		'reach'   => sprintf( __( '%d approved experiences', 'internfeel' ), $if_thresholds['bronze'] ),
		'rewards' => __( 'Ambassador certificate with a QR verification link, and a “Verified Ambassador” badge next to your name on InternFeel.', 'internfeel' ),
		'granted' => __( 'Automatic', 'internfeel' ),
	),
	array(
		'name'    => __( 'Silver Ambassador', 'internfeel' ),
		/* translators: %d: number of approved experiences. */
		'reach'   => sprintf( __( '%d approved experiences', 'internfeel' ), $if_thresholds['silver'] ),
		'rewards' => __( 'Everything in Bronze, plus your name on the public Ambassador Wall of Fame and monthly ambassador-only live sessions.', 'internfeel' ),
		'granted' => __( 'Automatic', 'internfeel' ),
	),
	array(
		'name'    => __( 'Gold Ambassador', 'internfeel' ),
		/* translators: %d: number of approved experiences. */
		'reach'   => sprintf( __( '%d approved experiences', 'internfeel' ), $if_thresholds['gold'] ),
		'rewards' => __( 'Everything in Silver, plus a LinkedIn recommendation from the founder (limited each season) and a spotlight post on InternFeel’s LinkedIn and Instagram.', 'internfeel' ),
		'granted' => __( 'Automatic; the founder follows up', 'internfeel' ),
	),
	array(
		'name'    => __( 'Campus Lead', 'internfeel' ),
		/* translators: %d: number of approved experiences. */
		'reach'   => sprintf( __( 'Rank 1 at your college at season end, with at least %d', 'internfeel' ), $if_thresholds['gold'] ),
		'rewards' => __( 'Everything in Gold, plus a one-to-one career and resume session with the founder (limited) and a guaranteed Senior Ambassador spot next season.', 'internfeel' ),
		'granted' => __( 'Confirmed at season end', 'internfeel' ),
	),
	array(
		'name'    => __( 'InternFeel Intern', 'internfeel' ),
		'reach'   => __( 'Top 1–3 nationally at season end', 'internfeel' ),
		'rewards' => __( 'A 6–8 week internship at InternFeel in content, community or outreach, with an internship certificate and a recommendation letter.', 'internfeel' ),
		'granted' => __( 'Offered by the founder', 'internfeel' ),
	),
);

$if_faq = array(
	__( 'Do I need to have done an internship?', 'internfeel' ) => __( 'No. You help others share theirs.', 'internfeel' ),
	__( 'Does it cost anything?', 'internfeel' )         => __( 'No, never.', 'internfeel' ),
	__( 'Is it paid?', 'internfeel' )                    => __( 'No. Rewards are certificates, recognition, a founder recommendation, career sessions and internship opportunities for top performers.', 'internfeel' ),
	__( 'Can I bring experiences from people outside my college or batch?', 'internfeel' ) => __( 'Yes. Seniors, alumni and friends at other colleges all count, as long as they use your link.', 'internfeel' ),
	__( 'What counts as an experience?', 'internfeel' )  => __( 'One internship experience, submitted with proof and approved by our moderation team.', 'internfeel' ),
	__( 'Can I see what people wrote?', 'internfeel' )   => __( 'You can see the status of each experience you referred (pending, approved, not approved). Not who wrote it or what it says.', 'internfeel' ),
	__( 'How long does approval take?', 'internfeel' )   => __( 'Usually within 48 hours.', 'internfeel' ),
	__( 'What if someone used my link but it didn’t count?', 'internfeel' ) => __( 'It may be pending, rejected, or submitted outside the season. Your dashboard shows the status. Contact us if something looks wrong.', 'internfeel' ),
	__( 'Can my own experience count?', 'internfeel' )   => __( 'It earns you a contributor certificate, but doesn’t count toward your ambassador tier.', 'internfeel' ),
	__( 'How is the Campus Lead chosen?', 'internfeel' ) => __( 'The top ambassador at each college at season end, with at least 30 approved experiences.', 'internfeel' ),
	__( 'Can I be an ambassador again next season?', 'internfeel' ) => __( 'Yes. Apply again; Campus Leads get a guaranteed spot.', 'internfeel' ),
	__( 'How do employers verify my certificate?', 'internfeel' ) => __( 'Each certificate has a QR code and link to a public verification page.', 'internfeel' ),
	__( 'Who do I contact?', 'internfeel' )              => __( 'Email contact@internfeel.com.', 'internfeel' ),
);

get_header();
?>
<div class="if-amb">
	<section class="if-amb__hero">
		<div class="if-container if-amb__hero-inner">
			<span class="label if-teal-text"><?php esc_html_e( 'Campus Ambassador Program', 'internfeel' ); ?></span>
			<h1 class="display"><?php esc_html_e( 'Become an InternFeel Campus Ambassador', 'internfeel' ); ?></h1>
			<p class="body-lg"><?php esc_html_e( 'Help students on your campus share real internship experiences, so the next batch knows what they’re walking into. Earn certificates, recognition and a shot at an internship with InternFeel.', 'internfeel' ); ?></p>
			<div class="if-amb__actions">
				<a class="if-btn if-btn--primary" href="<?php echo esc_url( Pages::url( 'apply' ) ); ?>">
					<?php
					/* translators: %s: season name, such as "Season 1". */
					echo esc_html( sprintf( __( 'Apply for %s', 'internfeel' ), $if_name ) );
					?>
				</a>
				<a class="if-btn if-btn--ghost" href="#how-it-works"><?php esc_html_e( 'See how it works', 'internfeel' ); ?></a>
			</div>
			<?php if ( $if_open ) : ?>
				<p class="if-amb__status">
					<?php
					/* translators: 1: opening date, 2: closing date. */
					echo esc_html( sprintf( __( 'Applications open %1$s – %2$s', 'internfeel' ), $if_day( $if_season['applications_open_at'], 'j M' ), $if_day( $if_season['applications_close_at'] ) ) );
					?>
				</p>
			<?php else : ?>
				<div class="if-amb__notify" id="if-amb-notify">
					<p class="if-amb__status"><?php esc_html_e( 'Applications closed – get notified for the next season', 'internfeel' ); ?></p>
					<?php if ( $if_notified ) : ?>
						<p class="if-note" role="status"><?php esc_html_e( 'Thanks. We’ll tell you when applications open.', 'internfeel' ); ?></p>
					<?php else : ?>
						<form class="if-form if-amb__notify-form" method="post" data-if-rest="<?php echo esc_url( rest_url( 'internfeel/v1/ambassadors/notify' ) ); ?>">
							<input type="hidden" name="_if_nonce" value="<?php echo esc_attr( wp_create_nonce( 'if_auth' ) ); ?>">
							<?php if_honeypot_field(); ?>
							<div class="if-field">
								<label for="if-amb-notify-email"><?php esc_html_e( 'Your email', 'internfeel' ); ?></label>
								<input type="email" id="if-amb-notify-email" name="email" autocomplete="email" required>
							</div>
							<p class="if-field__error if-form__status" role="alert" data-if-status></p>
							<button type="submit" class="if-btn if-btn--primary"><?php esc_html_e( 'Notify me', 'internfeel' ); ?></button>
						</form>
					<?php endif; ?>
				</div>
			<?php endif; ?>
		</div>
	</section>

	<section class="if-container if-amb__section">
		<h2 class="heading-2"><?php esc_html_e( 'Why it matters', 'internfeel' ); ?></h2>
		<p class="body-lg"><?php esc_html_e( 'Most students pick internships blind. Stipend, work, mentorship, culture: the real answers live in seniors’ heads. InternFeel puts them in one place, verified and with an option to stay anonymous. As an ambassador, you help build that for your campus.', 'internfeel' ); ?></p>
	</section>

	<section class="if-container if-amb__section" id="how-it-works">
		<h2 class="heading-2"><?php esc_html_e( 'What you do', 'internfeel' ); ?></h2>
		<ol class="if-amb__steps">
			<li><?php esc_html_e( 'Get your personal ambassador link.', 'internfeel' ); ?></li>
			<li><?php esc_html_e( 'Share it with students, seniors and recent alumni who’ve done internships.', 'internfeel' ); ?></li>
			<li><?php esc_html_e( 'They post their experience (anonymously if they want) with proof.', 'internfeel' ); ?></li>
			<li><?php esc_html_e( 'Every experience our team approves counts toward your tier.', 'internfeel' ); ?></li>
		</ol>
	</section>

	<section class="if-container if-amb__section">
		<h2 class="heading-2"><?php esc_html_e( 'What you get', 'internfeel' ); ?></h2>
		<ul class="if-amb__tiers">
			<?php foreach ( $if_tiers as $if_tier ) : ?>
				<li class="if-amb__tier">
					<h3 class="heading-3"><?php echo esc_html( $if_tier['name'] ); ?></h3>
					<p class="if-amb__tier-reach"><?php echo esc_html( $if_tier['reach'] ); ?></p>
					<p><?php echo esc_html( $if_tier['rewards'] ); ?></p>
					<p class="small if-muted"><?php echo esc_html( $if_tier['granted'] ); ?></p>
				</li>
			<?php endforeach; ?>
		</ul>
		<p class="small if-muted"><?php esc_html_e( 'Every reward is free. Founder-time rewards are limited each season and go to top performers in rank order.', 'internfeel' ); ?></p>
	</section>

	<section class="if-container if-amb__section">
		<h2 class="heading-2"><?php esc_html_e( 'Why students trust InternFeel', 'internfeel' ); ?></h2>
		<ul class="if-amb__list">
			<li><?php esc_html_e( 'Every experience is manually reviewed with proof before it goes live.', 'internfeel' ); ?></li>
			<li><?php esc_html_e( 'Contributors can post anonymously. Not even you, as ambassador, can see who wrote what.', 'internfeel' ); ?></li>
			<li><a href="<?php echo esc_url( home_url( '/privacy-policy/' ) ); ?>"><?php esc_html_e( 'Proof documents are used only for verification.', 'internfeel' ); ?></a></li>
		</ul>
	</section>

	<section class="if-container if-amb__section">
		<h2 class="heading-2"><?php esc_html_e( 'Who can apply', 'internfeel' ); ?></h2>
		<p><?php esc_html_e( 'Any student currently enrolled in a college in India, any year, any stream. You don’t need to have done an internship yourself.', 'internfeel' ); ?></p>
	</section>

	<?php if ( null !== $if_season ) : ?>
		<section class="if-container if-amb__section">
			<h2 class="heading-2">
				<?php
				/* translators: %s: season name. */
				echo esc_html( sprintf( __( '%s timeline', 'internfeel' ), $if_season['name'] ) );
				?>
			</h2>
			<ol class="if-amb__timeline">
				<li><span class="label"><?php esc_html_e( 'Applications', 'internfeel' ); ?></span><?php echo esc_html( $if_day( $if_season['applications_open_at'], 'j M' ) . ' – ' . $if_day( $if_season['applications_close_at'] ) ); ?></li>
				<li><span class="label"><?php esc_html_e( 'Season', 'internfeel' ); ?></span><?php echo esc_html( $if_day( $if_season['starts_at'], 'j M' ) . ' – ' . $if_day( $if_season['ends_at'] ) ); ?></li>
				<li><span class="label"><?php esc_html_e( 'Review', 'internfeel' ); ?></span><?php echo esc_html( __( 'until', 'internfeel' ) . ' ' . $if_day( $if_season['review_ends_at'] ) ); ?></li>
				<li><span class="label"><?php esc_html_e( 'Results', 'internfeel' ); ?></span><?php esc_html_e( 'After review', 'internfeel' ); ?></li>
			</ol>
		</section>
	<?php endif; ?>

	<?php
	// Section 8: the leaderboard preview, hidden while applications are open and when empty.
	if ( null !== $if_season && ! $if_open ) {
		get_template_part(
			'template-parts/amb-leaderboard',
			null,
			array(
				'season' => $if_season,
				'limit'  => 5,
			)
		);
	}
	?>

	<section class="if-container if-amb__section">
		<h2 class="heading-2"><?php esc_html_e( 'Questions', 'internfeel' ); ?></h2>
		<div class="if-amb__faq">
			<?php foreach ( $if_faq as $if_question => $if_answer ) : ?>
				<details>
					<summary><?php echo esc_html( $if_question ); ?></summary>
					<p><?php echo esc_html( $if_answer ); ?></p>
				</details>
			<?php endforeach; ?>
		</div>
		<p class="small"><a href="<?php echo esc_url( Pages::url( 'guidelines' ) ); ?>"><?php esc_html_e( 'Ambassador guidelines', 'internfeel' ); ?></a> · <a href="<?php echo esc_url( Pages::url( 'terms' ) ); ?>"><?php esc_html_e( 'Program terms', 'internfeel' ); ?></a></p>
	</section>

	<section class="if-amb__final">
		<div class="if-container">
			<h2 class="heading-1"><?php esc_html_e( 'Put your campus on the map', 'internfeel' ); ?></h2>
			<a class="if-btn if-btn--primary" href="<?php echo esc_url( Pages::url( 'apply' ) ); ?>"><?php esc_html_e( 'Apply now', 'internfeel' ); ?></a>
		</div>
	</section>
</div>
<?php
get_footer();
