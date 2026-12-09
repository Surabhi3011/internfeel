<?php
/**
 * REST routes for the program's forms, under internfeel/v1/ambassadors.
 *
 * @package InternFeel
 */

declare(strict_types=1);

namespace InternFeel\Ambassadors;

use InternFeel\Auth\Routes as AuthRoutes;
use InternFeel\Support\Http;
use InternFeel\Support\RateLimit;
use InternFeel\Support\Rest;

defined( 'ABSPATH' ) || exit;

/**
 * Signed-in routes use the wp_rest nonce (sent by forms.js); the public "tell me when applications
 * open" form uses the same checks as sign-up: same origin, the if_auth nonce, the honeypot and a
 * rate limit.
 */
final class Api {

	/**
	 * Register the routes.
	 */
	public static function routes(): void {
		$routes = array(
			'/ambassadors/apply'       => array( self::class, 'apply' ),
			'/ambassadors/email-check' => array( self::class, 'email_check' ),
			'/ambassadors/settings'    => array( self::class, 'settings' ),
		);
		foreach ( $routes as $route => $callback ) {
			register_rest_route(
				Rest::NS,
				$route,
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => $callback,
					'permission_callback' => array( Rest::class, 'require_login' ),
				)
			);
		}

		register_rest_route(
			Rest::NS,
			'/ambassadors/notify',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( self::class, 'notify' ),
				'permission_callback' => array( AuthRoutes::class, 'check_form' ),
			)
		);

		/**
		 * More ambassador routes (dashboard settings and the like).
		 */
		do_action( 'if_amb_routes' );
	}

	/**
	 * POST ambassadors/apply.
	 *
	 * @param \WP_REST_Request $request The request.
	 * @phpstan-param \WP_REST_Request<array<string, mixed>> $request
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function apply( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		if ( ! RateLimit::attempt( 'amb_apply', (string) get_current_user_id(), 10, HOUR_IN_SECONDS ) ) {
			return Rest::error( 'if_rate_limited', __( 'Too many tries. Please wait an hour and try again.', 'internfeel' ), 429 );
		}
		$id = Applications::apply( get_current_user_id(), self::params( $request ) );
		if ( is_wp_error( $id ) ) {
			return $id;
		}

		return new \WP_REST_Response( array( 'redirect' => Pages::url( 'apply' ) ), 201 );
	}

	/**
	 * POST ambassadors/email-check: send the confirmation link.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function email_check(): \WP_REST_Response|\WP_Error {
		$link = EmailCheck::send( get_current_user_id() );
		if ( is_wp_error( $link ) ) {
			return $link;
		}

		// Local environments (Playground, wp-env) have no inbox to read, so they follow the link at once.
		$redirect = 'local' === wp_get_environment_type() && '' !== $link ? $link : add_query_arg( 'sent', '1', Pages::url( 'apply' ) );

		return new \WP_REST_Response( array( 'redirect' => $redirect ), 200 );
	}

	/**
	 * POST ambassadors/settings: the dashboard's settings (leaderboard opt-out, weekly updates).
	 *
	 * @param \WP_REST_Request $request The request.
	 * @phpstan-param \WP_REST_Request<array<string, mixed>> $request
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function settings( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$ambassador = Roster::for_user( get_current_user_id() );
		if ( null === $ambassador || 'active' !== $ambassador['status'] ) {
			return Rest::error( 'if_amb_not_ambassador', __( 'Only active ambassadors have these settings.', 'internfeel' ), 403 );
		}
		$on = static fn( string $key ): bool => in_array( (string) $request->get_param( $key ), array( '1', 'on', 'true' ), true );
		Roster::update( $ambassador['id'], array( 'leaderboard_opt_out' => $on( 'leaderboard_opt_out' ) ? 1 : 0 ) );

		/**
		 * The ambassador saved their dashboard settings.
		 *
		 * @param int              $id      Ambassador ID.
		 * @param \WP_REST_Request $request The request.
		 */
		do_action( 'if_amb_settings_saved', $ambassador['id'], $request );

		return new \WP_REST_Response( array( 'redirect' => add_query_arg( 'saved', '1', Pages::url( 'dashboard' ) ) . '#if-amb-settings' ), 200 );
	}

	/**
	 * POST ambassadors/notify: keep an email address for when applications open.
	 *
	 * @param \WP_REST_Request $request The request.
	 * @phpstan-param \WP_REST_Request<array<string, mixed>> $request
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function notify( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		global $wpdb;

		$params = self::params( $request );
		$back   = add_query_arg( 'notified', '1', Pages::url() ) . '#if-amb-notify';
		if ( '' !== trim( (string) ( $params['website'] ?? '' ) ) ) {
			// A bot filled the honeypot: pretend it worked.
			return new \WP_REST_Response( array( 'redirect' => $back ), 200 );
		}
		if ( ! RateLimit::attempt( 'amb_notify', Http::client_ip(), 5, HOUR_IN_SECONDS ) ) {
			return Rest::error( 'if_rate_limited', __( 'Too many tries. Please wait an hour and try again.', 'internfeel' ), 429 );
		}
		$email = sanitize_email( (string) ( $params['email'] ?? '' ) );
		if ( ! is_email( $email ) ) {
			return Rest::error( 'if_email', __( 'Enter a valid email address.', 'internfeel' ), 400, 'email' );
		}

		$table = Tables::name( 'amb_notify' );
		$known = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE email = %s", strtolower( $email ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the program's own table.
		if ( null === $known ) {
			$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the program's own table.
				$table,
				array(
					'email'      => strtolower( $email ),
					'created_at' => current_time( 'mysql', true ),
				)
			);
		}

		return new \WP_REST_Response( array( 'redirect' => $back ), 200 );
	}

	/**
	 * The request's parameters (JSON body or form).
	 *
	 * @param \WP_REST_Request $request The request.
	 * @phpstan-param \WP_REST_Request<array<string, mixed>> $request
	 * @return array<string, mixed>
	 */
	public static function params( \WP_REST_Request $request ): array {
		$params = $request->get_params();
		unset( $params['_if_nonce'] );

		return $params;
	}
}
