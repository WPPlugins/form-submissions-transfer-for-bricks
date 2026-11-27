<?php
/**
 * Admin UI under Bricks → Form Submissions Transfer.
 *
 * @package Olive_BFST
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin controller.
 *
 * Registers the Bricks submenu when Bricks is active and compatible,
 * shows dependency notices otherwise, and handles the export/import
 * `admin-post.php` requests. Every handler checks capability, nonce and
 * Bricks requirements before touching data.
 *
 * @since 1.0.0
 */
class OBFST_Admin {

	/**
	 * Admin page slug.
	 *
	 * @var string
	 */
	const PAGE_SLUG = 'olive-bricks-form-submissions-transfer';

	/**
	 * Nonce action and admin-post action for exports.
	 *
	 * @var string
	 */
	const EXPORT_ACTION = 'obfst_export';

	/**
	 * Nonce action and admin-post action for imports.
	 *
	 * @var string
	 */
	const IMPORT_ACTION = 'obfst_import';

	/**
	 * Mapping value meaning "do not import this source form".
	 *
	 * @var string
	 */
	const SKIP_VALUE = '__skip__';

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
	 * Hook suffix returned by add_submenu_page().
	 *
	 * @var string
	 */
	private $page_hook = '';

	/**
	 * Constructor.
	 *
	 * @param OBFST_Requirements $requirements Requirements.
	 * @param OBFST_Database     $database     Database.
	 * @param OBFST_Exporter     $exporter     Exporter.
	 * @param OBFST_Importer     $importer     Importer.
	 */
	public function __construct( OBFST_Requirements $requirements, OBFST_Database $database, OBFST_Exporter $exporter, OBFST_Importer $importer ) {
		$this->requirements = $requirements;
		$this->database     = $database;
		$this->exporter     = $exporter;
		$this->importer     = $importer;
	}

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function hooks() {
		add_action( 'admin_menu', array( $this, 'menu' ), 60 );
		add_action( 'admin_notices', array( $this, 'admin_notices' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'admin_post_' . self::EXPORT_ACTION, array( $this, 'handle_export' ) );
		add_action( 'admin_post_' . self::IMPORT_ACTION, array( $this, 'handle_import' ) );
	}

	/**
	 * Capability required to use the plugin.
	 *
	 * @return string
	 */
	public function capability() {
		/**
		 * Filters the capability required to export/import form submissions.
		 *
		 * @since 1.0.0
		 *
		 * @param string $capability Default 'manage_options'.
		 */
		return (string) apply_filters( 'obfst_capability', 'manage_options' );
	}

	/**
	 * Register Bricks submenu when the parent menu exists.
	 *
	 * @return void
	 */
	public function menu() {
		if ( ! current_user_can( $this->capability() ) ) {
			return;
		}

		if ( ! $this->requirements->bricks_menu_available() ) {
			return;
		}

		$hook = add_submenu_page(
			'bricks',
			__( 'Form Submissions Transfer', 'form-submissions-transfer-for-bricks' ),
			__( 'Form Submissions Transfer', 'form-submissions-transfer-for-bricks' ),
			$this->capability(),
			self::PAGE_SLUG,
			array( $this, 'render_page' )
		);

		$this->page_hook = is_string( $hook ) ? $hook : '';
	}

	/**
	 * Dependency notices for administrators (outside the plugin screen).
	 *
	 * @return void
	 */
	public function admin_notices() {
		if ( ! current_user_can( $this->capability() ) ) {
			return;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && '' !== $this->page_hook && $this->page_hook === $screen->id ) {
			return;
		}

		$status = $this->requirements->get_status();

		// Site-wide notice only for hard dependency failures (missing / incompatible Bricks).
		// A missing submissions table is reported on the plugin screen itself.
		if ( ! empty( $status['bricks_active'] ) && ! empty( $status['version_ok'] ) ) {
			return;
		}

		foreach ( (array) $status['messages'] as $message ) {
			printf(
				'<div class="notice notice-warning"><p>%s</p></div>',
				esc_html( $message )
			);
		}
	}

	/**
	 * Enqueue assets on the plugin page only.
	 *
	 * @param string $hook_suffix Current admin page hook.
	 * @return void
	 */
	public function enqueue_assets( $hook_suffix ) {
		if ( '' === $this->page_hook || $this->page_hook !== $hook_suffix ) {
			return;
		}

		wp_enqueue_style(
			'obfst-admin',
			OBFST_PLUGIN_URL . 'assets/css/admin.css',
			array(),
			OBFST_VERSION
		);

		wp_enqueue_script(
			'obfst-admin',
			OBFST_PLUGIN_URL . 'assets/js/admin.js',
			array(),
			OBFST_VERSION,
			true
		);

		$can_transfer = $this->requirements->can_transfer();
		$data         = array(
			'canTransfer' => $can_transfer,
			'forms'       => $can_transfer ? $this->database->list_available_forms() : array(),
			'i18n'        => $this->js_strings(),
		);

		wp_add_inline_script(
			'obfst-admin',
			'window.obfstAdmin = ' . wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP ) . ';',
			'before'
		);
	}

