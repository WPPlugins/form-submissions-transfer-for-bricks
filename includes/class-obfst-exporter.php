<?php
/**
 * Export Bricks form submissions to a JSON package.
 *
 * @package Olive_BFST
 */

defined( 'ABSPATH' ) || exit;

/**
 * Builds and downloads export packages.
 *
 * Callers must verify capability + nonce before invoking. Packages contain
 * personal data (IP, form values), so they are only streamed as a download
 * and never written to disk.
 *
 * @since 1.0.0
 */
class OBFST_Exporter {

	/**
	 * Database service.
	 *
	 * @var OBFST_Database
	 */
	private $database;

	/**
	 * Constructor.
	 *
	 * @param OBFST_Database $database Database service.
	 */
	public function __construct( OBFST_Database $database ) {
		$this->database = $database;
	}

	/**
	 * Build export package for one or more form IDs.
	 *
	 * @param array<int,string> $form_ids Form element IDs.
	 * @return array<string,mixed>|\WP_Error
	 */
	public function build_package( $form_ids ) {
		if ( ! $this->database->table_exists() ) {
			return new WP_Error(
				'obfst_no_table',
				__( 'Bricks submissions table not found. Enable “Save form submissions in database” under Bricks → Settings → General and let Bricks create the table.', 'form-submissions-transfer-for-bricks' )
			);
		}

		$form_ids = array_values(
			array_unique(
				array_filter(
					array_map( 'sanitize_text_field', (array) $form_ids )
				)
			)
		);

		if ( ! $form_ids ) {
			return new WP_Error( 'obfst_no_forms', __( 'No form selected.', 'form-submissions-transfer-for-bricks' ) );
		}

		$forms = array();
		$total = 0;

		foreach ( $form_ids as $form_id ) {
			if ( ! OBFST_Database::is_valid_form_id( $form_id ) ) {
				continue;
			}

			$rows = $this->database->get_submissions( $form_id );
			$norm = array();

			foreach ( $rows as $row ) {
				$norm[] = $this->normalize_row( $row );
			}

			$post_id = ! empty( $rows[0]['post_id'] ) ? (int) $rows[0]['post_id'] : 0;
			$forms[] = array(
				'form_id'     => $form_id,
				'label'       => $this->database->form_label( $form_id ),
				'post_id'     => $post_id,
				'count'       => count( $norm ),
				'submissions' => $norm,
			);

			$total += count( $norm );
		}

		if ( ! $forms ) {
			return new WP_Error( 'obfst_no_forms', __( 'No valid forms selected.', 'form-submissions-transfer-for-bricks' ) );
		}

		return array(
			'format'      => 'olive-bricks-form-submissions',
			'version'     => 1,
			'exported_at' => gmdate( 'c' ),
			'site_url'    => home_url( '/' ),
			'site_name'   => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'table'       => OBFST_TABLE_NAME,
			'total'       => $total,
			'forms'       => $forms,
		);
	}

	/**
	 * Build a package containing every form that has submissions.
	 *
	 * @return array<string,mixed>|\WP_Error
	 */
	public function build_package_all() {
		$forms = $this->database->list_forms();
		$ids   = array();

		foreach ( $forms as $row ) {
			if ( ! empty( $row['form_id'] ) ) {
				$ids[] = (string) $row['form_id'];
			}
		}

		return $this->build_package( $ids );
	}

	/**
	 * Normalize a DB row for export.
	 *
	 * @param array<string,mixed> $row DB row.
	 * @return array<string,mixed>
	 */
	private function normalize_row( $row ) {
		$form_data = isset( $row['form_data'] ) ? $row['form_data'] : '';

		if ( is_string( $form_data ) && '' !== $form_data ) {
			$decoded = json_decode( $form_data, true );
			if ( JSON_ERROR_NONE === json_last_error() ) {
				$form_data = $decoded;
			}
		}

		return array(
			'source_id'  => isset( $row['id'] ) ? (int) $row['id'] : 0,
			'post_id'    => isset( $row['post_id'] ) ? (int) $row['post_id'] : 0,
			'form_id'    => isset( $row['form_id'] ) ? (string) $row['form_id'] : '',
			'created_at' => isset( $row['created_at'] ) ? (string) $row['created_at'] : '',
			'form_data'  => $form_data,
			'browser'    => isset( $row['browser'] ) ? (string) $row['browser'] : '',
			'ip'         => isset( $row['ip'] ) ? (string) $row['ip'] : '',
			'os'         => isset( $row['os'] ) ? (string) $row['os'] : '',
			'referrer'   => isset( $row['referrer'] ) ? (string) $row['referrer'] : '',
			'user_id'    => isset( $row['user_id'] ) ? (int) $row['user_id'] : 0,
			'status'     => isset( $row['status'] ) ? (string) $row['status'] : '',
			'favorite'   => isset( $row['favorite'] ) ? (int) $row['favorite'] : 0,
			'info'       => isset( $row['info'] ) ? $row['info'] : '',
		);
	}

	/**
	 * Send JSON download headers and exit.
	 *
	 * @param array<string,mixed> $package  Export package.
	 * @param string              $filename Filename.
	 * @return void
	 */
	public function download( $package, $filename ) {
		$json = wp_json_encode( $package, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		if ( false === $json ) {
			wp_die( esc_html__( 'Could not encode export package.', 'form-submissions-transfer-for-bricks' ) );
		}

		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $filename ) . '"' );
		header( 'Content-Length: ' . strlen( $json ) );

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Raw JSON download body.
		echo $json;
		exit;
	}
}
