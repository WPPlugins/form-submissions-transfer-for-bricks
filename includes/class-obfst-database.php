<?php
/**
 * Bricks submissions table helpers and form scanning.
 *
 * @package Olive_BFST
 */

defined( 'ABSPATH' ) || exit;

/**
 * Database access layer.
 *
 * Reads the Bricks-owned submissions table and scans published Bricks
 * content for Form elements. Never creates or drops the submissions table.
 *
 * @since 1.0.0
 */
class OBFST_Database {

	/**
	 * Strict pattern for Bricks element IDs (6 alphanumeric characters).
	 *
	 * @var string
	 */
	const FORM_ID_PATTERN = '/^[a-z0-9]{6}$/i';

	/**
	 * Cached list of available forms.
	 *
	 * @var array<int,array<string,mixed>>|null
	 */
	private $forms_cache = null;

	/**
	 * Cached table-existence check for the current request.
	 *
	 * @var bool|null
	 */
	private $table_exists = null;

	/**
	 * Whether a value is a valid Bricks form element ID.
	 *
	 * @param mixed $form_id Candidate ID.
	 * @return bool
	 */
	public static function is_valid_form_id( $form_id ) {
		return is_string( $form_id ) && 1 === preg_match( self::FORM_ID_PATTERN, $form_id );
	}

	/**
	 * Full table name with WP prefix.
	 *
	 * @return string
	 */
	public function table() {
		global $wpdb;

		return $wpdb->prefix . OBFST_TABLE_NAME;
	}

	/**
	 * Whether the Bricks submissions table exists.
	 *
	 * @return bool
	 */
	public function table_exists() {
		global $wpdb;

		if ( null !== $this->table_exists ) {
			return $this->table_exists;
		}

		$table = $this->table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );

		$this->table_exists = ( $found === $table );

