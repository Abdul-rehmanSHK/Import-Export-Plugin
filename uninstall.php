<?php
// Only runs when plugin is fully deleted from WP admin
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) exit;

global $wpdb;
$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'gf_acf_map' );
delete_option( 'gf_acf_map_db_version' );
