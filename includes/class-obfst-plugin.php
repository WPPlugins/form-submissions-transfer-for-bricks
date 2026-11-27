<?php
/**
 * Main plugin bootstrap.
 *
 * @package Olive_BFST
 */

defined( 'ABSPATH' ) || exit;

/**
 * Plugin singleton.
 *
 * Builds the service graph once and wires the admin controller on
 * `plugins_loaded`. Bricks checks are evaluated lazily (on admin hooks that
 * run after the theme is loaded), so theme constants are available by then.
 *
 * Translations are loaded on demand by WordPress core (WP 4.6+).
 *
 * @since 1.0.0
 */
final class OBFST_Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var OBFST_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Requirements checker.
	 *
	 * @var OBFST_Requirements
	 */
	private $requirements;

	/**
	 * Database service.
	 *
	 * @var OBFST_Database
	 */
	private $database;

	/**
	 * Exporter service.
	 *
	 * @var OBFST_Exporter
	 */
	private $exporter;

	/**
	 * Importer service.
	 *
	 * @var OBFST_Importer
	 */
	private $importer;

	/**
	 * Admin controller.
	 *
	 * @var OBFST_Admin|null
	 */
	private $admin = null;

	/**
	 * Get singleton instance.
	 *
	 * @return OBFST_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		$this->database     = new OBFST_Database();
		$this->requirements = new OBFST_Requirements( $this->database );
		$this->exporter     = new OBFST_Exporter( $this->database );
		$this->importer     = new OBFST_Importer( $this->database );

		add_action( 'plugins_loaded', array( $this, 'init' ) );
	}

	/**
	 * Boot admin components once all plugins are loaded.
	 *
	 * @return void
	 */
	public function init() {
		if ( is_admin() ) {
			$this->admin = new OBFST_Admin(
				$this->requirements,
				$this->database,
				$this->exporter,
				$this->importer
			);
			$this->admin->hooks();
		}
	}

	/**
	 * Requirements service.
	 *
	 * @return OBFST_Requirements
	 */
	public function requirements() {
		return $this->requirements;
	}

	/**
	 * Database service.
	 *
	 * @return OBFST_Database
	 */
	public function database() {
		return $this->database;
	}

	/**
	 * Exporter service.
	 *
	 * @return OBFST_Exporter
	 */
	public function exporter() {
		return $this->exporter;
	}

	/**
	 * Importer service.
	 *
	 * @return OBFST_Importer
	 */
	public function importer() {
		return $this->importer;
	}

	/**
	 * Prevent cloning.
	 *
	 * @return void
	 */
	private function __clone() {}

	/**
	 * Prevent unserialize.
	 *
	 * @throws \Exception Always.
	 * @return void
	 */
	public function __wakeup() {
		throw new \Exception( 'Cannot unserialize ' . __CLASS__ );
	}
}
