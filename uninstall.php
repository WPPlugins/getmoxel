<?php
// Runs when the plugin is deleted from the Plugins screen. Moxel keeps one
// option and nothing else on the site.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}
delete_option( 'moxel_settings' );
