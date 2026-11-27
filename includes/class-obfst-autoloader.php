<?php
/**
 * Classmap autoloader for OBFST_ classes.
 *
 * @package Olive_BFST
 */

defined( 'ABSPATH' ) || exit;

/**
 * Autoloader.
 *
 * Maps class names to files under includes/. An explicit map keeps loading
 * predictable and avoids building file paths from arbitrary class names.
 *
 * @since 1.0.0
 */
final class OBFST_Autoloader {

	/**
	 * Class map: class name => relative path under includes/.
	 *
	 * @var array<string,string>
	 */
	private static $map = array(
		'OBFST_Plugin'       => 'class-obfst-plugin.php',
		'OBFST_Requirements' => 'class-obfst-requirements.php',
		'OBFST_Database'     => 'class-obfst-database.php',
		'OBFST_Exporter'     => 'class-obfst-exporter.php',
		'OBFST_Importer'     => 'class-obfst-importer.php',
		'OBFST_Admin'        => 'class-obfst-admin.php',
	);

	/**
	 * Register the autoloader with SPL.
	 *
	 * @return void
	 */
	public static function register() {
		spl_autoload_register( array( __CLASS__, 'autoload' ) );
	}

	/**
	 * Load a class file when needed.
	 *
	 * @param string $class_name Class name.
	 * @return void
	 */
	public static function autoload( $class_name ) {
		if ( empty( self::$map[ $class_name ] ) ) {
			return;
		}

		$file = OBFST_PLUGIN_DIR . 'includes/' . self::$map[ $class_name ];
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
}
