<?php
/**
 * The college list (spec "Application form", field 4): an admin-kept list of colleges, each with a
 * normalised ID. A college typed under "Other" is added as a suggestion for an admin to accept or
 * merge into an existing one.
 *
 * @package InternFeel
 */

declare(strict_types=1);

namespace InternFeel\Ambassadors;

use InternFeel\Support\Rest;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes {prefix}if_amb_colleges. Status is active or suggested; a merged college points
 * at the one it was merged into.
 *
 * @phpstan-type College array{id: int, name: string, city: string, status: string, merged_into: int}
 */
final class Colleges {

	/**
	 * One college.
	 *
	 * @param int $id College ID.
	 * @return array<string, mixed>|null
	 * @phpstan-return College|null
	 */
	public static function get( int $id ): ?array {
		global $wpdb;

		if ( $id <= 0 ) {
			return null;
		}
		$table = Tables::name( 'amb_colleges' );
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the program's own table.

		return is_array( $row ) ? self::decode( $row ) : null;
	}

	/**
	 * Follow merges to the college an ID now stands for.
	 *
	 * @param int $id College ID.
	 * @return int
	 */
	public static function resolve( int $id ): int {
		for ( $hops = 0; $hops < 5; $hops++ ) {
			$college = self::get( $id );
			if ( null === $college || 0 === $college['merged_into'] ) {
				break;
			}
			$id = $college['merged_into'];
		}

		return $id;
	}

	/**
	 * A college's name, with its city when known.
	 *
	 * @param int $id College ID.
	 * @return string
	 */
	public static function label( int $id ): string {
		$college = self::get( self::resolve( $id ) );
		if ( null === $college ) {
			return '';
		}

		return '' === $college['city'] ? $college['name'] : $college['name'] . ', ' . $college['city'];
	}

	/**
	 * Colleges with one status, A to Z.
	 *
	 * @param string $status active or suggested.
	 * @return list<array<string, mixed>>
	 * @phpstan-return list<College>
	 */
	public static function all( string $status = 'active' ): array {
		global $wpdb;

		$table = Tables::name( 'amb_colleges' );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE status = %s AND merged_into = 0 ORDER BY name", $status ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the program's own table.

		return array_values( array_map( array( self::class, 'decode' ), is_array( $rows ) ? $rows : array() ) );
	}

	/**
	 * Add a college, or return the one already listed under the same name and city.
	 *
	 * @param string $name   Name.
	 * @param string $city   City.
	 * @param string $status active (admin) or suggested (typed under Other).
	 * @return int|\WP_Error College ID.
	 */
	public static function add( string $name, string $city, string $status = 'active' ): int|\WP_Error {
		global $wpdb;

		$name = trim( sanitize_text_field( $name ) );
		$city = trim( sanitize_text_field( $city ) );
		if ( '' === $name ) {
			return Rest::error( 'if_college_name', __( 'Enter the college’s name.', 'internfeel' ), 400, 'college' );
		}

		$key = self::key( $name );
		foreach ( array_merge( self::all( 'active' ), self::all( 'suggested' ) ) as $college ) {
			if ( self::key( $college['name'] ) === $key && ( '' === $city || '' === $college['city'] || self::key( $college['city'] ) === self::key( $city ) ) ) {
				return $college['id'];
			}
		}

		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the program's own table.
			Tables::name( 'amb_colleges' ),
			array(
				'name'       => $name,
				'city'       => $city,
				'status'     => 'suggested' === $status ? 'suggested' : 'active',
				'created_at' => current_time( 'mysql', true ),
			)
		);

		return (int) $wpdb->insert_id;
	}

	/**
	 * Accept a suggested college into the list.
	 *
	 * @param int $id College ID.
	 */
	public static function accept( int $id ): void {
		global $wpdb;

		$wpdb->update( Tables::name( 'amb_colleges' ), array( 'status' => 'active' ), array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the program's own table.
	}

	/**
	 * Merge one college into another: applications and ambassadors move across.
	 *
	 * @param int $from College to retire.
	 * @param int $into College to keep.
	 * @return true|\WP_Error
	 */
	public static function merge( int $from, int $into ): true|\WP_Error {
		global $wpdb;

		$into = self::resolve( $into );
		if ( $from === $into || null === self::get( $from ) || null === self::get( $into ) ) {
			return Rest::error( 'if_college_merge', __( 'Choose two different colleges.', 'internfeel' ) );
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- the program's own tables.
		$wpdb->update( Tables::name( 'amb_colleges' ), array( 'merged_into' => $into ), array( 'id' => $from ) );
		$wpdb->update( Tables::name( 'amb_applications' ), array( 'college_id' => $into ), array( 'college_id' => $from ) );
		$wpdb->update( Tables::name( 'ambassadors' ), array( 'college_id' => $into ), array( 'college_id' => $from ) );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery

		return true;
	}

	/**
	 * A comparison key: lower case letters and digits only.
	 *
	 * @param string $text Name.
	 * @return string
	 */
	public static function key( string $text ): string {
		return (string) preg_replace( '/[^a-z0-9]/', '', strtolower( remove_accents( $text ) ) );
	}

	/**
	 * A row as a college.
	 *
	 * @param array<string, mixed> $row Row.
	 * @return array<string, mixed>
	 * @phpstan-return College
	 */
	private static function decode( array $row ): array {
		return array(
			'id'          => (int) $row['id'],
			'name'        => (string) $row['name'],
			'city'        => (string) $row['city'],
			'status'      => (string) $row['status'],
			'merged_into' => (int) $row['merged_into'],
		);
	}
}
