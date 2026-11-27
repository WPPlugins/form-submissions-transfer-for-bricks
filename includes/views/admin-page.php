<?php
/**
 * Admin page markup.
 *
 * Included from OBFST_Admin::render_page(), so every variable below is local
 * to that method (not global).
 *
 * Expects: $notice, $status, $can_transfer, $forms, $available_forms, $not_ready.
 *
 * @package Olive_BFST
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Method-scoped template variables.

defined( 'ABSPATH' ) || exit;

$notice_stats = ( is_array( $notice ) && ! empty( $notice['stats'] ) && is_array( $notice['stats'] ) ) ? $notice['stats'] : array();
?>
<div class="wrap obfst-wrap">
	<div class="obfst-header">
		<h1 class="obfst-title"><?php esc_html_e( 'Form Submissions Transfer', 'form-submissions-transfer-for-bricks' ); ?></h1>
		<?php if ( ! empty( $status['bricks_active'] ) ) : ?>
			<span class="obfst-env">
				<?php
				echo esc_html(
					sprintf(
						/* translators: 1: Bricks version, 2: parent or child */
						__( 'Bricks %1$s · %2$s', 'form-submissions-transfer-for-bricks' ),
						! empty( $status['version'] ) ? $status['version'] : __( 'unknown', 'form-submissions-transfer-for-bricks' ),
						! empty( $status['is_child'] )
							? __( 'child theme', 'form-submissions-transfer-for-bricks' )
							: __( 'parent theme', 'form-submissions-transfer-for-bricks' )
					)
				);
				?>
			</span>
		<?php endif; ?>
	</div>
	<hr class="wp-header-end" />

	<?php if ( $notice && is_array( $notice ) && $notice_stats ) : ?>
		<?php $is_ok = empty( $notice_stats['failed'] ); ?>
		<div class="obfst-result <?php echo esc_attr( $is_ok ? 'obfst-result--success' : 'obfst-result--error' ); ?>" role="status">
			<span class="obfst-result__icon dashicons <?php echo esc_attr( $is_ok ? 'dashicons-yes-alt' : 'dashicons-warning' ); ?>" aria-hidden="true"></span>
			<div class="obfst-result__body">
				<h2 class="obfst-result__title">
					<?php
					echo esc_html(
						$is_ok
							? __( 'Import finished', 'form-submissions-transfer-for-bricks' )
							: __( 'Import finished with errors', 'form-submissions-transfer-for-bricks' )
					);
					?>
				</h2>
				<ul class="obfst-stats">
					<li class="obfst-stat obfst-stat--imported">
						<span class="obfst-stat__value"><?php echo esc_html( number_format_i18n( (int) $notice_stats['inserted'] ) ); ?></span>
						<span class="obfst-stat__label"><?php esc_html_e( 'Imported', 'form-submissions-transfer-for-bricks' ); ?></span>
					</li>
					<li class="obfst-stat obfst-stat--skipped">
						<span class="obfst-stat__value"><?php echo esc_html( number_format_i18n( (int) $notice_stats['skipped'] ) ); ?></span>
						<span class="obfst-stat__label"><?php esc_html_e( 'Skipped', 'form-submissions-transfer-for-bricks' ); ?></span>
					</li>
					<li class="obfst-stat obfst-stat--failed">
						<span class="obfst-stat__value"><?php echo esc_html( number_format_i18n( (int) $notice_stats['failed'] ) ); ?></span>
						<span class="obfst-stat__label"><?php esc_html_e( 'Failed', 'form-submissions-transfer-for-bricks' ); ?></span>
					</li>
					<li class="obfst-stat obfst-stat--forms">
						<span class="obfst-stat__value"><?php echo esc_html( number_format_i18n( (int) $notice_stats['forms'] ) ); ?></span>
						<span class="obfst-stat__label"><?php esc_html_e( 'Form(s)', 'form-submissions-transfer-for-bricks' ); ?></span>
					</li>
				</ul>
				<?php if ( ! empty( $notice_stats['replaced'] ) ) : ?>
					<p class="obfst-result__meta">
						<?php
						echo esc_html(
							sprintf(
								/* translators: %s: number of rows removed */
								__( 'Replace mode removed %s existing row(s) before importing.', 'form-submissions-transfer-for-bricks' ),
								number_format_i18n( (int) $notice_stats['replaced'] )
							)
						);
						?>
					</p>
				<?php endif; ?>
				<?php if ( ! empty( $notice_stats['errors'] ) ) : ?>
					<ul class="obfst-result__errors">
						<?php foreach ( array_slice( (array) $notice_stats['errors'], 0, 5 ) as $error_message ) : ?>
							<li><?php echo esc_html( $error_message ); ?></li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
			</div>
		</div>
	<?php elseif ( $notice && is_array( $notice ) ) : ?>
		<div class="notice notice-<?php echo esc_attr( 'error' === $notice['type'] ? 'error' : 'success' ); ?> is-dismissible obfst-notice">
			<p><?php echo esc_html( $notice['message'] ); ?></p>
		</div>
	<?php endif; ?>

	<?php if ( ! empty( $status['messages'] ) ) : ?>
		<?php foreach ( (array) $status['messages'] as $message ) : ?>
			<div class="obfst-callout obfst-callout--warning">
				<span class="obfst-callout__icon dashicons dashicons-warning" aria-hidden="true"></span>
				<p><?php echo esc_html( $message ); ?></p>
			</div>
		<?php endforeach; ?>
	<?php endif; ?>

	<div class="obfst-callout obfst-callout--info">
		<span class="obfst-callout__icon dashicons dashicons-info-outline" aria-hidden="true"></span>
		<p><?php esc_html_e( 'Export Bricks form submissions as a JSON package, then import them into matching forms. Field data and submission metadata are preserved; uploaded media files are not included.', 'form-submissions-transfer-for-bricks' ); ?></p>
	</div>

	<section class="obfst-card" aria-labelledby="obfst-export-title">
		<div class="obfst-card__head">
			<span class="obfst-step">1</span>
			<div>
				<h2 id="obfst-export-title" class="obfst-card__title"><?php esc_html_e( 'Export', 'form-submissions-transfer-for-bricks' ); ?></h2>
				<p class="obfst-card__subtitle"><?php esc_html_e( 'Select the forms whose submissions you want to download.', 'form-submissions-transfer-for-bricks' ); ?></p>
			</div>
		</div>

		<?php if ( ! $can_transfer ) : ?>
			<p class="obfst-empty"><?php esc_html_e( 'Export is disabled until Bricks requirements are met and the submissions table exists.', 'form-submissions-transfer-for-bricks' ); ?></p>
		<?php elseif ( ! $forms ) : ?>
			<p class="obfst-empty"><?php esc_html_e( 'No saved submissions found.', 'form-submissions-transfer-for-bricks' ); ?></p>
		<?php else : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="obfst-export-form">
				<input type="hidden" name="action" value="<?php echo esc_attr( OBFST_Admin::EXPORT_ACTION ); ?>" />
				<?php wp_nonce_field( OBFST_Admin::EXPORT_ACTION ); ?>
				<div class="obfst-table-wrap">
					<table class="obfst-table">
						<thead>
							<tr>
								<td class="obfst-col-check"><input type="checkbox" id="obfst-check-all" aria-label="<?php esc_attr_e( 'Select all forms', 'form-submissions-transfer-for-bricks' ); ?>" /></td>
								<th scope="col"><?php esc_html_e( 'Form', 'form-submissions-transfer-for-bricks' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Form ID', 'form-submissions-transfer-for-bricks' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Post ID', 'form-submissions-transfer-for-bricks' ); ?></th>
								<th scope="col" class="obfst-col-num"><?php esc_html_e( 'Entries', 'form-submissions-transfer-for-bricks' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Last submission (UTC)', 'form-submissions-transfer-for-bricks' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $forms as $form ) : ?>
								<?php
								$form_id      = (string) $form['form_id'];
								$form_post_id = (int) $form['post_id'];
								$label        = (string) $form['label'];
								$input_id     = 'obfst-form-' . $form_id;
								?>
								<tr>
									<td class="obfst-col-check">
										<input type="checkbox" id="<?php echo esc_attr( $input_id ); ?>" name="form_ids[]" value="<?php echo esc_attr( $form_id ); ?>" />
									</td>
									<td>
										<label for="<?php echo esc_attr( $input_id ); ?>" class="obfst-form-name">
											<span class="dashicons dashicons-feedback" aria-hidden="true"></span>
											<?php echo esc_html( $label ); ?>
										</label>
									</td>
									<td><code><?php echo esc_html( $form_id ); ?></code></td>
									<td><?php echo esc_html( (string) $form_post_id ); ?></td>
									<td class="obfst-col-num"><span class="obfst-badge"><?php echo esc_html( number_format_i18n( (int) $form['entries'] ) ); ?></span></td>
									<td class="obfst-muted"><?php echo esc_html( (string) $form['last_at'] ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
				<div class="obfst-actions">
					<button type="submit" class="button button-primary obfst-btn">
						<span class="dashicons dashicons-download" aria-hidden="true"></span>
						<?php esc_html_e( 'Export selected', 'form-submissions-transfer-for-bricks' ); ?>
					</button>
					<button type="submit" name="export_all" value="1" class="button obfst-btn">
						<?php esc_html_e( 'Export all forms', 'form-submissions-transfer-for-bricks' ); ?>
					</button>
					<span class="obfst-hint"><?php esc_html_e( 'Downloads a single .json package.', 'form-submissions-transfer-for-bricks' ); ?></span>
				</div>
			</form>
		<?php endif; ?>
	</section>

	<section class="obfst-card" aria-labelledby="obfst-import-title">
		<div class="obfst-card__head">
			<span class="obfst-step">2</span>
			<div>
				<h2 id="obfst-import-title" class="obfst-card__title"><?php esc_html_e( 'Import', 'form-submissions-transfer-for-bricks' ); ?></h2>
				<p class="obfst-card__subtitle"><?php esc_html_e( 'Upload a package, map each source form to a destination, and choose how existing entries are handled.', 'form-submissions-transfer-for-bricks' ); ?></p>
			</div>
		</div>

		<?php if ( ! $can_transfer ) : ?>
			<p class="obfst-empty"><?php esc_html_e( 'Import is disabled until Bricks requirements are met and the submissions table exists.', 'form-submissions-transfer-for-bricks' ); ?></p>
		<?php else : ?>

			<?php if ( ! $available_forms ) : ?>
				<div class="obfst-callout obfst-callout--warning">
					<span class="obfst-callout__icon dashicons dashicons-warning" aria-hidden="true"></span>
					<p><?php esc_html_e( 'No Bricks forms were found yet. Open/save a page that contains a Form element, then reload this screen.', 'form-submissions-transfer-for-bricks' ); ?></p>
				</div>
			<?php elseif ( $not_ready ) : ?>
				<div class="obfst-callout obfst-callout--warning">
					<span class="obfst-callout__icon dashicons dashicons-warning" aria-hidden="true"></span>
					<div>
						<p><strong><?php esc_html_e( 'Forms that cannot receive imports yet:', 'form-submissions-transfer-for-bricks' ); ?></strong></p>
						<ul class="obfst-list">
							<?php foreach ( $not_ready as $form ) : ?>
								<li>
									<code><?php echo esc_html( $form['form_id'] ); ?></code>
									<?php
									$bits = array();
									if ( empty( $form['save_submission'] ) ) {
										$bits[] = __( 'Save form submissions OFF', 'form-submissions-transfer-for-bricks' );
									}
									if ( empty( $form['submission_title'] ) ) {
										$bits[] = __( 'missing Form name / save submission title', 'form-submissions-transfer-for-bricks' );
									}
									echo esc_html( ' — ' . implode( '; ', $bits ) );
									?>
								</li>
							<?php endforeach; ?>
						</ul>
					</div>
				</div>
			<?php endif; ?>

			<form id="obfst-import-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
				<input type="hidden" name="action" value="<?php echo esc_attr( OBFST_Admin::IMPORT_ACTION ); ?>" />
				<?php wp_nonce_field( OBFST_Admin::IMPORT_ACTION ); ?>

				<div class="obfst-field">
					<span class="obfst-field__label"><?php esc_html_e( 'Package file', 'form-submissions-transfer-for-bricks' ); ?></span>
					<label class="obfst-dropzone" for="obfst-package">
						<span class="dashicons dashicons-upload" aria-hidden="true"></span>
						<span class="obfst-dropzone__text">
							<strong id="obfst-file-name"><?php esc_html_e( 'Choose a .json package', 'form-submissions-transfer-for-bricks' ); ?></strong>
							<span id="obfst-package-meta" class="obfst-muted"><?php esc_html_e( 'Exported with Form Submissions Transfer for Bricks.', 'form-submissions-transfer-for-bricks' ); ?></span>
						</span>
						<input type="file" id="obfst-package" name="package" accept="application/json,.json" required />
					</label>
				</div>

				<div class="obfst-field">
					<span class="obfst-field__label"><?php esc_html_e( 'Form mapping', 'form-submissions-transfer-for-bricks' ); ?></span>
					<div id="obfst-package-warnings" class="obfst-callout obfst-callout--warning" hidden></div>
					<div class="obfst-table-wrap obfst-map-wrap" id="obfst-map-table" hidden>
						<table class="obfst-table obfst-table--map">
							<thead>
								<tr>
									<th scope="col"><?php esc_html_e( 'Package form (source)', 'form-submissions-transfer-for-bricks' ); ?></th>
									<th scope="col" class="obfst-col-num"><?php esc_html_e( 'Entries', 'form-submissions-transfer-for-bricks' ); ?></th>
									<th scope="col"><?php esc_html_e( 'Destination form', 'form-submissions-transfer-for-bricks' ); ?></th>
								</tr>
							</thead>
							<tbody id="obfst-map-body"></tbody>
						</table>
					</div>
					<p id="obfst-map-empty" class="obfst-empty obfst-empty--dashed"><?php esc_html_e( 'Select a package file to choose destination forms.', 'form-submissions-transfer-for-bricks' ); ?></p>
				</div>

				<fieldset class="obfst-field">
					<legend class="obfst-field__label"><?php esc_html_e( 'Import mode', 'form-submissions-transfer-for-bricks' ); ?></legend>
					<div class="obfst-modes">
						<label class="obfst-mode">
							<input type="radio" name="mode" value="skip_duplicates" checked />
							<span class="obfst-mode__body">
								<span class="obfst-mode__title"><?php esc_html_e( 'Skip duplicates', 'form-submissions-transfer-for-bricks' ); ?></span>
								<span class="obfst-mode__desc"><?php esc_html_e( 'Entries with the same date, data, IP and referrer are skipped. Existing entries stay intact.', 'form-submissions-transfer-for-bricks' ); ?></span>
							</span>
						</label>
						<label class="obfst-mode">
							<input type="radio" name="mode" value="append" />
							<span class="obfst-mode__body">
								<span class="obfst-mode__title"><?php esc_html_e( 'Append', 'form-submissions-transfer-for-bricks' ); ?></span>
								<span class="obfst-mode__desc"><?php esc_html_e( 'Adds every entry as new (may create duplicates). Existing entries stay intact.', 'form-submissions-transfer-for-bricks' ); ?></span>
							</span>
						</label>
						<label class="obfst-mode obfst-mode--danger">
							<input type="radio" name="mode" value="replace_form" id="obfst-mode-replace" />
							<span class="obfst-mode__body">
								<span class="obfst-mode__title"><?php esc_html_e( 'Replace', 'form-submissions-transfer-for-bricks' ); ?></span>
								<span class="obfst-mode__desc"><?php esc_html_e( 'Replaces existing entries for the mapped forms. Requires InnoDB and at least one incoming entry per destination.', 'form-submissions-transfer-for-bricks' ); ?></span>
							</span>
						</label>
					</div>
					<div id="obfst-replace-confirm-wrap" class="obfst-callout obfst-callout--danger" hidden>
						<span class="obfst-callout__icon dashicons dashicons-warning" aria-hidden="true"></span>
						<label>
							<input type="checkbox" name="confirm_replace" value="1" id="obfst-confirm-replace" />
							<?php esc_html_e( 'I understand a successful Replace removes the existing entries from the mapped destination forms.', 'form-submissions-transfer-for-bricks' ); ?>
						</label>
					</div>
				</fieldset>

				<details class="obfst-advanced">
					<summary><?php esc_html_e( 'Advanced options', 'form-submissions-transfer-for-bricks' ); ?></summary>
					<div class="obfst-advanced__body">
						<div class="obfst-field">
							<label class="obfst-field__label" for="obfst-post-map"><?php esc_html_e( 'Post ID remap (optional)', 'form-submissions-transfer-for-bricks' ); ?></label>
							<textarea id="obfst-post-map" name="post_id_map_raw" rows="3" class="large-text code" placeholder="123=456"></textarea>
							<p class="obfst-hint"><?php esc_html_e( 'Applies only to imported rows. By default, imported rows use the page/template that contains the destination form. One rule per line: sourcePostId=destinationPostId', 'form-submissions-transfer-for-bricks' ); ?></p>
						</div>
						<label class="obfst-check">
							<input type="checkbox" name="clear_user_ids" value="1" checked />
							<?php esc_html_e( 'Clear logged-in user IDs (recommended when user accounts differ)', 'form-submissions-transfer-for-bricks' ); ?>
						</label>
					</div>
				</details>

				<div class="obfst-actions">
					<button type="submit" class="button button-primary obfst-btn" id="obfst-import-submit">
						<span class="dashicons dashicons-upload" aria-hidden="true"></span>
						<?php esc_html_e( 'Import package', 'form-submissions-transfer-for-bricks' ); ?>
					</button>
					<span class="obfst-hint"><?php esc_html_e( 'Destination settings are rechecked on the server before anything is written.', 'form-submissions-transfer-for-bricks' ); ?></span>
				</div>
			</form>
		<?php endif; ?>
	</section>

	<section class="obfst-card obfst-card--notes" aria-labelledby="obfst-notes-title">
		<h2 id="obfst-notes-title" class="obfst-card__title"><?php esc_html_e( 'Good to know', 'form-submissions-transfer-for-bricks' ); ?></h2>
		<ul class="obfst-notes">
			<li><span class="dashicons dashicons-yes" aria-hidden="true"></span><?php esc_html_e( 'Destination forms need Bricks Form → Actions → Save form submissions enabled, plus a Form name.', 'form-submissions-transfer-for-bricks' ); ?></li>
			<li><span class="dashicons dashicons-yes" aria-hidden="true"></span><?php esc_html_e( 'Each package form gets its own destination. Use “Skip” to leave a form out. Several sources mapped to one destination share a single Replace.', 'form-submissions-transfer-for-bricks' ); ?></li>
			<li><span class="dashicons dashicons-yes" aria-hidden="true"></span><?php esc_html_e( 'Only database rows are transferred — uploaded media files referenced in submissions are not.', 'form-submissions-transfer-for-bricks' ); ?></li>
			<li><span class="dashicons dashicons-yes" aria-hidden="true"></span><?php esc_html_e( 'Uninstalling this plugin never deletes Bricks submission data.', 'form-submissions-transfer-for-bricks' ); ?></li>
		</ul>
	</section>
</div>
