<?php
/**
 * Fired when the plugin is uninstalled.
 *
 * Intentionally leaves the Bricks `bricks_form_submissions` table and all
 * submission rows untouched. Only this plugin's transient notices are removed.
 *
 * @package Olive_BFST
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off cleanup of per-user transients with dynamic keys.
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
		$wpdb->esc_like( '_transient_obfst_notice_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_obfst_notice_' ) . '%'
	)
);
