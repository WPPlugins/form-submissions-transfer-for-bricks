<?php
/**
 * Bricks dependency and environment checks.
 *
 * @package Olive_BFST
 */

defined( 'ABSPATH' ) || exit;

/**
 * Requirements.
 *
 * Detects Bricks parent/child themes, version compatibility, and whether
 * the submissions table exists. Does not create the table — Bricks owns that.
 *
 * @since 1.0.0
 */
class OBFST_Requirements {

	/**
	 * Database service (used for the table check).
	 *
	 * @var OBFST_Database
	 */
	private $database;

	/**
	 * Cached status payload.
	 *
	 * @var array<string,mixed>|null
	 */
	private $status = null;

	/**
	 * Constructor.
	 *
	 * @param OBFST_Database $database Database service.
	 */
	public function __construct( OBFST_Database $database ) {
		$this->database = $database;
	}

	/**
	 * Whether transfer operations (export/import) are allowed.
	 *
	 * @return bool
	 */
	public function can_transfer() {
		$status = $this->get_status();
		return ! empty( $status['can_transfer'] );
	}

	/**
	 * Whether the Bricks admin parent menu is available for our submenu.
	 *
	 * @return bool
	 */
	public function bricks_menu_available() {
		$status = $this->get_status();
		return ! empty( $status['bricks_active'] ) && ! empty( $status['version_ok'] );
	}

	/**
	 * Full status for UI and server-side gates.
	 *
	 * @return array{
	 *   bricks_active:bool,
	 *   is_child:bool,
	 *   version:string,
	 *   version_ok:bool,
	 *   table_exists:bool,
	 *   save_enabled:bool|null,
	 *   can_transfer:bool,
	 *   messages:array<int,string>
	 * }
	 */
	public function get_status() {
		if ( null !== $this->status ) {
			return $this->status;
		}

		$bricks_active = $this->is_bricks_theme_active();
		$is_child      = $this->is_bricks_child_active();
		$version       = $this->detect_bricks_version();
		$version_ok    = $bricks_active && $this->is_version_compatible( $version );
		$table_exists  = $this->table_exists();
		$save_enabled  = $this->is_save_submissions_enabled();

		$messages = array();

		if ( ! $bricks_active ) {
			$messages[] = __( 'Form Submissions Transfer for Bricks requires the Bricks theme (or a Bricks child theme) to be installed and active. Activate Bricks, then reload this screen.', 'form-submissions-transfer-for-bricks' );
		} elseif ( ! $version_ok ) {
			$messages[] = sprintf(
				/* translators: 1: detected Bricks version, 2: minimum required version */
				__( 'Bricks %1$s is not supported. This plugin requires Bricks %2$s or newer (Form Submissions). Update Bricks, then reload this screen.', 'form-submissions-transfer-for-bricks' ),
				$version ? $version : __( 'unknown', 'form-submissions-transfer-for-bricks' ),
				OBFST_MIN_BRICKS_VERSION
			);
		}

		if ( $bricks_active && $version_ok && ! $table_exists ) {
			$messages[] = __( 'The Bricks form submissions table was not found. Enable Bricks → Settings → General → “Save form submissions in database”, then let Bricks create the table (visit Form Submissions or save a form). This plugin will not create the table.', 'form-submissions-transfer-for-bricks' );
		}

		$can_transfer = $bricks_active && $version_ok && $table_exists;

		$this->status = array(
			'bricks_active' => $bricks_active,
			'is_child'      => $is_child,
			'version'       => $version,
			'version_ok'    => $version_ok,
			'table_exists'  => $table_exists,
			'save_enabled'  => $save_enabled,
			'can_transfer'  => $can_transfer,
			'messages'      => $messages,
		);

		return $this->status;
	}

	/**
	 * Clear cached status (e.g. after settings change in same request).
	 *
	 * @return void
	 */
	public function clear_cache() {
		$this->status = null;
	}

	/**
	 * Whether Bricks (parent or child) is the active theme.
	 *
	 * @return bool
	 */
	public function is_bricks_theme_active() {
		$theme = wp_get_theme();
		if ( ! $theme->exists() ) {
			return false;
		}

		$stylesheet = strtolower( (string) $theme->get_stylesheet() );
		$template   = strtolower( (string) $theme->get_template() );

		if ( 'bricks' === $stylesheet || 'bricks' === $template ) {
			return true;
		}

		// Constant defined by Bricks when the theme is loaded.
		if ( defined( 'BRICKS_VERSION' ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Whether a Bricks child theme is active.
	 *
	 * @return bool
	 */
	public function is_bricks_child_active() {
		$theme = wp_get_theme();
		if ( ! $theme->exists() ) {
			return false;
		}

		$template   = strtolower( (string) $theme->get_template() );
		$stylesheet = strtolower( (string) $theme->get_stylesheet() );

		return ( 'bricks' === $template && $stylesheet !== $template );
	}

	/**
	 * Detect Bricks version string.
	 *
	 * @return string Empty when unknown.
	 */
	public function detect_bricks_version() {
		if ( defined( 'BRICKS_VERSION' ) ) {
			return (string) BRICKS_VERSION;
		}

		$theme = wp_get_theme( 'bricks' );
		if ( $theme->exists() ) {
			return (string) $theme->get( 'Version' );
		}

		$active = wp_get_theme();
		if ( $active->exists() && 'bricks' === strtolower( (string) $active->get_template() ) ) {
			$parent = $active->parent();
			if ( $parent ) {
				return (string) $parent->get( 'Version' );
			}
		}

		return '';
	}

	/**
	 * Compare against minimum Bricks version.
	 *
	 * @param string $version Detected version.
	 * @return bool
	 */
	public function is_version_compatible( $version ) {
		if ( '' === (string) $version ) {
			return false;
		}

		return version_compare( (string) $version, OBFST_MIN_BRICKS_VERSION, '>=' );
	}

	/**
	 * Whether the Bricks submissions table exists.
	 *
	 * @return bool
	 */
	public function table_exists() {
		return $this->database->table_exists();
	}

	/**
	 * Whether Bricks global setting saveFormSubmissions is enabled.
	 *
	 * @return bool|null Null when Bricks settings are unavailable.
	 */
	public function is_save_submissions_enabled() {
		$settings = get_option( 'bricks_global_settings', null );
		if ( ! is_array( $settings ) ) {
			return null;
		}

		return ! empty( $settings['saveFormSubmissions'] );
	}
}
