<?php
/**
 * Ambassador dashboard (/ambassadors/dashboard/, spec "Ambassador dashboard contents"): progress,
 * numbers, the referral list (status only), link and QR, share kit, rank, certificates, season
 * countdown, guidelines and settings. Active ambassadors only; never cached.
 *
 * Privacy: the referral list never shows who wrote an experience, its text or its proof.
 *
 * @package InternFeel
 */

defined( 'ABSPATH' ) || exit;

use InternFeel\Ambassadors\AmbassadorCertificates;
use InternFeel\Ambassadors\Colleges;
use InternFeel\Ambassadors\Credit;
use InternFeel\Ambassadors\Leaderboard;
use InternFeel\Ambassadors\Pages;
use InternFeel\Ambassadors\Roster;
use InternFeel\Ambassadors\Seasons;
use InternFeel\Ambassadors\ShareKit;
use InternFeel\Certificates\Certificates;
use InternFeel\Moderation\Decisions;

if_no_page_cache();

$if_user       = wp_get_current_user();
$if_ambassador = $if_user->exists() ? Roster::for_user( $if_user->ID ) : null;
$if_season     = null === $if_ambassador ? null : Seasons::get( $if_ambassador['season_id'] );
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a confirmation flag in the URL.
$if_saved = isset( $_GET['saved'] );

get_header();

if ( ! $if_user->exists() || null === $if_ambassador || null === $if_season || 'active' !== $if_ambassador['status'] ) :
	?>
	<div class="if-container if-join">
		<section class="if-join__card">
			<?php if ( ! $if_user->exists() ) : ?>
				<h1 class="heading-1"><?php esc_html_e( 'Log in to see your ambassador dashboard', 'internfeel' ); ?></h1>
				<a class="if-btn if-btn--primary" href="<?php echo esc_url( add_query_arg( 'redirect_to', rawurlencode( Pages::url( 'dashboard' ) ), home_url( '/login/' ) ) ); ?>"><?php esc_html_e( 'Log in', 'internfeel' ); ?></a>
			<?php elseif ( null !== $if_ambassador && 'removed' === $if_ambassador['status'] ) : ?>
				<h1 class="heading-1"><?php esc_html_e( 'Your ambassador status', 'internfeel' ); ?></h1>
				<p>
					<?php
					/* translators: %s: reason. */
					echo esc_html( sprintf( __( 'You were removed from the program: %s. Questions: contact@internfeel.com.', 'internfeel' ), $if_ambassador['removed_reason'] ) );
					?>
				</p>
			<?php else : ?>
				<h1 class="heading-1"><?php esc_html_e( 'This dashboard is for Campus Ambassadors', 'internfeel' ); ?></h1>
				<p><?php esc_html_e( 'Help students on your campus share real internship experiences, and earn certificates and recognition.', 'internfeel' ); ?></p>
				<a class="if-btn if-btn--primary" href="<?php echo esc_url( Pages::url() ); ?>"><?php esc_html_e( 'About the program', 'internfeel' ); ?></a>
			<?php endif; ?>
		</section>
	</div>
	<?php
	get_footer();
	return;
endif;

