<?php
/** Private, per-user blood pressure readings. */

namespace HerefordNetAu\BloodPressure;

final class Readings {
	private const SCHEMA_VERSION = '1';

	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'hereford_bpm_readings';
	}

	public static function install(): bool {
		if ( self::SCHEMA_VERSION === get_option( 'hereford_bpm_schema' ) ) {
			return true;
		}

		global $wpdb;
		$table   = self::table();
		$collate = $wpdb->get_charset_collate();
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta(
			"CREATE TABLE $table (
				id char(36) NOT NULL,
				user_id bigint(20) unsigned NOT NULL,
				reading_date date NOT NULL,
				systolic smallint unsigned NOT NULL,
				diastolic smallint unsigned NOT NULL,
				pulse smallint unsigned DEFAULT NULL,
				PRIMARY KEY  (id),
				KEY user_date (user_id,reading_date)
			) $collate;"
		);

		if ( $table !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) {
			return false;
		}
		update_option( 'hereford_bpm_schema', self::SCHEMA_VERSION );
		return true;
	}

	public static function for_month( int $user_id, \DateTimeImmutable $month ): array|\WP_Error {
		global $wpdb;
		$table = self::table();
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, reading_date, systolic, diastolic, pulse FROM $table
				WHERE user_id = %d AND reading_date BETWEEN %s AND %s
				ORDER BY reading_date DESC, id DESC",
				$user_id,
				$month->format( 'Y-m-01' ),
				$month->format( 'Y-m-t' )
			),
			ARRAY_A
		);

		if ( $wpdb->last_error ) {
			return new \WP_Error( 'bpm_report', 'Your readings could not be loaded. Try again.' );
		}
		return $rows;
	}

	public static function years( int $user_id ): array {
		global $wpdb;
		$table = self::table();
		return $wpdb->get_col(
			$wpdb->prepare( "SELECT DISTINCT YEAR(reading_date) FROM $table WHERE user_id = %d", $user_id )
		);
	}

	public static function delete( int $user_id, string $id ): int|false {
		global $wpdb;
		return $wpdb->delete( self::table(), array( 'id' => $id, 'user_id' => $user_id ), array( '%s', '%d' ) );
	}

	public static function save( int $user_id, string $id, array $reading ): ?string {
		global $wpdb;
		$table  = self::table();
		$result = $wpdb->query(
			$wpdb->prepare(
				"INSERT INTO $table (id, user_id, reading_date, systolic, diastolic, pulse)
				VALUES (%s, %d, %s, %d, %d, NULLIF(%d, 0))
				ON DUPLICATE KEY UPDATE id = id",
				$id,
				$user_id,
				$reading['date'],
				$reading['systolic'],
				$reading['diastolic'],
				$reading['pulse']
			)
		);
		if ( false === $result ) {
			return null;
		}

		// If the form was already submitted, use the date of the original reading.
		return $wpdb->get_var( $wpdb->prepare( "SELECT reading_date FROM $table WHERE id = %s AND user_id = %d", $id, $user_id ) );
	}
}
