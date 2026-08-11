<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class GF_ACF_Map_DB {

    const TABLE = 'gf_acf_map';

    public static function table() {
        global $wpdb;
        return $wpdb->prefix . self::TABLE;
    }

    public static function create_table() {
        global $wpdb;
        $table   = self::table();
        $charset = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE IF NOT EXISTS {$table} (
            id mediumint(9) NOT NULL AUTO_INCREMENT,
            gf_form_id int(11) NOT NULL,
            gf_field_id varchar(50) NOT NULL,
            gf_field_label varchar(255) NOT NULL DEFAULT '',
            acf_field_key varchar(255) NOT NULL,
            acf_field_name varchar(255) NOT NULL DEFAULT '',
            post_type varchar(100) NOT NULL DEFAULT 'sml_listing',
            PRIMARY KEY (id),
            UNIQUE KEY map_key (gf_form_id, gf_field_id)
        ) {$charset};";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta( $sql );

        update_option( 'gf_acf_map_db_version', GF_ACF_MAP_VERSION );
    }

    public static function save( $form_id, array $mappings ) {
        global $wpdb;
        $table = self::table();

        $wpdb->delete( $table, [ 'gf_form_id' => (int) $form_id ], [ '%d' ] );

        foreach ( $mappings as $row ) {
            if ( empty( $row['gf_field_id'] ) || empty( $row['acf_field_key'] ) ) {
                continue;
            }
            $wpdb->replace(
                $table,
                [
                    'gf_form_id'     => (int) $form_id,
                    'gf_field_id'    => sanitize_text_field( $row['gf_field_id'] ),
                    'gf_field_label' => sanitize_text_field( $row['gf_field_label'] ?? '' ),
                    'acf_field_key'  => sanitize_text_field( $row['acf_field_key'] ),
                    'acf_field_name' => sanitize_text_field( $row['acf_field_name'] ?? '' ),
                    'post_type'      => sanitize_text_field( $row['post_type'] ?? 'sml_listing' ),
                ],
                [ '%d', '%s', '%s', '%s', '%s', '%s' ]
            );
        }
    }

    public static function get( $form_id ) {
        global $wpdb;
        return $wpdb->get_results(
            $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE gf_form_id = %d', (int) $form_id ),
            ARRAY_A
        );
    }

    public static function get_saved_form_id() {
        global $wpdb;
        $val = $wpdb->get_var( 'SELECT gf_form_id FROM ' . self::table() . ' ORDER BY id DESC LIMIT 1' );
        return $val ? (int) $val : 0;
    }
}
