<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * SML CSV Importer — adds a "CSV Import" sub-page under GF + ACF Map.
 *
 * Flow:
 *   Step 1 — Upload CSV + choose options (add/update, what to create)
 *   Step 2 — Map CSV headers → ACF / system fields dynamically
 *   Step 3 — Run import, show live progress log
 */
class SML_CSV_Importer {

    const SLUG          = 'gf-acf-map-import';
    const NONCE_FIELD   = 'sml_csv_import';
    const OPTION_MAP    = 'sml_csv_field_map';      // saved ACF field mapping
    const OPTION_UMAP   = 'sml_csv_user_map';       // saved WP user field mapping
    const TRANS_FILE    = 'sml_csv_import_file';    // transient: tmp path + options

    // ── Known ACF field keys for sml_listing ─────────────────────────────────
    // Used to populate the "Map to" dropdown. Adding a new ACF field here is all
    // that's needed — no other code changes required.
    private static function acf_targets(): array {
        return [
            // label => ACF field key / special token
            '-- Skip this column --'        => '',
            // Core
            'Business Name'                 => 'sml_business_name',
            'Listing Type (plus/free)'      => '_listing_type',       // special
            'Post Status'                   => '_post_status',        // special
            // Taxonomy
            'Category (taxonomy)'           => '_taxonomy_category',  // special
            // About
            'Tagline'                       => 'sml_tagline',
            'Description'                   => 'sml_description',
            'Years in Business'             => 'sml_years_in_business',
            'Licenses / Certifications'     => 'sml_licenses',
            // Services
            'Main Service'                  => 'sml_main_service',
            'Additional Services'           => 'sml_additional_services_raw', // special
            'Service Summary'               => 'sml_service_summary',
            'Service Area'                  => 'sml_service_area',
            // Contact
            'Phone'                         => 'sml_phone',
            'Public Email'                  => 'sml_public_email',
            'Website'                       => 'sml_website',
            'After Hours Phone'             => 'sml_after_hours',
            // Address
            'Street Address'                => 'sml_street_address',
            'City'                          => 'sml_city',
            'State'                         => 'sml_state',
            'ZIP Code'                      => 'sml_zip',
            // Media / embed
            'Logo URL'                      => 'sml_logo_raw',        // special: import attachment
            'Gallery URLs'                  => 'sml_gallery_raw',     // special: import attachments
            'Video URL'                     => 'sml_video_url',
            'Map Embed Code'                => 'sml_map_embed',
            // Branding
            'Brand Color (Hex)'             => 'sml_brand_color',
            // Social
            'Google Review URL'             => 'sml_google_review_url',
            'Facebook URL'                  => 'sml_facebook_url',
            'Instagram URL'                 => 'sml_instagram',
            'LinkedIn URL'                  => 'sml_linkedin_url',
            // Promos
            'Promotions / Offers'           => 'sml_promotions',
            'Coupon Code'                   => 'sml_coupon_code',
            // Hours (free-text block → parsed per-day)
            'Business Hours (free text)'    => '_hours_block',        // special parser
            // Hours per-day (if CSV has separate columns)
            'Mon Open Time'                 => '_hours_mon_start',
            'Mon Close Time'                => '_hours_mon_end',
            'Mon Status (closed/appt)'      => '_hours_mon_status',
            'Tue Open Time'                 => '_hours_tue_start',
            'Tue Close Time'                => '_hours_tue_end',
            'Tue Status'                    => '_hours_tue_status',
            'Wed Open Time'                 => '_hours_wed_start',
            'Wed Close Time'                => '_hours_wed_end',
            'Wed Status'                    => '_hours_wed_status',
            'Thu Open Time'                 => '_hours_thu_start',
            'Thu Close Time'                => '_hours_thu_end',
            'Thu Status'                    => '_hours_thu_status',
            'Fri Open Time'                 => '_hours_fri_start',
            'Fri Close Time'                => '_hours_fri_end',
            'Fri Status'                    => '_hours_fri_status',
            'Sat Open Time'                 => '_hours_sat_start',
            'Sat Close Time'                => '_hours_sat_end',
            'Sat Status'                    => '_hours_sat_status',
            'Sun Open Time'                 => '_hours_sun_start',
            'Sun Close Time'                => '_hours_sun_end',
            'Sun Status'                    => '_hours_sun_status',
            // Hours note
            'Hours Note'                    => 'sml_hours_note',
            // Consent / billing (stored as postmeta for record-keeping)
            'Billing Preference'            => 'sml_billing_preference',
            'Analytics Consent'             => 'sml_analytics_consent',
            'Photo Analytics Consent'       => 'sml_photo_analytics_consent',
            'Payment Authorization'         => 'sml_payment_authorization',
            'Terms Accepted'                => 'sml_terms_accepted',
        ];
    }

    // ── Constructor ──────────────────────────────────────────────────────────
    public function __construct() {
        add_action( 'admin_menu',                     [ $this, 'add_submenu' ] );
        add_action( 'wp_ajax_sml_csv_run_import',     [ $this, 'ajax_run_import' ] );
        add_action( 'wp_ajax_sml_csv_reset_map',      [ $this, 'ajax_reset_map' ] );
        add_action( 'admin_enqueue_scripts',          [ $this, 'enqueue' ] );
    }

    // ── Menu ─────────────────────────────────────────────────────────────────
    public function add_submenu() {
        add_submenu_page(
            'gf-acf-map',
            'CSV Import',
            'CSV Import',
            'manage_options',
            self::SLUG,
            [ $this, 'render_page' ]
        );
    }

    public function enqueue( $hook ) {
        if ( strpos( $hook, self::SLUG ) === false ) return;
        wp_enqueue_style( 'wp-color-picker' );
    }

    // ── Main page ─────────────────────────────────────────────────────────────
    public function render_page() {
        if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Unauthorized' );

        // Handle Step 1 POST (file upload + options → go to step 2)
        if ( isset( $_POST['sml_csv_step1'] ) ) {
            $this->handle_step1();
            return;
        }

        // Handle Step 2 POST (mapping saved → go to step 3 / run)
        if ( isset( $_POST['sml_csv_step2'] ) ) {
            $this->handle_step2();
            return;
        }

        // "← Back" from Step 2: restore Step 1 pre-filled from transient
        if ( ! empty( $_GET['back'] ) ) {
            $trans = get_transient( self::TRANS_FILE );
            $this->render_step1( $trans ?: [] );
            return;
        }

        // Default: show Step 1
        $this->render_step1();
    }

