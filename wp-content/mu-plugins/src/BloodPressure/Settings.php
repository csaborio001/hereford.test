<?php
/** Admin settings for the blood pressure tracker. */

namespace HerefordNetAu\BloodPressure;

final class Settings {
	private const OPTION = 'hereford_bpm_openai_key';
	public const KEY_FIELD = 'field_hereford_bpm_openai_key';
	public const REMOVE_FIELD = 'field_hereford_bpm_remove_key';

	public static function register(): void {
		add_filter( 'acf/validate_value/key=' . self::KEY_FIELD, array( self::class, 'validate' ), 10, 2 );
		add_action( 'acf/save_post', array( self::class, 'save' ), 5 );
	}

	public static function api_key(): string {
		return (string) get_option( self::OPTION, '' );
	}

	public static function validate( $valid, $value ) {
		if ( true === $valid && ! self::valid_key( $value ) ) {
			return 'Enter a valid OpenAI API key.';
		}
		return $valid;
	}

	public static function save( $post_id ): void {
		if ( ! isset( $_POST['acf'] ) || ! is_array( $_POST['acf'] ) ) {
			return;
		}
		$key    = $_POST['acf'][ self::KEY_FIELD ] ?? '';
		$remove = $_POST['acf'][ self::REMOVE_FIELD ] ?? '';
		// Keep the secret in its existing WordPress option and out of ACF field values.
		unset( $_POST['acf'][ self::KEY_FIELD ], $_POST['acf'][ self::REMOVE_FIELD ] );

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( 'options' !== $post_id || 'toplevel_page_website-settings' !== ( $screen->id ?? '' )
			|| ! current_user_can( 'manage_options' ) || ! self::valid_key( $key ) ) {
			return;
		}

		if ( '1' === $remove ) {
			delete_option( self::OPTION );
		} elseif ( '' !== trim( $key ) ) {
			update_option( self::OPTION, trim( $key ), false );
		}
	}

	private static function valid_key( $value ): bool {
		return is_string( $value ) && preg_match( '/\A[A-Za-z0-9_-]{0,512}\z/', trim( $value ) );
	}
}
