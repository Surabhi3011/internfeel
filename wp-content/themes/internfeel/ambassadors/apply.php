<?php
/**
 * Application form (/ambassadors/apply/): the spec's 15 fields, once per student per season, only
 * while applications are open. Applicants confirm their email address first. Never cached.
 *
 * @package InternFeel
 */

defined( 'ABSPATH' ) || exit;

use InternFeel\Ambassadors\Applications;
use InternFeel\Ambassadors\Colleges;
use InternFeel\Ambassadors\EmailCheck;
use InternFeel\Ambassadors\Pages;
use InternFeel\Ambassadors\Seasons;

if_no_page_cache();

$if_user   = wp_get_current_user();
$if_season = Seasons::current();
$if_open   = null !== $if_season && Seasons::accepts_applications( $if_season );
// phpcs:disable WordPress.Security.NonceVerification.Recommended -- the token is checked by EmailCheck::confirm(); "sent" is a flag.
$if_token = isset( $_GET[ EmailCheck::QUERY_ARG ] ) ? sanitize_text_field( wp_unslash( $_GET[ EmailCheck::QUERY_ARG ] ) ) : '';
$if_sent  = isset( $_GET['sent'] );
// phpcs:enable WordPress.Security.NonceVerification.Recommended

$if_confirmed = null;
if ( $if_user->exists() && '' !== $if_token ) {
	$if_confirmed = EmailCheck::confirm( $if_user->ID, $if_token );
}
$if_application = $if_user->exists() && null !== $if_season ? Applications::for_user( $if_user->ID, $if_season['id'] ) : null;
$if_meta        = static fn( string $key ): string => (string) get_user_meta( $if_user->ID, '_if_' . $key, true );
$if_rest_nonce  = wp_create_nonce( 'wp_rest' );
$if_this_year   = (int) wp_date( 'Y' );

