<?php
/**
 * Email confirmation for ambassador applicants (spec "Eligibility": a verified email). The site has
 * no email verification at sign-up, so applicants confirm their address with a one-time link. This
 * is the program's only email: everything else is a dashboard notification (plan.md section 4).
 *
 * @package InternFeel
 */

declare(strict_types=1);

namespace InternFeel\Ambassadors;

use InternFeel\Fields\Fields;
use InternFeel\Support\RateLimit;
use InternFeel\Support\Rest;

defined( 'ABSPATH' ) || exit;

/**
 * The confirmed address is kept in _if_email_verified, so changing the account's email needs a new
 * confirmation. The link's token is stored only as a hash, with a 24-hour expiry.
 */
final class EmailCheck {

	public const VERIFIED_META = Fields::PREFIX . 'email_verified';
	public const TOKEN_META    = Fields::PREFIX . 'email_token';
	public const QUERY_ARG     = 'confirm_email';
	public const LIFETIME      = DAY_IN_SECONDS;

	/**
	 * Whether the student's current email address has been confirmed.
	 *
	 * @param int $user_id Student.
	 * @return bool
	 */
	public static function is_verified( int $user_id ): bool {
		$user = get_userdata( $user_id );

		return $user instanceof \WP_User && '' !== $user->user_email
			&& strtolower( $user->user_email ) === strtolower( (string) get_user_meta( $user_id, self::VERIFIED_META, true ) );
	}

	/**
	 * Email a confirmation link (at most 3 an hour).
	 *
	 * @param int $user_id Student.
	 * @return string|\WP_Error The link sent ('' when the address was already confirmed).
	 */
	public static function send( int $user_id ): string|\WP_Error {
		$user = get_userdata( $user_id );
		if ( ! $user instanceof \WP_User ) {
			return Rest::error( 'if_not_logged_in', __( 'Please log in first.', 'internfeel' ), 401 );
		}
		if ( self::is_verified( $user_id ) ) {
			return '';
		}
		if ( ! RateLimit::attempt( 'amb_email', (string) $user_id, 3, HOUR_IN_SECONDS ) ) {
			return Rest::error( 'if_rate_limited', __( 'We have sent a few links already. Check your inbox and spam folder, or try again in an hour.', 'internfeel' ), 429 );
		}

		$token = wp_generate_password( 32, false );
		update_user_meta(
			$user_id,
			self::TOKEN_META,
			array(
				'hash'    => wp_hash( $token ),
				'email'   => $user->user_email,
				'expires' => time() + self::LIFETIME,
			)
		);

		$link = add_query_arg( self::QUERY_ARG, $token, Pages::url( 'apply' ) );
		/* translators: %s: link to confirm the email address. */
		$body = sprintf( __( "Hi,\n\nConfirm your email address to apply for the InternFeel Campus Ambassador Program:\n\n%s\n\nThe link works for 24 hours. If you didn't ask for this, ignore this email.\n\nInternFeel", 'internfeel' ), $link );

		$sent = wp_mail( $user->user_email, __( 'Confirm your email for InternFeel', 'internfeel' ), $body );
		if ( ! $sent && 'local' !== wp_get_environment_type() ) {
			return Rest::error( 'if_mail_failed', __( 'We couldn’t send the email. Please try again later, or write to contact@internfeel.com.', 'internfeel' ), 500 );
		}

		return $link;
	}

	/**
	 * Confirm the address with the token from the link, for the signed-in student.
	 *
	 * @param int    $user_id Student.
	 * @param string $token   Token from the link.
	 * @return bool
	 */
	public static function confirm( int $user_id, string $token ): bool {
		$user   = get_userdata( $user_id );
		$stored = get_user_meta( $user_id, self::TOKEN_META, true );
		if ( ! $user instanceof \WP_User || ! is_array( $stored ) || '' === $token ) {
			return false;
		}
		$valid = hash_equals( (string) ( $stored['hash'] ?? '' ), wp_hash( $token ) )
			&& (int) ( $stored['expires'] ?? 0 ) >= time()
			&& strtolower( (string) ( $stored['email'] ?? '' ) ) === strtolower( $user->user_email );
		if ( ! $valid ) {
			return false;
		}

		update_user_meta( $user_id, self::VERIFIED_META, $user->user_email );
		delete_user_meta( $user_id, self::TOKEN_META );

		return true;
	}
}