	/**
	 * Translatable strings used by admin.js.
	 *
	 * @return array<string,string>
	 */
	private function js_strings() {
		return array(
			'skip'              => __( '— Skip (do not import) —', 'form-submissions-transfer-for-bricks' ),
			'selectTarget'      => __( '— Select destination form —', 'form-submissions-transfer-for-bricks' ),
			'otherFormId'       => __( 'Other form ID…', 'form-submissions-transfer-for-bricks' ),
			'missingTitle'      => __( '(missing save submission title)', 'form-submissions-transfer-for-bricks' ),
			'saveOff'           => __( '— Save submissions OFF', 'form-submissions-transfer-for-bricks' ),
			'missingFormName'   => __( '— missing Form name', 'form-submissions-transfer-for-bricks' ),
			'existing'          => __( 'existing', 'form-submissions-transfer-for-bricks' ),
			'customPlaceholder' => __( 'e.g. abc123', 'form-submissions-transfer-for-bricks' ),
			'selectPackage'     => __( 'Select a package file first.', 'form-submissions-transfer-for-bricks' ),
			'chooseTarget'      => __( 'Choose an import-ready form for at least one package form.', 'form-submissions-transfer-for-bricks' ),
			'importBlocked'     => __( 'Import blocked. Fix these forms in Bricks (enable Save form submissions + set Form name), reload this screen, then try again:', 'form-submissions-transfer-for-bricks' ),
			'packageAttention'  => __( 'Package forms that need attention before import:', 'form-submissions-transfer-for-bricks' ),
			'invalidPackage'    => __( 'Could not read package. Use a JSON export from this plugin.', 'form-submissions-transfer-for-bricks' ),
			'saveOffShort'      => __( 'Save form submissions OFF', 'form-submissions-transfer-for-bricks' ),
			'missingTitleShort' => __( 'missing Form name / save submission title', 'form-submissions-transfer-for-bricks' ),
			'noTarget'          => __( 'no import-ready form selected (enable Save form submissions + Form name, or map a ready form).', 'form-submissions-transfer-for-bricks' ),
			'targetNotFound'    => __( 'destination form not found.', 'form-submissions-transfer-for-bricks' ),
			'unknownForm'       => __( 'is not a known form. Fix Save submissions setup, reload this page, and try again.', 'form-submissions-transfer-for-bricks' ),
			'fromSite'          => __( 'Exported from', 'form-submissions-transfer-for-bricks' ),
			'submissions'       => __( 'submission(s).', 'form-submissions-transfer-for-bricks' ),
			'entries'           => __( 'entries:', 'form-submissions-transfer-for-bricks' ),
			'replaceConfirm'    => __( 'Replace mode deletes existing submissions for each destination form. Confirm the checkbox before importing.', 'form-submissions-transfer-for-bricks' ),
			'sharedDest'        => __( 'Multiple package forms map to the same destination. In Replace mode they share one delete-then-import for that form.', 'form-submissions-transfer-for-bricks' ),
			'transferDisabled'  => __( 'Export and import are disabled until Bricks requirements are met.', 'form-submissions-transfer-for-bricks' ),
			'hintSkip'          => __( 'This form will not be imported.', 'form-submissions-transfer-for-bricks' ),
			'hintNone'          => __( 'Choose a destination form.', 'form-submissions-transfer-for-bricks' ),
			'hintTitle'         => __( 'Matched by Save submission title.', 'form-submissions-transfer-for-bricks' ),
			'hintReady'         => __( 'Ready to receive imports.', 'form-submissions-transfer-for-bricks' ),
			'hintNotReady'      => __( 'This form cannot receive imports yet.', 'form-submissions-transfer-for-bricks' ),
		);
	}

	/**
	 * Stop the request when the current user lacks the plugin capability.
	 *
	 * @return void Dies on failure.
	 */
	private function require_capability() {
		if ( ! current_user_can( $this->capability() ) ) {
			wp_die(
				esc_html__( 'You are not allowed to perform this action.', 'form-submissions-transfer-for-bricks' ),
				'',
				array( 'response' => 403 )
			);
		}
	}