get_header();
?>
<div class="if-container if-join if-amb-apply">
	<?php if ( ! $if_user->exists() ) : ?>
		<section class="if-join__card">
			<h1 class="heading-1"><?php esc_html_e( 'Log in to apply', 'internfeel' ); ?></h1>
			<p><?php esc_html_e( 'Applications are linked to your InternFeel account. Log in, or create an account in a minute, then come back to this form.', 'internfeel' ); ?></p>
			<?php if ( '' !== $if_token ) : ?>
				<p class="if-note"><?php esc_html_e( 'Log in first, then open the link in your email again to confirm your address.', 'internfeel' ); ?></p>
			<?php endif; ?>
			<div class="if-join__actions">
				<a class="if-btn if-btn--primary" href="<?php echo esc_url( add_query_arg( 'redirect_to', rawurlencode( Pages::url( 'apply' ) ), home_url( '/login/' ) ) ); ?>"><?php esc_html_e( 'Log in', 'internfeel' ); ?></a>
				<a class="if-btn if-btn--ghost" href="<?php echo esc_url( home_url( '/signup/' ) ); ?>"><?php esc_html_e( 'Create an account', 'internfeel' ); ?></a>
			</div>
		</section>
	<?php elseif ( null !== $if_application ) : ?>
		<section class="if-join__card">
			<?php if ( 'approved' === $if_application['status'] ) : ?>
				<span class="if-status if-status--published"><?php esc_html_e( 'Approved', 'internfeel' ); ?></span>
				<h1 class="heading-1"><?php esc_html_e( 'You’re an InternFeel Campus Ambassador', 'internfeel' ); ?></h1>
				<a class="if-btn if-btn--primary" href="<?php echo esc_url( Pages::url( 'dashboard' ) ); ?>"><?php esc_html_e( 'Go to your ambassador dashboard', 'internfeel' ); ?></a>
			<?php elseif ( 'rejected' === $if_application['status'] ) : ?>
				<h1 class="heading-1"><?php esc_html_e( 'About your application', 'internfeel' ); ?></h1>
				<p><?php esc_html_e( 'We can’t offer you a place this season. Please keep sharing experiences, and apply again next season.', 'internfeel' ); ?></p>
			<?php elseif ( 'waitlisted' === $if_application['status'] ) : ?>
				<h1 class="heading-1"><?php esc_html_e( 'You’re on the waitlist', 'internfeel' ); ?></h1>
				<p><?php esc_html_e( 'We’ll reach out if a spot opens this season.', 'internfeel' ); ?></p>
			<?php else : ?>
				<span class="if-status if-status--review"><?php esc_html_e( 'Received', 'internfeel' ); ?></span>
				<h1 class="heading-1"><?php esc_html_e( 'We got your application', 'internfeel' ); ?></h1>
				<p>
					<?php
					/* translators: 1: season name, 2: start date, 3: end date. */
					echo esc_html( sprintf( __( 'You’ll hear from us within 5 days, on your dashboard. %1$s runs %2$s to %3$s.', 'internfeel' ), $if_season['name'], Seasons::local( $if_season['starts_at'], 'j M Y' ), Seasons::local( $if_season['ends_at'], 'j M Y' ) ) );
					?>
				</p>
				<a class="if-btn if-btn--ghost" href="<?php echo esc_url( Pages::url( 'guidelines' ) ); ?>"><?php esc_html_e( 'Read the ambassador guidelines', 'internfeel' ); ?></a>
			<?php endif; ?>
		</section>
	<?php elseif ( ! $if_open ) : ?>
		<section class="if-join__card">
			<h1 class="heading-1"><?php esc_html_e( 'Applications are closed', 'internfeel' ); ?></h1>
			<p><?php esc_html_e( 'Leave your email on the program page and we’ll tell you when the next season opens.', 'internfeel' ); ?></p>
			<a class="if-btn if-btn--primary" href="<?php echo esc_url( Pages::url() . '#if-amb-notify' ); ?>"><?php esc_html_e( 'Get notified', 'internfeel' ); ?></a>
		</section>
	<?php elseif ( ! EmailCheck::is_verified( $if_user->ID ) ) : ?>
		<section class="if-join__card">
			<span class="label if-teal-text"><?php esc_html_e( 'Step 1 of 2', 'internfeel' ); ?></span>
			<h1 class="heading-1"><?php esc_html_e( 'Confirm your email', 'internfeel' ); ?></h1>
			<?php if ( false === $if_confirmed ) : ?>
				<p class="if-field__error" role="alert"><?php esc_html_e( 'That link has expired or was already used. Send a new one.', 'internfeel' ); ?></p>
			<?php endif; ?>
			<?php if ( $if_sent ) : ?>
				<p class="if-note" role="status">
					<?php
					/* translators: %s: email address. */
					echo esc_html( sprintf( __( 'We sent a link to %s. Open it on this device within 24 hours. Check your spam folder too.', 'internfeel' ), $if_user->user_email ) );
					?>
				</p>
			<?php else : ?>
				<p>
					<?php
					/* translators: %s: email address. */
					echo esc_html( sprintf( __( 'Ambassadors need a confirmed email address. We’ll send a one-time link to %s.', 'internfeel' ), $if_user->user_email ) );
					?>
				</p>
			<?php endif; ?>
			<form class="if-form" method="post" data-if-rest="<?php echo esc_url( rest_url( 'internfeel/v1/ambassadors/email-check' ) ); ?>" data-if-nonce="<?php echo esc_attr( $if_rest_nonce ); ?>">
				<p class="if-field__error if-form__status" role="alert" data-if-status></p>
				<button type="submit" class="if-btn if-btn--primary"><?php echo $if_sent ? esc_html__( 'Send it again', 'internfeel' ) : esc_html__( 'Send the link', 'internfeel' ); ?></button>
			</form>
			<p class="small if-muted"><?php esc_html_e( 'Wrong address? Change it in Profile on your dashboard first.', 'internfeel' ); ?></p>
		</section>
	<?php else : ?>
		<section class="if-join__card if-amb-apply__card">
			<span class="label if-teal-text">
				<?php
				/* translators: %s: season name. */
				echo esc_html( sprintf( __( 'Campus Ambassador · %s', 'internfeel' ), $if_season['name'] ) );
				?>
			</span>
			<h1 class="heading-1"><?php esc_html_e( 'Apply to be a Campus Ambassador', 'internfeel' ); ?></h1>
			<?php if ( true === $if_confirmed ) : ?>
				<p class="if-note" role="status"><?php esc_html_e( 'Email confirmed. Now the application: it takes under 5 minutes.', 'internfeel' ); ?></p>
			<?php else : ?>
				<p><?php esc_html_e( 'It takes under 5 minutes. Fields marked optional can be left blank.', 'internfeel' ); ?></p>
			<?php endif; ?>

			<form class="if-form" method="post" data-if-rest="<?php echo esc_url( rest_url( 'internfeel/v1/ambassadors/apply' ) ); ?>" data-if-nonce="<?php echo esc_attr( $if_rest_nonce ); ?>">
				<div class="if-field">
					<label for="if-app-name"><?php esc_html_e( 'Full name', 'internfeel' ); ?></label>
					<input type="text" id="if-app-name" name="full_name" autocomplete="name" maxlength="120" required value="<?php echo esc_attr( '' !== $if_meta( 'full_name' ) ? $if_meta( 'full_name' ) : $if_user->display_name ); ?>" aria-describedby="if-app-name-help">
					<span class="if-field__help" id="if-app-name-help"><?php esc_html_e( 'Printed on your ambassador certificates.', 'internfeel' ); ?></span>
				</div>

				<div class="if-field">
					<label for="if-app-email"><?php esc_html_e( 'Email', 'internfeel' ); ?></label>
					<input type="email" id="if-app-email" value="<?php echo esc_attr( $if_user->user_email ); ?>" readonly aria-describedby="if-app-email-help">
					<span class="if-field__help" id="if-app-email-help"><?php esc_html_e( 'Confirmed. Change it in Profile on your dashboard.', 'internfeel' ); ?></span>
				</div>

				<div class="if-field">
					<label for="if-app-whatsapp"><?php esc_html_e( 'WhatsApp number', 'internfeel' ); ?></label>
					<input type="tel" id="if-app-whatsapp" name="whatsapp" autocomplete="tel-national" inputmode="numeric" maxlength="16" required placeholder="98765 43210" aria-describedby="if-app-whatsapp-help">
					<span class="if-field__help" id="if-app-whatsapp-help"><?php esc_html_e( 'A +91 number, for the ambassador group. Never shown publicly.', 'internfeel' ); ?></span>
				</div>

				<div class="if-field">
					<label for="if-app-college"><?php esc_html_e( 'College', 'internfeel' ); ?></label>
					<input type="text" id="if-app-college" name="college" list="if-app-colleges" maxlength="200" required autocomplete="off" value="<?php echo esc_attr( $if_meta( 'college' ) ); ?>" aria-describedby="if-app-college-help">
					<datalist id="if-app-colleges">
						<?php foreach ( Colleges::all() as $if_college ) : ?>
							<option value="<?php echo esc_attr( Colleges::label( $if_college['id'] ) ); ?>"></option>
						<?php endforeach; ?>
					</datalist>
					<span class="if-field__help" id="if-app-college-help"><?php esc_html_e( 'Start typing and pick it from the list. Not listed? Type its full name and we’ll add it.', 'internfeel' ); ?></span>
				</div>

				<div class="if-form__two">
					<div class="if-field">
						<label for="if-app-city"><?php esc_html_e( 'City', 'internfeel' ); ?></label>
						<input type="text" id="if-app-city" name="city" autocomplete="address-level2" maxlength="100" required>
					</div>
					<div class="if-field">
						<label for="if-app-course"><?php esc_html_e( 'Course or degree', 'internfeel' ); ?></label>
						<input type="text" id="if-app-course" name="course" maxlength="100" required placeholder="B.Tech CSE, BBA, M.Sc" value="<?php echo esc_attr( $if_meta( 'course' ) ); ?>">
					</div>
				</div>

				<div class="if-form__two">
					<div class="if-field">
						<label for="if-app-year"><?php esc_html_e( 'Current year of study', 'internfeel' ); ?></label>
						<select id="if-app-year" name="year_of_study" required>
							<option value=""><?php esc_html_e( 'Choose', 'internfeel' ); ?></option>
							<?php foreach ( Applications::years() as $if_value => $if_label ) : ?>
								<option value="<?php echo esc_attr( (string) $if_value ); ?>"><?php echo esc_html( $if_label ); ?></option>
							<?php endforeach; ?>
						</select>
					</div>
					<div class="if-field">
						<label for="if-app-graduation"><?php esc_html_e( 'Expected graduation year', 'internfeel' ); ?></label>
						<select id="if-app-graduation" name="graduation_year" required>
							<option value=""><?php esc_html_e( 'Choose', 'internfeel' ); ?></option>
							<?php for ( $if_y = $if_this_year; $if_y <= $if_this_year + 7; $if_y++ ) : ?>
								<option value="<?php echo esc_attr( (string) $if_y ); ?>" <?php selected( (string) $if_y, $if_meta( 'graduation_year' ) ); ?>><?php echo esc_html( (string) $if_y ); ?></option>
							<?php endfor; ?>
						</select>
					</div>
				</div>

				<div class="if-field">
					<label for="if-app-linkedin"><?php esc_html_e( 'LinkedIn profile', 'internfeel' ); ?></label>
					<input type="url" id="if-app-linkedin" name="linkedin_url" maxlength="255" required placeholder="https://www.linkedin.com/in/…" value="<?php echo esc_attr( $if_meta( 'linkedin_url' ) ); ?>" aria-describedby="if-app-linkedin-help">
					<span class="if-field__help" id="if-app-linkedin-help"><?php esc_html_e( 'Needed for recommendations and spotlights.', 'internfeel' ); ?></span>
				</div>

				<div class="if-field">
					<label for="if-app-instagram"><?php esc_html_e( 'Instagram handle (optional)', 'internfeel' ); ?></label>
					<input type="text" id="if-app-instagram" name="instagram" maxlength="31" placeholder="@yourname">
				</div>

				<fieldset class="if-field">
					<legend><?php esc_html_e( 'Have you done an internship?', 'internfeel' ); ?></legend>
					<span class="if-field__help"><?php esc_html_e( 'Not a filter: it just helps us know you.', 'internfeel' ); ?></span>
					<div class="if-segment">
						<label><input type="radio" name="has_interned" value="yes" required><span><?php esc_html_e( 'Yes', 'internfeel' ); ?></span></label>
						<label><input type="radio" name="has_interned" value="no"><span><?php esc_html_e( 'No', 'internfeel' ); ?></span></label>
					</div>
				</fieldset>

				<div class="if-field">
					<label for="if-app-reach"><?php esc_html_e( 'How many students, seniors or alumni with internship experience can you reach this season?', 'internfeel' ); ?></label>
					<select id="if-app-reach" name="reach" required>
						<option value=""><?php esc_html_e( 'Choose', 'internfeel' ); ?></option>
						<?php foreach ( Applications::reaches() as $if_value => $if_label ) : ?>
							<option value="<?php echo esc_attr( $if_value ); ?>"><?php echo esc_html( $if_label ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>

				<div class="if-field">
					<label for="if-app-why"><?php esc_html_e( 'Why do you want to be an InternFeel ambassador?', 'internfeel' ); ?></label>
					<textarea id="if-app-why" name="why" rows="4" minlength="50" maxlength="500" required aria-describedby="if-app-why-help"></textarea>
					<span class="if-field__help" id="if-app-why-help"><?php esc_html_e( '50 to 500 characters.', 'internfeel' ); ?></span>
				</div>

				<div class="if-field">
					<label for="if-app-how"><?php esc_html_e( 'How will you reach people?', 'internfeel' ); ?></label>
					<textarea id="if-app-how" name="how" rows="3" maxlength="500" required aria-describedby="if-app-how-help"></textarea>
					<span class="if-field__help" id="if-app-how-help"><?php esc_html_e( 'For example class groups, clubs, the placement cell or seniors. Up to 500 characters.', 'internfeel' ); ?></span>
				</div>

				<div class="if-field if-check">
					<input type="checkbox" id="if-app-agree" name="agree" value="1" required>
					<label for="if-app-agree">
						<?php
						printf(
							/* translators: 1: link to the guidelines, 2: link to the terms. */
							esc_html__( 'I have read the %1$s and %2$s, and I won’t submit or encourage fake experiences or proof.', 'internfeel' ),
							'<a href="' . esc_url( Pages::url( 'guidelines' ) ) . '" target="_blank">' . esc_html__( 'Ambassador Guidelines', 'internfeel' ) . '</a>',
							'<a href="' . esc_url( Pages::url( 'terms' ) ) . '" target="_blank">' . esc_html__( 'Terms', 'internfeel' ) . '</a>'
						);
						?>
					</label>
				</div>

				<p class="if-field__error if-form__status" role="alert" data-if-status></p>
				<button type="submit" class="if-btn if-btn--primary if-btn--block"><?php esc_html_e( 'Send my application', 'internfeel' ); ?></button>
			</form>
		</section>
	<?php endif; ?>
</div>
<?php
get_footer();
