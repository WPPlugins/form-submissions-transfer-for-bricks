<?php
/**
 * Import Bricks form submissions from a JSON package.
 *
 * @package Olive_BFST
 */

defined( 'ABSPATH' ) || exit;

/**
 * Parses, validates, and imports submission packages.
 *
 * Security notes:
 * - Callers must verify capability + nonce before invoking.
 * - Upload size/type/structure are validated before any write.
 * - Replace changes all destinations in a single InnoDB transaction.
 * - Append / skip_duplicates never delete existing rows.
 * - post_id remapping applies only to newly imported rows.
 * - All writes go through $wpdb->insert()/delete() (prepared statements).
 *
 * @since 1.0.0
 */
class OBFST_Importer {

	/**
	 * Accepted package format identifiers (including legacy exports).
	 *
	 * @var array<int,string>
	 */
	const ACCEPTED_FORMATS = array(
		'olive-bricks-form-submissions',
		'bricks-form-submissions',
		'pert-bricks-form-submissions',
	);

	/**
	 * Maximum supported package schema version.
	 *
	 * @var int
	 */
	const MAX_PACKAGE_VERSION = 1;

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
	 * Validate an uploaded file and return its raw contents.
	 *
	 * @param array<string,mixed> $file Upload entry with keys tmp_name, name, size, error.
	 * @return string|\WP_Error Raw JSON string on success.
	 */
	public function read_uploaded_package( $file ) {
		if ( ! is_array( $file ) ) {
			return new WP_Error( 'obfst_upload', __( 'No file uploaded.', 'form-submissions-transfer-for-bricks' ) );
		}

		if ( ! empty( $file['error'] ) ) {
			return new WP_Error(
				'obfst_upload',
				sprintf(
					/* translators: %d: PHP upload error code */
					__( 'Upload failed (error code %d).', 'form-submissions-transfer-for-bricks' ),
					(int) $file['error']
				)
			);
		}

		$tmp  = isset( $file['tmp_name'] ) ? (string) $file['tmp_name'] : '';
		$size = isset( $file['size'] ) ? (int) $file['size'] : 0;
		$name = isset( $file['name'] ) ? (string) $file['name'] : '';

		if ( '' === $tmp || ! is_uploaded_file( $tmp ) ) {
			return new WP_Error( 'obfst_upload', __( 'Invalid upload.', 'form-submissions-transfer-for-bricks' ) );
		}

		$max = min( OBFST_MAX_PACKAGE_BYTES, (int) wp_max_upload_size() );
		if ( $size < 1 || $size > $max ) {
			return new WP_Error(
				'obfst_upload_size',
				sprintf(
					/* translators: %s: max size */
					__( 'Package exceeds the maximum allowed size (%s).', 'form-submissions-transfer-for-bricks' ),
					size_format( $max )
				)
			);
		}

		// MIME sniffing reports JSON as text/plain on many hosts, so the
		// extension gates the upload and parse_package() validates the content.
		$ext = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
		if ( 'json' !== $ext ) {
			return new WP_Error( 'obfst_upload_type', __( 'Only .json packages are accepted.', 'form-submissions-transfer-for-bricks' ) );
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading validated temp upload.
		$raw = file_get_contents( $tmp );
		if ( ! is_string( $raw ) || '' === $raw ) {
			return new WP_Error( 'obfst_upload', __( 'Could not read the uploaded package.', 'form-submissions-transfer-for-bricks' ) );
		}

		return $raw;
	}

	/**
	 * Parse and structurally validate package JSON.
	 *
	 * @param string $raw Raw JSON.
	 * @return array<string,mixed>|\WP_Error
	 */
	public function parse_package( $raw ) {
		$data = json_decode( $raw, true );
		if ( ! is_array( $data ) ) {
			return new WP_Error(
				'obfst_bad_package',
				__( 'Invalid JSON. Expected a Form Submissions Transfer for Bricks export package.', 'form-submissions-transfer-for-bricks' )
			);
		}

		$format = isset( $data['format'] ) ? (string) $data['format'] : '';
		if ( ! in_array( $format, self::ACCEPTED_FORMATS, true ) ) {
			return new WP_Error(
				'obfst_bad_format',
				__( 'Unsupported package format.', 'form-submissions-transfer-for-bricks' )
			);
		}

		$version = isset( $data['version'] ) ? (int) $data['version'] : 1;
		if ( $version < 1 || $version > self::MAX_PACKAGE_VERSION ) {
			return new WP_Error(
				'obfst_bad_version',
				sprintf(
					/* translators: %d: package version */
					__( 'Unsupported package version (%d).', 'form-submissions-transfer-for-bricks' ),
					$version
				)
			);
		}

		if ( empty( $data['forms'] ) || ! is_array( $data['forms'] ) ) {
			return new WP_Error( 'obfst_empty', __( 'Package contains no forms.', 'form-submissions-transfer-for-bricks' ) );
		}

		foreach ( $data['forms'] as $index => $block ) {
			if ( ! is_array( $block ) ) {
				return new WP_Error( 'obfst_bad_form', __( 'Package form block is invalid.', 'form-submissions-transfer-for-bricks' ) );
			}
			$form_id = $block['form_id'] ?? null;
			if ( ! OBFST_Database::is_valid_form_id( $form_id ) ) {
				return new WP_Error(
					'obfst_bad_form_id',
					sprintf(
						/* translators: %d: form block index */
						__( 'Package form #%d has an invalid form ID.', 'form-submissions-transfer-for-bricks' ),
						(int) $index + 1
					)
				);
			}
			if ( ! isset( $block['submissions'] ) || ! is_array( $block['submissions'] ) ) {
				return new WP_Error( 'obfst_bad_rows', __( 'Package submissions must be an array.', 'form-submissions-transfer-for-bricks' ) );
			}
			foreach ( $block['submissions'] as $row_index => $row ) {
				if ( ! is_array( $row ) ) {
					return new WP_Error(
						'obfst_bad_row',
						sprintf(
							/* translators: 1: Form ID, 2: Row index. */
							__( 'Invalid submission row in form %1$s at index %2$d.', 'form-submissions-transfer-for-bricks' ),
							$form_id,
							(int) $row_index
						)
					);
				}
			}
		}

		$data['version'] = $version;
		return $data;
	}

	/**
	 * Import package.
	 *
	 * @param array<string,mixed> $package Package.
	 * @param array<string,mixed> $args {
	 *     Import options.
	 *
	 *     @type string               $mode            append|skip_duplicates|replace_form
	 *     @type array<string,string> $form_id_map     source => destination
	 *     @type array<string,int>    $post_id_map     optional remap
	 *     @type bool                 $clear_user_ids  Zero user_id on import
	 *     @type array<int,string>    $only_form_ids   Source form IDs to import
	 *     @type bool                 $confirm_replace Required true for replace_form
	 * }
	 * @return array<string,mixed>|\WP_Error
	 */
	public function import( $package, $args = array() ) {
		if ( ! $this->database->table_exists() ) {
			return new WP_Error(
				'obfst_table',
				__( 'Bricks submissions table not found. Enable Save form submissions in Bricks settings and let Bricks create the table.', 'form-submissions-transfer-for-bricks' )
			);
		}

		$mode            = isset( $args['mode'] ) ? (string) $args['mode'] : 'skip_duplicates';
		$form_id_map     = isset( $args['form_id_map'] ) && is_array( $args['form_id_map'] ) ? $args['form_id_map'] : array();
		$post_id_map     = isset( $args['post_id_map'] ) && is_array( $args['post_id_map'] ) ? $args['post_id_map'] : array();
		$clear_user_ids  = ! empty( $args['clear_user_ids'] );
		$only            = isset( $args['only_form_ids'] ) ? array_map( 'strval', (array) $args['only_form_ids'] ) : array();
		$confirm_replace = ! empty( $args['confirm_replace'] );

		$allowed_modes = array( 'append', 'skip_duplicates', 'replace_form' );
		if ( ! in_array( $mode, $allowed_modes, true ) ) {
			$mode = 'skip_duplicates';
		}

		if ( 'replace_form' === $mode && ! $confirm_replace ) {
			return new WP_Error(
				'obfst_replace_confirm',
				__( 'Replace mode requires explicit confirmation. Existing destination rows would be deleted.', 'form-submissions-transfer-for-bricks' )
			);
		}

		$check = $this->database->validate_import_targets(
			$form_id_map,
			isset( $package['forms'] ) ? $package['forms'] : array()
		);
		if ( empty( $check['ok'] ) ) {
			return new WP_Error(
				'obfst_targets',
				implode( ' | ', array_slice( (array) $check['errors'], 0, 8 ) )
			);
		}

		$stats = array(
			'inserted' => 0,
			'skipped'  => 0,
			'failed'   => 0,
			'replaced' => 0,
			'forms'    => 0,
			'errors'   => array(),
			'warnings' => isset( $check['warnings'] ) ? (array) $check['warnings'] : array(),
		);

		$dest_post = array();
		foreach ( $this->database->list_available_forms() as $available ) {
			$form_id = (string) ( isset( $available['form_id'] ) ? $available['form_id'] : '' );
			$post_id = (int) ( isset( $available['post_id'] ) ? $available['post_id'] : 0 );
			if ( '' !== $form_id && $post_id > 0 ) {
				$dest_post[ $form_id ] = $post_id;
			}
		}

		// Group source forms by destination (shared Replace plan).
		$by_destination = array();
		foreach ( $package['forms'] as $form_block ) {
			$source_form_id = isset( $form_block['form_id'] ) ? (string) $form_block['form_id'] : '';
			if ( '' === $source_form_id ) {
				continue;
			}
			if ( $only && ! in_array( $source_form_id, $only, true ) ) {
				continue;
			}
			if ( empty( $form_id_map[ $source_form_id ] ) || '__skip__' === $form_id_map[ $source_form_id ] ) {
				continue;
			}

			$target_form_id = sanitize_text_field( (string) $form_id_map[ $source_form_id ] );
			if ( ! isset( $by_destination[ $target_form_id ] ) ) {
				$by_destination[ $target_form_id ] = array();
			}
			$by_destination[ $target_form_id ][] = $form_block;
		}

		if ( ! $by_destination ) {
			return new WP_Error( 'obfst_nothing', __( 'Nothing to import.', 'form-submissions-transfer-for-bricks' ) );
		}

		// Prepare every row before any destructive write.
		$prepared_by_dest = array();
		foreach ( $by_destination as $target_form_id => $blocks ) {
			$default_post_id = isset( $dest_post[ $target_form_id ] ) ? (int) $dest_post[ $target_form_id ] : 0;
			$prepared_rows   = array();

			foreach ( $blocks as $form_block ) {
				$submissions = isset( $form_block['submissions'] ) && is_array( $form_block['submissions'] )
					? $form_block['submissions']
					: array();

				foreach ( $submissions as $row ) {
					$insert = $this->prepare_row( $row, $target_form_id, $post_id_map, $clear_user_ids, $default_post_id );
					if ( is_wp_error( $insert ) ) {
						return $insert;
					}
					$prepared_rows[] = $insert;
				}
			}

			$prepared_by_dest[ $target_form_id ] = $prepared_rows;
		}

		if ( 'replace_form' === $mode ) {
			return $this->replace_submissions( $prepared_by_dest, $stats );
		}

		global $wpdb;
		$table = $this->database->table();

		foreach ( $prepared_by_dest as $target_form_id => $prepared_rows ) {
			++$stats['forms'];

			$existing_hashes = array();
			if ( 'skip_duplicates' === $mode ) {
				$existing_hashes = $this->existing_hashes_for_form( $target_form_id );
			}

			foreach ( $prepared_rows as $insert ) {
				if ( 'skip_duplicates' === $mode ) {
					$hash = $this->row_hash( $insert );
					if ( isset( $existing_hashes[ $hash ] ) ) {
						++$stats['skipped'];
						continue;
					}
				}

				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
				$result = $wpdb->insert( $table, $insert );
				if ( false === $result ) {
					++$stats['failed'];
					$stats['errors'][] = $wpdb->last_error
						? $wpdb->last_error
						: __( 'Insert failed.', 'form-submissions-transfer-for-bricks' );
					continue;
				}

				++$stats['inserted'];
				if ( 'skip_duplicates' === $mode ) {
					$existing_hashes[ $this->row_hash( $insert ) ] = true;
				}
			}
		}

		return $stats;
	}

	/**
	 * Prepare one row for $wpdb->insert.
	 *
	 * Post ID priority (imported rows only):
	 * 1) Explicit post_id_map entry for the source post
	 * 2) Page/template that contains the destination form
	 * 3) Source post_id from the package
	 *
	 * @param array<string,mixed>      $row             Exported row.
	 * @param string                   $target_form_id  Destination form ID.
	 * @param array<string,string|int> $post_id_map     Post ID remap.
	 * @param bool                     $clear_user_ids  Clear user IDs.
	 * @param int                      $default_post_id Destination form post ID.
	 * @return array<string,mixed>|\WP_Error
	 */
	private function prepare_row( $row, $target_form_id, $post_id_map, $clear_user_ids, $default_post_id = 0 ) {
		if ( ! OBFST_Database::is_valid_form_id( $target_form_id ) ) {
			return new WP_Error( 'obfst_bad_target', __( 'Invalid destination form ID.', 'form-submissions-transfer-for-bricks' ) );
		}

		$source_post_id = isset( $row['post_id'] ) ? (int) $row['post_id'] : 0;
		$target_post_id = $source_post_id;
		$key            = (string) $source_post_id;

		if ( isset( $post_id_map[ $key ] ) && '' !== $post_id_map[ $key ] ) {
			$target_post_id = (int) $post_id_map[ $key ];
		} elseif ( $default_post_id > 0 ) {
			$target_post_id = (int) $default_post_id;
		}

		$form_data = isset( $row['form_data'] ) ? $row['form_data'] : array();
		if ( is_array( $form_data ) ) {
			$form_data_json = wp_json_encode( $form_data );
		} elseif ( is_string( $form_data ) ) {
			json_decode( $form_data );
			if ( JSON_ERROR_NONE !== json_last_error() ) {
				return new WP_Error( 'obfst_bad_form_data', __( 'A submission row contains form_data that is not valid JSON.', 'form-submissions-transfer-for-bricks' ) );
			}
			$form_data_json = $form_data;
		} else {
			$form_data_json = '{}';
		}

		if ( false === $form_data_json ) {
			return new WP_Error( 'obfst_bad_form_data', __( 'Could not encode form_data for a submission row.', 'form-submissions-transfer-for-bricks' ) );
		}

		$created_at = isset( $row['created_at'] ) ? (string) $row['created_at'] : '';
		if ( '' === $created_at || ! preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $created_at ) ) {
			$created_at = current_time( 'mysql', true );
		}

		$user_id = isset( $row['user_id'] ) ? (int) $row['user_id'] : 0;
		if ( $clear_user_ids ) {
			$user_id = 0;
		}

		$info = '';
		if ( isset( $row['info'] ) ) {
			$info = is_string( $row['info'] ) ? $row['info'] : wp_json_encode( $row['info'] );
		}

		return array(
			'post_id'    => $target_post_id,
			'form_id'    => $target_form_id,
			'created_at' => $created_at,
			'form_data'  => $form_data_json,
			'browser'    => isset( $row['browser'] ) ? substr( sanitize_text_field( (string) $row['browser'] ), 0, 20 ) : '',
			'ip'         => isset( $row['ip'] ) ? substr( sanitize_text_field( (string) $row['ip'] ), 0, 128 ) : '',
			'os'         => isset( $row['os'] ) ? substr( sanitize_text_field( (string) $row['os'] ), 0, 20 ) : '',
			'referrer'   => isset( $row['referrer'] ) ? esc_url_raw( (string) $row['referrer'] ) : '',
			'user_id'    => $user_id,
			'status'     => isset( $row['status'] ) ? sanitize_text_field( (string) $row['status'] ) : '',
			'favorite'   => isset( $row['favorite'] ) ? (int) $row['favorite'] : 0,
			'info'       => is_string( $info ) ? $info : '',
		);
	}

