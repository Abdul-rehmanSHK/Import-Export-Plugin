<?php
/**
 * Plugin Name: GF + ACF Map
 * Description: Map Gravity Forms fields to ACF fields on Member Directory listings.
 * Version:     1.0.0
 * Author:      Higher Images
 * Text Domain: gf-acf-map
 */

if ( ! defined( 'ABSPATH' ) ) exit;

define( 'GF_ACF_MAP_PATH',    plugin_dir_path( __FILE__ ) );
define( 'GF_ACF_MAP_URL',     plugin_dir_url( __FILE__ ) );
define( 'GF_ACF_MAP_VERSION', '1.0.0' );

require_once GF_ACF_MAP_PATH . 'inc/class-db.php';
require_once GF_ACF_MAP_PATH . 'inc/class-admin.php';
require_once GF_ACF_MAP_PATH . 'inc/class-mapper.php';
require_once GF_ACF_MAP_PATH . 'inc/class-csv-importer.php';

register_activation_hook( __FILE__, [ 'GF_ACF_Map_DB', 'create_table' ] );

// Deactivation: keep the table — data is preserved
register_deactivation_hook( __FILE__, '__return_false' );

add_action( 'plugins_loaded', function () {
    new GF_ACF_Map_Admin();
    new GF_ACF_Map_Mapper();
    new SML_CSV_Importer();
} );