	/**
	 * Export handler.
	 *
	 * @return void
	 */
	public function handle_export() {
		$this->require_capability();
		check_admin_referer( self::EXPORT_ACTION );

		if ( ! $this->requirements->can_transfer() ) {
			wp_die( esc_html__( 'Export is blocked. Activate a compatible Bricks theme and ensure the submissions table exists.', 'form-submissions-transfer-for-bricks' ) );
		}

		if ( ! empty( $_POST['export_all'] ) ) {
			$package  = $this->exporter->build_package_all();
			$filename = 'bricks-form-submissions-all-' . gmdate( 'Ymd-His' ) . '.json';
		} else {
			$form_ids = isset( $_POST['form_ids'] )
				? array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['form_ids'] ) )
				: array();

			$package   = $this->exporter->build_package( $form_ids );
			$slug_bits = array();
			if ( ! is_wp_error( $package ) ) {
				foreach ( $package['forms'] as $form ) {
					$slug_bits[] = $form['form_id'];
				}
			}
			$filename = 'bricks-form-submissions-' . implode( '-', $slug_bits ) . '-' . gmdate( 'Ymd-His' ) . '.json';
		}

		if ( is_wp_error( $package ) ) {
			wp_die( esc_html( $package->get_error_message() ) );
		}

		$this->exporter->download( $package, $filename );
	}

	/**
	 * Import handler.
	 *
	 * @return void
	 */
	public function handle_import() {
		$this->require_capability();
		check_admin_referer( self::IMPORT_ACTION );

		if ( ! $this->requirements->can_transfer() ) {
			$this->redirect_with_notice( 'error', __( 'Import is blocked. Activate a compatible Bricks theme and ensure the submissions table exists.', 'form-submissions-transfer-for-bricks' ) );
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each field is cast/sanitized in normalize_upload().
		$upload = isset( $_FILES['package'] ) ? $this->normalize_upload( $_FILES['package'] ) : null;

		$raw = $this->importer->read_uploaded_package( $upload );
		if ( is_wp_error( $raw ) ) {
			$this->redirect_with_notice( 'error', $raw->get_error_message() );
		}

		$pkg = $this->importer->parse_package( $raw );
		if ( is_wp_error( $pkg ) ) {
			$this->redirect_with_notice( 'error', $pkg->get_error_message() );
		}

		$mode = isset( $_POST['mode'] )
			? sanitize_key( wp_unslash( $_POST['mode'] ) )
			: 'skip_duplicates';

		$form_id_map = isset( $_POST['form_id_map'] ) && is_array( $_POST['form_id_map'] )
			? $this->parse_form_id_map( map_deep( wp_unslash( $_POST['form_id_map'] ), 'sanitize_text_field' ) )
			: array();

		$post_id_map = isset( $_POST['post_id_map_raw'] )
			? $this->parse_post_id_map( sanitize_textarea_field( wp_unslash( $_POST['post_id_map_raw'] ) ) )
			: array();

		$result = $this->importer->import(
			$pkg,
			array(
				'mode'            => $mode,
				'form_id_map'     => $form_id_map,
				'post_id_map'     => $post_id_map,
				'clear_user_ids'  => ! empty( $_POST['clear_user_ids'] ),
				'only_form_ids'   => array_keys( $form_id_map ),
				'confirm_replace' => ! empty( $_POST['confirm_replace'] ),
			)
		);

		if ( is_wp_error( $result ) ) {
			$this->redirect_with_notice( 'error', $result->get_error_message() );
		}

		$msg = sprintf(
			/* translators: 1: inserted, 2: skipped, 3: failed, 4: forms */
			__( 'Import finished. Imported %1$d, skipped %2$d, failed %3$d, across %4$d form(s).', 'form-submissions-transfer-for-bricks' ),
			(int) $result['inserted'],
			(int) $result['skipped'],
			(int) $result['failed'],
			(int) $result['forms']
		);

		if ( ! empty( $result['replaced'] ) ) {
			$msg .= ' ' . sprintf(
				/* translators: %d: deleted rows */
				__( 'Removed %d existing row(s) for Replace mode.', 'form-submissions-transfer-for-bricks' ),
				(int) $result['replaced']
			);
		}

		if ( ! empty( $result['errors'] ) ) {
			$msg .= ' ' . __( 'Details:', 'form-submissions-transfer-for-bricks' ) . ' ' . implode( ' | ', array_slice( $result['errors'], 0, 5 ) );
		}

		$type  = ( ! empty( $result['failed'] ) ) ? 'error' : 'success';
		$stats = array(
			'inserted' => (int) $result['inserted'],
			'skipped'  => (int) $result['skipped'],
			'failed'   => (int) $result['failed'],
			'forms'    => (int) $result['forms'],
			'replaced' => (int) $result['replaced'],
			'errors'   => array_map( 'sanitize_text_field', array_slice( (array) $result['errors'], 0, 5 ) ),
		);
		$this->redirect_with_notice( $type, $msg, $stats );
	}

	/**
	 * Copy the scalar fields of an uploaded file entry.
	 *
	 * The tmp_name is not sanitized as text because it is a server path that
	 * is verified with is_uploaded_file() before it is read.
	 *
	 * @param mixed $file Raw $_FILES entry.
	 * @return array{tmp_name:string,name:string,size:int,error:int}|null
	 */
	private function normalize_upload( $file ) {
		if ( ! is_array( $file ) ) {
			return null;
		}

		return array(
			'tmp_name' => isset( $file['tmp_name'] ) && is_string( $file['tmp_name'] ) ? $file['tmp_name'] : '',
			'name'     => isset( $file['name'] ) && is_string( $file['name'] ) ? sanitize_file_name( $file['name'] ) : '',
			'size'     => isset( $file['size'] ) ? absint( $file['size'] ) : 0,
			'error'    => isset( $file['error'] ) ? absint( $file['error'] ) : 0,
		);
	}

	/**
	 * Build the source => destination form map from sanitized input.
	 *
	 * Only valid Bricks element IDs survive; skipped or empty rows are dropped.
	 *
	 * @param array<string,mixed> $posted Sanitized form_id_map input.
	 * @return array<string,string>
	 */
	private function parse_form_id_map( $posted ) {
		$map = array();

		foreach ( (array) $posted as $src => $dst ) {
			$src = sanitize_text_field( (string) $src );
			$dst = is_string( $dst ) ? $dst : '';

			if ( self::SKIP_VALUE === $dst || ! OBFST_Database::is_valid_form_id( $src ) || ! OBFST_Database::is_valid_form_id( $dst ) ) {
				continue;
			}

			$map[ $src ] = $dst;
		}

		return $map;
	}

	/**
	 * Parse post ID remap rules ("sourceId=destinationId", one per line).
	 *
	 * @param string $raw Sanitized textarea value.
	 * @return array<string,int>
	 */
	private function parse_post_id_map( $raw ) {
		$lines = preg_split( '/\r\n|\r|\n/', (string) $raw );
		$map   = array();

		foreach ( (array) $lines as $line ) {
			$line = trim( $line );
			if ( '' === $line || false === strpos( $line, '=' ) ) {
				continue;
			}

			list( $from, $to ) = array_map( 'absint', explode( '=', $line, 2 ) );
			if ( $from > 0 && $to > 0 ) {
				$map[ (string) $from ] = $to;
			}
		}

		return $map;
	}

	/**
	 * Redirect back with a per-user transient notice.
	 *
	 * @param string              $type    success|error.
	 * @param string              $message Notice text.
	 * @param array<string,mixed> $stats   Optional import stats for the result card.
	 * @return void
	 */
	private function redirect_with_notice( $type, $message, $stats = array() ) {
		set_transient(
			'obfst_notice_' . get_current_user_id(),
			array(
				'type'    => 'error' === $type ? 'error' : 'success',
				'message' => $message,
				'stats'   => $stats,
			),
			MINUTE_IN_SECONDS
		);
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE_SLUG ) );
		exit;
	}

	/**
	 * Render admin page.
	 *
	 * @return void
	 */
	public function render_page() {
		if ( ! current_user_can( $this->capability() ) ) {
			return;
		}

		$notice_key = 'obfst_notice_' . get_current_user_id();
		$notice     = get_transient( $notice_key );
		if ( $notice ) {
			delete_transient( $notice_key );
		}

		$status          = $this->requirements->get_status();
		$can_transfer    = ! empty( $status['can_transfer'] );
		$forms           = array();
		$available_forms = $can_transfer ? $this->database->list_available_forms() : array();
		$not_ready       = array_values(
			array_filter(
				$available_forms,
				static function ( $form ) {
					return empty( $form['import_ready'] );
				}
			)
		);

		if ( $can_transfer ) {
			foreach ( $this->database->list_forms() as $row ) {
				$row['label'] = $this->database->form_label( (string) $row['form_id'] );
				$forms[]      = $row;
			}
		}

		include OBFST_PLUGIN_DIR . 'includes/views/admin-page.php';
	}
}
