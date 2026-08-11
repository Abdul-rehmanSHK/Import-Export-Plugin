<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class GF_ACF_Map_Mapper {

    // ── Form ─────────────────────────────────────
    const FORM_ID = 1;

    // ── GF Field IDs (Form #1) ───────────────────
    const F_BUSINESS_NAME   = '1';
    const F_CATEGORY        = '3';
    const F_DESCRIPTION     = '4';
    const F_TAGLINE         = '5';
    const F_YEARS           = '6';
    const F_LICENSES        = '10';
    const F_LISTING_TYPE    = '9';   // "Free Plan" | "Plus plan"
    const F_STREET          = '13.1';
    const F_CITY            = '13.3';
    const F_STATE           = '13.4';
    const F_ZIP             = '13.5';
    const F_SERVICE_AREA    = '14';
    const F_PHONE           = '15';
    const F_EMAIL           = '16';
    const F_WEBSITE         = '17';
    const F_AFTER_HOURS     = '19';
    const F_HOURS_NOTE      = '48';
    const F_MAP_EMBED       = '49';
    const F_LOGO            = '20';
    const F_GALLERY_FREE    = '21';
    const F_GALLERY_PLUS    = '22';
    const F_VIDEO           = '23';
    const F_BRAND_COLOR     = '24';
    const F_MAIN_SERVICE    = '29';
    const F_ADD_SERVICES    = '31';
    const F_SERVICE_SUMMARY = '32';
    const F_GOOGLE_REVIEW   = '34';
    const F_FACEBOOK        = '35';
    const F_LINKEDIN        = '37';
    const F_INSTAGRAM       = '36';
    const F_PROMOTIONS      = '39';
    const F_ANALYTICS       = '40.1';
    const F_PHOTO_ANALYTICS = '41.1';
    const F_COUPON          = '43';
    const F_BILLING_PREF    = '45';
    const F_PAYMENT_AUTH    = '46.1';
    const F_TERMS           = '47.1';

    // ── Business Hours GF Field IDs ──────────────
    // GF time fields return combined "HH:MM am/pm" string; status radio: "Closed" | "By Appointment"
    // Mapper normalises status → 'closed' | 'appointment' before writing to ACF
    const F_MON_START  = '58';
    const F_MON_END    = '52';
    const F_MON_STATUS = '59';

    const F_TUE_START  = '60';
    const F_TUE_END    = '61';
    const F_TUE_STATUS = '62';

    const F_WED_START  = '63';
    const F_WED_END    = '64';
    const F_WED_STATUS = '65';

    const F_THU_START  = '66';
    const F_THU_END    = '67';
    const F_THU_STATUS = '68';

    const F_FRI_START  = '69';
    const F_FRI_END    = '70';
    const F_FRI_STATUS = '71';

    const F_SAT_START  = '72';
    const F_SAT_END    = '73';
    const F_SAT_STATUS = '74';

    const F_SUN_START  = '75';
    const F_SUN_END    = '76';
    const F_SUN_STATUS = '77';

    // ── WooCommerce IDs ──────────────────────────
    const PRODUCT_PLUS_ID  = 528;
    const VAR_PLUS_MONTHLY = 529;
    const VAR_PLUS_ANNUAL  = 530;

    // ── Membership plan slugs ────────────────────
    const PLAN_FREE    = 'free-listing-membership';
    const PLAN_PLUS    = 'plus-listing-membership';
    const PLAN_PREMIUM = 'premium-listing-membership';

    // US state full name → 2-letter abbreviation
    private static $state_map = [
        'Alabama' => 'AL', 'Alaska' => 'AK', 'Arizona' => 'AZ', 'Arkansas' => 'AR',
        'California' => 'CA', 'Colorado' => 'CO', 'Connecticut' => 'CT', 'Delaware' => 'DE',
        'Florida' => 'FL', 'Georgia' => 'GA', 'Hawaii' => 'HI', 'Idaho' => 'ID',
        'Illinois' => 'IL', 'Indiana' => 'IN', 'Iowa' => 'IA', 'Kansas' => 'KS',
        'Kentucky' => 'KY', 'Louisiana' => 'LA', 'Maine' => 'ME', 'Maryland' => 'MD',
        'Massachusetts' => 'MA', 'Michigan' => 'MI', 'Minnesota' => 'MN', 'Mississippi' => 'MS',
        'Missouri' => 'MO', 'Montana' => 'MT', 'Nebraska' => 'NE', 'Nevada' => 'NV',
        'New Hampshire' => 'NH', 'New Jersey' => 'NJ', 'New Mexico' => 'NM', 'New York' => 'NY',
        'North Carolina' => 'NC', 'North Dakota' => 'ND', 'Ohio' => 'OH', 'Oklahoma' => 'OK',
        'Oregon' => 'OR', 'Pennsylvania' => 'PA', 'Rhode Island' => 'RI', 'South Carolina' => 'SC',
        'South Dakota' => 'SD', 'Tennessee' => 'TN', 'Texas' => 'TX', 'Utah' => 'UT',
        'Vermont' => 'VT', 'Virginia' => 'VA', 'Washington' => 'WA', 'West Virginia' => 'WV',
        'Wisconsin' => 'WI', 'Wyoming' => 'WY', 'District of Columbia' => 'DC',
    ];

    // ═══════════════════════════════════════════════
    //  BOOT
    // ═══════════════════════════════════════════════

    public function __construct() {
        // Form submission
        add_action( 'gform_after_submission_' . self::FORM_ID, [ $this, 'handle_submission' ], 10, 2 );

        // Plus — triggered after checkout payment; creates listing + emails credentials
        // WC Memberships handles membership grant automatically on purchase
        add_action( 'woocommerce_payment_complete',             [ $this, 'handle_plus_order_paid' ] );
        add_action( 'woocommerce_order_status_completed',       [ $this, 'handle_plus_order_paid' ] );
        add_action( 'woocommerce_order_status_processing',      [ $this, 'handle_plus_order_paid' ] );

        // Save the session transient key into order meta during checkout — before
        // any payment hook fires. Fallback for when billing email differs from GF email.
        add_action( 'woocommerce_checkout_order_processed', [ $this, 'save_transient_key_to_order' ], 10, 3 );

        // Admin: Pending tab on Users list
        add_filter( 'views_users',   [ $this, 'pending_users_tab' ] );
        add_action( 'pre_get_users', [ $this, 'filter_pending_users' ] );

        // Admin: Approve action on Users list row
        add_filter( 'user_row_actions', [ $this, 'add_approve_user_action' ], 10, 2 );
        add_action( 'admin_post_sml_approve_user', [ $this, 'handle_approve_user_action' ] );

        add_action( 'admin_notices', [ $this, 'approval_notice' ] );
    }

    // ═══════════════════════════════════════════════
    //  1. FORM SUBMISSION ENTRY POINT
    // ═══════════════════════════════════════════════

    public function handle_submission( $entry, $form ) {
        $listing_type = rgar( $entry, self::F_LISTING_TYPE );
        $email        = sanitize_email( rgar( $entry, self::F_EMAIL ) );
        $biz_name     = sanitize_text_field( rgar( $entry, self::F_BUSINESS_NAME ) );

        if ( ! is_email( $email ) ) return;

        if ( stripos( $listing_type, 'plus' ) !== false ) {
            // PLUS: go straight to checkout — no pre-login, no user creation here.
            // WC creates / links the account during checkout.
            // WC Memberships grants the Plus membership automatically on purchase.
            // Our code creates the listing + sends credentials after payment.
            $this->process_plus( $entry, $email );
        } else {
            // FREE: create user now, store entry, wait for admin approval
            [ $user_id, $temp_pass ] = $this->get_or_create_user( $email, $biz_name );
            if ( ! $user_id ) return;
            $this->process_free( $entry, $user_id, $temp_pass );
        }
    }

    // ═══════════════════════════════════════════════
    //  2A. FREE — on form submit
    //      Create user + store entry. NO listing post created yet.
    //      Post is created only after admin approves the user.
    // ═══════════════════════════════════════════════

    private function process_free( $entry, $user_id, $temp_pass ) {
        // Store everything needed to create the listing at approval time
        update_user_meta( $user_id, '_sml_pending_entry',    $entry );
        update_user_meta( $user_id, '_sml_pending_approval', 1 );

        if ( $temp_pass ) {
            update_user_meta( $user_id, '_sml_temp_password', $temp_pass );
        }

        // Create membership in pending state
        $this->grant_membership( $user_id, self::PLAN_FREE, 'pending' );

        // Email admin to review
        $this->notify_admin_pending( $user_id, $entry );

        // Email user to confirm receipt and set expectations
        $this->send_pending_approval_email( $user_id, $entry );

        // Show pending message instead of redirect — priority 20 overrides GF's built-in confirmation
        add_filter( 'gform_confirmation_' . self::FORM_ID, static function() {
            return '<div style="padding:24px 28px;background:#f0fdf4;border:1px solid #bbf7d0;border-radius:8px;font-family:sans-serif;">'
                 . '<h3 style="margin:0 0 10px;color:#166534;font-size:18px;">Thank you! Your listing has been submitted.</h3>'
                 . '<p style="margin:0;color:#15803d;font-size:15px;">Your listing is <strong>pending review</strong> by our team. '
                 . 'You will receive an email with your login details once approved.</p>'
                 . '</div>';
        }, 20 );
    }

    // ═══════════════════════════════════════════════
    //  2B. PLUS — Step 1: on form submit
    //      Store entry keyed by email, add product to cart,
    //      redirect to WC checkout. No user creation here —
    //      WC handles account creation during checkout.
    // ═══════════════════════════════════════════════

    private function process_plus( $entry, $email ) {
        // Field 45 values: "Monthly" | "Annual"
        $billing      = rgar( $entry, self::F_BILLING_PREF );
        $variation_id = ( strtolower( $billing ) === 'annual' )
            ? self::VAR_PLUS_ANNUAL   // 530
            : self::VAR_PLUS_MONTHLY; // 529

        // Store entry keyed by email — retrieved in handle_plus_order_paid() via billing email
        $transient_key = 'sml_plus_' . md5( strtolower( $email ) );
        set_transient( $transient_key, [ 'entry' => $entry, 'email' => $email ], DAY_IN_SECONDS );

        // If this email already has a WP account, log them in silently so WC checkout
        // doesn't throw "An account already exists" when they fill in their email.
        $existing = get_user_by( 'email', $email );
        if ( $existing ) {
            wp_set_auth_cookie( $existing->ID, true );
        }

        // GF fires inside an AJAX request — WC session may not have been started yet.
        // Start it so the cart cookie is written before we redirect.
        if ( function_exists( 'WC' ) && WC()->session && ! WC()->session->has_session() ) {
            WC()->session->set_customer_session_cookie( true );
        }

        // Also persist the transient key in the WC session so save_transient_key_to_order()
        // can write it into order meta during checkout — handles email-mismatch cases.
        if ( function_exists( 'WC' ) && WC()->session ) {
            WC()->session->set( 'sml_plus_transient_key', $transient_key );
        }

        // Primary: add the correct variation to cart server-side, then send user straight
        // to the checkout URL (never shows the cart page).
        $checkout_url = wc_get_checkout_url();
        $added        = false;

        if ( function_exists( 'WC' ) && WC()->cart ) {
            WC()->cart->empty_cart();
            $added = (bool) WC()->cart->add_to_cart( self::PRODUCT_PLUS_ID, 1, $variation_id );
        }

        // Fallback: if cart API wasn't available, send the add-to-cart param on the checkout
        // URL. WC will add the product when the page loads and keep the user on checkout.
        $redirect_url = $added
            ? $checkout_url
            : add_query_arg(
                [
                    'add-to-cart'  => self::PRODUCT_PLUS_ID,
                    'quantity'     => 1,
                    'variation_id' => $variation_id,
                ],
                $checkout_url
            );

        // Priority 20 — overrides GF's own built-in confirmation (priority 10)
        add_filter( 'gform_confirmation_' . self::FORM_ID, static function() use ( $redirect_url ) {
            return [ 'redirect' => $redirect_url ];
        }, 20 );
    }

    // ═══════════════════════════════════════════════
    //  2B. PLUS — Step 2: after payment confirmed
    //      Looks up the form entry stored at submission time (keyed by
    //      billing email), creates the listing post, and emails the user
    //      a password-reset link so they can log in to their dashboard.
    //      WC Memberships grants the Plus membership automatically —
    //      no manual grant needed here.
    // ═══════════════════════════════════════════════

    public function handle_plus_order_paid( $order_id ) {
        $order = wc_get_order( $order_id );
        if ( ! $order ) return;

        // Only act on orders containing the Plus product
        $is_plus = false;
        foreach ( $order->get_items() as $item ) {
            if ( (int) $item->get_product_id() === self::PRODUCT_PLUS_ID
                || in_array( (int) $item->get_variation_id(), [ self::VAR_PLUS_MONTHLY, self::VAR_PLUS_ANNUAL ], true ) ) {
                $is_plus = true;
                break;
            }
        }
        if ( ! $is_plus ) return;

        // Two-step transient lookup: (1) by billing email, (2) by key stored in order meta
        // — handles the case where checkout email differs from GF form email.
        $billing_email   = strtolower( trim( $order->get_billing_email() ) );
        $transient_key   = 'sml_plus_' . md5( $billing_email );
        $data            = get_transient( $transient_key );

        if ( ! $data ) {
            // Fallback: key was stored in order meta by save_transient_key_to_order()
            $stored_key = get_post_meta( $order_id, '_sml_plus_transient_key', true );
            if ( $stored_key ) {
                $transient_key = $stored_key;
                $data          = get_transient( $transient_key );
            }
        }

        if ( ! $data ) return; // Not from our form, or already processed

        // Guard against double execution (multiple hooks can fire for same order)
        if ( get_post_meta( $order_id, '_sml_listing_created', true ) ) return;
        update_post_meta( $order_id, '_sml_listing_created', '1' );

        // Delete immediately — prevents re-processing if email is reused
        delete_transient( $transient_key );

        $entry   = $data['entry'];
        $user_id = (int) $order->get_user_id();

        // Fallback: if WC ran as guest checkout, create the WP user now
        $temp_pass = '';
        if ( ! $user_id ) {
            $biz_name = sanitize_text_field( rgar( $entry, self::F_BUSINESS_NAME ) );
            [ $user_id, $temp_pass ] = $this->get_or_create_user( $billing_email, $biz_name );
        }
        if ( ! $user_id ) return;

        // Create the listing post — published immediately, no admin approval for Plus
        $post_id = $this->create_listing_post( $entry, $user_id, 'publish' );
        if ( $post_id ) {
            $this->save_listing_meta( $post_id, $entry, 'plus', $user_id, $order_id );
            $this->map_acf_fields( $entry, $post_id );
        }

        // Email user their listing confirmation with username + credentials
        $this->send_listing_live_email( $user_id, $temp_pass ?: '' );
    }

    // ═══════════════════════════════════════════════
    //  2C. PLUS — Bridge: save transient key to order meta
    //      Fires on woocommerce_checkout_order_processed (before payment),
    //      so even if the billing email differs from the GF form email,
    //      handle_plus_order_paid() can find the right transient via order meta.
    // ═══════════════════════════════════════════════

    public function save_transient_key_to_order( $order_id, $posted_data, $order ) {
        if ( ! function_exists( 'WC' ) || ! WC()->session ) return;

        $transient_key = WC()->session->get( 'sml_plus_transient_key' );
        if ( $transient_key ) {
            update_post_meta( $order_id, '_sml_plus_transient_key', sanitize_text_field( $transient_key ) );
            // Clear session so it doesn't linger for subsequent orders.
            WC()->session->set( 'sml_plus_transient_key', null );
        }
    }

    // ═══════════════════════════════════════════════
    //  3. ADMIN: USERS LIST — Pending tab
    // ═══════════════════════════════════════════════

    public function pending_users_tab( $views ) {
        $count = count( get_users( [
            'meta_key'   => '_sml_pending_approval',
            'meta_value' => '1',
            'fields'     => 'ID',
        ] ) );

        if ( $count > 0 ) {
            $url     = admin_url( 'users.php?sml_status=pending' );
            $current = ( ( $_GET['sml_status'] ?? '' ) === 'pending' ) ? ' class="current" aria-current="page"' : '';
            $views['sml_pending'] = '<a href="' . esc_url( $url ) . '"' . $current . '>'
                                  . 'Pending Approval <span class="count">(' . $count . ')</span></a>';
        }

        return $views;
    }

    public function filter_pending_users( $query ) {
        if ( ! is_admin() || ! function_exists( 'get_current_screen' ) ) return;
        if ( ( $_GET['sml_status'] ?? '' ) !== 'pending' ) return;

        $query->set( 'meta_key',   '_sml_pending_approval' );
        $query->set( 'meta_value', '1' );
    }

    // ═══════════════════════════════════════════════
    //  4. ADMIN: USERS LIST — Approve row action
    // ═══════════════════════════════════════════════

    public function add_approve_user_action( $actions, $user_object ) {
        if ( ! get_user_meta( $user_object->ID, '_sml_pending_approval', true ) ) {
            return $actions;
        }

        $url = wp_nonce_url(
            admin_url( 'admin-post.php?action=sml_approve_user&user_id=' . $user_object->ID ),
            'sml_approve_user_' . $user_object->ID
        );
        $actions['sml_approve'] = '<a href="' . esc_url( $url ) . '" style="color:#00a32a;font-weight:600;">&#10003; Approve Listing</a>';

        return $actions;
    }

    public function handle_approve_user_action() {
        $user_id = (int) ( $_GET['user_id'] ?? 0 );

        if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Unauthorized.' );
        if ( ! wp_verify_nonce( $_GET['_wpnonce'] ?? '', 'sml_approve_user_' . $user_id ) ) wp_die( 'Invalid nonce.' );

        $entry = get_user_meta( $user_id, '_sml_pending_entry', true );
        if ( ! $entry || ! is_array( $entry ) ) wp_die( 'Pending entry not found.' );

        // Now create the listing post as published
        $post_id = $this->create_listing_post( $entry, $user_id, 'publish' );
        if ( $post_id ) {
            $this->save_listing_meta( $post_id, $entry, 'free', $user_id );
            $this->map_acf_fields( $entry, $post_id );
        }

        // Activate membership
        $this->activate_membership( $user_id, self::PLAN_FREE );

        // Send credentials — first and only email the free user receives
        $temp_pass = get_user_meta( $user_id, '_sml_temp_password', true );
        $this->send_credentials_email( $user_id, $temp_pass ?: '' );

        // Clean up pending flags
        delete_user_meta( $user_id, '_sml_temp_password' );
        delete_user_meta( $user_id, '_sml_pending_approval' );
        delete_user_meta( $user_id, '_sml_pending_entry' );

        wp_safe_redirect( admin_url( 'users.php?sml_status=pending&sml_approved=1' ) );
        exit;
    }

    public function approval_notice() {
        if ( isset( $_GET['sml_approved'] ) && $_GET['sml_approved'] === '1' ) {
            echo '<div class="notice notice-success is-dismissible"><p>'
               . '<strong>Listing approved.</strong> The member has been notified by email with their login details.'
               . '</p></div>';
        }
    }

    // ═══════════════════════════════════════════════
    //  HELPERS — User
    // ═══════════════════════════════════════════════

    private function get_or_create_user( $email, $display_name ) {
        $existing = get_user_by( 'email', $email );
        if ( $existing ) {
            return [ (int) $existing->ID, null ];
        }

        $base     = strtolower( preg_replace( '/[^a-z0-9]/i', '', strstr( $email, '@', true ) ) );
        $username = $base ?: 'member';
        $i        = 1;
        while ( username_exists( $username ) ) {
            $username = $base . $i++;
        }

        $password = wp_generate_password( 8, false );

        $user_id = wp_insert_user( [
            'user_login'   => $username,
            'user_email'   => $email,
            'user_pass'    => $password,
            'display_name' => $display_name ?: $username,
            'first_name'   => $display_name,
            'role'         => 'member',
        ] );

        if ( is_wp_error( $user_id ) ) return [ 0, null ];

        return [ (int) $user_id, $password ];
    }

    // ═══════════════════════════════════════════════
    //  HELPERS — Listing Post
    // ═══════════════════════════════════════════════

    private function create_listing_post( $entry, $user_id, $post_status ) {
        $title   = sanitize_text_field( rgar( $entry, self::F_BUSINESS_NAME ) );
        $title   = $title ?: 'Listing #' . $entry['id'];

        $post_id = wp_insert_post( [
            'post_type'   => 'sml_listing',
            'post_title'  => $title,
            'post_status' => $post_status,
            'post_author' => $user_id ?: 1,
        ] );

        return is_wp_error( $post_id ) ? 0 : (int) $post_id;
    }

    private function save_listing_meta( $post_id, $entry, $plan_type, $user_id, $subscription_id = 0 ) {
        update_post_meta( $post_id, 'sml_listing_type',    $plan_type );
        update_post_meta( $post_id, 'sml_listing_status',  'approved' );
        update_post_meta( $post_id, 'sml_wc_user_id',     $user_id );
        update_post_meta( $post_id, 'sml_gf_entry_id',    $entry['id'] );
        update_post_meta( $post_id, 'sml_submission_date', current_time( 'mysql' ) );

        // Plus listings are auto-verified on purchase
        if ( $plan_type === 'plus' ) {
            update_post_meta( $post_id, 'sml_verified_badge', '1' );
            if ( function_exists( 'update_field' ) ) {
                update_field( 'sml_verified_badge', 1, $post_id );
            }
        }

        if ( $subscription_id ) {
            update_post_meta( $post_id, 'sml_wc_subscription_id', $subscription_id );
        }
    }

    // ═══════════════════════════════════════════════
    //  HELPERS — ACF Field Mapping
    // ═══════════════════════════════════════════════

    private function map_acf_fields( $entry, $post_id ) {
        if ( ! function_exists( 'update_field' ) ) return;

        $scalar = [
            'sml_business_name'     => self::F_BUSINESS_NAME,
            'sml_description'       => self::F_DESCRIPTION,
            'sml_tagline'           => self::F_TAGLINE,
            'sml_years_in_business' => self::F_YEARS,
            'sml_licenses'          => self::F_LICENSES,
            'sml_street_address'    => self::F_STREET,
            'sml_city'              => self::F_CITY,
            'sml_zip'               => self::F_ZIP,
            'sml_service_area'      => self::F_SERVICE_AREA,
            'sml_phone'             => self::F_PHONE,
            'sml_public_email'      => self::F_EMAIL,
            'sml_website'           => self::F_WEBSITE,
            'sml_after_hours'       => self::F_AFTER_HOURS,
            'sml_hours_note'        => self::F_HOURS_NOTE,
            'sml_video_url'         => self::F_VIDEO,
            'sml_brand_color'       => self::F_BRAND_COLOR,
            'sml_main_service'      => self::F_MAIN_SERVICE,
            'sml_service_summary'   => self::F_SERVICE_SUMMARY,
            'sml_google_review_url' => self::F_GOOGLE_REVIEW,
            'sml_facebook_url'      => self::F_FACEBOOK,
            'sml_linkedin_url'      => self::F_LINKEDIN,
            'sml_instagram'         => self::F_INSTAGRAM,
            'sml_promotions'        => self::F_PROMOTIONS,
            'sml_coupon_code'       => self::F_COUPON,
        ];

        foreach ( $scalar as $acf_name => $gf_id ) {
            $value = rgar( $entry, $gf_id );
            if ( $value !== '' && $value !== null ) {
                update_field( $acf_name, sanitize_textarea_field( $value ), $post_id );
            }
        }

        // State — GF returns full name ("Idaho"); ACF select uses abbreviation key ("ID")
        $state_raw = rgar( $entry, self::F_STATE );
        if ( $state_raw ) {
            $state_val = self::$state_map[ $state_raw ] ?? $state_raw;
            update_field( 'sml_state', $state_val, $post_id );
        }

        // Listing type → ACF choice key
        $raw_type = strtolower( rgar( $entry, self::F_LISTING_TYPE ) );
        update_field( 'sml_listing_type', strpos( $raw_type, 'plus' ) !== false ? 'plus' : 'free', $post_id );

        // Billing preference
        $billing = rgar( $entry, self::F_BILLING_PREF );
        if ( $billing ) {
            update_field( 'sml_billing_preference', strtolower( $billing ), $post_id );
        }

        // Map embed
        $map_raw = rgar( $entry, self::F_MAP_EMBED );
        if ( $map_raw ) {
            update_field( 'sml_map_lat', sanitize_text_field( $map_raw ), $post_id );
        }

        // Checkboxes → true_false
        update_field( 'sml_analytics_consent', ! empty( rgar( $entry, self::F_ANALYTICS ) )      ? 1 : 0, $post_id );
        update_field( 'sml_photo_analytics',   ! empty( rgar( $entry, self::F_PHOTO_ANALYTICS ) ) ? 1 : 0, $post_id );
        update_field( 'sml_payment_auth',      ! empty( rgar( $entry, self::F_PAYMENT_AUTH ) )    ? 1 : 0, $post_id );
        update_field( 'sml_terms_agreed',      ! empty( rgar( $entry, self::F_TERMS ) )           ? 1 : 0, $post_id );

        // Additional services — comma-separated → ACF repeater
        $services_raw = rgar( $entry, self::F_ADD_SERVICES );
        if ( $services_raw ) {
            $items = array_filter( array_map( 'trim', explode( ',', $services_raw ) ) );
            $rows  = [];
            foreach ( $items as $item ) {
                $rows[] = [ 'service_name' => sanitize_text_field( $item ), 'service_desc' => '' ];
            }
            if ( $rows ) update_field( 'sml_additional_services', $rows, $post_id );
        }

        // Category — GF taxonomy-populated multi-select.
        // GF can return term IDs, slugs, or names depending on how choices are built.
        // Handles all three formats. Assigns ALL selected terms to the taxonomy so they
        // also appear and are editable in the post-type category panel.
        $cat_raw = rgar( $entry, self::F_CATEGORY );
        if ( $cat_raw ) {
            // GF multi-select stores ", "-separated values; also handle plain ","
            $cat_values   = array_filter( array_map( 'trim', explode( ',', (string) $cat_raw ) ) );
            $term_ids     = [];
            $primary_name = '';

            foreach ( $cat_values as $val ) {
                $term = null;

                if ( is_numeric( $val ) ) {
                    // Value is a term ID
                    $term = get_term_by( 'id', (int) $val, 'sml_category' );
                }

                if ( ! $term || is_wp_error( $term ) ) {
                    // Try slug (GF taxonomy field often stores slug as value)
                    $term = get_term_by( 'slug', sanitize_title( $val ), 'sml_category' );
                }

                if ( ! $term || is_wp_error( $term ) ) {
                    // Fall back to name match
                    $term = get_term_by( 'name', $val, 'sml_category' );
                }

                if ( $term && ! is_wp_error( $term ) ) {
                    $term_ids[] = $term->term_id;
                    if ( ! $primary_name ) $primary_name = $term->name;
                }
            }

            if ( $term_ids ) {
                // Assign taxonomy terms to the post — makes them visible/editable in the post panel
                wp_set_post_terms( $post_id, $term_ids, 'sml_category', false );

                // Write term IDs to the ACF taxonomy field so the panel selection stays in sync
                update_field( 'sml_category', $term_ids, $post_id );

                // Store the first selected category name in the plain-text display field
                update_field( 'sml_primary_category', $primary_name, $post_id );
            }
        }

        // Logo → attachment ID (GF stores file URL; import into media library if needed)
        // Also written to sml_cover_image (Hero & Banner tab) as the banner left image.
        $logo_raw = rgar( $entry, self::F_LOGO );
        if ( $logo_raw ) {
            $logo_urls = $this->parse_gf_file_urls( $logo_raw );
            $att_id    = $logo_urls ? $this->url_to_attachment_id( $logo_urls[0] ) : 0;
            if ( $att_id ) {
                update_field( 'sml_logo',         $att_id, $post_id ); // Media & Branding tab
                update_field( 'sml_cover_image',  $att_id, $post_id ); // Hero & Banner tab (banner left image)
                set_post_thumbnail( $post_id, $att_id );                // WP featured image
            }
        }

        // Gallery (GF multi-file returns JSON array in newer versions, comma-separated in older)
        $gallery_raw = rgar( $entry, self::F_GALLERY_FREE ) ?: rgar( $entry, self::F_GALLERY_PLUS );
        if ( $gallery_raw ) {
            $urls = $this->parse_gf_file_urls( $gallery_raw );
            $ids  = [];
            foreach ( $urls as $url ) {
                $id = $this->url_to_attachment_id( $url );
                if ( $id ) $ids[] = $id;
            }
            if ( $ids ) update_field( 'sml_gallery', $ids, $post_id );
        }

        // Business Hours — per-day ACF Group fields.
        // chk = GF checkbox field ID that controls whether the day is open.
        // Only save hours data when the day checkbox is ticked in the submission.
        $hours_map = [
            'monday'    => [ 'chk' => '78.1', 'start' => self::F_MON_START, 'end' => self::F_MON_END, 'status' => self::F_MON_STATUS, 'start_key' => 'monday_start_time',    'end_key' => 'monday_end_time',    'status_key' => 'monday_closed_or_appointment' ],
            'tuesday'   => [ 'chk' => '79.1', 'start' => self::F_TUE_START, 'end' => self::F_TUE_END, 'status' => self::F_TUE_STATUS, 'start_key' => 'tuesday_start_time',   'end_key' => 'tuesday_end_time',   'status_key' => 'tuesday_closed_or_appointment' ],
            'wednesday' => [ 'chk' => '85.1', 'start' => self::F_WED_START, 'end' => self::F_WED_END, 'status' => self::F_WED_STATUS, 'start_key' => 'wednesday_start_time', 'end_key' => 'wednesday_end_time', 'status_key' => 'wednesday_closed_or_appointment' ],
            'thursday'  => [ 'chk' => '80.1', 'start' => self::F_THU_START, 'end' => self::F_THU_END, 'status' => self::F_THU_STATUS, 'start_key' => 'thursday_start_time',  'end_key' => 'thursday_end_time',  'status_key' => 'thursday_closed_or_appointment' ],
            'friday'    => [ 'chk' => '82.1', 'start' => self::F_FRI_START, 'end' => self::F_FRI_END, 'status' => self::F_FRI_STATUS, 'start_key' => 'friday_start_time',    'end_key' => 'friday_end_time',    'status_key' => 'friday_closed_or_appointment' ],
            'saturday'  => [ 'chk' => '84.1', 'start' => self::F_SAT_START, 'end' => self::F_SAT_END, 'status' => self::F_SAT_STATUS, 'start_key' => 'saturday_start_time',  'end_key' => 'saturday_end_time',  'status_key' => 'saturday_closed_or_appointment' ],
            'sunday'    => [ 'chk' => '83.1', 'start' => self::F_SUN_START, 'end' => self::F_SUN_END, 'status' => self::F_SUN_STATUS, 'start_key' => 'sunday_start_time',    'end_key' => 'sunday_end_time',    'status_key' => 'sunday_closed_or_appointment' ],
        ];

        foreach ( $hours_map as $day_field => $cfg ) {
            // Skip the day entirely if its checkbox was not ticked
            if ( empty( rgar( $entry, $cfg['chk'] ) ) ) continue;

            $group_data = [];

            if ( $cfg['start'] !== '' ) {
                $v = sanitize_text_field( rgar( $entry, $cfg['start'] ) );
                if ( $v !== '' ) $group_data[ $cfg['start_key'] ] = $v;
            }
            if ( $cfg['end'] !== '' ) {
                $v = sanitize_text_field( rgar( $entry, $cfg['end'] ) );
                if ( $v !== '' ) $group_data[ $cfg['end_key'] ] = $v;
            }
            if ( $cfg['status'] !== '' ) {
                $raw_status = strtolower( sanitize_text_field( rgar( $entry, $cfg['status'] ) ) );
                if ( strpos( $raw_status, 'appointment' ) !== false ) {
                    $raw_status = 'appointment';
                } elseif ( $raw_status !== '' ) {
                    $raw_status = 'closed';
                }
                // Only add status when non-empty so unchecked days stay clean
                if ( $raw_status !== '' ) {
                    $group_data[ $cfg['status_key'] ] = $raw_status;
                }
            }

            if ( ! empty( $group_data ) ) {
                update_field( $day_field, $group_data, $post_id );
            }
        }
    }

    private function url_to_attachment_id( $url ) {
        global $wpdb;

        $url = esc_url_raw( trim( $url ) );
        if ( ! $url ) return 0;

        // Already in media library by guid
        $id = $wpdb->get_var( $wpdb->prepare(
            "SELECT ID FROM {$wpdb->posts} WHERE guid = %s AND post_type = 'attachment' LIMIT 1",
            $url
        ) );
        if ( $id ) return (int) $id;

        // Also check by _wp_attached_file meta (more reliable)
        $upload_dir = wp_upload_dir();
        $relative   = ltrim( str_replace( $upload_dir['baseurl'], '', $url ), '/' );
        if ( $relative ) {
            $id = $wpdb->get_var( $wpdb->prepare(
                "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND meta_value = %s LIMIT 1",
                $relative
            ) );
            if ( $id ) return (int) $id;
        }

        // File is a GF upload not yet in the media library — import it
        $file_path = str_replace( $upload_dir['baseurl'], $upload_dir['basedir'], $url );
        if ( ! file_exists( $file_path ) ) return 0;

        $filetype = wp_check_filetype( basename( $file_path ) );
        if ( ! $filetype['type'] ) return 0;

        $att_id = wp_insert_attachment( [
            'guid'           => $url,
            'post_mime_type' => $filetype['type'],
            'post_title'     => sanitize_file_name( pathinfo( $file_path, PATHINFO_FILENAME ) ),
            'post_content'   => '',
            'post_status'    => 'inherit',
        ], $file_path );

        if ( is_wp_error( $att_id ) ) return 0;

        require_once ABSPATH . 'wp-admin/includes/image.php';
        wp_update_attachment_metadata( $att_id, wp_generate_attachment_metadata( $att_id, $file_path ) );

        return (int) $att_id;
    }

    // GF multi-file fields return JSON array in GF 2.x or comma-separated in older versions
    private function parse_gf_file_urls( $raw ) {
        $raw = trim( $raw );
        if ( ! $raw ) return [];

        if ( $raw[0] === '[' ) {
            $decoded = json_decode( $raw, true );
            if ( is_array( $decoded ) ) {
                return array_values( array_filter( array_map( 'trim', $decoded ) ) );
            }
        }

        return array_values( array_filter( array_map( 'trim', explode( ',', $raw ) ) ) );
    }

    // ═══════════════════════════════════════════════
    //  HELPERS — WC Memberships
    // ═══════════════════════════════════════════════

    private function get_user_plan_membership( $user_id, $plan_id ) {
        if ( ! function_exists( 'wc_memberships_get_user_memberships' ) ) return null;

        $memberships = wc_memberships_get_user_memberships( $user_id );
        foreach ( $memberships as $membership ) {
            if ( (int) $membership->get_plan_id() === (int) $plan_id ) {
                return $membership;
            }
        }
        return null;
    }

    private function grant_membership( $user_id, $plan_slug, $status = 'active' ) {
        if ( ! function_exists( 'wc_memberships_create_user_membership' ) ) return;

        $plan = get_page_by_path( $plan_slug, OBJECT, 'wc_membership_plan' );
        if ( ! $plan ) return;

        $existing = $this->get_user_plan_membership( $user_id, $plan->ID );
        if ( $existing ) {
            if ( $status === 'active' ) $existing->activate_membership();
            return;
        }

        $membership = wc_memberships_create_user_membership( [
            'user_id' => $user_id,
            'plan_id' => $plan->ID,
        ] );

        if ( is_wp_error( $membership ) || ! $membership ) return;

        if ( $status === 'pending' ) {
            $membership->update_status( 'wcm-pending' );
        }
    }

    private function activate_membership( $user_id, $plan_slug ) {
        $plan = get_page_by_path( $plan_slug, OBJECT, 'wc_membership_plan' );
        if ( ! $plan ) return;

        $membership = $this->get_user_plan_membership( $user_id, $plan->ID );
        if ( $membership ) {
            $membership->activate_membership();
        }
    }

    // ═══════════════════════════════════════════════
    //  HELPERS — Emails
    // ═══════════════════════════════════════════════

    // Sent to Plus users after payment.
    // If $temp_pass is provided (new account created by us), includes plain-text password.
    // If empty (WC created the account during checkout), sends a one-time reset link instead.
    private function send_listing_live_email( $user_id, $temp_pass = '' ) {
        $user = get_userdata( $user_id );
        if ( ! $user ) return;

        $site        = get_bloginfo( 'name' );
        $login_url   = home_url( '/my-account/' );
        $admin_email = get_option( 'admin_email' );

        if ( $temp_pass ) {
            // Account created by our code — send plain-text credentials
            $access_line = "Password:  {$temp_pass}\n\n(Please update your password after your first login.)";
        } else {
            // Account created by WooCommerce — WC auto-generates the password (no field at checkout).
            // Send a one-time password-set link so the user can access their account.
            $reset_key = get_password_reset_key( $user );
            if ( ! is_wp_error( $reset_key ) ) {
                $set_pass_url = network_site_url(
                    'wp-login.php?action=rp&key=' . $reset_key . '&login=' . rawurlencode( $user->user_login ),
                    'login'
                );
                $access_line = "Set your password using this link (expires in 24 hours):\n{$set_pass_url}";
            } else {
                $access_line = "Log in to your dashboard at:\n{$login_url}";
            }
        }

        $subject = "Welcome to {$site} — Your Plus Listing is Now Live!";
        $body    = "Hi {$user->display_name},\n\n"
                 . "Your Plus listing is now live on {$site}. "
                 . "Log in to your dashboard to view and manage your listing.\n\n"
                 . "--- Your Account Details ---\n\n"
                 . "Login URL:  {$login_url}\n"
                 . "Username:   {$user->user_login}\n"
                 . "Email:      {$user->user_email}\n\n"
                 . $access_line . "\n\n"
                 . "Questions? Reply to this email and our team will help.\n\n"
                 . "— The {$site} Team\n";

        $headers = [
            'Content-Type: text/plain; charset=UTF-8',
            "From: {$site} <{$admin_email}>",
        ];

        wp_mail( $user->user_email, $subject, $body, $headers );
    }

    // Sent to Free users after admin approval.
    // Includes username + plain-text password (if generated at sign-up)
    // or a password-reset link (if user already had an account).
    private function send_credentials_email( $user_id, $temp_pass ) {
        $user      = get_userdata( $user_id );
        if ( ! $user ) return;

        $site      = get_bloginfo( 'name' );
        $login_url = home_url( '/my-account/' );
        $admin_email = get_option( 'admin_email' );

        if ( $temp_pass ) {
            $access_line = "Password:  {$temp_pass}\n\n(Please update your password after you first log in.)";
        } else {
            // User already existed — generate a one-time password reset link
            $reset_key   = get_password_reset_key( $user );
            $access_line = is_wp_error( $reset_key )
                ? "Log in at: {$login_url}"
                : "Click the link below to set a new password and log in:\n"
                  . network_site_url( 'wp-login.php?action=rp&key=' . $reset_key . '&login=' . rawurlencode( $user->user_login ), 'login' );
        }

        $subject = "Your listing on {$site} has been approved!";
        $body    = "Hi {$user->display_name},\n\n"
                 . "Great news! Your free listing has been reviewed and is now live on {$site}.\n\n"
                 . "--- Your Account Details ---\n\n"
                 . "Login URL:  {$login_url}\n"
                 . "Username:   {$user->user_login}\n"
                 . "Email:      {$user->user_email}\n\n"
                 . $access_line . "\n\n"
                 . "Questions? Reply to this email and our team will help.\n\n"
                 . "— The {$site} Team\n";

        $headers = [
            'Content-Type: text/plain; charset=UTF-8',
            "From: {$site} <{$admin_email}>",
        ];

        wp_mail( $user->user_email, $subject, $body, $headers );
    }

    private function send_pending_approval_email( $user_id, $entry ) {
        $user     = get_userdata( $user_id );
        if ( ! $user ) return;

        $site     = get_bloginfo( 'name' );
        $biz_name = sanitize_text_field( rgar( $entry, self::F_BUSINESS_NAME ) );
        $admin_email = get_option( 'admin_email' );

        $subject = "Your listing on {$site} is pending review";
        $body    = "Hi {$user->display_name},\n\n"
                 . "Thank you for submitting \"{$biz_name}\" to {$site}!\n\n"
                 . "Your listing is currently pending review by our team. "
                 . "We typically review new submissions within 1–2 business days.\n\n"
                 . "Once your listing is approved, you will receive a separate email "
                 . "with your login details so you can manage your listing.\n\n"
                 . "If you have any questions in the meantime, feel free to reply to this email.\n\n"
                 . "— The {$site} Team\n";

        $headers = [
            'Content-Type: text/plain; charset=UTF-8',
            "From: {$site} <{$admin_email}>",
        ];

        wp_mail( $user->user_email, $subject, $body, $headers );
    }

    private function notify_admin_pending( $user_id, $entry ) {
        $admin    = get_option( 'admin_email' );
        $site     = get_bloginfo( 'name' );
        $user     = get_userdata( $user_id );
        $biz_name = sanitize_text_field( rgar( $entry, self::F_BUSINESS_NAME ) );
        $review   = admin_url( 'users.php?sml_status=pending' );

        $subject = "[{$site}] New Free Listing Pending Approval";
        $body    = "A new free listing needs your review:\n\n"
                 . "Business: {$biz_name}\n"
                 . "Email:    {$user->user_email}\n\n"
                 . "Review and approve here:\n{$review}\n\n"
                 . "Click the green '✓ Approve Listing' link next to the user.\n"
                 . "This will create the listing, activate their membership, and email their login details.\n";

        wp_mail( $admin, $subject, $body );
    }
}
