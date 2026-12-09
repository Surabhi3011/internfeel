<?php
/**
 * The Ambassadors module: the Campus Ambassador Program (docs/ambassador-program-spec.md,
 * architecture.md 5.9).
 *
 * @package InternFeel
 */

declare(strict_types=1);

namespace InternFeel\Ambassadors;

use InternFeel\Module;

defined( 'ABSPATH' ) || exit;

/**
 * Wires the program's parts into WordPress.
 */
final class Ambassadors implements Module {

	/**
	 * Add the module's hooks.
	 */
	public static function register(): void {
		add_action( 'init', array( Links::class, 'rewrite' ) );
		add_filter( 'query_vars', array( Links::class, 'query_vars' ) );
		add_action( 'init', array( Pages::class, 'rewrite' ) );
		add_filter( 'query_vars', array( Pages::class, 'query_vars' ) );
		add_filter( 'template_include', array( Pages::class, 'template' ) );
		add_filter( 'document_title_parts', array( Pages::class, 'title' ) );
		add_filter( 'wpseo_title', array( Pages::class, 'yoast_title' ) );
		add_filter( 'wp_robots', array( Pages::class, 'robots' ) );
		add_action( 'rest_api_init', array( Api::class, 'routes' ) );
		Notices::register();
		Credit::register();
		Engagement::register();
		Privacy::register();
		add_action( 'if_amb_season_status', array( SeasonEnd::class, 'on_status' ), 10, 3 );
		add_action( 'rest_api_init', array( AmbassadorCertificates::class, 'routes' ) );
		add_action( 'if_amb_removed', array( self::class, 'on_removed' ), 5, 2 );
		add_action( 'add_meta_boxes', array( FraudBox::class, 'add' ), 10, 2 );
		add_action( 'admin_post_' . FraudBox::ACTION, array( FraudBox::class, 'handle' ) );
		add_action( 'template_redirect', array( Links::class, 'handle' ), 1 );
		add_action( 'user_register', array( Links::class, 'attribute_signup' ) );
		add_action( 'if_experience_submitted', array( Links::class, 'attribute_submission' ), 10, 2 );
		add_action( 'if_review_item_meta', array( self::class, 'review_label' ) );

		add_action( 'admin_menu', array( Admin::class, 'menu' ) );
		add_action( 'admin_post_' . Admin::ACTION, array( Admin::class, 'handle' ) );
		add_action( 'admin_post_' . AmbassadorsScreen::EXPORT, array( AmbassadorsScreen::class, 'export' ) );
	}

	/**
	 * Removal from the program: revoke the ambassador's certificates and skip their pending rewards.
	 *
	 * @param int    $id     Ambassador ID.
	 * @param string $reason Why.
	 */
	public static function on_removed( int $id, string $reason ): void {
		/* translators: %s: reason for removal. */
		AmbassadorCertificates::revoke_all( $id, sprintf( __( 'The holder was removed from the program: %s', 'internfeel' ), $reason ) );
		Rewards::skip_pending( $id, array(), __( 'Removed from the program.', 'internfeel' ) );
	}

	/**
	 * In the review queue, name the ambassador who referred a submission, so patterns stand out.
	 *
	 * @param \WP_Post $post Experience.
	 */
	public static function review_label( \WP_Post $post ): void {
		$ambassador = Roster::get( Links::referred_by( $post->ID ) );
		if ( null === $ambassador ) {
			return;
		}
		/* translators: %s: ambassador's name. */
		echo ' · <strong class="if-review__amb">' . esc_html( sprintf( __( 'Ambassador referral: %s', 'internfeel' ), Roster::name( $ambassador['user_id'] ) ) ) . '</strong>';
	}
}
