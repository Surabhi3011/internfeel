<?php
/**
 * The Ambassador guidelines (spec "Ambassador guidelines and share templates"): shown on
 * /ambassadors/guidelines/ and on the ambassador dashboard.
 *
 * @package InternFeel
 */

defined( 'ABSPATH' ) || exit;

$if_do   = array(
	__( 'Share your link once in class, club and batch groups, then talk to people one-to-one.', 'internfeel' ),
	__( 'Reach out to seniors and recent alumni. They have the most internship experiences.', 'internfeel' ),
	__( 'Tell people they can post anonymously and that proof is used only for verification.', 'internfeel' ),
	__( 'Help people find acceptable proof (offer letter, completion certificate, stipend email, ID card).', 'internfeel' ),
	__( 'Ask for honest, detailed experiences, good or bad.', 'internfeel' ),
);
$if_dont = array(
	__( 'Post the same message repeatedly in groups or message people who said no.', 'internfeel' ),
	__( 'Write experiences for others, edit their proof, or ask friends to make anything up.', 'internfeel' ),
	__( 'Ask anyone what they wrote, or try to find out who posted an anonymous experience.', 'internfeel' ),
	__( 'Promise rewards to contributors, or claim you work for InternFeel.', 'internfeel' ),
	__( 'Share your link in placement cell or official college channels without permission.', 'internfeel' ),
);
?>
<div class="if-amb__rules">
	<div>
		<h3 class="heading-3"><?php esc_html_e( 'Do', 'internfeel' ); ?></h3>
		<ul class="if-amb__list">
			<?php foreach ( $if_do as $if_line ) : ?>
				<li><?php echo esc_html( $if_line ); ?></li>
			<?php endforeach; ?>
		</ul>
	</div>
	<div>
		<h3 class="heading-3"><?php esc_html_e( 'Don’t', 'internfeel' ); ?></h3>
		<ul class="if-amb__list if-amb__list--dont">
			<?php foreach ( $if_dont as $if_line ) : ?>
				<li><?php echo esc_html( $if_line ); ?></li>
			<?php endforeach; ?>
		</ul>
	</div>
</div>
<p class="small if-muted"><?php esc_html_e( 'Forged or edited proof, fake accounts or posting on someone else’s behalf means removal from the program, with tier credit and certificates revoked. Spamming groups, misrepresenting InternFeel or pressuring people to reveal what they wrote anonymously means a warning, then removal.', 'internfeel' ); ?></p>