	/**
	 * Replace all mapped destinations in one database transaction.
	 *
	 * The connection token guards writes against wpdb replaying a query on a
	 * new connection after the original transaction has been rolled back.
	 *
	 * @param array<string,array> $prepared_by_dest Prepared rows by destination form ID.
	 * @param array<string,mixed> $stats            Import stats.
	 * @return array<string,mixed>|WP_Error
	 */
	private function replace_submissions( $prepared_by_dest, $stats ) {
		foreach ( $prepared_by_dest as $form_id => $rows ) {
			if ( ! $rows ) {
				return new WP_Error(
					'obfst_replace_empty',
					sprintf(
						/* translators: %s: Destination form ID. */
						__( 'Replace needs at least one incoming submission for destination [%s].', 'form-submissions-transfer-for-bricks' ),
						$form_id
					)
				);
			}
		}

		global $wpdb;

		$table       = $this->database->table();
		$token       = bin2hex( random_bytes( 16 ) );
		$started     = false;
		$committed   = false;
		$write_error = new WP_Error( 'obfst_replace_write', __( 'Replace stopped because a database write failed.', 'form-submissions-transfer-for-bricks' ) );

		// The table is the validated WordPress prefix plus a fixed suffix. Identifier placeholders require WordPress 6.2+.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		try {
			if ( false === $wpdb->query( $wpdb->prepare( 'SET @obfst_replace_token = %s', $token ) ) ||
				false === $wpdb->query( 'START TRANSACTION' ) ) {
				return new WP_Error( 'obfst_replace_start', __( 'Could not start the Replace transaction.', 'form-submissions-transfer-for-bricks' ) );
			}
			$started = true;

			// Hold a metadata lock while checking the storage engine and writing.
			if ( false === $wpdb->query( "SELECT id FROM `{$table}` LIMIT 1" ) ) {
				return $write_error;
			}

			$engine = $wpdb->get_var(
				$wpdb->prepare(
					'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s',
					$table
				)
			);
			if ( 'innodb' !== strtolower( (string) $engine ) ) {
				return new WP_Error( 'obfst_replace_engine', __( 'Replace requires an InnoDB submissions table. Use Append or Skip duplicates on this site.', 'form-submissions-transfer-for-bricks' ) );
			}

			foreach ( $prepared_by_dest as $form_id => $rows ) {
				$deleted = $wpdb->query(
					$wpdb->prepare( "DELETE FROM `{$table}` WHERE form_id = %s AND @obfst_replace_token = %s", $form_id, $token )
				);
				if ( false === $deleted ) {
					return $write_error;
				}

				foreach ( $rows as $row ) {
					$inserted = $wpdb->query(
						$wpdb->prepare(
							"INSERT INTO `{$table}` (post_id, form_id, created_at, form_data, browser, ip, os, referrer, user_id, status, favorite, info)
							SELECT %d, %s, %s, %s, %s, %s, %s, %s, %d, %s, %d, %s FROM DUAL WHERE @obfst_replace_token = %s",
							$row['post_id'],
							$row['form_id'],
							$row['created_at'],
							$row['form_data'],
							$row['browser'],
							$row['ip'],
							$row['os'],
							$row['referrer'],
							$row['user_id'],
							$row['status'],
							$row['favorite'],
							$row['info'],
							$token
						)
					);
					// WordPress may run MySQL without strict mode. Warnings can mean data was truncated.
					if ( 1 !== $inserted || '0' !== (string) $wpdb->get_var( 'SHOW COUNT(*) WARNINGS' ) ) {
						return $write_error;
					}
				}

				++$stats['forms'];
				$stats['replaced'] += $deleted;
				$stats['inserted'] += count( $rows );
			}

			if ( $token !== $wpdb->get_var( 'SELECT @obfst_replace_token' ) ||
				false === $wpdb->query( 'COMMIT' ) ||
				$token !== $wpdb->get_var( 'SELECT @obfst_replace_token' ) ) {
				return new WP_Error( 'obfst_replace_commit', __( 'Could not confirm Replace completed. Check the destination submissions before retrying.', 'form-submissions-transfer-for-bricks' ) );
			}
			$committed = true;

			return $stats;
		} finally {
			if ( $started && ! $committed ) {
				$wpdb->query( 'ROLLBACK' );
			}
			$wpdb->query( 'SET @obfst_replace_token = NULL' );
		}
		// phpcs:enable
	}
	/**
	 * Hash map of existing rows for duplicate detection.
	 *
	 * @param string $form_id Form ID.
	 * @return array<string,bool>
	 */
	private function existing_hashes_for_form( $form_id ) {
		global $wpdb;

		$table = $this->database->table();

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Trusted table name.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT created_at, form_data, ip, referrer FROM {$table} WHERE form_id = %s",
				$form_id
			),
			ARRAY_A
		);
		// phpcs:enable

		$map = array();
		foreach ( (array) $rows as $row ) {
			$map[ $this->row_hash( $row ) ] = true;
		}

		return $map;
	}

	/**
	 * Stable hash for duplicate checks.
	 *
	 * @param array<string,mixed> $row Row-like array.
	 * @return string
	 */
	private function row_hash( $row ) {
		$form_data = (string) ( $row['form_data'] ?? '' );
		$decoded   = json_decode( $form_data );
		if ( JSON_ERROR_NONE === json_last_error() ) {
			$normalized = wp_json_encode( $decoded );
			if ( false !== $normalized ) {
				$form_data = $normalized;
			}
		}

		$payload = array(
			'created_at' => (string) ( isset( $row['created_at'] ) ? $row['created_at'] : '' ),
			'form_data'  => $form_data,
			'ip'         => (string) ( isset( $row['ip'] ) ? $row['ip'] : '' ),
			'referrer'   => (string) ( isset( $row['referrer'] ) ? $row['referrer'] : '' ),
		);

		return md5( (string) wp_json_encode( $payload ) );
	}
}