$if_link  = Roster::link( $if_ambassador['referral_code'] );
$if_count = $if_ambassador['approved_count'];
$if_tiers = $if_season['thresholds'];
$if_next  = '';
foreach ( Seasons::TIERS as $if_tier ) {
	if ( $if_count < $if_tiers[ $if_tier ] ) {
		$if_next = $if_tier;
		break;
	}
}
$if_target     = '' === $if_next ? $if_tiers['gold'] : $if_tiers[ $if_next ];
$if_percent    = min( 100, (int) round( $if_count / max( 1, $if_target ) * 100 ) );
$if_summary    = Credit::summary( $if_ambassador['id'] );
$if_standing   = Leaderboard::for_ambassador( $if_ambassador['id'] );
$if_refs       = Credit::referrals( $if_ambassador['id'] );
$if_certs      = AmbassadorCertificates::for_ambassador( $if_ambassador['id'] );
$if_ends       = Seasons::timestamp( $if_season['ends_at'] );
$if_starts     = Seasons::timestamp( $if_season['starts_at'] );
$if_days       = (int) ceil( ( $if_ends - time() ) / DAY_IN_SECONDS );
$if_qr         = ShareKit::qr( $if_link );
$if_reasons    = Decisions::categories();
$if_statuses   = array(
	'approved'     => array( __( 'Approved', 'internfeel' ), 'if-status--published' ),
	'pending'      => array( __( 'Pending', 'internfeel' ), 'if-status--review' ),
	'not_approved' => array( __( 'Not approved', 'internfeel' ), 'if-status--rejected' ),
	'removed'      => array( __( 'Removed', 'internfeel' ), 'if-status--rejected' ),
);
$if_tier_label = 'none' === $if_ambassador['current_tier'] ? __( 'Ambassador', 'internfeel' ) : AmbassadorCertificates::tier_label( $if_ambassador['current_tier'] );
?>
<div class="if-container if-amb-dash">
	<header class="if-amb-dash__head">
		<span class="label if-teal-text">
			<?php
			/* translators: 1: season name, 2: college. */
			echo esc_html( sprintf( __( '%1$s · %2$s', 'internfeel' ), $if_season['name'], Colleges::label( $if_ambassador['college_id'] ) ) );
			?>
		</span>
		<h1 class="heading-1"><?php esc_html_e( 'Ambassador dashboard', 'internfeel' ); ?></h1>
		<p class="if-amb-dash__season">
			<?php
			if ( time() < $if_starts ) {
				/* translators: 1: start date, 2: end date. */
				echo esc_html( sprintf( __( 'The season runs %1$s to %2$s. Your link starts counting on the first day.', 'internfeel' ), Seasons::local( $if_season['starts_at'], 'j M Y' ), Seasons::local( $if_season['ends_at'], 'j M Y' ) ) );
			} elseif ( $if_days >= 0 && 'active' === $if_season['status'] ) {
				/* translators: 1: days left, 2: end date. */
				echo esc_html( sprintf( _n( '%1$d day left · the season ends %2$s', '%1$d days left · the season ends %2$s', $if_days, 'internfeel' ), $if_days, Seasons::local( $if_season['ends_at'], 'j M Y' ) ) );
			} else {
				/* translators: %s: end date. */
				echo esc_html( sprintf( __( 'The season ended %s. Approvals still pending in the review window can count.', 'internfeel' ), Seasons::local( $if_season['ends_at'], 'j M Y' ) ) );
			}
			?>
		</p>
	</header>

	<section class="if-amb-dash__card if-amb-dash__progress" aria-labelledby="if-amb-progress">
		<h2 class="heading-3" id="if-amb-progress"><?php echo esc_html( $if_tier_label ); ?></h2>
		<p class="if-amb-dash__big">
			<?php
			if ( '' === $if_next ) {
				/* translators: %d: approved experiences. */
				echo esc_html( sprintf( _n( '%d approved experience · Gold reached', '%d approved experiences · Gold reached', $if_count, 'internfeel' ), $if_count ) );
			} else {
				/* translators: 1: approved count, 2: target, 3: next tier. */
				echo esc_html( sprintf( __( '%1$d of %2$d to %3$s', 'internfeel' ), $if_count, $if_target, ucfirst( $if_next ) ) );
			}
			?>
		</p>
		<div class="if-amb-dash__bar" role="progressbar" aria-valuemin="0" aria-valuemax="<?php echo esc_attr( (string) $if_target ); ?>" aria-valuenow="<?php echo esc_attr( (string) min( $if_count, $if_target ) ); ?>" aria-labelledby="if-amb-progress"><span style="width: <?php echo esc_attr( (string) $if_percent ); ?>%"></span></div>
		<?php if ( null !== $if_standing ) : ?>
			<p class="small">
				<?php
				/* translators: 1: rank in the season, 2: rank in the college. */
				echo esc_html( sprintf( __( 'Rank %1$d in the season · %2$d at your college', 'internfeel' ), $if_standing['rank'], $if_standing['college_rank'] ) );
				?>
			</p>
		<?php endif; ?>
	</section>

	<section class="if-amb-dash__stats" aria-label="<?php esc_attr_e( 'Your numbers', 'internfeel' ); ?>">
		<?php
		$if_numbers = array(
			__( 'Link clicks', 'internfeel' )  => $if_summary['clicks'],
			__( 'Sign-ups', 'internfeel' )     => $if_summary['signups'],
			__( 'Submitted', 'internfeel' )    => $if_summary['submitted'],
			__( 'Pending', 'internfeel' )      => $if_summary['pending'],
			__( 'Approved', 'internfeel' )     => $if_count,
			__( 'Not approved', 'internfeel' ) => $if_summary['not_approved'],
		);
		foreach ( $if_numbers as $if_label => $if_number ) :
			?>
			<div class="if-amb-dash__stat"><strong class="mono"><?php echo esc_html( number_format_i18n( (int) $if_number ) ); ?></strong><span class="small"><?php echo esc_html( $if_label ); ?></span></div>
		<?php endforeach; ?>
	</section>

	<section class="if-amb-dash__card" aria-labelledby="if-amb-link">
		<h2 class="heading-3" id="if-amb-link"><?php esc_html_e( 'Your ambassador link', 'internfeel' ); ?></h2>
		<div class="if-amb-dash__link">
			<input type="text" id="if-amb-link-input" class="mono" readonly value="<?php echo esc_attr( $if_link ); ?>" aria-label="<?php esc_attr_e( 'Your ambassador link', 'internfeel' ); ?>">
			<button type="button" class="if-btn if-btn--primary" data-if-copy-from="#if-amb-link-input"><?php esc_html_e( 'Copy link', 'internfeel' ); ?></button>
		</div>
		<?php if ( '' !== $if_qr['uri'] ) : ?>
			<div class="if-amb-dash__qr">
				<img src="<?php echo esc_attr( $if_qr['uri'] ); ?>" width="160" height="160" alt="<?php esc_attr_e( 'QR code for your ambassador link', 'internfeel' ); ?>">
				<a class="if-btn if-btn--ghost" href="<?php echo esc_attr( $if_qr['uri'] ); ?>" download="<?php echo esc_attr( $if_qr['file'] ); ?>"><?php esc_html_e( 'Download QR code', 'internfeel' ); ?></a>
			</div>
		<?php endif; ?>
		<p class="small if-muted" role="status" data-if-copy-status></p>
		<?php if ( '' !== $if_season['whatsapp_link'] ) : ?>
			<p><a href="<?php echo esc_url( $if_season['whatsapp_link'] ); ?>" rel="noopener" target="_blank"><?php esc_html_e( 'Join the ambassador WhatsApp community', 'internfeel' ); ?></a></p>
		<?php endif; ?>
	</section>

	<section class="if-amb-dash__card" aria-labelledby="if-amb-kit">
		<h2 class="heading-3" id="if-amb-kit"><?php esc_html_e( 'Share kit', 'internfeel' ); ?></h2>
		<p class="small if-muted"><?php esc_html_e( 'Ready-made messages with your link. Post once in a group, then talk to people one-to-one.', 'internfeel' ); ?></p>
		<?php foreach ( ShareKit::messages( $if_ambassador ) as $if_key => $if_message ) : ?>
			<div class="if-amb-dash__message">
				<label class="label" for="if-amb-msg-<?php echo esc_attr( $if_key ); ?>"><?php echo esc_html( $if_message['label'] ); ?></label>
				<textarea id="if-amb-msg-<?php echo esc_attr( $if_key ); ?>" rows="4" readonly><?php echo esc_textarea( $if_message['text'] ); ?></textarea>
				<div class="if-amb__actions">
					<button type="button" class="if-btn if-btn--ghost if-btn--sm" data-if-copy-from="#if-amb-msg-<?php echo esc_attr( $if_key ); ?>"><?php esc_html_e( 'Copy', 'internfeel' ); ?></button>
					<?php if ( '' !== $if_message['share'] ) : ?>
						<a class="if-btn if-btn--ghost if-btn--sm" href="<?php echo esc_url( $if_message['share'] ); ?>" rel="noopener" target="_blank"><?php esc_html_e( 'Open to share', 'internfeel' ); ?></a>
					<?php endif; ?>
				</div>
			</div>
		<?php endforeach; ?>
	</section>

	<section class="if-amb-dash__card" aria-labelledby="if-amb-refs">
		<h2 class="heading-3" id="if-amb-refs"><?php esc_html_e( 'Experiences you referred', 'internfeel' ); ?></h2>
		<p class="small if-muted"><?php esc_html_e( 'Status only. Nobody, including you, can see who wrote an experience or what it says before it is published.', 'internfeel' ); ?></p>
		<?php if ( array() === $if_refs ) : ?>
			<p><?php esc_html_e( 'Nothing yet. Experiences submitted through your link appear here.', 'internfeel' ); ?></p>
		<?php else : ?>
			<div class="if-dash__table-wrap">
				<table class="if-dash__table">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Submitted', 'internfeel' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Contributor', 'internfeel' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Status', 'internfeel' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $if_refs as $if_ref ) : ?>
							<tr>
								<td><?php echo esc_html( '' === $if_ref['submitted'] ? '—' : Seasons::local( $if_ref['submitted'], 'j M Y' ) ); ?></td>
								<td><?php echo $if_ref['anonymous'] ? esc_html__( 'Anonymous contributor', 'internfeel' ) : esc_html__( 'Contributor', 'internfeel' ); ?></td>
								<td>
									<span class="if-status <?php echo esc_attr( $if_statuses[ $if_ref['status'] ][1] ); ?>"><?php echo esc_html( $if_statuses[ $if_ref['status'] ][0] ); ?></span>
									<?php if ( in_array( $if_ref['status'], array( 'not_approved', 'removed' ), true ) && isset( $if_reasons[ $if_ref['category'] ] ) ) : ?>
										<span class="small if-muted"><?php echo esc_html( $if_reasons[ $if_ref['category'] ] ); ?></span>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		<?php endif; ?>
	</section>

	<section class="if-amb-dash__card" aria-labelledby="if-amb-certs">
		<h2 class="heading-3" id="if-amb-certs"><?php esc_html_e( 'Certificates', 'internfeel' ); ?></h2>
		<?php if ( array() === $if_certs ) : ?>
			<p>
				<?php
				/* translators: %d: approved experiences needed for Bronze. */
				echo esc_html( sprintf( __( 'Your first certificate comes at Bronze: %d approved experiences.', 'internfeel' ), $if_tiers['bronze'] ) );
				?>
			</p>
		<?php else : ?>
			<ul class="if-amb-dash__certs">
				<?php foreach ( $if_certs as $if_cert ) : ?>
					<li>
						<strong><?php echo esc_html( AmbassadorCertificates::tier_label( $if_cert['tier'] ) ); ?></strong>
						<span class="mono small"><?php echo esc_html( $if_cert['id'] ); ?></span>
						<?php if ( $if_cert['revoked'] ) : ?>
							<span class="if-status if-status--rejected"><?php esc_html_e( 'Revoked', 'internfeel' ); ?></span>
						<?php else : ?>
							<?php if ( '' !== $if_cert['replaced_by'] ) : ?>
								<span class="small if-muted"><?php esc_html_e( 'Replaced by a higher tier', 'internfeel' ); ?></span>
							<?php endif; ?>
							<span class="if-amb__actions">
								<a class="if-btn if-btn--ghost if-btn--sm" href="<?php echo esc_url( AmbassadorCertificates::download_url( $if_cert['id'] ) ); ?>"><?php esc_html_e( 'Download PDF', 'internfeel' ); ?></a>
								<input type="hidden" id="if-amb-verify-<?php echo esc_attr( $if_cert['id'] ); ?>" value="<?php echo esc_attr( Certificates::verify_url( $if_cert['id'] ) ); ?>">
								<button type="button" class="if-btn if-btn--ghost if-btn--sm" data-if-copy-from="#if-amb-verify-<?php echo esc_attr( $if_cert['id'] ); ?>"><?php esc_html_e( 'Copy verification link', 'internfeel' ); ?></button>
							</span>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
	</section>

	<section class="if-amb-dash__card" aria-labelledby="if-amb-guidelines">
		<h2 class="heading-3" id="if-amb-guidelines"><?php esc_html_e( 'Guidelines', 'internfeel' ); ?></h2>
		<?php get_template_part( 'template-parts/amb-guidelines' ); ?>
	</section>

	<section class="if-amb-dash__card" id="if-amb-settings" aria-labelledby="if-amb-settings-title">
		<h2 class="heading-3" id="if-amb-settings-title"><?php esc_html_e( 'Settings', 'internfeel' ); ?></h2>
		<?php if ( $if_saved ) : ?>
			<p class="if-note" role="status"><?php esc_html_e( 'Settings saved.', 'internfeel' ); ?></p>
		<?php endif; ?>
		<form class="if-form" method="post" data-if-rest="<?php echo esc_url( rest_url( 'internfeel/v1/ambassadors/settings' ) ); ?>" data-if-nonce="<?php echo esc_attr( wp_create_nonce( 'wp_rest' ) ); ?>">
			<div class="if-field if-check">
				<input type="checkbox" id="if-amb-optout" name="leaderboard_opt_out" value="1" <?php checked( $if_ambassador['leaderboard_opt_out'] ); ?>>
				<label for="if-amb-optout"><?php esc_html_e( 'Keep me off the public leaderboard and Wall of Fame (I still count toward my tier and my college).', 'internfeel' ); ?></label>
			</div>
			<?php
			/**
			 * More dashboard settings.
			 *
			 * @param array<string, mixed> $ambassador Ambassador.
			 */
			do_action( 'if_amb_dashboard_settings', $if_ambassador );
			?>
			<p class="if-field__error if-form__status" role="alert" data-if-status></p>
			<button type="submit" class="if-btn if-btn--primary"><?php esc_html_e( 'Save settings', 'internfeel' ); ?></button>
		</form>
	</section>
</div>
<?php
get_footer();
