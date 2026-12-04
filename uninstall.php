<?php
/**
 * Remove plugin data on uninstall.
 *
 * @package SmokyLinks
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'smokylinks_links' );

delete_option( 'smokylinks_settings' );
delete_option( 'smokylinks_indexed' );
delete_option( 'smokylinks_db_version' );
