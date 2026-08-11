<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class GF_ACF_Map_Admin {

    public function __construct() {
        add_action( 'admin_menu',            [ $this, 'add_menu' ] );
        add_action( 'admin_enqueue_scripts', [ $this, 'enqueue' ] );
        add_action( 'wp_ajax_gfacf_form_fields', [ $this, 'ajax_form_fields' ] );
        add_action( 'wp_ajax_gfacf_acf_fields',  [ $this, 'ajax_acf_fields' ] );
        add_action( 'wp_ajax_gfacf_save',         [ $this, 'ajax_save' ] );
    }

    public function add_menu() {
        add_menu_page(
            'GF + ACF Map',
            'GF + ACF Map',
            'manage_options',
            'gf-acf-map',
            [ $this, 'render' ],
            'dashicons-randomize',
            56
        );
    }

    public function enqueue( $hook ) {
        if ( $hook !== 'toplevel_page_gf-acf-map' ) return;

        wp_enqueue_script(
            'gf-acf-map',
            GF_ACF_MAP_URL . 'assets/js/admin.js',
            [ 'jquery' ],
            GF_ACF_MAP_VERSION,
            true
        );

        wp_localize_script( 'gf-acf-map', 'GFACFMap', [
            'ajax'  => admin_url( 'admin-ajax.php' ),
            'nonce' => wp_create_nonce( 'gf_acf_map' ),
        ] );
    }

    public function render() {
        if ( ! $this->gf_ok() || ! $this->acf_ok() ) {
            echo '<div class="wrap"><div class="notice notice-error inline"><p>';
            if ( ! $this->gf_ok() )  echo '<strong>Gravity Forms</strong> is not active. ';
            if ( ! $this->acf_ok() ) echo '<strong>Advanced Custom Fields</strong> is not active.';
            echo ' Please activate both to use GF + ACF Map.</p></div></div>';
            return;
        }

        $forms         = GFAPI::get_forms();
        $post_types    = get_post_types( [ 'public' => true ], 'objects' );
        $saved_form_id = GF_ACF_Map_DB::get_saved_form_id();
        ?>
        <div class="wrap">
            <h1>GF + ACF Map</h1>

            <table class="form-table" style="max-width:600px;">
                <tr>
                    <th scope="row"><label for="gfacf-form">Gravity Form</label></th>
                    <td>
                        <select id="gfacf-form" style="min-width:300px;">
                            <option value="">— Select a form —</option>
                            <?php foreach ( $forms as $f ) : ?>
                                <option value="<?php echo esc_attr( $f['id'] ); ?>"
                                    <?php selected( (int) $f['id'], $saved_form_id ); ?>>
                                    <?php echo esc_html( $f['title'] ); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="gfacf-pt">Post Type</label></th>
                    <td>
                        <select id="gfacf-pt" style="min-width:300px;">
                            <?php foreach ( $post_types as $pt ) : ?>
                                <option value="<?php echo esc_attr( $pt->name ); ?>"
                                    <?php selected( $pt->name, 'sml_listing' ); ?>>
                                    <?php echo esc_html( $pt->label ); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </td>
                </tr>
            </table>

            <div id="gfacf-wrap" style="display:none;margin-top:24px;">
                <table class="wp-list-table widefat fixed striped" style="max-width:900px;">
                    <thead>
                        <tr>
                            <th style="width:40%">Gravity Form Field</th>
                            <th>Map to ACF Field</th>
                        </tr>
                    </thead>
                    <tbody id="gfacf-rows"></tbody>
                </table>
                <p style="margin-top:16px;">
                    <button id="gfacf-save" class="button button-primary">Save Mappings</button>
                    <span id="gfacf-msg" style="margin-left:12px;color:#00a32a;display:none;">Saved successfully.</span>
                </p>
            </div>
        </div>
        <?php if ( $saved_form_id ) : ?>
        <script>
        jQuery(function($){
            // Auto-load the saved form's fields on page open
            $('#gfacf-form').trigger('change');
        });
        </script>
        <?php endif; ?>
        <?php
    }

    public function ajax_form_fields() {
        check_ajax_referer( 'gf_acf_map', 'nonce' );
        if ( ! $this->gf_ok() ) wp_send_json_error( 'Gravity Forms not active.' );

        $form_id = (int) sanitize_text_field( $_POST['form_id'] ?? 0 );
        $form    = GFAPI::get_form( $form_id );

        if ( ! $form ) wp_send_json_error( 'Form not found.' );

        $skip   = [ 'html', 'section', 'page', 'captcha', 'submit' ];
        $fields = [];

        foreach ( $form['fields'] as $field ) {
            if ( in_array( $field->type, $skip, true ) ) continue;
            $fields[] = [
                'id'    => (string) $field->id,
                'label' => $field->label,
                'type'  => $field->type,
            ];
        }

        $saved  = GF_ACF_Map_DB::get( $form_id );
        $mapped = [];
        foreach ( $saved as $row ) {
            $mapped[ $row['gf_field_id'] ] = $row['acf_field_key'];
        }

        wp_send_json_success( [ 'fields' => $fields, 'mapped' => $mapped ] );
    }

    public function ajax_acf_fields() {
        check_ajax_referer( 'gf_acf_map', 'nonce' );
        if ( ! $this->acf_ok() ) wp_send_json_error( 'ACF not active.' );

        $post_type = sanitize_text_field( $_POST['post_type'] ?? 'sml_listing' );
        $groups    = acf_get_field_groups( [ 'post_type' => $post_type ] );
        $fields    = [];

        foreach ( $groups as $group ) {
            $group_fields = acf_get_fields( $group['key'] );
            if ( empty( $group_fields ) ) continue;
            foreach ( $group_fields as $f ) {
                $fields[] = [
                    'key'   => $f['key'],
                    'name'  => $f['name'],
                    'label' => $f['label'],
                    'type'  => $f['type'],
                ];
            }
        }

        wp_send_json_success( $fields );
    }

    public function ajax_save() {
        check_ajax_referer( 'gf_acf_map', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( 'Unauthorized.' );

        $form_id  = (int) sanitize_text_field( $_POST['form_id'] ?? 0 );
        $mappings = $_POST['mappings'] ?? [];

        if ( ! is_array( $mappings ) ) wp_send_json_error( 'Invalid data.' );

        GF_ACF_Map_DB::save( $form_id, $mappings );
        wp_send_json_success( 'Saved.' );
    }

    private function gf_ok()  { return class_exists( 'GFAPI' ); }
    private function acf_ok() { return function_exists( 'acf_get_fields' ); }
}
