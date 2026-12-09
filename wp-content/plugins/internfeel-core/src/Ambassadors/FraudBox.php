<?php
/**
 * The experience edit screen's "Ambassador referral" box: who referred it, whether it counts, and
 * "Remove for fraud" for a published one (spec "Disqualification" and "Attribution rules").
 *
 * @package InternFeel
 */

declare(strict_types=1);

namespace InternFeel\Ambassadors;

use InternFeel\Auth\Roles;
use InternFeel\Moderation\Decisions;
use InternFeel\Moderation\Log;

defined( 'ABSPATH' ) || exit;

/**
 * Removing for fraud moves the experience to Removed (its contributor certificate is revoked by the
 * Certificates module), takes back the ambassador's credit, records the Fraud reason and flags the
 * ambassador for review.
 */
final class FraudBox {

	public const ACTION = 'if_amb_fraud';

	/**
	 * Add the box to referred experiences.
	 *
	 * @param string   $post_type Post type.
	 * @param \WP_Post $post      Post.
	 */
	public static function add( string $post_type, \WP_Post $post ): void {
		if ( 'post' !== $post_type || 0 === Links::referred_by( $post->ID ) || ! current_user_can( Roles::MODERATE ) ) {
			return;
		}
		add_meta_box( 'if-amb-referral', __( 'Ambassador referral', 'internfeel' ), array( self::class, 'render' ), 'post', 'side' );
	}

	/**
	 * The box.
	 *
	 * @param \WP_Post $post Experience.
	 */
	public static function render( \WP_Post $post ): void {
		$ambassador = Roster::get( Links::referred_by( $post->ID ) );
		if ( null === $ambassador ) {
			return;
		}
		$counts = '1' === get_post_meta( $post->ID, Credit::META, true );
		?>
		<p>
			<?php
			/* translators: 1: ambassador's name, 2: referral code. */
			echo esc_html( sprintf( __( 'Referred by %1$s (%2$s).', 'internfeel' ), Roster::name( $ambassador['user_id'] ), $ambassador['referral_code'] ) );
			?>
			<br>
			<?php echo $counts ? esc_html__( 'Counts toward their tier.', 'internfeel' ) : esc_html__( 'Does not count toward their tier.', 'internfeel' ); ?>
		</p>
		<?php
		if ( 'publish' === $post->post_status ) :
			$url = wp_nonce_url(
				add_query_arg(
					array(
						'action'  => self::ACTION,
						'post_id' => $post->ID,
					),
					admin_url( 'admin-post.php' )
				),
				self::ACTION . '_' . $post->ID
			);
			// A link, not a form: this box sits inside the post form.
			?>
			<p><a class="button button-link-delete" onclick="return confirm( this.dataset.confirm );" data-confirm="<?php esc_attr_e( 'Remove this experience for fraud? It is unpublished, its certificate and the ambassador’s credit are revoked, and the ambassador is flagged.', 'internfeel' ); ?>" href="<?php echo esc_url( $url ); ?>"><?php esc_html_e( 'Remove for fraud', 'internfeel' ); ?></a></p>
		<?php endif; ?>
		<?php
	}

	/**
	 * Handle "Remove for fraud".
	 */
	public static function handle(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked by check_admin_referer() below.
		$post_id = isset( $_GET['post_id'] ) ? absint( $_GET['post_id'] ) : 0;
		if ( ! current_user_can( Roles::MODERATE ) ) {
			wp_die( esc_html__( 'Only admins can do this.', 'internfeel' ), 403 );
		}
		check_admin_referer( self::ACTION . '_' . $post_id );

		self::remove( $post_id, get_current_user_id() );
		wp_safe_redirect( (string) get_edit_post_link( $post_id, 'url' ) );
		exit;
	}

	/**
	 * Remove a published experience for fraud.
	 *
	 * @param int $post_id Experience.
	 * @param int $actor   Admin.
	 * @return bool
	 */
	public static function remove( int $post_id, int $actor ): bool {
		if ( 'publish' !== get_post_status( $post_id ) ) {
			return false;
		}
		update_post_meta( $post_id, Decisions::CATEGORY_META, 'fraud' );
		wp_update_post(
			array(
				'ID'          => $post_id,
				'post_status' => 'removed',
			)
		);
		Log::add( $actor, 'experience', $post_id, 'remove', 'fraud' );

		/** This action is documented in src/Moderation/Decisions.php */
		do_action( 'if_moderation_reason', $post_id, 'fraud', $actor );

		return true;
	}
}
