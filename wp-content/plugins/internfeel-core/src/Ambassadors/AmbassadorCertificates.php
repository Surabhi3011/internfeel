<?php
/**
 * Ambassador certificates (spec "Certificates"): one per tier reached, each replacing the previous
 * one for that season, with a random ID such as IF-AMB-S1-7K3Q9XPM and a QR code to /verify/{id}/.
 * Contributor certificates (Certificates module, IF-YYYY-NNNNN) are unchanged.
 *
 * @package InternFeel
 */

declare(strict_types=1);

namespace InternFeel\Ambassadors;

use InternFeel\Auth\Roles;
use InternFeel\Certificates\Certificates;
use InternFeel\Certificates\Pdf;
use InternFeel\Fields\Fields;
use InternFeel\Support\PrivateStorage;
use InternFeel\Support\Rest;

defined( 'ABSPATH' ) || exit;

/**
 * Rows in {prefix}if_amb_certificates. A certificate is valid until revoked; a replaced one stays
 * genuine and the verify page points to its replacement.
 *
 * @phpstan-type AmbCertificate array{id: string, ambassador_id: int, user_id: int, season_id: int, tier: string, issued_at: string, revoked: bool, revoked_reason: string, revoked_at: string, replaced_by: string}
 */
final class AmbassadorCertificates {

	public const PATTERN = '/^IF-AMB-S[0-9]{1,3}-[A-Z2-9]{8}$/';

	/**
	 * Letters and digits for IDs, without ones that are easy to confuse.
	 */
	private const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

