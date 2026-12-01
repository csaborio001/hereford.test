<?php
/** Front-end routing and form handling for the blood pressure tracker. */

namespace HerefordNetAu\BloodPressure;

use ScorpioTek\WPUtil\Users\UserManagement;

final class Tracker {
	public static function register(): void {
		add_action( 'template_redirect', array( self::class, 'handle_request' ), 9 );
	}

	public static function url(): string {
		return home_url( '/bpm' );
	}

	public static function input( array $source, string $key ): string {
		$value = $source[ $key ] ?? '';
		return is_string( $value ) ? wp_unslash( $value ) : '';
	}

	public static function handle_request(): void {
		$path = wp_parse_url( self::input( $_SERVER, 'REQUEST_URI' ), PHP_URL_PATH );
		if ( ! is_string( $path ) || untrailingslashit( $path ) !== wp_parse_url( self::url(), PHP_URL_PATH ) ) {
			return;
		}

		nocache_headers();
		header( 'X-Robots-Tag: noindex, noarchive' );
		header( 'Referrer-Policy: no-referrer' );
		if ( ! is_user_logged_in() ) {
			auth_redirect();
		}
		$can_delete = UserManagement::is_current_user_in_group( array( 'administrator' ) ) || ( is_multisite() && is_super_admin() );
		if ( ! $can_delete && ! UserManagement::is_current_user_in_group( array( 'editor' ) ) ) {
			wp_die( 'The blood pressure tracker is available to editors and administrators.', 'Access denied', array( 'response' => 403 ) );
		}

		$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
		if ( ! in_array( $method, array( 'GET', 'HEAD', 'POST' ), true ) ) {
			header( 'Allow: GET, HEAD, POST' );
			wp_die( 'This request method is unavailable.', '', array( 'response' => 405 ) );
		}
		if ( ! Readings::install() ) {
			wp_die( 'The readings table could not be created. Ask an administrator to check the database.', '', array( 'response' => 503 ) );
		}

		$user_id   = get_current_user_id();
		$today     = current_datetime();
		$month     = self::month( self::input( $_GET, 'month' ), self::input( $_GET, 'year' ), $today );
		$error     = '';
		$draft     = null;
		$draft_id  = '';
		$date_used = false;
		$max_bytes = PhotoReader::max_bytes();

		if ( 'POST' === $method ) {
			$action = self::input( $_POST, 'bpm_action' );
			if ( empty( $_POST ) && empty( $_FILES ) ) {
				$error = 'The upload could not be received. Try a smaller photo.';
			} elseif ( 'analyse' === $action ) {
				check_admin_referer( 'hereford_bpm_analyse' );
				$photo  = $_FILES['bpm_photo'] ?? array();
				$result = PhotoReader::read( is_array( $photo ) ? $photo : array() );
				if ( is_wp_error( $result ) ) {
					$error = $result->get_error_message();
				} else {
					$date_used = ! self::valid_date( $result['date'] ?? null );
					$draft     = array(
						'date'      => $date_used ? $today->format( 'Y-m-d' ) : $result['date'],
						'systolic'  => self::number( $result['systolic'] ?? null ) ?? '',
						'diastolic' => self::number( $result['diastolic'] ?? null ) ?? '',
						'pulse'     => self::number( $result['pulse'] ?? null ) ?? '',
					);
					$draft_id  = wp_generate_uuid4();
				}
			} elseif ( 'save' === $action ) {
				$draft_id = self::input( $_POST, 'draft_id' );
				if ( ! wp_is_uuid( $draft_id, 4 ) ) {
					wp_die( 'Invalid reading form.', '', array( 'response' => 400 ) );
				}
				check_admin_referer( 'hereford_bpm_save_' . $draft_id );
				$draft = array(
					'date'      => self::input( $_POST, 'date' ),
					'systolic'  => self::input( $_POST, 'systolic' ),
					'diastolic' => self::input( $_POST, 'diastolic' ),
					'pulse'     => self::input( $_POST, 'pulse' ),
				);
				$result = self::save( $user_id, $draft_id, $draft );
				if ( is_wp_error( $result ) ) {
					$error = $result->get_error_message();
				} else {
					wp_safe_redirect( add_query_arg( array( 'month' => substr( $result, 0, 7 ), 'saved' => '1' ), self::url() ) . '#readings', 303 );
					exit;
				}
			} elseif ( 'delete' === $action ) {
				if ( ! $can_delete ) {
					wp_die( 'Only administrators can delete readings.', '', array( 'response' => 403 ) );
				}
				$id = self::input( $_POST, 'reading_id' );
				if ( ! wp_is_uuid( $id, 4 ) ) {
					wp_die( 'Invalid reading.', '', array( 'response' => 400 ) );
				}
				check_admin_referer( 'hereford_bpm_delete_' . $id );
				$result = Readings::delete( $user_id, $id );
				if ( 1 === $result ) {
					wp_safe_redirect( add_query_arg( array( 'month' => $month->format( 'Y-m' ), 'deleted' => '1' ), self::url() ) . '#readings', 303 );
					exit;
				}
				$error = false === $result ? 'The reading could not be deleted. Try again.' : 'That reading is no longer available.';
			} else {
				wp_die( 'Invalid tracker action.', '', array( 'response' => 400 ) );
			}
		}

		$rows = Readings::for_month( $user_id, $month );
		if ( 'csv' === self::input( $_GET, 'export' ) && 'POST' !== $method ) {
			self::export( $rows, $month, 'HEAD' === $method );
		}

		status_header( 200 );
		if ( 'HEAD' !== $method ) {
			$years = array_unique( array_merge( Readings::years( $user_id ), array( $today->format( 'Y' ), $month->format( 'Y' ) ) ) );
			rsort( $years, SORT_NUMERIC );
			require __DIR__ . '/page.php';
		}
		exit;
	}

