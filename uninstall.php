<?php
/**
 * Removes the plugin's settings. The blocks and shortcodes already placed in your posts stay in those posts; they
 * simply stop being shown once the plugin is gone. Pages converted from Otter keep their content and the copies of
 * their Otter versions (post meta _xaviercode_legacy_backup, _xaviercode_legacy_css_backup, _xaviercode_legacy_original,
 * _xaviercode_legacy_edited), so they can still be restored by hand; Otter's own data is never touched.
 * On a network this is done on every site.
 *
 * This plugin adds no scheduled jobs (and another plugin's scheduled jobs are never touched).
 *
 * @package Xaviercode_Content_Blocks
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Remove this plugin's data from the current site.
 */
function xaviercode_content_blocks_uninstall_site() {
	delete_option( 'xaviercode_content_blocks_legacy' );
	delete_option( 'xaviercode_content_blocks_reading' ); // Reading options for visitors: off, corner or shortcode.
	delete_transient( 'xaviercode_cb_legacy_present' );
	// The block CSS kept per post (transients xaviercode_cb_css_<post id>, written from the blocks' settings).
	global $wpdb;
	$xaviercode_content_blocks_ids = $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_content LIKE '%wp:themeisle-blocks/%' OR post_content LIKE '%wp:xaviercode/legacy-%' OR post_content LIKE '%wp:block %'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	foreach ( $xaviercode_content_blocks_ids as $xaviercode_content_blocks_id ) {
		delete_transient( 'xaviercode_cb_css_' . (int) $xaviercode_content_blocks_id );
	}
	delete_post_meta_by_key( '_xaviercode_legacy_css_snapshot' );
	delete_post_meta_by_key( '_xaviercode_legacy_css_changed' );
}

if ( is_multisite() ) {
	foreach ( get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	) as $xaviercode_content_blocks_site ) {
		switch_to_blog( (int) $xaviercode_content_blocks_site );
		xaviercode_content_blocks_uninstall_site();
		restore_current_blog();
	}
} else {
	xaviercode_content_blocks_uninstall_site();
}

// A result waiting to be shown on the Otter layouts screen (user meta, one table for the whole network).
delete_metadata( 'user', 0, 'xaviercode_content_blocks_done', '', true );