    // =========================================================================
    // STEP 1 — Upload + Options
    // =========================================================================
    private function render_step1( array $prefill = [] ) {
        $saved_map   = get_option( self::OPTION_MAP, [] );
        $has_file    = ! empty( $prefill['path'] ) && file_exists( $prefill['path'] );
        $prev_mode   = $prefill['import_mode'] ?? ( ( $prefill['opt_add'] ?? false ) && ( $prefill['opt_update'] ?? false ) ? 'both' : ( ( $prefill['opt_update'] ?? false ) ? 'update' : 'add' ) );
        $prev_match  = $prefill['match_key']         ?? 'business_name';
        $prev_status = $prefill['default_status']    ?? 'pending';
        $prev_listing= $prefill['create_listing']    ?? true;
        $prev_user   = $prefill['create_user']       ?? false;
        $prev_mem    = $prefill['create_membership'] ?? false;
        ?>
        <div class="wrap">
          <h1>📥 CSV Import <span style="font-size:13px;font-weight:400;color:#666;">— GF + ACF Map</span></h1>

          <div style="max-width:820px;background:#fff;border:1px solid #ddd;border-radius:6px;padding:28px 32px;margin-top:16px;">
            <h2 style="margin-top:0;">Step 1 — Upload CSV &amp; choose options</h2>
            <p style="color:#555;">Upload your CSV file. Headers are read automatically. On the next screen you will map each header to its ACF / system field.</p>

            <?php if ( $has_file ) : ?>
              <div style="background:#f0fff4;border:1px solid #86efac;border-radius:4px;padding:10px 14px;margin-bottom:18px;">
                📂 <strong>Previous file is still loaded.</strong>
                Your options below are pre-filled from your last visit.
                Leave "CSV File" empty to re-use the same file, or upload a new one to replace it.
              </div>
            <?php elseif ( $saved_map ) : ?>
              <div style="background:#f0f9ff;border:1px solid #b3d8f5;border-radius:4px;padding:10px 14px;margin-bottom:18px;">
                ✅ A saved field mapping exists from a previous import. It will be pre-selected on the mapping screen.
                <form method="post" style="display:inline;margin-left:12px;">
                  <?php wp_nonce_field( self::NONCE_FIELD ); ?>
                  <button name="sml_csv_reset_map_btn" class="button button-small">Reset saved mapping</button>
                </form>
              </div>
            <?php endif; ?>

            <form method="post" enctype="multipart/form-data">
              <?php wp_nonce_field( self::NONCE_FIELD ); ?>
              <input type="hidden" name="sml_csv_step1" value="1">

              <table class="form-table" style="max-width:700px;">

                <tr>
                  <th><label for="sml_csv_file">CSV File<?php echo $has_file ? '' : ' <span style="color:red;">*</span>'; ?></label></th>
                  <td>
                    <input type="file" name="sml_csv_file" id="sml_csv_file" accept=".csv,text/csv"<?php echo $has_file ? '' : ' required'; ?>>
                    <p class="description">
                      <?php if ( $has_file ) : ?>
                        Leave blank to re-use the previously uploaded file. Upload a new file to replace it.
                      <?php else : ?>
                        UTF-8 or Windows-1252 encoded. First row must be headers.
                      <?php endif; ?>
                    </p>
                  </td>
                </tr>

                <tr>
                  <th>Match existing listings by</th>
                  <td>
                    <select name="sml_match_key">
                      <option value="business_name" <?php selected( $prev_match, 'business_name' ); ?>>Business Name</option>
                      <option value="email"         <?php selected( $prev_match, 'email' ); ?>>Email</option>
                    </select>
                    <p class="description">Used to detect duplicates for the import mode below.</p>
                  </td>
                </tr>

                <tr>
                  <th>Import mode</th>
                  <td>
                    <label style="display:block;margin-bottom:6px;">
                      <input type="radio" name="import_mode" value="add" <?php checked( $prev_mode, 'add' ); ?>>
                      <strong>Add new only</strong> — skip rows where a match is already found
                    </label>
                    <label style="display:block;margin-bottom:6px;">
                      <input type="radio" name="import_mode" value="update" <?php checked( $prev_mode, 'update' ); ?>>
                      <strong>Update existing only</strong> — skip rows that have no existing match
                    </label>
                    <label style="display:block;">
                      <input type="radio" name="import_mode" value="both" <?php checked( $prev_mode, 'both' ); ?>>
                      <strong>Add new + update existing</strong> — insert if missing, update if found
                    </label>
                  </td>
                </tr>

                <tr>
                  <th>What to create / update</th>
                  <td>
                    <p class="description" style="margin:0 0 8px;">All checked items are processed together for each row.</p>
                    <label style="display:block;margin-bottom:5px;"><input type="checkbox" name="create_listing" value="1" <?php checked( $prev_listing ); ?>> <strong>Business listing</strong> — sml_listing post + all ACF fields</label>
                    <label style="display:block;margin-bottom:5px;"><input type="checkbox" name="create_user" value="1" <?php checked( $prev_user ); ?>> <strong>WordPress user</strong> — you'll map user fields (name, email, phone) on the next screen</label>
                    <label style="display:block;"><input type="checkbox" name="create_membership" value="1" <?php checked( $prev_mem ); ?>> <strong>WooCommerce membership</strong> — assigned based on Listing Type column (requires user checkbox above)</label>
                  </td>
                </tr>

                <tr>
                  <th>Default post status</th>
                  <td>
                    <select name="default_status">
                      <option value="publish" <?php selected( $prev_status, 'publish' ); ?>>Published</option>
                      <option value="pending" <?php selected( $prev_status, 'pending' ); ?>>Pending review</option>
                      <option value="draft"   <?php selected( $prev_status, 'draft' ); ?>>Draft</option>
                    </select>
                  </td>
                </tr>

              </table>

              <p><button type="submit" class="button button-primary button-large">Upload &amp; Continue to Field Mapping →</button></p>
            </form>
          </div>
        </div>
        <?php
    }

    private function handle_step1() {
        if ( ! wp_verify_nonce( $_POST['_wpnonce'] ?? '', self::NONCE_FIELD ) ) wp_die( 'Bad nonce' );

        // Reset saved map if requested
        if ( isset( $_POST['sml_csv_reset_map_btn'] ) ) {
            delete_option( self::OPTION_MAP );
            $this->render_step1();
            return;
        }

        // Resolve import_mode radio → opt_add / opt_update booleans
        $import_mode = sanitize_key( $_POST['import_mode'] ?? 'add' );
        $opt_add    = in_array( $import_mode, [ 'add',    'both' ], true );
        $opt_update = in_array( $import_mode, [ 'update', 'both' ], true );

        // Determine file path: new upload or re-use cached file
        if ( ! empty( $_FILES['sml_csv_file']['tmp_name'] ) ) {
            $tmp = $_FILES['sml_csv_file']['tmp_name'];
            $raw = file_get_contents( $tmp );
            if ( ! mb_check_encoding( $raw, 'UTF-8' ) ) {
                $raw = mb_convert_encoding( $raw, 'UTF-8', 'Windows-1252' );
            }
            $raw = ltrim( $raw, "\xEF\xBB\xBF" );
            $upload_dir = wp_upload_dir();
            $dest       = $upload_dir['basedir'] . '/sml-csv-import-' . time() . '.csv';
            file_put_contents( $dest, $raw );
        } else {
            // No new file — try to re-use the cached one from the transient
            $existing = get_transient( self::TRANS_FILE );
            if ( $existing && ! empty( $existing['path'] ) && file_exists( $existing['path'] ) ) {
                $dest = $existing['path'];
            } else {
                $this->error( 'No file uploaded and no cached file found. Please choose a CSV file.' );
                $this->render_step1();
                return;
            }
        }

        // Store options in transient (30 min)
        set_transient( self::TRANS_FILE, [
            'path'               => $dest,
            'import_mode'        => $import_mode,
            'match_key'          => sanitize_key( $_POST['sml_match_key'] ?? 'business_name' ),
            'opt_add'            => $opt_add,
            'opt_update'         => $opt_update,
            'create_listing'     => ! empty( $_POST['create_listing'] ),
            'create_user'        => ! empty( $_POST['create_user'] ),
            'create_membership'  => ! empty( $_POST['create_membership'] ),
            'default_status'     => sanitize_key( $_POST['default_status'] ?? 'pending' ),
        ], 30 * MINUTE_IN_SECONDS );

        // Read headers and count data rows
        $handle  = fopen( $dest, 'r' );
        $headers = fgetcsv( $handle );
        if ( empty( $headers ) ) {
            fclose( $handle );
            $this->error( 'Could not read CSV headers.' );
            $this->render_step1();
            return;
        }
        $total_rows = 0;
        while ( fgetcsv( $handle ) !== false ) $total_rows++;
        fclose( $handle );

        // Patch total_rows into transient
        $trans = get_transient( self::TRANS_FILE );
        $trans['total_rows'] = $total_rows;
        set_transient( self::TRANS_FILE, $trans, 30 * MINUTE_IN_SECONDS );

        $this->render_step2( $headers );
    }