	private static function month( string $value, string $year, \DateTimeImmutable $today ): \DateTimeImmutable {
		if ( 2 === strlen( $value ) ) {
			$value = $year . '-' . $value;
		}

		if ( preg_match( '/\A[1-9][0-9]{3}-(0[1-9]|1[0-2])\z/', $value ) ) {
			return new \DateTimeImmutable( $value . '-01', $today->getTimezone() );
		}
		return $today->modify( 'first day of this month' )->setTime( 0, 0 );
	}

	private static function valid_date( mixed $value ): bool {
		return is_string( $value )
			&& preg_match( '/\A([1-9][0-9]{3})-([0-9]{2})-([0-9]{2})\z/', $value, $parts )
			&& checkdate( (int) $parts[2], (int) $parts[3], (int) $parts[1] );
	}

	private static function number( mixed $value ): ?int {
		if ( is_string( $value ) && preg_match( '/\A[0-9]{1,3}\z/', $value ) ) {
			$value = (int) $value;
		}
		return is_int( $value ) && $value >= 1 && $value <= 999 ? $value : null;
	}

	private static function save( int $user_id, string $id, array $draft ): string|\WP_Error {
		$date      = $draft['date'];
		$systolic  = self::number( $draft['systolic'] );
		$diastolic = self::number( $draft['diastolic'] );
		$pulse     = self::number( $draft['pulse'] );
		if ( ! self::valid_date( $date ) ) {
			return new \WP_Error( 'bpm_date', 'Enter a valid reading date.' );
		}
		if ( null === $systolic || null === $diastolic || ( '' !== $draft['pulse'] && null === $pulse ) ) {
			return new \WP_Error( 'bpm_numbers', 'Enter systolic and diastolic as whole numbers from 1 to 999. Pulse is optional.' );
		}

		return Readings::save( $user_id, $id, compact( 'date', 'systolic', 'diastolic', 'pulse' ) )
			?? new \WP_Error( 'bpm_save', 'Your reading could not be saved. Try again.' );
	}

	private static function export( array|\WP_Error $rows, \DateTimeImmutable $month, bool $head_only ): void {
		if ( is_wp_error( $rows ) ) {
			wp_die( esc_html( $rows->get_error_message() ), '', array( 'response' => 503 ) );
		}
		status_header( 200 );
		header( 'Content-Type: text/csv; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename="blood-pressure-' . $month->format( 'Y-m' ) . '.csv"' );
		if ( ! $head_only ) {
			$csv = fopen( 'php://output', 'w' );
			fputcsv( $csv, array( 'Date', 'Systolic (mmHg)', 'Diastolic (mmHg)', 'Pulse (bpm)' ), ',', '"', '' );
			foreach ( $rows as $row ) {
				fputcsv( $csv, array( $row['reading_date'], $row['systolic'], $row['diastolic'], $row['pulse'] ?? '' ), ',', '"', '' );
			}
			fclose( $csv );
		}
		exit;
	}
}