	/**
	 * Register the download route.
	 */
	public static function routes(): void {
		register_rest_route(
			Rest::NS,
			'/ambassadors/certificates/(?P<id>IF-AMB-S[0-9]{1,3}-[A-Z2-9]{8})',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( self::class, 'download' ),
				'permission_callback' => array( self::class, 'can_download' ),
			)
		);
	}

	/**
	 * Issue the certificate for a tier, replacing the ambassador's previous one this season.
	 *
	 * @param int    $ambassador_id Ambassador.
	 * @param string $tier          bronze, silver or gold.
	 * @return string The new certificate ID, or '' when the ambassador is unknown.
	 */
	public static function issue( int $ambassador_id, string $tier ): string {
		global $wpdb;

		$ambassador = Roster::get( $ambassador_id );
		if ( null === $ambassador ) {
			return '';
		}

		do {
			$id = 'IF-AMB-S' . $ambassador['season_id'] . '-';
			for ( $i = 0; $i < 8; $i++ ) {
				$id .= self::ALPHABET[ random_int( 0, strlen( self::ALPHABET ) - 1 ) ];
			}
		} while ( null !== self::get( $id ) );

		$table = Tables::name( 'amb_certificates' );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- the program's own table.
		$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET replaced_by = %s WHERE ambassador_id = %d AND revoked = 0 AND replaced_by = ''", $id, $ambassador_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name.
		$wpdb->insert(
			$table,
			array(
				'id'            => $id,
				'ambassador_id' => $ambassador_id,
				'user_id'       => $ambassador['user_id'],
				'season_id'     => $ambassador['season_id'],
				'tier'          => $tier,
				'issued_at'     => current_time( 'mysql', true ),
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery

		return $id;
	}

	/**
	 * Revoke a certificate. If it was the ambassador's current one, the one it replaced (if still
	 * valid) becomes current again.
	 *
	 * @param string $id     Certificate ID.
	 * @param string $reason Why; shown on the verify page.
	 */
	public static function revoke( string $id, string $reason ): void {
		global $wpdb;

		$certificate = self::get( $id );
		if ( null === $certificate || $certificate['revoked'] ) {
			return;
		}

		$table = Tables::name( 'amb_certificates' );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- the program's own table.
		$wpdb->update(
			$table,
			array(
				'revoked'        => 1,
				'revoked_reason' => sanitize_text_field( $reason ),
				'revoked_at'     => current_time( 'mysql', true ),
			),
			array( 'id' => $id )
		);
		if ( '' === $certificate['replaced_by'] ) {
			$wpdb->update( $table, array( 'replaced_by' => '' ), array( 'replaced_by' => $id ) );
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Revoke every certificate an ambassador holds.
	 *
	 * @param int    $ambassador_id Ambassador.
	 * @param string $reason        Why.
	 */
	public static function revoke_all( int $ambassador_id, string $reason ): void {
		foreach ( self::for_ambassador( $ambassador_id ) as $certificate ) {
			self::revoke( $certificate['id'], $reason );
		}
	}

	/**
	 * One certificate.
	 *
	 * @param string $id Certificate ID.
	 * @return array<string, mixed>|null
	 * @phpstan-return AmbCertificate|null
	 */
	public static function get( string $id ): ?array {
		global $wpdb;

		$table = Tables::name( 'amb_certificates' );
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %s", strtoupper( $id ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the program's own table.

		return is_array( $row ) ? self::decode( $row ) : null;
	}

	/**
	 * An ambassador's certificates, newest first.
	 *
	 * @param int $ambassador_id Ambassador.
	 * @return list<array<string, mixed>>
	 * @phpstan-return list<AmbCertificate>
	 */
	public static function for_ambassador( int $ambassador_id ): array {
		global $wpdb;

		$table = Tables::name( 'amb_certificates' );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE ambassador_id = %d ORDER BY issued_at DESC, id", $ambassador_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the program's own table.

		return array_values( array_map( array( self::class, 'decode' ), is_array( $rows ) ? $rows : array() ) );
	}

	/**
	 * The ambassador's current certificate: valid and not replaced.
	 *
	 * @param int $ambassador_id Ambassador.
	 * @return array<string, mixed>|null
	 * @phpstan-return AmbCertificate|null
	 */
	public static function current( int $ambassador_id ): ?array {
		foreach ( self::for_ambassador( $ambassador_id ) as $certificate ) {
			if ( ! $certificate['revoked'] && '' === $certificate['replaced_by'] ) {
				return $certificate;
			}
		}

		return null;
	}

	/**
	 * Whether an ID looks like an ambassador certificate.
	 *
	 * @param string $id As typed.
	 * @return bool
	 */
	public static function matches( string $id ): bool {
		return 1 === preg_match( self::PATTERN, strtoupper( trim( $id ) ) );
	}

	/**
	 * What the public verify page shows: name, college, tier, season and its dates, issue date and
	 * whether it is valid, replaced or revoked. Never anything about referred experiences.
	 *
	 * @param string $id Certificate ID.
	 * @return array{state: string, id: string, name: string, college: string, tier: string, season: string, season_dates: string, issued: string, revoked: string, reason: string, replaced_by: string}
	 */
	public static function status( string $id ): array {
		$id          = strtoupper( trim( $id ) );
		$certificate = self::matches( $id ) ? self::get( $id ) : null;
		$status      = array(
			'state'        => 'not_found',
			'id'           => $id,
			'name'         => '',
			'college'      => '',
			'tier'         => '',
			'season'       => '',
			'season_dates' => '',
			'issued'       => '',
			'revoked'      => '',
			'reason'       => '',
			'replaced_by'  => '',
		);
		if ( null === $certificate ) {
			return $status;
		}

		$ambassador = Roster::get( $certificate['ambassador_id'] );
		$season     = Seasons::get( $certificate['season_id'] );

		return array(
			'state'        => $certificate['revoked'] ? 'revoked' : 'valid',
			'id'           => $certificate['id'],
			'name'         => self::holder( $certificate['user_id'] ),
			'college'      => null === $ambassador ? '' : Colleges::label( $ambassador['college_id'] ),
			'tier'         => self::tier_label( $certificate['tier'] ),
			'season'       => null === $season ? '' : $season['name'],
			'season_dates' => null === $season ? '' : Seasons::local( $season['starts_at'], 'j M Y' ) . ' – ' . Seasons::local( $season['ends_at'], 'j M Y' ),
			'issued'       => $certificate['issued_at'],
			'revoked'      => $certificate['revoked_at'],
			'reason'       => $certificate['revoked_reason'],
			'replaced_by'  => $certificate['replaced_by'],
		);
	}

	/**
	 * "Bronze Ambassador" and so on.
	 *
	 * @param string $tier Tier key.
	 * @return string
	 */
	public static function tier_label( string $tier ): string {
		return match ( $tier ) {
			'bronze' => __( 'Bronze Ambassador', 'internfeel' ),
			'silver' => __( 'Silver Ambassador', 'internfeel' ),
			'gold'   => __( 'Gold Ambassador', 'internfeel' ),
			default  => '',
		};
	}

	/**
	 * The name printed: the full name from the profile, else the display name.
	 *
	 * @param int $user_id Ambassador.
	 * @return string
	 */
	public static function holder( int $user_id ): string {
		$name = trim( (string) get_user_meta( $user_id, Fields::PREFIX . 'full_name', true ) );

		return '' === $name ? Roster::name( $user_id ) : $name;
	}

	/**
	 * The holder (or an admin) may download a valid certificate.
	 *
	 * @param \WP_REST_Request $request The request.
	 * @phpstan-param \WP_REST_Request<array<string, mixed>> $request
	 * @return bool|\WP_Error
	 */
	public static function can_download( \WP_REST_Request $request ): bool|\WP_Error {
		$certificate = self::get( (string) $request->get_param( 'id' ) );
		$user_id     = get_current_user_id();
		if ( null === $certificate || $certificate['revoked'] || $user_id <= 0 || ( $certificate['user_id'] !== $user_id && ! current_user_can( Roles::MODERATE ) ) ) {
			return Rest::error( 'if_not_found', __( 'That certificate was not found.', 'internfeel' ), 404 );
		}

		return true;
	}

	/**
	 * Send the PDF.
	 *
	 * @param \WP_REST_Request $request The request.
	 * @phpstan-param \WP_REST_Request<array<string, mixed>> $request
	 * @return \WP_Error Only on failure; on success the file is sent and the request ends.
	 */
	public static function download( \WP_REST_Request $request ): \WP_Error {
		$id   = strtoupper( (string) $request->get_param( 'id' ) );
		$path = self::file( $id );
		if ( is_wp_error( $path ) ) {
			return Rest::error( 'if_certificate_failed', $path->get_error_message(), 500 );
		}

		nocache_headers();
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: attachment; filename="InternFeel-ambassador-' . $id . '.pdf"' );
		header( 'Content-Length: ' . (string) filesize( $path ) );
		header( 'X-Content-Type-Options: nosniff' );
		readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- streaming a private file after a permission check.
		exit;
	}

	/**
	 * The PDF's path in private storage, rendering it on first download.
	 *
	 * @param string $id Certificate ID.
	 * @return string|\WP_Error
	 */
	public static function file( string $id ): string|\WP_Error {
		$status = self::status( $id );
		if ( 'valid' !== $status['state'] ) {
			return new \WP_Error( 'if_no_certificate', __( 'That certificate was not found.', 'internfeel' ) );
		}
		$dir = PrivateStorage::dir( 'certificates' );
		if ( is_wp_error( $dir ) ) {
			return $dir;
		}

		$verify = Certificates::verify_url( $status['id'] );
		$data   = array(
			'name'         => $status['name'],
			'title'        => $status['tier'] . ' · ' . $status['season'],
			'details'      => implode( ' · ', array_filter( array( $status['college'], $status['season_dates'] ) ) ),
			'published'    => (string) wp_date( 'j F Y', Seasons::timestamp( $status['issued'] ) ),
			'number'       => $status['id'],
			'verify_label' => (string) preg_replace( '#^https?://#', '', untrailingslashit( $verify ) ),
			'verify_url'   => $verify,
		);
		$path   = $dir . '/' . $status['id'] . '-' . substr( md5( (string) wp_json_encode( $data ) . Pdf::LOGO_VERSION ), 0, 12 ) . '.pdf';
		if ( is_readable( $path ) ) {
			return $path;
		}
		foreach ( (array) glob( $dir . '/' . $status['id'] . '-*.pdf' ) as $old ) {
			wp_delete_file( (string) $old );
		}

		$pdf = Pdf::render( $data, 'ambassador-certificate.php' );
		if ( is_wp_error( $pdf ) ) {
			return $pdf;
		}
		if ( false === file_put_contents( $path, $pdf ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- private storage outside the web root.
			return new \WP_Error( 'if_certificate_write', __( 'The certificate could not be saved.', 'internfeel' ) );
		}
		chmod( $path, 0640 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- private storage permissions.

		return $path;
	}

	/**
	 * The download address, with a REST nonce so a plain link works.
	 *
	 * @param string $id Certificate ID.
	 * @return string
	 */
	public static function download_url( string $id ): string {
		return add_query_arg( '_wpnonce', wp_create_nonce( 'wp_rest' ), rest_url( Rest::NS . '/ambassadors/certificates/' . $id ) );
	}

	/**
	 * A row as a certificate.
	 *
	 * @param array<string, mixed> $row Row.
	 * @return array<string, mixed>
	 * @phpstan-return AmbCertificate
	 */
	private static function decode( array $row ): array {
		return array(
			'id'             => (string) $row['id'],
			'ambassador_id'  => (int) $row['ambassador_id'],
			'user_id'        => (int) $row['user_id'],
			'season_id'      => (int) $row['season_id'],
			'tier'           => (string) $row['tier'],
			'issued_at'      => (string) $row['issued_at'],
			'revoked'        => (bool) (int) $row['revoked'],
			'revoked_reason' => (string) $row['revoked_reason'],
			'revoked_at'     => (string) ( $row['revoked_at'] ?? '' ),
			'replaced_by'    => (string) $row['replaced_by'],
		);
	}
}
