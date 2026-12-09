<?php
/**
 * An ambassador certificate on the verify page: name, college, tier, season and its dates, issue
 * date, and valid, replaced or revoked. Shows nothing about the experiences referred.
 *
 * @package InternFeel
 */

defined( 'ABSPATH' ) || exit;

use InternFeel\Certificates\Certificates;

/**
 * From verify.php.
 *
 * @var array{status: array<string, string>} $args
 */
$if_amb  = $args['status'];
$if_date = static fn( string $gmt ): string => '' === $gmt ? '' : (string) wp_date( 'j F Y', (int) strtotime( $gmt . ' UTC' ) );
?>
<?php if ( 'valid' === $if_amb['state'] ) : ?>
	<span class="if-status if-status--verified"><?php esc_html_e( 'Valid', 'internfeel' ); ?></span>
	<dl class="if-verify__facts">
		<dt><?php esc_html_e( 'Issued to', 'internfeel' ); ?></dt>
		<dd><?php echo esc_html( $if_amb['name'] ); ?></dd>
		<?php if ( '' !== $if_amb['college'] ) : ?>
			<dt><?php esc_html_e( 'College', 'internfeel' ); ?></dt>
			<dd><?php echo esc_html( $if_amb['college'] ); ?></dd>
		<?php endif; ?>
		<dt><?php esc_html_e( 'Recognition', 'internfeel' ); ?></dt>
		<dd>
			<?php
			/* translators: 1: tier, such as "Silver Ambassador"; 2: season name. */
			echo esc_html( sprintf( __( '%1$s, InternFeel Campus Ambassador Program, %2$s', 'internfeel' ), $if_amb['tier'], $if_amb['season'] ) );
			?>
		</dd>
		<dt><?php esc_html_e( 'Season', 'internfeel' ); ?></dt>
		<dd><?php echo esc_html( $if_amb['season_dates'] ); ?></dd>
		<dt><?php esc_html_e( 'Issued', 'internfeel' ); ?></dt>
		<dd><?php echo esc_html( $if_date( $if_amb['issued'] ) ); ?></dd>
		<dt><?php esc_html_e( 'Certificate no.', 'internfeel' ); ?></dt>
		<dd class="mono"><?php echo esc_html( $if_amb['id'] ); ?></dd>
	</dl>
	<?php if ( '' !== $if_amb['replaced_by'] ) : ?>
		<p class="small">
			<?php esc_html_e( 'This holder later reached a higher tier in the same season:', 'internfeel' ); ?>
			<a class="mono" href="<?php echo esc_url( Certificates::verify_url( $if_amb['replaced_by'] ) ); ?>"><?php echo esc_html( $if_amb['replaced_by'] ); ?></a>
		</p>
	<?php endif; ?>
<?php elseif ( 'revoked' === $if_amb['state'] ) : ?>
	<span class="if-status if-status--removed"><?php esc_html_e( 'Revoked', 'internfeel' ); ?></span>
	<p>
		<?php
		/* translators: 1: certificate number, 2: date. */
		echo esc_html( sprintf( __( 'Ambassador certificate %1$s was revoked on %2$s.', 'internfeel' ), $if_amb['id'], $if_date( $if_amb['revoked'] ) ) );
		?>
		<?php if ( '' !== $if_amb['reason'] ) : ?>
			<?php echo esc_html( $if_amb['reason'] ); ?>
		<?php endif; ?>
	</p>
<?php else : ?>
	<span class="if-status if-status--rejected"><?php esc_html_e( 'Not found', 'internfeel' ); ?></span>
	<p>
		<?php
		/* translators: %s: the number that was looked up. */
		echo esc_html( sprintf( __( 'No certificate has the number %s. Check the number on the certificate.', 'internfeel' ), $if_amb['id'] ) );
		?>
	</p>
<?php endif; ?>