    // =========================================================================
    // STEP 2 — Field Mapping
    // =========================================================================
    private function render_step2( array $headers ) {
        $saved_map    = get_option( self::OPTION_MAP, [] );
        $saved_umap   = get_option( self::OPTION_UMAP, [] );
        $targets      = self::acf_targets();
        $trans        = get_transient( self::TRANS_FILE );
        $need_listing = ! empty( $trans['create_listing'] );
        $need_users   = ! empty( $trans['create_user'] );

        // WP user fields definition: key => [ label, description, group ]
        $user_fields = [
            // ── Account
            'email'        => [ 'Email',              'Required — users without a valid email are skipped.',    'account' ],
            'first_name'   => [ 'First Name',         '',                                                       'account' ],
            'last_name'    => [ 'Last Name',           '',                                                       'account' ],
            'display_name' => [ 'Display / Full Name','Shown publicly. Falls back to Business Name if blank.',  'account' ],
            'user_login'   => [ 'Username',            'Leave unmapped to auto-generate from email address.',    'account' ],
            'phone'        => [ 'Phone',               'Stored as billing_phone user meta.',                     'account' ],
            // ── Billing / Address (WooCommerce user meta keys)
            'billing_address_1' => [ 'Street Address',    'billing_address_1 user meta.',   'address' ],
            'billing_address_2' => [ 'Address Line 2',    'billing_address_2 user meta.',   'address' ],
            'billing_city'      => [ 'City',              'billing_city user meta.',        'address' ],
            'billing_state'     => [ 'State',             'billing_state user meta.',       'address' ],
            'billing_postcode'  => [ 'ZIP / Postcode',    'billing_postcode user meta.',    'address' ],
            'billing_country'   => [ 'Country',           'billing_country user meta (e.g. US, GB).', 'address' ],
        ];

        // Title adapts to what's actually being mapped
        if ( $need_listing && $need_users ) {
            $page_title = 'Map Fields — Business Listing &amp; User';
            $page_desc  = 'Map CSV columns to ACF fields below, then set up user field mapping.';
        } elseif ( $need_listing ) {
            $page_title = 'Map Fields — Business Listing';
            $page_desc  = 'For each CSV column, choose which ACF field it should populate.';
        } else {
            $page_title = 'Map Fields — WordPress User';
            $page_desc  = 'Choose which CSV column provides each user profile field.';
        }
        ?>
        <div class="wrap">
          <h1>📥 CSV Import — Step 2: <?php echo $page_title; ?></h1>

          <div style="max-width:860px;background:#fff;border:1px solid #ddd;border-radius:6px;padding:28px 32px;margin-top:16px;">
            <h2 style="margin-top:0;"><?php echo $page_title; ?></h2>
            <p style="color:#555;"><?php echo $page_desc; ?></p>

            <form method="post">
              <?php wp_nonce_field( self::NONCE_FIELD ); ?>
              <input type="hidden" name="sml_csv_step2" value="1">

              <?php if ( $need_listing ) : ?>
              <!-- ── Business Listing / ACF Mapping ── -->
              <table class="widefat fixed striped" style="margin-bottom:20px;">
                <thead>
                  <tr>
                    <th style="width:40%;">CSV Column Header</th>
                    <th>Map to ACF / System Field</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ( $headers as $i => $header ) :
                    $header   = trim( $header );
                    $selected = $saved_map[ $header ] ?? $this->auto_suggest( $header, $targets );
                  ?>
                  <tr>
                    <td>
                      <strong><?php echo esc_html( $header ); ?></strong>
                      <input type="hidden" name="csv_header[]" value="<?php echo esc_attr( $header ); ?>">
                    </td>
                    <td>
                      <select name="acf_target[]" style="width:100%;">
                        <?php foreach ( $targets as $label => $key ) : ?>
                          <option value="<?php echo esc_attr( $key ); ?>"
                            <?php selected( $selected, $key ); ?>>
                            <?php echo esc_html( $label ); ?>
                          </option>
                        <?php endforeach; ?>
                      </select>
                    </td>
                  </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
              <?php endif; ?>

              <?php if ( $need_users ) : ?>
              <!-- ── WordPress User Mapping ── -->
              <div style="margin-top:32px;padding:24px 28px;background:#f8f9fc;border:1px solid #dde3f0;border-radius:6px;">
                <h3 style="margin:0 0 6px;font-size:15px;color:#0f1d47;">
                  👤 WordPress User — Field Mapping
                </h3>
                <p style="color:#666;margin:0 0 18px;font-size:13px;">
                  Choose which CSV column provides each piece of user data.
                  Select <em>"— Not mapped —"</em> to leave a field blank.
                  <strong>Email is required</strong> — rows without a valid email will skip user creation.
                </p>
                <table class="form-table" style="margin:0;">
                  <?php foreach ( $user_fields as $ukey => $udef ) :
                    $ufound  = $saved_umap[ $ukey ] ?? $this->auto_suggest_user_col( $ukey, $headers );
                  ?>
                  <tr style="border-bottom:1px solid #e8ecf4;">
                    <th style="width:200px;padding:10px 0;font-size:13px;">
                      <?php echo esc_html( $udef[0] ); ?>
                      <?php if ( $ukey === 'email' ) : ?><span style="color:red;"> *</span><?php endif; ?>
                    </th>
                    <td style="padding:10px 0;">
                      <select name="user_map[<?php echo esc_attr( $ukey ); ?>]" style="width:340px;max-width:100%;">
                        <option value="">— Not mapped —</option>
                        <?php foreach ( $headers as $h ) : ?>
                          <option value="<?php echo esc_attr( $h ); ?>" <?php selected( $ufound, $h ); ?>>
                            <?php echo esc_html( $h ); ?>
                          </option>
                        <?php endforeach; ?>
                      </select>
                      <?php if ( $udef[1] ) : ?>
                        <p class="description" style="margin:3px 0 0;"><?php echo esc_html( $udef[1] ); ?></p>
                      <?php endif; ?>
                    </td>
                  </tr>
                  <?php endforeach; ?>
                </table>
              </div>
              <?php endif; ?>

              <p style="margin-top:24px;">
                <button type="submit" class="button button-primary button-large">Save Mapping &amp; Run Import →</button>
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::SLUG . '&back=1' ) ); ?>"
                   class="button button-large" style="margin-left:10px;">← Back to options</a>
              </p>
            </form>
          </div>
        </div>
        <?php
    }

    private function handle_step2() {
        if ( ! wp_verify_nonce( $_POST['_wpnonce'] ?? '', self::NONCE_FIELD ) ) wp_die( 'Bad nonce' );

        $headers = array_map( 'sanitize_text_field', $_POST['csv_header'] ?? [] );
        $targets = $_POST['acf_target'] ?? [];

        // Save ACF field mapping: csv_header => acf_key
        $map = [];
        foreach ( $headers as $i => $h ) {
            $map[ $h ] = sanitize_text_field( $targets[ $i ] ?? '' );
        }
        update_option( self::OPTION_MAP, $map, false );

        // Save WP user field mapping: user_field_key => csv_header
        $raw_umap = $_POST['user_map'] ?? [];
        $user_map = [];
        foreach ( $raw_umap as $ukey => $csv_col ) {
            $user_map[ sanitize_key( $ukey ) ] = sanitize_text_field( $csv_col );
        }
        update_option( self::OPTION_UMAP, $user_map, false );

        $this->render_step3( $map );
    }

    // =========================================================================
    // STEP 3 — Run Import (progress log via AJAX streaming)
    // =========================================================================
    private function render_step3( array $map ) {
        $trans = get_transient( self::TRANS_FILE );
        if ( ! $trans ) {
            $this->error( 'Session expired. Please start over.' );
            $this->render_step1();
            return;
        }

        // Encode map + options for JS
        $payload = wp_json_encode( [
            'map'    => $map,
            'opts'   => $trans,
            'nonce'  => wp_create_nonce( 'sml_csv_run' ),
            'ajax'   => admin_url( 'admin-ajax.php' ),
        ] );
        ?>
        <div class="wrap">
          <h1>📥 CSV Import — Running…</h1>

          <div style="max-width:860px;background:#fff;border:1px solid #ddd;border-radius:6px;padding:28px 32px;margin-top:16px;">

            <!-- Progress bar -->
            <div style="margin-bottom:20px;">
              <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px;">
                <span id="sml-import-status" style="font-size:13px;font-weight:600;color:#555;">Starting import…</span>
                <span id="sml-progress-pct" style="font-size:13px;font-weight:700;color:#0f1d47;min-width:36px;text-align:right;">0%</span>
              </div>
              <div style="height:10px;background:#e8ecf4;border-radius:99px;overflow:hidden;box-shadow:inset 0 1px 3px rgba(0,0,0,.08);">
                <div id="sml-progress-bar"
                     style="height:100%;width:0%;background:linear-gradient(90deg,#f18a2a 0%,#e07010 100%);
                            border-radius:99px;transition:width .35s cubic-bezier(.4,0,.2,1);"></div>
              </div>
              <p id="sml-progress-label" style="font-size:12px;color:#888;margin:6px 0 0;">0 of <?php echo (int)( $trans['total_rows'] ?? 0 ); ?> rows processed</p>
            </div>

            <!-- Log console -->
            <div id="sml-import-log"
                 style="background:#1a1a2e;color:#c8d0e7;font-family:monospace;font-size:12.5px;
                        border-radius:6px;padding:16px 18px;height:380px;overflow-y:auto;
                        white-space:pre-wrap;line-height:1.65;border:1px solid #2a2a4a;"></div>

            <p id="sml-import-done" style="display:none;margin-top:20px;">
              <a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::SLUG ) ); ?>" class="button">← Import another file</a>
              <a href="<?php echo esc_url( admin_url( 'edit.php?post_type=sml_listing' ) ); ?>" class="button button-primary" style="margin-left:8px;">View all listings →</a>
            </p>
          </div>
        </div>

        <script>
        (function(){
          var payload    = <?php echo $payload; ?>;
          var log        = document.getElementById('sml-import-log');
          var status     = document.getElementById('sml-import-status');
          var bar        = document.getElementById('sml-progress-bar');
          var pctLabel   = document.getElementById('sml-progress-pct');
          var rowLabel   = document.getElementById('sml-progress-label');
          var done       = document.getElementById('sml-import-done');
          var batch      = 0;
          var totalRows  = payload.opts.total_rows || 0;
          var processed  = 0;
          var totalAdded = 0, totalUpdated = 0, totalSkipped = 0;

          function setProgress( rows ) {
            processed += rows;
            var pct = totalRows > 0 ? Math.min(100, Math.round((processed / totalRows) * 100)) : 0;
            bar.style.width      = pct + '%';
            pctLabel.textContent = pct + '%';
            rowLabel.textContent = processed + ' of ' + (totalRows || '?') + ' rows processed';
          }

          function addLog( text ) {
            if (!text) return;
            log.textContent += text;
            log.scrollTop = log.scrollHeight;
          }

          function runBatch() {
            var fd = new FormData();
            fd.append('action', 'sml_csv_run_import');
            fd.append('nonce',  payload.nonce);
            fd.append('batch',  batch);
            fd.append('map',    JSON.stringify(payload.map));
            fd.append('opts',   JSON.stringify(payload.opts));

            fetch(payload.ajax, { method:'POST', body: fd })
              .then(function(r){ return r.json(); })
              .then(function(res){
                if(!res.success){
                  addLog('\n❌ Error: ' + (res.data && res.data.message ? res.data.message : 'Unknown error'));
                  status.textContent  = '❌ Import failed.';
                  status.style.color  = '#c0392b';
                  bar.style.background = '#c0392b';
                  done.style.display  = '';
                  return;
                }
                var d = res.data;
                addLog(d.log || '');
                setProgress(d.batch_count || 0);
                totalAdded   += d.added   || 0;
                totalUpdated += d.updated || 0;
                totalSkipped += d.skipped || 0;
                batch++;

                if(d.done){
                  bar.style.width      = '100%';
                  pctLabel.textContent = '100%';
                  rowLabel.textContent = processed + ' of ' + processed + ' rows processed';
                  status.textContent   = '✅ Done — ' + totalAdded + ' added, ' + totalUpdated + ' updated, ' + totalSkipped + ' skipped.';
                  status.style.color   = '#1a8a45';
                  done.style.display   = '';
                } else {
                  status.textContent = 'Processing… batch ' + (batch + 1);
                  setTimeout(runBatch, 80);
                }
              })
              .catch(function(e){
                addLog('\n❌ Network error: ' + e);
                done.style.display = '';
              });
          }

          addLog('⏳ Import started — ' + (totalRows || '?') + ' rows to process\n\n');
          runBatch();
        })();
        </script>
        <?php
    }

    // =========================================================================
    // AJAX — Process one batch (50 rows at a time)
    // =========================================================================
    public function ajax_run_import() {
        check_ajax_referer( 'sml_csv_run', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( [ 'message' => 'Unauthorized' ] );

        $map      = json_decode( stripslashes( $_POST['map'] ?? '{}' ), true );
        $opts     = json_decode( stripslashes( $_POST['opts'] ?? '{}' ), true );
        $batch    = absint( $_POST['batch'] ?? 0 );
        $user_map = get_option( self::OPTION_UMAP, [] ); // wp user field => csv column

        $path = $opts['path'] ?? '';
        if ( ! $path || ! file_exists( $path ) ) {
            wp_send_json_error( [ 'message' => 'CSV file not found. Please start over.' ] );
        }

        $per_batch = 50;
        $skip_rows = $batch * $per_batch + 1; // +1 for header row

        $handle = fopen( $path, 'r' );
        if ( ! $handle ) {
            wp_send_json_error( [ 'message' => 'Cannot open CSV.' ] );
        }

        // Read and discard header row
        $headers = fgetcsv( $handle );

        // Skip already-processed rows
        for ( $i = 0; $i < $batch * $per_batch; $i++ ) {
            if ( fgetcsv( $handle ) === false ) {
                fclose( $handle );
                wp_send_json_success( [
                    'done'    => true,
                    'added'   => 0,
                    'updated' => 0,
                    'skipped' => 0,
                    'log'     => '',
                ] );
                return;
            }
        }

        // Read this batch
        $rows    = [];
        $count   = 0;
        $has_more = false;
        while ( $count < $per_batch ) {
            $row = fgetcsv( $handle );
            if ( $row === false ) break;
            $rows[] = array_combine( array_map( 'trim', $headers ), array_map( 'trim', $row ) );
            $count++;
        }
        // Peek ahead
        if ( fgetcsv( $handle ) !== false ) $has_more = true;
        fclose( $handle );

        if ( empty( $rows ) ) {
            // Delete tmp file on final batch
            @unlink( $path );
            delete_transient( self::TRANS_FILE );
            wp_send_json_success( [ 'done' => true, 'added' => 0, 'updated' => 0, 'skipped' => 0, 'log' => '' ] );
            return;
        }

        // Process rows
        $added   = 0;
        $updated = 0;
        $skipped = 0;
        $log     = '';

        // Reverse-map: acf_key => csv_header
        $rev = [];
        foreach ( $map as $header => $key ) {
            if ( $key !== '' ) $rev[ $key ] = $header;
        }

        foreach ( $rows as $row ) {
            $result = $this->process_row( $row, $map, $rev, $opts, $user_map );
            $log   .= $result['log'] . "\n";
            if     ( $result['action'] === 'added'   ) $added++;
            elseif ( $result['action'] === 'updated' ) $updated++;
            else                                        $skipped++;
        }

        if ( ! $has_more ) {
            @unlink( $path );
            delete_transient( self::TRANS_FILE );
        }

        wp_send_json_success( [
            'done'        => ! $has_more,
            'added'       => $added,
            'updated'     => $updated,
            'skipped'     => $skipped,
            'batch_count' => count( $rows ),
            'log'         => $log,
        ] );
    }

    // =========================================================================
    // Core: process one CSV row
    // =========================================================================
    private function process_row( array $row, array $map, array $rev, array $opts, array $user_map = [] ): array {
        $log    = '';
        $action = 'skipped';

        // Build a value-lookup by ACF target key
        $v = []; // acf_key => csv_value
        foreach ( $map as $header => $key ) {
            if ( $key !== '' && isset( $row[ $header ] ) ) {
                $v[ $key ] = trim( $row[ $header ] );
            }
        }

        $business_name = $v['sml_business_name'] ?? '';
        $listing_type  = strtolower( $v['_listing_type'] ?? 'free' );

        // Email: prefer the user_map mapping; fall back to the ACF-mapped column
        $u_email_col = $user_map['email'] ?? '';
        $email_val   = ( $u_email_col && isset( $row[ $u_email_col ] ) )
                        ? trim( $row[ $u_email_col ] )
                        : ( $v['sml_public_email'] ?? '' );

        if ( empty( $business_name ) && empty( $email_val ) ) {
            return [ 'action' => 'skipped', 'log' => '⚠️  Skipped empty row.' ];
        }

        // ── Find existing listing ─────────────────────────────────────────────
        $post_id    = null;
        $match_key  = $opts['match_key'] ?? 'business_name';
        $match_val  = $match_key === 'email' ? $email_val : $business_name;

        if ( $match_val ) {
            $post_id = $this->find_existing( $match_key, $match_val );
        }

        $is_new = ( $post_id === null );

        // ── Decide whether to proceed ─────────────────────────────────────────
        if ( $is_new && ! ( $opts['opt_add'] ?? false ) ) {
            return [ 'action' => 'skipped', 'log' => "⏭  Skipped (add disabled): {$business_name}" ];
        }
        if ( ! $is_new && ! ( $opts['opt_update'] ?? false ) ) {
            return [ 'action' => 'skipped', 'log' => "⏭  Skipped (update disabled): {$business_name}" ];
        }

        // ── Create / update listing post ─────────────────────────────────────
        if ( $opts['create_listing'] ?? false ) {
            $sml_type = ( strpos( $listing_type, 'plus' ) !== false || strpos( $listing_type, 'premium' ) !== false )
                ? 'plus' : 'free';

            if ( $is_new ) {
                // New post: apply the chosen default status (or an explicit _post_status column)
                $post_status = $v['_post_status'] ?? ( $opts['default_status'] ?? 'pending' );
                $post_data   = [
                    'post_type'   => 'sml_listing',
                    'post_title'  => $business_name ?: 'Untitled Listing',
                    'post_status' => $post_status,
                ];
                $post_id = wp_insert_post( $post_data, true );
                if ( is_wp_error( $post_id ) ) {
                    return [ 'action' => 'skipped', 'log' => "❌ Failed to create post: {$business_name} — " . $post_id->get_error_message() ];
                }
                $log   .= "➕ Created listing: {$business_name} (ID:{$post_id})";
                $action = 'added';
            } else {
                // Existing post: only update title (and status ONLY if explicitly mapped in CSV)
                $post_data = [
                    'ID'         => $post_id,
                    'post_title' => $business_name ?: get_the_title( $post_id ),
                ];
                // Only override status when the CSV has an explicit _post_status column
                if ( isset( $v['_post_status'] ) && $v['_post_status'] !== '' ) {
                    $post_data['post_status'] = $v['_post_status'];
                }
                wp_update_post( $post_data );
                $log   .= "🔄 Updated listing: {$business_name} (ID:{$post_id})";
                $action = 'updated';
            }

            // ── ACF scalar fields ─────────────────────────────────────────────
            $skip_specials = [
                '_listing_type', '_post_status', '_taxonomy_category',
                '_hours_block', 'sml_logo_raw', 'sml_gallery_raw',
                'sml_additional_services_raw',
            ];
            // skip per-day hour tokens (handled below)
            $hour_tokens = array_filter( array_keys( $v ), function( $k ) { return strpos( $k, '_hours_' ) === 0; } );

            foreach ( $v as $key => $val ) {
                if ( in_array( $key, $skip_specials, true ) ) continue;
                if ( strpos( $key, '_hours_' ) === 0 ) continue;
                if ( $val === '' ) continue;

                // Instagram: field expects handle only (no URL, no @)
                if ( $key === 'sml_instagram' ) {
                    if ( preg_match( '/instagram\.com\/([^\/?&#@]+)/i', $val, $_im ) ) {
                        $val = $_im[1];
                    }
                    $val = ltrim( $val, '@' );
                }

                update_field( $key, $val, $post_id );
            }

            // Listing type
            update_field( 'sml_listing_type', $sml_type, $post_id );

            // ── Category taxonomy ─────────────────────────────────────────────
            if ( isset( $v['_taxonomy_category'] ) && $v['_taxonomy_category'] !== '' ) {
                $this->set_taxonomy_term( $post_id, $v['_taxonomy_category'] );
            }

            // ── Additional services (comma-separated → repeater) ──────────────
            if ( isset( $v['sml_additional_services_raw'] ) && $v['sml_additional_services_raw'] !== '' ) {
                $services = array_filter( array_map( 'trim', explode( ',', $v['sml_additional_services_raw'] ) ) );
                $rows_acf = [];
                foreach ( $services as $svc ) {
                    $rows_acf[] = [ 'service_name' => $svc ];
                }
                update_field( 'sml_additional_services', $rows_acf, $post_id );
            }

            // ── Business hours — free-text block parser ───────────────────────
            if ( isset( $v['_hours_block'] ) && $v['_hours_block'] !== '' ) {
                $this->parse_hours_block( $v['_hours_block'], $post_id );
            }

            // ── Business hours — per-day individual columns ───────────────────
            $this->save_per_day_hours( $v, $post_id );

            // ── Logo (URL → attachment) ───────────────────────────────────────
            if ( isset( $v['sml_logo_raw'] ) && filter_var( $v['sml_logo_raw'], FILTER_VALIDATE_URL ) ) {
                $att_id = $this->sideload_image( $v['sml_logo_raw'], $post_id );
                if ( $att_id ) {
                    update_field( 'sml_logo', $att_id, $post_id );
                    $log .= " [logo imported]";
                }
            }

            // ── Gallery (comma-separated URLs → attachment IDs) ───────────────
            if ( isset( $v['sml_gallery_raw'] ) && $v['sml_gallery_raw'] !== '' ) {
                $urls     = array_filter( array_map( 'trim', explode( ',', $v['sml_gallery_raw'] ) ) );
                $gallery  = [];
                foreach ( $urls as $url ) {
                    if ( filter_var( $url, FILTER_VALIDATE_URL ) ) {
                        $att_id = $this->sideload_image( $url, $post_id );
                        if ( $att_id ) $gallery[] = $att_id;
                    }
                }
                if ( $gallery ) {
                    update_field( 'sml_gallery', $gallery, $post_id );
                    $log .= " [" . count( $gallery ) . " gallery images]";
                }
            }
        }

        // ── Create WP user ────────────────────────────────────────────────────
        $user_id = null;
        if ( ( $opts['create_user'] ?? false ) && $email_val && is_email( $email_val ) ) {
            // Resolve user fields from the user_map (csv_column → value from row)
            $udata = [ 'email' => $email_val ];
            foreach ( [ 'first_name', 'last_name', 'display_name', 'user_login', 'phone', 'billing_address_1', 'billing_address_2', 'billing_city', 'billing_state', 'billing_postcode', 'billing_country' ] as $uf ) {
                $col = $user_map[ $uf ] ?? '';
                if ( $col && isset( $row[ $col ] ) ) {
                    $udata[ $uf ] = trim( $row[ $col ] );
                }
            }
            if ( empty( $udata['display_name'] ) ) $udata['display_name'] = $business_name;
            $user_id = $this->get_or_create_user( $udata, $post_id );
            if ( $user_id && $post_id ) {
                wp_update_post( [ 'ID' => $post_id, 'post_author' => $user_id ] );
                $log .= " [user:{$user_id}]";
            }
        }

        // ── Create WC membership ──────────────────────────────────────────────
        if ( ( $opts['create_membership'] ?? false ) && $user_id ) {
            $sml_type  = ( strpos( $listing_type, 'plus' ) !== false || strpos( $listing_type, 'premium' ) !== false )
                ? 'plus' : 'free';
            $plan_slug = $sml_type === 'plus' ? 'plus-listing-membership' : 'free-listing-membership';
            $mem_result = $this->ensure_membership( $user_id, $plan_slug );
            $log .= " [membership:{$mem_result}]";
        }

        return [ 'action' => $action, 'log' => $log ];
    }

    // =========================================================================
    // Helpers
    // =========================================================================

    /** Find an existing sml_listing by business name or email. */
    private function find_existing( string $by, string $val ): ?int {
        if ( $val === '' ) return null;

        if ( $by === 'email' ) {
            $posts = get_posts( [
                'post_type'  => 'sml_listing',
                'meta_key'   => 'sml_public_email',
                'meta_value' => $val,
                'fields'     => 'ids',
                'numberposts'=> 1,
            ] );
        } else {
            $posts = get_posts( [
                'post_type'   => 'sml_listing',
                'title'       => $val,
                'post_status' => 'any',
                'fields'      => 'ids',
                'numberposts' => 1,
                'exact'       => true,
            ] );
            // Fallback: search by meta
            if ( empty( $posts ) ) {
                $posts = get_posts( [
                    'post_type'  => 'sml_listing',
                    'meta_key'   => 'sml_business_name',
                    'meta_value' => $val,
                    'fields'     => 'ids',
                    'numberposts'=> 1,
                ] );
            }
        }

        return ! empty( $posts ) ? (int) $posts[0] : null;
    }

    /** Assign or create sml_category term on a listing. */
    private function set_taxonomy_term( int $post_id, string $term_name ): void {
        $term = get_term_by( 'name', $term_name, 'sml_category' );
        if ( ! $term ) {
            $result = wp_insert_term( $term_name, 'sml_category' );
            if ( is_wp_error( $result ) ) return;
            $term_id = $result['term_id'];
        } else {
            $term_id = $term->term_id;
        }
        wp_set_object_terms( $post_id, $term_id, 'sml_category' );
    }

    /**
     * Parse free-text business hours into per-day ACF Group fields.
     *
     * Handles all common formats:
     *   Mon-Fri 8:00 AM-5:00 PM                       (dash-range + time range)
     *   Monday-Friday 8:30 AM-4:30 PM; Saturday Closed; Sunday Closed  (semicolons)
     *   Monday - Sunday 8:30am - 5:30 pm               (spaces around dashes)
     *   Mon-Thu 10:00 AM-8:00 PM; Fri 10:00 AM-10:00 PM (partial week range)
     *   Wednesday[tab]8 AM–3:30 PM                     (tab-separated, en-dash)
     *   Saturday[tab]Closed                             (tab + closed)
     *   Wednesday Closed / Saturday By Appointment     (single day + status)
     *
     * Closed  → writes 'closed' to {day}_closed_or_appointment
     * Appt    → writes 'appointment' to {day}_closed_or_appointment
     * Times   → writes HH:MM AM/PM to {day}_start_time and {day}_end_time
     */
    private function parse_hours_block( string $block, int $post_id ): void {
        $day_map = [
            'monday'    => 'monday',   'mon'   => 'monday',
            'tuesday'   => 'tuesday',  'tue'   => 'tuesday',  'tues'  => 'tuesday',
            'wednesday' => 'wednesday','wed'   => 'wednesday',
            'thursday'  => 'thursday', 'thu'   => 'thursday', 'thur'  => 'thursday', 'thurs' => 'thursday',
            'friday'    => 'friday',   'fri'   => 'friday',
            'saturday'  => 'saturday', 'sat'   => 'saturday',
            'sunday'    => 'sunday',   'sun'   => 'sunday',
        ];
        $day_order = [ 'monday','tuesday','wednesday','thursday','friday','saturday','sunday' ];

        // Normalise all Unicode/smart dashes to ASCII hyphen
        $block = str_replace( [ "\xe2\x80\x93", "\xe2\x80\x94", "\xe2\x88\x92", '–', '—', '−' ], '-', $block );

        // Split on semicolons and newlines (primary separators)
        $segments = preg_split( '/[;\n]+/', $block );

        $parsed = []; // day_slug => [ start, end, status ]

        foreach ( $segments as $seg ) {
            $seg = trim( $seg );
            if ( $seg === '' ) continue;

            // Detect day part vs time/status part
            if ( strpos( $seg, "\t" ) !== false ) {
                // Tab-separated: "Wednesday\t8 AM-3:30 PM"
                $parts    = explode( "\t", $seg, 2 );
                $day_raw  = trim( $parts[0] );
                $time_raw = trim( $parts[1] );
            } else {
                // Split at first digit or "closed" or "by appointment"
                // (.*?) is lazy → stops at the FIRST space followed by a digit/status keyword,
                // which correctly handles "Monday-Friday 8:30 AM" and "Monday - Friday 8 AM"
                if ( ! preg_match( '/^(.*?)\s+((?:closed|by\s+appointment|\d).*)$/i', $seg, $m ) ) continue;
                $day_raw  = trim( $m[1] );
                $time_raw = trim( $m[2] );
            }

            $days = $this->expand_day_range( $day_raw, $day_map, $day_order );
            if ( empty( $days ) ) continue;

            $time_lower = strtolower( $time_raw );

            if ( $time_lower === 'closed' ) {
                foreach ( $days as $day ) {
                    $parsed[ $day ] = [ 'start' => '', 'end' => '', 'status' => 'closed' ];
                }
            } elseif ( preg_match( '/^by\s+appointment/i', $time_raw ) ) {
                foreach ( $days as $day ) {
                    $parsed[ $day ] = [ 'start' => '', 'end' => '', 'status' => 'appointment' ];
                }
            } elseif ( preg_match( '/^([\d:]+\s*[apm]+)\s*-\s*([\d:]+\s*[apm]+)/i', $time_raw, $tm ) ) {
                $start = $this->normalise_time( $tm[1] );
                $end   = $this->normalise_time( $tm[2] );
                foreach ( $days as $day ) {
                    $parsed[ $day ] = [ 'start' => $start, 'end' => $end, 'status' => '' ];
                }
            }
        }

        foreach ( $parsed as $day => $data ) {
            $group = [];
            if ( $data['start'] !== '' ) $group[ $day . '_start_time'            ] = $data['start'];
            if ( $data['end']   !== '' ) $group[ $day . '_end_time'              ] = $data['end'];
            if ( $data['status']!== '' ) $group[ $day . '_closed_or_appointment' ] = $data['status'];
            if ( $group ) update_field( $day, $group, $post_id );
        }
    }

    /**
     * Expand a day string into an array of full day slugs.
     *   "Mon"            → ['monday']
     *   "Mon-Fri"        → ['monday','tuesday','wednesday','thursday','friday']
     *   "Monday-Friday"  → same
     *   "Monday - Sunday"→ all 7 days
     *   "Mon-Thu"        → ['monday','tuesday','wednesday','thursday']
     */
    private function expand_day_range( string $raw, array $day_map, array $order ): array {
        $raw = trim( $raw );

        // Range: two day names separated by an optional-spaced dash
        // e.g., "Mon-Fri", "Monday-Friday", "Monday - Friday", "Mon - Thu"
        if ( preg_match( '/^([a-z]+)\s*-\s*([a-z]+)$/i', $raw, $m ) ) {
            $from = $day_map[ strtolower( trim( $m[1] ) ) ] ?? null;
            $to   = $day_map[ strtolower( trim( $m[2] ) ) ] ?? null;
            if ( $from && $to ) {
                $fi = array_search( $from, $order );
                $ti = array_search( $to,   $order );
                if ( $fi !== false && $ti !== false ) {
                    // Normal range (Mon-Fri, Mon-Sun, etc.)
                    if ( $ti >= $fi ) return array_slice( $order, $fi, $ti - $fi + 1 );
                    // Wrap-around edge case (e.g., Fri-Mon): return both endpoints
                    return [ $from, $to ];
                }
            }
        }

        // Single day
        $single = $day_map[ strtolower( $raw ) ] ?? null;
        return $single ? [ $single ] : [];
    }

    /** Normalise "8:00AM" / "8 am" → "08:00 AM". */
    private function normalise_time( string $t ): string {
        $t = trim( $t );
        if ( preg_match( '/^(\d{1,2})(?::(\d{2}))?\s*(am|pm)$/i', $t, $m ) ) {
            $h   = str_pad( $m[1], 2, '0', STR_PAD_LEFT );
            $min = isset( $m[2] ) ? $m[2] : '00';
            $mer = strtoupper( $m[3] );
            return "{$h}:{$min} {$mer}";
        }
        return $t;
    }

    /** Save per-day hours from individual CSV columns (_hours_mon_start, etc.). */
    private function save_per_day_hours( array $v, int $post_id ): void {
        $days = [ 'monday'=>'mon','tuesday'=>'tue','wednesday'=>'wed','thursday'=>'thu',
                  'friday'=>'fri','saturday'=>'sat','sunday'=>'sun' ];

        foreach ( $days as $day => $abbr ) {
            $start  = $v[ "_hours_{$abbr}_start"  ] ?? '';
            $end    = $v[ "_hours_{$abbr}_end"    ] ?? '';
            $status = strtolower( $v[ "_hours_{$abbr}_status" ] ?? '' );

            if ( $status !== '' ) {
                $status = ( strpos( $status, 'appoint' ) !== false ) ? 'appointment' : 'closed';
            }

            $group = [];
            if ( $start !== '' ) $group[ $day . '_start_time'              ] = $this->normalise_time( $start );
            if ( $end   !== '' ) $group[ $day . '_end_time'                ] = $this->normalise_time( $end );
            if ( $status!== '' ) $group[ $day . '_closed_or_appointment'   ] = $status;

            if ( $group ) update_field( $day, $group, $post_id );
        }
    }

    /** Get existing user by email or create one. Returns user_id or null. */
    /**
     * Get or create a WP user.
     * $udata keys: email (required), first_name, last_name, display_name, user_login, phone
     */
    private function get_or_create_user( array $udata, ?int $post_id ): ?int {
        $email = $udata['email'] ?? '';
        if ( ! $email || ! is_email( $email ) ) return null;

        $existing = get_user_by( 'email', $email );
        if ( $existing ) {
            // Update any extra profile fields that are now known
            $update = [ 'ID' => $existing->ID ];
            if ( ! empty( $udata['first_name'] ) )   $update['first_name']   = $udata['first_name'];
            if ( ! empty( $udata['last_name'] ) )    $update['last_name']    = $udata['last_name'];
            if ( ! empty( $udata['display_name'] ) ) $update['display_name'] = $udata['display_name'];
            if ( count( $update ) > 1 ) wp_update_user( $update );
            if ( ! empty( $udata['phone'] ) ) update_user_meta( $existing->ID, 'billing_phone', $udata['phone'] );
            foreach ( [ 'billing_address_1', 'billing_address_2', 'billing_city', 'billing_state', 'billing_postcode', 'billing_country' ] as $bk ) {
                if ( ! empty( $udata[ $bk ] ) ) update_user_meta( $existing->ID, $bk, $udata[ $bk ] );
            }
            return $existing->ID;
        }

        // Build username: explicit column → derived from email → derived from display name
        if ( ! empty( $udata['user_login'] ) ) {
            $username = sanitize_user( $udata['user_login'], true );
        } else {
            $username = sanitize_user( strtolower( strstr( $email, '@', true ) ), true );
        }
        if ( ! $username ) $username = 'user';
        if ( username_exists( $username ) ) $username .= '_' . wp_rand( 100, 999 );

        $password = wp_generate_password( 16, false );
        $user_id  = wp_create_user( $username, $password, $email );
        if ( is_wp_error( $user_id ) ) return null;

        $update = [
            'ID'           => $user_id,
            'role'         => 'subscriber',
            'display_name' => $udata['display_name'] ?? '',
            'first_name'   => $udata['first_name']   ?? '',
            'last_name'    => $udata['last_name']     ?? '',
        ];
        wp_update_user( array_filter( $update, function( $v ) { return $v !== ''; } ) );

        if ( ! empty( $udata['phone'] ) ) update_user_meta( $user_id, 'billing_phone', $udata['phone'] );
        foreach ( [ 'billing_address_1', 'billing_address_2', 'billing_city', 'billing_state', 'billing_postcode', 'billing_country' ] as $bk ) {
            if ( ! empty( $udata[ $bk ] ) ) update_user_meta( $user_id, $bk, $udata[ $bk ] );
        }

        wp_new_user_notification( $user_id, null, 'user' );

        return (int) $user_id;
    }

    /**
     * Ensure a user has the given WC Membership plan.
     * Creates one only if none exists for that plan.
     */
    private function ensure_membership( int $user_id, string $plan_slug ): string {
        if ( ! function_exists( 'wc_memberships_get_user_memberships' ) ) return 'plugin-missing';

        $existing = wc_memberships_get_user_memberships( $user_id );
        foreach ( $existing as $m ) {
            $plan = $m->get_plan();
            if ( $plan && $plan->get_slug() === $plan_slug ) return 'exists';
        }

        $plan = wc_memberships_get_membership_plan( $plan_slug );
        if ( ! $plan ) return 'plan-not-found';

        $result = wc_memberships_create_user_membership( [
            'plan_id' => $plan->get_id(),
            'user_id' => $user_id,
        ] );

        return is_wp_error( $result ) ? 'error:' . $result->get_error_message() : 'created';
    }

    /** Download a remote image and sideload it as a WP attachment. */
    private function sideload_image( string $url, int $post_id ): ?int {
        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';

        $tmp = download_url( $url );
        if ( is_wp_error( $tmp ) ) return null;

        $file_array = [
            'name'     => basename( parse_url( $url, PHP_URL_PATH ) ) ?: 'image.jpg',
            'tmp_name' => $tmp,
        ];

        $att_id = media_handle_sideload( $file_array, $post_id );
        @unlink( $tmp );

        return is_wp_error( $att_id ) ? null : (int) $att_id;
    }

    /** Auto-suggest an ACF target key from a CSV header string. */
    private function auto_suggest( string $header, array $targets ): string {
        $h = strtolower( trim( $header ) );
        $map = [
            'business name'            => 'sml_business_name',
            'listing type'             => '_listing_type',
            'category'                 => '_taxonomy_category',
            'tagline'                  => 'sml_tagline',
            'description'              => 'sml_description',
            'years in business'        => 'sml_years_in_business',
            'licenses'                 => 'sml_licenses',
            'main service'             => 'sml_main_service',
            'additional services'      => 'sml_additional_services_raw',
            'service summary'          => 'sml_service_summary',
            'service area'             => 'sml_service_area',
            'phone'                    => 'sml_phone',
            'email'                    => 'sml_public_email',
            'website'                  => 'sml_website',
            'after hours'              => 'sml_after_hours',
            'street address'           => 'sml_street_address',
            'city'                     => 'sml_city',
            'state'                    => 'sml_state',
            'zip'                      => 'sml_zip',
            'zip code'                 => 'sml_zip',
            'video'                    => 'sml_video_url',
            'brand color'              => 'sml_brand_color',
            'google review'            => 'sml_google_review_url',
            'facebook'                 => 'sml_facebook_url',
            'instagram'                => 'sml_instagram',
            'linkedin'                 => 'sml_linkedin_url',
            'promotions'               => 'sml_promotions',
            'coupon'                   => 'sml_coupon_code',
            'business hours'           => '_hours_block',
            'logo'                     => 'sml_logo_raw',
            'gallery'                  => 'sml_gallery_raw',
            'map embed'                => 'sml_map_embed',
            'billing'                  => 'sml_billing_preference',
            'analytics consent'        => 'sml_analytics_consent',
            'photo analytics'          => 'sml_photo_analytics_consent',
            'payment authorization'    => 'sml_payment_authorization',
            'terms'                    => 'sml_terms_accepted',
            'hours note'               => 'sml_hours_note',
        ];

        foreach ( $map as $keyword => $key ) {
            if ( strpos( $h, $keyword ) !== false ) {
                return in_array( $key, $targets, true ) ? $key : '';
            }
        }
        return '';
    }

    /** Ajax: reset saved field map. */
    public function ajax_reset_map() {
        check_ajax_referer( self::NONCE_FIELD );
        delete_option( self::OPTION_MAP );
        delete_option( self::OPTION_UMAP );
        wp_send_json_success();
    }

    /**
     * Auto-suggest which CSV column to use for a WP user field.
     * Checks header names for keyword matches.
     */
    private function auto_suggest_user_col( string $field, array $headers ): string {
        $keywords = [
            'email'             => [ 'email', 'e-mail' ],
            'first_name'        => [ 'first name', 'first' ],
            'last_name'         => [ 'last name', 'last', 'surname' ],
            'display_name'      => [ 'business name', 'full name', 'display name', 'name' ],
            'user_login'        => [ 'username', 'user name', 'login' ],
            'phone'             => [ 'phone', 'telephone', 'mobile' ],
            'billing_address_1' => [ 'street address', 'address line 1', 'address 1', 'address' ],
            'billing_address_2' => [ 'address line 2', 'address 2', 'suite', 'apt' ],
            'billing_city'      => [ 'city', 'town' ],
            'billing_state'     => [ 'state', 'province', 'region' ],
            'billing_postcode'  => [ 'zip', 'postcode', 'zip code', 'postal', 'postal code' ],
            'billing_country'   => [ 'country' ],
        ];
        $kws = $keywords[ $field ] ?? [];
        foreach ( $headers as $h ) {
            $hl = strtolower( trim( $h ) );
            foreach ( $kws as $kw ) {
                if ( strpos( $hl, $kw ) !== false ) return $h;
            }
        }
        return '';
    }

    private function error( string $msg ): void {
        echo '<div class="notice notice-error"><p>' . esc_html( $msg ) . '</p></div>';
    }
}