		return $this->table_exists;
	}

	/**
	 * Overview: one row per form_id with entry count.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function list_forms() {
		global $wpdb;

		if ( ! $this->table_exists() ) {
			return array();
		}

		$table = $this->table();

		// Table name is $wpdb->prefix + a constant (never user input); %i needs WP 6.2+.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$rows = $wpdb->get_results(
			"SELECT form_id, MAX(post_id) AS post_id, COUNT(*) AS entries, MIN(created_at) AS first_at, MAX(created_at) AS last_at
			FROM {$table}
			GROUP BY form_id
			ORDER BY last_at DESC",
			ARRAY_A
		);
		// phpcs:enable

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * All submissions for one form_id, oldest first.
	 *
	 * @param string $form_id Form element ID.
	 * @return array<int,array<string,mixed>>
	 */
	public function get_submissions( $form_id ) {
		global $wpdb;

		$form_id = (string) $form_id;

		if ( ! $this->table_exists() || '' === $form_id ) {
			return array();
		}

		$table = $this->table();

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Trusted table name.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE form_id = %s ORDER BY id ASC",
				$form_id
			),
			ARRAY_A
		);
		// phpcs:enable

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Display label preferring Save submission title.
	 *
	 * @param string $form_id      Form element ID.
	 * @param string $scanned_name Optional title from element settings.
	 * @return string
	 */
	public function form_label( $form_id, $scanned_name = '' ) {
		$scanned_name = is_string( $scanned_name ) ? trim( $scanned_name ) : '';
		if ( '' !== $scanned_name ) {
			return $scanned_name;
		}

		$available = $this->get_available_form( $form_id );
		if ( $available && ! empty( $available['submission_title'] ) ) {
			return (string) $available['submission_title'];
		}

		if ( class_exists( '\Bricks\Integrations\Form\Submission_Database' ) ) {
			$name = \Bricks\Integrations\Form\Submission_Database::get_form_name_by_id( $form_id );
			if ( is_string( $name ) && '' !== trim( $name ) ) {
				return trim( $name );
			}
		}

		return (string) $form_id;
	}

	/**
	 * Bricks forms found in published pages/templates.
	 *
	 * Import-ready = save_submission on AND non-empty submission_title.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function list_available_forms() {
		if ( null !== $this->forms_cache ) {
			return $this->forms_cache;
		}

		$by_id   = array();
		$entries = array();

		foreach ( $this->list_forms() as $row ) {
			$entries[ (string) $row['form_id'] ] = (int) $row['entries'];
		}

		foreach ( $this->scan_bricks_forms() as $hit ) {
			$form_id          = (string) $hit['form_id'];
			$submission_title = isset( $hit['submission_title'] ) ? trim( (string) $hit['submission_title'] ) : '';
			$save_submission  = ! empty( $hit['save_submission'] );
			$issues           = array();

			if ( ! $save_submission ) {
				$issues[] = 'save_submission_off';
			}
			if ( '' === $submission_title ) {
				$issues[] = 'missing_title';
			}

			$import_ready = $save_submission && '' !== $submission_title;
			$label        = '' !== $submission_title ? $submission_title : $form_id;

			$by_id[ $form_id ] = array(
				'form_id'          => $form_id,
				'label'            => $label,
				'submission_title' => $submission_title,
				'save_submission'  => $save_submission,
				'import_ready'     => $import_ready,
				'issues'           => $issues,
				'post_id'          => (int) $hit['post_id'],
				'entries'          => isset( $entries[ $form_id ] ) ? (int) $entries[ $form_id ] : 0,
			);
		}

		$list = array_values( $by_id );
		usort(
			$list,
			static function ( $a, $b ) {
				$ready_a = ! empty( $a['import_ready'] ) ? 0 : 1;
				$ready_b = ! empty( $b['import_ready'] ) ? 0 : 1;
				if ( $ready_a !== $ready_b ) {
					return $ready_a - $ready_b;
				}
				return strcasecmp( $a['label'], $b['label'] );
			}
		);

		$this->forms_cache = $list;

		return $this->forms_cache;
	}

	/**
	 * Lookup one available form by ID.
	 *
	 * @param string $form_id Form element ID.
	 * @return array<string,mixed>|null
	 */
	public function get_available_form( $form_id ) {
		$form_id = (string) $form_id;

		foreach ( $this->list_available_forms() as $form ) {
			if ( (string) $form['form_id'] === $form_id ) {
				return $form;
			}
		}

		return null;
	}

	/**
	 * Validate import mappings against a fresh form scan.
	 *
	 * @param array<string,string>           $form_id_map   Source => destination.
	 * @param array<int,array<string,mixed>> $package_forms Package form blocks.
	 * @return array{ok:bool,errors:array<int,string>,warnings:array<int,string>,destination_sources:array<string,array<int,string>>}
	 */
	public function validate_import_targets( $form_id_map, $package_forms = array() ) {
		$this->clear_forms_cache();

		$by_source = array();
		foreach ( (array) $package_forms as $block ) {
			$source_id = isset( $block['form_id'] ) ? (string) $block['form_id'] : '';
			if ( '' !== $source_id ) {
				$by_source[ $source_id ] = $block;
			}
		}

		$errors              = array();
		$warnings            = array();
		$mapped              = 0;
		$destination_sources = array();

		foreach ( (array) $form_id_map as $source_id => $target_id ) {
			$source_id = (string) $source_id;
			$target_id = (string) $target_id;

			if ( '' === $target_id || '__skip__' === $target_id ) {
				continue;
			}

			++$mapped;

			if ( ! self::is_valid_form_id( $target_id ) ) {
				$errors[] = sprintf(
					/* translators: %s: form id */
					__( 'Invalid destination form ID: %s', 'form-submissions-transfer-for-bricks' ),
					$target_id
				);
				continue;
			}

			$source_label = $source_id;
			if ( isset( $by_source[ $source_id ]['label'] ) && '' !== $by_source[ $source_id ]['label'] ) {
				$source_label = (string) $by_source[ $source_id ]['label'];
			}

			$target = $this->get_available_form( $target_id );
			if ( ! $target ) {
				$errors[] = sprintf(
					/* translators: 1: package form label, 2: destination form id */
					__( '"%1$s" → [%2$s]: no Form element with that ID was found.', 'form-submissions-transfer-for-bricks' ),
					$source_label,
					$target_id
				);
				continue;
			}

			if ( empty( $target['save_submission'] ) ) {
				$errors[] = sprintf(
					/* translators: 1: package form label, 2: destination title, 3: destination form id */
					__( '"%1$s" → "%2$s" [%3$s]: Save form submissions is OFF. Enable it in Bricks Form → Actions.', 'form-submissions-transfer-for-bricks' ),
					$source_label,
					$target['label'],
					$target_id
				);
			}

			if ( empty( $target['submission_title'] ) ) {
				$errors[] = sprintf(
					/* translators: 1: package form label, 2: destination form id */
					__( '"%1$s" → [%2$s]: missing Save submission title (Form name). Set it in Bricks Form → Save form submissions.', 'form-submissions-transfer-for-bricks' ),
					$source_label,
					$target_id
				);
			}

			if ( ! isset( $destination_sources[ $target_id ] ) ) {
				$destination_sources[ $target_id ] = array();
			}
			$destination_sources[ $target_id ][] = $source_id;
		}

		foreach ( $destination_sources as $dest_id => $sources ) {
			if ( count( $sources ) > 1 ) {
				$warnings[] = sprintf(
					/* translators: 1: destination form id, 2: comma-separated source form ids */
					__( 'Multiple package forms (%2$s) map to destination [%1$s]. In Replace mode they share one delete-then-import for that destination.', 'form-submissions-transfer-for-bricks' ),
					$dest_id,
					implode( ', ', $sources )
				);
			}
		}

		foreach ( $by_source as $source_id => $block ) {
			$count = isset( $block['count'] ) ? (int) $block['count'] : 0;
			if ( ! $count && ! empty( $block['submissions'] ) && is_array( $block['submissions'] ) ) {
				$count = count( $block['submissions'] );
			}
			if ( $count < 1 ) {
				continue;
			}

			$source_label = ! empty( $block['label'] ) ? (string) $block['label'] : $source_id;
			$target_id    = isset( $form_id_map[ $source_id ] ) ? (string) $form_id_map[ $source_id ] : '';

			if ( '' === $target_id || '__skip__' === $target_id ) {
				$warnings[] = sprintf(
					/* translators: 1: package form label, 2: form id, 3: entry count */
					__( 'Package form "%1$s" [%2$s] has %3$d entries but is not mapped to an import-ready form.', 'form-submissions-transfer-for-bricks' ),
					$source_label,
					$source_id,
					$count
				);
			}
		}

		if ( $mapped < 1 ) {
			$errors[] = __( 'Select a destination form for at least one package form before importing.', 'form-submissions-transfer-for-bricks' );
		}

		return array(
			'ok'                  => empty( $errors ),
			'errors'              => $errors,
			'warnings'            => $warnings,
			'destination_sources' => $destination_sources,
		);
	}

	/**
	 * Clear the list_available_forms cache.
	 *
	 * @return void
	 */
	public function clear_forms_cache() {
		$this->forms_cache = null;
	}

	/**
	 * Scan published Bricks content for Form elements.
	 *
	 * @return array<int,array{form_id:string,post_id:int,submission_title:string,save_submission:bool}>
	 */
	private function scan_bricks_forms() {
		global $wpdb;

		$sql = $wpdb->prepare(
			"SELECT pm.post_id, pm.meta_value
			FROM {$wpdb->postmeta} pm
			INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
			WHERE pm.meta_key IN (%s, %s, %s)
			AND p.post_type != 'revision'
			AND p.post_status NOT IN ('trash','auto-draft','inherit')
			AND (
				pm.meta_value LIKE %s
				OR pm.meta_value LIKE %s
				OR pm.meta_value LIKE %s
			)
			LIMIT 2000",
			'_bricks_page_content_2',
			'_bricks_page_header_2',
			'_bricks_page_footer_2',
			'%"form"%',
			'%s:4:"form"%',
			'%name";s:4:"form"%'
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
		$rows = $wpdb->get_results( $sql, ARRAY_A );
		$hits = array();

		foreach ( (array) $rows as $row ) {
			$post_id = (int) $row['post_id'];
			$data    = maybe_unserialize( $row['meta_value'] );

			if ( ! is_array( $data ) ) {
				$decoded = json_decode( (string) $row['meta_value'], true );
				$data    = is_array( $decoded ) ? $decoded : null;
			}

			if ( ! is_array( $data ) ) {
				continue;
			}

			$this->walk_bricks_elements( $data, $post_id, $hits );
		}

		return array_values( $hits );
	}

	/**
	 * Recursively collect Form elements from a Bricks elements array.
	 *
	 * @param array               $elements Elements tree / list.
	 * @param int                 $post_id  Post ID.
	 * @param array<string,array> $hits     Collector keyed by form_id.
	 * @return void
	 */
	private function walk_bricks_elements( $elements, $post_id, &$hits ) {
		if ( ! is_array( $elements ) ) {
			return;
		}

		$is_list = isset( $elements[0] ) || array_key_exists( 0, $elements );
		if ( $is_list ) {
			foreach ( $elements as $element ) {
				if ( ! is_array( $element ) ) {
					continue;
				}

				$name = isset( $element['name'] ) ? (string) $element['name'] : '';
				$id   = isset( $element['id'] ) ? (string) $element['id'] : '';

				if ( 'form' === $name && self::is_valid_form_id( $id ) ) {
					$settings         = isset( $element['settings'] ) && is_array( $element['settings'] ) ? $element['settings'] : array();
					$submission_title = '';

					if ( ! empty( $settings['submissionFormName'] ) && is_string( $settings['submissionFormName'] ) ) {
						$submission_title = trim( $settings['submissionFormName'] );
					}

					$actions         = isset( $settings['actions'] ) && is_array( $settings['actions'] ) ? $settings['actions'] : array();
					$save_submission = in_array( 'save-submission', $actions, true );

					$score = ( $save_submission ? 2 : 0 ) + ( '' !== $submission_title ? 1 : 0 );
					$prev  = isset( $hits[ $id ]['score'] ) ? (int) $hits[ $id ]['score'] : -1;

					if ( ! isset( $hits[ $id ] ) || $score >= $prev ) {
						$hits[ $id ] = array(
							'form_id'          => $id,
							'post_id'          => $post_id,
							'submission_title' => $submission_title,
							'save_submission'  => $save_submission,
							'score'            => $score,
						);
					}
				}

				if ( ! empty( $element['children'] ) && is_array( $element['children'] ) ) {
					foreach ( $element['children'] as $child ) {
						if ( is_array( $child ) ) {
							$this->walk_bricks_elements( array( $child ), $post_id, $hits );
						}
					}
				}
			}
			return;
		}

		if ( isset( $elements['name'], $elements['id'] ) ) {
			$this->walk_bricks_elements( array( $elements ), $post_id, $hits );
		}
	}
}
