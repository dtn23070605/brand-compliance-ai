<?php
/**
 * Brand Compliance AI — Standalone Product Branding & Comprehensive UI Polish module.
 * Applies consistently across Admin, Checker, Maker, Login, Frontend Home,
 * and Frontend Member Reference Documents (/campaign-reference-documents/).
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'BCAI_UI_Polish', false ) ) {
    final class BCAI_UI_Polish {
        public static function init() {
            add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_admin_fonts' ) );
            add_action( 'login_enqueue_scripts', array( __CLASS__, 'enqueue_login_assets' ) );
            add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_frontend_assets' ) );

            add_action( 'admin_head', array( __CLASS__, 'render_favicon' ) );
            add_action( 'admin_head', array( __CLASS__, 'render_admin_polish_styles' ), 99 );
            add_action( 'wp_head', array( __CLASS__, 'render_favicon' ) );
            add_action( 'wp_head', array( __CLASS__, 'render_frontend_styles' ), 99 );
            add_action( 'login_head', array( __CLASS__, 'render_favicon' ) );
            add_action( 'login_head', array( __CLASS__, 'render_login_styles' ), 99 );

            add_filter( 'login_headerurl', array( __CLASS__, 'login_header_url' ) );
            add_filter( 'login_headertext', array( __CLASS__, 'login_header_text' ) );
            add_filter( 'the_content', array( __CLASS__, 'inject_home_brand_banner' ), 5 );
            add_action( 'wp_footer', array( __CLASS__, 'render_clean_frontend_footer' ), 99 );

            // White-label top admin bar (remove "About WordPress" W-logo menu) & lock non-Admin core screens
            add_action( 'admin_bar_menu', array( __CLASS__, 'cleanup_admin_bar' ), 999 );
            add_action( 'admin_init', array( __CLASS__, 'redirect_non_admin_core_screens' ), 5 );
            add_filter( 'admin_footer_text', array( __CLASS__, 'custom_admin_footer_text' ), 99 );
            add_filter( 'update_footer', array( __CLASS__, 'custom_admin_footer_version' ), 99 );
        }

        public static function cleanup_admin_bar( $wp_admin_bar ) {
            if ( ! is_object( $wp_admin_bar ) ) {
                return;
            }
            // Remove WordPress "W" logo & "About WordPress" dropdown for all roles
            foreach ( array( 'wp-logo', 'about', 'wporg', 'documentation', 'learn', 'support-forums', 'feedback' ) as $node_id ) {
                $wp_admin_bar->remove_node( $node_id );
            }
            // Keep non-Admin (Maker & Checker) top bar strictly focused on Brand Compliance AI
            if ( ! current_user_can( 'manage_options' ) ) {
                foreach ( array( 'comments', 'new-content', 'updates', 'wpseo-menu', 'search', 'customize', 'dashboard' ) as $node_id ) {
                    $wp_admin_bar->remove_node( $node_id );
                }
            }
        }

        public static function redirect_non_admin_core_screens() {
            if ( current_user_can( 'manage_options' ) || wp_doing_ajax() ) {
                return;
            }
            global $pagenow;
            $blocked_core_pages = array(
                'about.php',
                'credits.php',
                'freedoms.php',
                'privacy.php',
                'contribute.php',
                'index.php',
            );
            if ( in_array( (string) $pagenow, $blocked_core_pages, true ) ) {
                wp_safe_redirect( self::get_workspace_home_url() );
                exit;
            }
        }

        public static function custom_admin_footer_text( $text ) {
            if ( self::is_plugin_admin_screen() || ! current_user_can( 'manage_options' ) ) {
                return 'Brand Compliance AI &middot; Enterprise Marketing Governance Platform';
            }
            return $text;
        }

        public static function custom_admin_footer_version( $text ) {
            if ( self::is_plugin_admin_screen() || ! current_user_can( 'manage_options' ) ) {
                return '';
            }
            return $text;
        }

        public static function shield_url() {
            $plugin_file = dirname( __DIR__ ) . '/brand-compliance-ai.php';
            return plugins_url( 'assets/images/bcai-mark.png', $plugin_file );
        }

        public static function full_logo_url() {
            $plugin_file = dirname( __DIR__ ) . '/brand-compliance-ai.php';
            return plugins_url( 'assets/images/bcai-logo-full.png', $plugin_file );
        }

        public static function is_plugin_admin_screen() {
            if ( ! is_admin() || ! function_exists( 'get_current_screen' ) ) {
                return false;
            }
            $screen = get_current_screen();
            if ( ! $screen ) {
                return false;
            }
            $id = (string) $screen->id;
            return strpos( $id, 'bcai-' ) !== false || strpos( $id, 'bcai_dashboard' ) !== false;
        }

        public static function is_member_reference_frontend_page() {
            if ( is_admin() || ! is_singular() ) {
                return false;
            }
            $post = get_post();
            return $post && isset( $post->post_content ) && has_shortcode( $post->post_content, 'bcai_reference_library' );
        }

        public static function get_workspace_home_url() {
            if ( ! is_user_logged_in() ) {
                return wp_login_url();
            }
            if ( current_user_can( 'manage_options' ) ) {
                return admin_url( 'admin.php?page=bcai-dashboard' );
            }
            $role = self::get_current_user_role_label();
            if ( 'Checker' === $role ) {
                return admin_url( 'admin.php?page=bcai-assessment' );
            }
            return admin_url( 'admin.php?page=bcai-assets' );
        }

        public static function enqueue_admin_fonts() {
            if ( ! self::is_plugin_admin_screen() ) {
                return;
            }
            wp_enqueue_style(
                'bcai-ibm-plex-sans',
                'https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600;700&display=swap',
                array(),
                null
            );
        }

        public static function enqueue_login_assets() {
            wp_enqueue_style(
                'bcai-ibm-plex-sans',
                'https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600;700&display=swap',
                array(),
                null
            );
        }

        public static function enqueue_frontend_assets() {
            wp_enqueue_style(
                'bcai-ibm-plex-sans',
                'https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600;700&display=swap',
                array(),
                null
            );
            if ( self::is_member_reference_frontend_page() ) {
                wp_enqueue_style( 'dashicons' );
            }
        }

        public static function render_favicon() {
            echo '<link rel="icon" type="image/png" href="' . esc_url( self::shield_url() ) . '" />' . "\n";
        }

        public static function login_header_url() {
            return home_url( '/' );
        }

        public static function login_header_text() {
            return 'Brand Compliance AI';
        }

        public static function get_current_user_role_label() {
            $user_id = get_current_user_id();
            if ( ! $user_id ) {
                return 'Guest';
            }
            if ( current_user_can( 'manage_options' ) ) {
                return 'Admin';
            }
            global $wpdb;
            $members_table = $wpdb->prefix . 'bcai_campaign_members';
            $roles         = $wpdb->get_col(
                $wpdb->prepare(
                    "SELECT DISTINCT role FROM {$members_table} WHERE user_id = %d AND status = 'active'",
                    $user_id
                )
            );
            if ( in_array( 'Checker', (array) $roles, true ) ) {
                return 'Checker';
            }
            if ( in_array( 'Maker', (array) $roles, true ) ) {
                return 'Maker';
            }
            return 'Member';
        }

        /**
         * Format Audit Trail details cleanly when payloads are structured JSON (e.g. check_override).
         */
        public static function format_audit_details( $action, $details ) {
            $raw = trim( (string) $details );
            if ( '' === $raw ) {
                return '<span class="bcai-audit-empty-detail">—</span>';
            }

            if ( $raw[0] === '{' ) {
                $decoded = json_decode( $raw, true );
                if ( is_array( $decoded ) && isset( $decoded['check_type'] ) ) {
                    $check  = esc_html( (string) ( $decoded['check_type'] ?? '' ) );
                    $orig   = esc_html( (string) ( $decoded['original_result'] ?? '' ) );
                    $next   = esc_html( (string) ( $decoded['overridden_result'] ?? '' ) );
                    $reason = esc_html( (string) ( $decoded['reason'] ?? '' ) );

                    $html  = '<div class="bcai-audit-override-pretty">';
                    $html .= '<strong>' . $check . ':</strong> ';
                    $html .= '<span class="bcai-audit-transition">' . $orig . ' &rarr; <strong>' . $next . '</strong></span>';
                    if ( '' !== $reason ) {
                        $html .= '<div class="bcai-audit-reason">&ldquo;' . $reason . '&rdquo;</div>';
                    }
                    $html .= '</div>';
                    return $html;
                }
            }

            return esc_html( $raw );
        }

        public static function render_login_styles() {
            $logo_url = esc_url( self::full_logo_url() );
            ?>
            <style>
                body.login {
                    background: linear-gradient(160deg, #eef3f8 0%, #f7f9fc 60%, #e7f3f3 100%);
                    font-family: "IBM Plex Sans", -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
                    color: #163249;
                }
                body.login #login {
                    width: 400px;
                    max-width: calc(100vw - 32px);
                    padding: 6% 0 24px;
                }
                body.login h1 a {
                    background-image: url('<?php echo $logo_url; ?>');
                    background-size: 90% auto;
                    background-position: center;
                    background-repeat: no-repeat;
                    width: 344px;
                    height: 92px;
                    margin: 0 auto 10px;
                    background-color: #ffffff;
                    border-radius: 14px;
                    padding: 12px 18px;
                    box-sizing: border-box;
                    box-shadow: 0 4px 16px rgba(22, 50, 73, 0.08);
                }
                body.login h1::after {
                    content: "Brand Compliance AI · Maker–Checker Platform";
                    display: block;
                    text-align: center;
                    font-size: 13px;
                    font-weight: 600;
                    color: #486581;
                    letter-spacing: 0.01em;
                    margin: 10px 0 18px;
                }
                body.login form {
                    background: #ffffff;
                    border: 1px solid #dce4eb;
                    border-radius: 14px;
                    box-shadow: 0 10px 30px rgba(22, 50, 73, 0.07);
                    padding: 26px 28px 28px;
                }
                body.login form .input {
                    border: 1px solid #cbd7df;
                    border-radius: 8px;
                    padding: 8px 12px;
                    font-size: 15px;
                    background: #fbfdff;
                }
                body.login form .input:focus {
                    border-color: #087f80;
                    box-shadow: 0 0 0 3px rgba(8, 127, 128, 0.16);
                }
                body.login .button-primary {
                    background: #087f80;
                    border-color: #087f80;
                    border-radius: 8px;
                    font-weight: 600;
                    padding: 4px 18px;
                    min-height: 38px;
                    text-shadow: none;
                    box-shadow: none;
                }
                body.login .button-primary:hover,
                body.login .button-primary:focus {
                    background: #06696a;
                    border-color: #06696a;
                }
                body.login #nav a,
                body.login #backtoblog a {
                    color: #163249;
                    font-weight: 500;
                }
                body.login #nav a:hover,
                body.login #backtoblog a:hover {
                    color: #087f80;
                }
            </style>
            <?php
        }

        /**
         * Shared CSS for the custom app shell (sidebar VNU-IS shield, user card, sign-out,
         * select dropdown normalization, and overflow containment) used on BOTH WP Admin
         * and the Frontend Member Reference Documents page.
         */
        private static function echo_shared_shell_css() {
            ?>
            body.bcai-custom-shell {
                --bcai-font-family: "IBM Plex Sans", -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
                overflow-x: clip;
            }
            body.bcai-custom-shell .bcai-app-shell {
                overflow-x: clip;
            }
            body.bcai-custom-shell .bcai-app-main {
                min-width: 0;
                overflow-x: clip;
            }

            /* Brand Compliance AI Shield mark inside sidebar */
            body.bcai-custom-shell .bcai-brand-mark {
                display: inline-flex !important;
                align-items: center;
                justify-content: center;
                flex: 0 0 38px !important;
                width: 38px !important;
                height: 38px !important;
                background: rgba(255, 255, 255, 0.08) !important;
                border: 1px solid rgba(132, 228, 232, 0.28);
                border-radius: 10px;
                padding: 3px !important;
                box-sizing: border-box;
                box-shadow: 0 2px 10px rgba(0, 0, 0, 0.22);
                overflow: hidden !important;
            }
            body.bcai-custom-shell .bcai-brand-mark img.bcai-vnuis-shield {
                width: 32px !important;
                height: 32px !important;
                max-width: 100% !important;
                max-height: 100% !important;
                object-fit: contain !important;
                display: block !important;
            }
            body.bcai-custom-shell .bcai-brand-text-wrap {
                display: flex;
                flex-direction: column;
                line-height: 1.18;
                min-width: 0;
            }
            body.bcai-custom-shell .bcai-brand-sub {
                font-size: 10px;
                font-weight: 500;
                letter-spacing: 0.06em;
                color: #9ab5c7;
                text-transform: uppercase;
                margin-top: 2px;
            }

            /* Sidebar User & Quick Sign-Out Card */
            body.bcai-custom-shell .bcai-sidebar-user-card {
                margin: auto 7px 0 !important;
                padding: 12px !important;
                border-radius: 11px;
                background: rgba(255, 255, 255, 0.08);
                border: 1px solid rgba(255, 255, 255, 0.12);
                display: flex !important;
                flex-direction: column;
                gap: 8px;
                box-sizing: border-box;
            }
            body.bcai-custom-shell .bcai-sidebar-user-top {
                display: flex;
                align-items: center;
                gap: 9px;
                min-width: 0;
            }
            body.bcai-custom-shell .bcai-sidebar-footer-mark {
                display: inline-flex !important;
                align-items: center;
                justify-content: center;
                background: rgba(255, 255, 255, 0.08) !important;
                border: 1px solid rgba(132, 228, 232, 0.24);
                border-radius: 8px;
                padding: 2px !important;
                box-sizing: border-box;
                overflow: hidden !important;
                flex: 0 0 28px !important;
                width: 28px !important;
                height: 28px !important;
            }
            body.bcai-custom-shell .bcai-sidebar-footer-mark img {
                width: 24px !important;
                height: 24px !important;
                max-width: 100% !important;
                max-height: 100% !important;
                object-fit: contain !important;
                display: block !important;
            }
            body.bcai-custom-shell .bcai-sidebar-user-meta {
                min-width: 0;
                flex: 1;
            }
            body.bcai-custom-shell .bcai-sidebar-user-name {
                color: #ffffff;
                font-size: 12.5px;
                font-weight: 600;
                line-height: 1.3;
                white-space: nowrap;
                overflow: hidden;
                text-overflow: ellipsis;
            }
            body.bcai-custom-shell .bcai-sidebar-role-badge {
                display: inline-block;
                margin-top: 3px;
                padding: 1px 8px;
                border-radius: 999px;
                font-size: 10px;
                font-weight: 700;
                letter-spacing: 0.04em;
                text-transform: uppercase;
                background: rgba(8, 127, 128, 0.38);
                color: #b7f5f2;
                border: 1px solid rgba(183, 245, 242, 0.28);
            }
            body.bcai-custom-shell .bcai-sidebar-signout {
                display: inline-flex !important;
                align-items: center;
                justify-content: center;
                gap: 6px;
                width: 100%;
                box-sizing: border-box;
                padding: 7px 10px;
                border-radius: 7px;
                background: rgba(255, 255, 255, 0.1);
                color: #e4eff7 !important;
                text-decoration: none !important;
                font-size: 12px;
                font-weight: 600;
                line-height: 1.2;
                transition: background-color 0.15s ease, color 0.15s ease;
            }
            body.bcai-custom-shell .bcai-sidebar-signout:hover {
                background: rgba(255, 255, 255, 0.2);
                color: #ffffff !important;
            }
            body.bcai-custom-shell .bcai-sidebar-signout .dashicons {
                width: 15px;
                height: 15px;
                font-size: 15px;
                line-height: 15px;
            }

            /* Restore full role navigation links on the frontend Member Reference page */
            body.bcai-reference-member-page .bcai-sidebar-nav[aria-label="Brand Compliance AI navigation"] a {
                display: flex !important;
            }
            body.bcai-reference-member-page .bcai-sidebar-nav[aria-label="Brand Compliance AI navigation"] a:not([href*="campaign-reference-documents"]) {
                color: #c8d7e0;
                background: transparent;
                border-color: transparent;
            }
            body.bcai-reference-member-page .bcai-sidebar-nav[aria-label="Brand Compliance AI navigation"] a:not([href*="campaign-reference-documents"]):hover {
                color: #ffffff;
                background: rgba(255, 255, 255, 0.08);
            }
            body.bcai-reference-member-page .bcai-app-shell,
            body.bcai-reference-member-page .bcai-sidebar {
                min-height: calc(100vh - 32px) !important;
            }

            /* Normalize <select> controls so text and dropdown arrow never wrap or double-render */
            body.bcai-custom-shell select {
                height: 40px !important;
                min-height: 40px !important;
                line-height: 26px !important;
                padding: 6px 30px 6px 12px !important;
                white-space: nowrap !important;
                overflow: hidden !important;
                text-overflow: ellipsis !important;
                background-position: right 10px center !important;
            }
            @media (max-width: 1280px) {
                body.bcai-custom-shell .bcai-app-shell {
                    grid-template-columns: 214px minmax(0, 1fr) !important;
                }
                body.bcai-custom-shell .bcai-app-main {
                    padding: 22px 20px 36px !important;
                }
            }
            <?php
        }

        public static function render_admin_polish_styles() {
            if ( ! self::is_plugin_admin_screen() ) {
                return;
            }
            ?>
            <style>
                <?php self::echo_shared_shell_css(); ?>

                /* Hide WP core update nag banner inside custom app shell so sidebar sits flush */
                body.bcai-custom-shell .update-nag,
                body.bcai-custom-shell #wpbody-content > .notice.update-nag {
                    display: none !important;
                }

                /* Prevent table min-width overflows across Audit, Assets, and Assessment screens */
                body.bcai-custom-shell .bcai-audit-page .bcai-audit-table,
                body.bcai-custom-shell .bcai-assets-page .bcai-asset-table,
                body.bcai-custom-shell .bcai-assessment-page .bcai-assessment-assets-table,
                body.bcai-custom-shell .bcai-assessment-page .bcai-assessment-results-table {
                    min-width: 0 !important;
                    width: 100% !important;
                    table-layout: auto !important;
                }
                body.bcai-custom-shell .bcai-audit-table th,
                body.bcai-custom-shell .bcai-audit-table td,
                body.bcai-custom-shell .bcai-asset-table th,
                body.bcai-custom-shell .bcai-asset-table td,
                body.bcai-custom-shell .bcai-assessment-assets-table th,
                body.bcai-custom-shell .bcai-assessment-assets-table td,
                body.bcai-custom-shell .bcai-assessment-results-table th,
                body.bcai-custom-shell .bcai-assessment-results-table td {
                    padding: 11px 10px !important;
                    word-break: break-word;
                }
                body.bcai-custom-shell .bcai-audit-table .bcai-audit-timestamp {
                    white-space: nowrap;
                    font-size: 11.5px;
                }
                body.bcai-custom-shell .bcai-asset-table td:nth-child(2),
                body.bcai-custom-shell .bcai-assessment-assets-table td:nth-child(2) {
                    max-width: 240px;
                    overflow-wrap: anywhere;
                }

                /* Assessment Detail: stack Artwork Preview cleanly above full-width Scoring & Results */
                body.bcai-custom-shell .bcai-assessment-page .bcai-assessment-preview-layout {
                    display: grid !important;
                    grid-template-columns: minmax(0, 1fr) !important;
                    gap: 18px !important;
                }
                body.bcai-custom-shell .bcai-assessment-page .bcai-assessment-workflow-column {
                    min-width: 0 !important;
                    width: 100% !important;
                }
                body.bcai-custom-shell .bcai-assessment-page .bcai-artwork-preview-frame {
                    min-height: 200px !important;
                    max-height: 380px !important;
                }
                body.bcai-custom-shell .bcai-assessment-page .bcai-artwork-preview-frame img {
                    max-height: 350px !important;
                    width: auto !important;
                    max-width: 100% !important;
                    object-fit: contain !important;
                }

                /* Audit Trail — color-coded action badges & formatted JSON details */
                body[class*="bcai-"] .bcai-audit-action-label {
                    display: inline-flex;
                    align-items: center;
                    padding: 3px 10px;
                    border-radius: 999px;
                    font-size: 11.5px;
                    font-weight: 700;
                    letter-spacing: 0.01em;
                    background: #eef3f7;
                    color: #163249;
                    border: 1px solid #d5e0e8;
                    white-space: nowrap;
                }
                body[class*="bcai-"] .bcai-audit-action-label[data-action="ai_scored"],
                body[class*="bcai-"] .bcai-audit-action-label[data-action="release_export"] {
                    background: #e6f6f6;
                    color: #06696a;
                    border-color: #a9dfdf;
                }
                body[class*="bcai-"] .bcai-audit-action-label[data-action="approve"],
                body[class*="bcai-"] .bcai-audit-action-label[data-action="release"] {
                    background: #ecfdf3;
                    color: #16794b;
                    border-color: #a6e3c2;
                }
                body[class*="bcai-"] .bcai-audit-action-label[data-action="reject"],
                body[class*="bcai-"] .bcai-audit-action-label[data-action="ai_scoring_failed"] {
                    background: #fef3f2;
                    color: #b42318;
                    border-color: #f4b7b2;
                }
                body[class*="bcai-"] .bcai-audit-action-label[data-action="check_override"] {
                    background: #fff8e6;
                    color: #9a6700;
                    border-color: #f0d28b;
                }
                body[class*="bcai-"] .bcai-audit-action-label[data-action="submit"],
                body[class*="bcai-"] .bcai-audit-action-label[data-action="upload"],
                body[class*="bcai-"] .bcai-audit-action-label[data-action="new_version"],
                body[class*="bcai-"] .bcai-audit-action-label[data-action="upload_new_version"] {
                    background: #eff8ff;
                    color: #175cd3;
                    border-color: #b9dcfb;
                }
                body[class*="bcai-"] .bcai-audit-override-pretty {
                    line-height: 1.45;
                }
                body[class*="bcai-"] .bcai-audit-transition {
                    color: #163249;
                }
                body[class*="bcai-"] .bcai-audit-reason {
                    margin-top: 3px;
                    font-size: 12px;
                    color: #52677a;
                    font-style: italic;
                }

                /* AI Assessment Results — Score Meter + Band Pills + Model Metadata Bar */
                body[class*="bcai-"] .bcai-model-meta-bar {
                    display: flex;
                    flex-wrap: wrap;
                    gap: 10px 18px;
                    align-items: center;
                    padding: 9px 14px;
                    margin: 0 0 14px;
                    background: #f5f9fc;
                    border: 1px solid #dce6ee;
                    border-radius: 8px;
                    font-size: 12px;
                    color: #425a70;
                }
                body[class*="bcai-"] .bcai-model-meta-bar code {
                    background: #ffffff;
                    border: 1px solid #d5e0e8;
                    border-radius: 5px;
                    padding: 1px 6px;
                    font-size: 11.5px;
                    color: #163249;
                }
                body[class*="bcai-"] .bcai-score-meter {
                    display: flex;
                    flex-direction: column;
                    gap: 5px;
                    min-width: 72px;
                }
                body[class*="bcai-"] .bcai-score-pill {
                    display: inline-flex;
                    align-items: baseline;
                    gap: 2px;
                    font-size: 15px;
                    font-weight: 700;
                    padding: 2px 9px;
                    border-radius: 999px;
                    width: fit-content;
                }
                body[class*="bcai-"] .bcai-score-pill small {
                    font-size: 10.5px;
                    font-weight: 500;
                    opacity: 0.75;
                }
                body[class*="bcai-"] .bcai-score-pill[data-band="pass"] {
                    background: #ecfdf3;
                    color: #16794b;
                }
                body[class*="bcai-"] .bcai-score-pill[data-band="review"] {
                    background: #fff8e6;
                    color: #9a6700;
                }
                body[class*="bcai-"] .bcai-score-pill[data-band="fail"] {
                    background: #fef3f2;
                    color: #b42318;
                }
                body[class*="bcai-"] .bcai-score-bar-track {
                    width: 68px;
                    height: 5px;
                    border-radius: 999px;
                    background: #e2eaf1;
                    overflow: hidden;
                }
                body[class*="bcai-"] .bcai-score-bar-fill {
                    height: 100%;
                    border-radius: 999px;
                }
                body[class*="bcai-"] .bcai-score-bar-fill[data-band="pass"] { background: #16794b; }
                body[class*="bcai-"] .bcai-score-bar-fill[data-band="review"] { background: #d9820b; }
                body[class*="bcai-"] .bcai-score-bar-fill[data-band="fail"] { background: #c92a2a; }

                /* Campaign Detail unified panel */
                body[class*="bcai-"] .bcai-campaign-detail-table th {
                    width: 210px;
                    color: var(--bcai-navy);
                    font-weight: 600;
                }
                body[class*="bcai-"] .bcai-guideline-list {
                    list-style: none;
                    margin: 0;
                    padding: 0;
                    display: flex;
                    flex-direction: column;
                    gap: 8px;
                }
                body[class*="bcai-"] .bcai-guideline-list li a {
                    display: inline-flex;
                    align-items: center;
                    gap: 8px;
                    padding: 8px 14px;
                    background: #f5f9fc;
                    border: 1px solid #dce4eb;
                    border-radius: 8px;
                    color: var(--bcai-navy);
                    font-weight: 600;
                    text-decoration: none;
                }
                body[class*="bcai-"] .bcai-guideline-list li a:hover {
                    border-color: var(--bcai-teal);
                    color: var(--bcai-teal);
                }
                /* Ensure AI Assessment Results table columns never crush Reason text */
                body[class*="bcai-"] .bcai-assessment-results-table {
                    min-width: 960px !important;
                    table-layout: auto !important;
                }
                body[class*="bcai-"] .bcai-assessment-results-table .bcai-assessment-evidence-cell {
                    min-width: 220px;
                    max-width: 340px;
                    word-break: normal !important;
                    overflow-wrap: break-word;
                    line-height: 1.5;
                }
            </style>
            <?php
        }

        public static function render_frontend_styles() {
            ?>
            <style>
                body {
                    font-family: "IBM Plex Sans", -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif !important;
                    color: #163249;
                }
                <?php
                if ( self::is_member_reference_frontend_page() ) {
                    self::echo_shared_shell_css();
                }
                ?>
                /* Hide default Twenty Twenty-Five placeholder footer links */
                footer.wp-block-template-part {
                    display: none !important;
                }
                .bcai-home-brand-hero {
                    display: flex;
                    align-items: center;
                    gap: 16px;
                    padding: 18px 22px;
                    margin: 0 0 24px;
                    background: #ffffff;
                    border: 1px solid #dce4eb;
                    border-radius: 14px;
                    box-shadow: 0 6px 20px rgba(22, 50, 73, 0.06);
                }
                .bcai-home-brand-hero img {
                    height: 54px;
                    width: auto;
                    display: block;
                }
                .bcai-home-brand-pill {
                    margin-left: auto;
                    padding: 5px 12px;
                    border-radius: 999px;
                    background: #e6f6f6;
                    color: #06696a;
                    font-size: 12px;
                    font-weight: 700;
                    white-space: nowrap;
                }
                .bcai-admin-ref-callout {
                    padding: 24px 26px;
                    background: #ffffff;
                    border: 1px solid #dce4eb;
                    border-radius: 12px;
                    box-shadow: 0 4px 16px rgba(22, 50, 73, 0.06);
                    display: flex;
                    flex-wrap: wrap;
                    align-items: center;
                    justify-content: space-between;
                    gap: 16px;
                }
                .bcai-admin-ref-callout p {
                    margin: 0;
                    color: #24384a;
                    font-size: 14px;
                }
                .bcai-admin-ref-btn {
                    display: inline-flex;
                    align-items: center;
                    padding: 10px 18px;
                    border-radius: 8px;
                    background: #087f80;
                    color: #ffffff !important;
                    font-weight: 600;
                    font-size: 13px;
                    text-decoration: none !important;
                }
                .bcai-admin-ref-btn:hover {
                    background: #06696a;
                }
                .bcai-clean-footer {
                    margin-top: 56px;
                    border-top: 1px solid #dce4eb;
                    background: #163249;
                    color: #d7e4ee;
                    padding: 26px 24px;
                    font-family: "IBM Plex Sans", -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
                }
                .bcai-clean-footer-inner {
                    max-width: 1120px;
                    margin: 0 auto;
                    display: flex;
                    flex-wrap: wrap;
                    align-items: center;
                    justify-content: space-between;
                    gap: 14px;
                    font-size: 13px;
                }
                .bcai-clean-footer-brand {
                    display: flex;
                    align-items: center;
                    gap: 10px;
                    font-weight: 600;
                    color: #ffffff;
                }
                .bcai-clean-footer-brand img {
                    width: 28px;
                    height: 28px;
                    border-radius: 6px;
                    background: #ffffff;
                    padding: 2px;
                    object-fit: contain;
                }
                .bcai-clean-footer-links {
                    display: flex;
                    gap: 18px;
                }
                .bcai-clean-footer-links a {
                    color: #b7d2e4;
                    text-decoration: none;
                    font-weight: 500;
                }
                .bcai-clean-footer-links a:hover {
                    color: #ffffff;
                }
                @media (max-width: 680px) {
                    .bcai-home-brand-hero { flex-direction: column; align-items: flex-start; }
                    .bcai-home-brand-pill { margin-left: 0; }
                }
                /* Prevent duplicate H1 on static SEO Homepage (keep strictly one H1 inside hero) */
                body.home h1.wp-block-post-title,
                body.home .wp-block-post-title {
                    display: none !important;
                }
            </style>
            <?php
        }

        public static function inject_home_brand_banner( $content ) {
            if ( ! is_front_page() || ! in_the_loop() || ! is_main_query() ) {
                return $content;
            }
            if ( strpos( (string) $content, 'bcai-seo-landing' ) !== false ) {
                return $content;
            }
            $banner  = '<div class="bcai-home-brand-hero">';
            $banner .= '<img src="' . esc_url( self::full_logo_url() ) . '" alt="Brand Compliance AI Logo" />';
            $banner .= '<span class="bcai-home-brand-pill">Enterprise Governance Platform</span>';
            $banner .= '</div>';
            return $banner . $content;
        }

        public static function render_clean_frontend_footer() {
            // Do not render standalone frontend footer on full-height Member Reference app shell
            if ( is_admin() || self::is_member_reference_frontend_page() ) {
                return;
            }
            $workspace_url = self::get_workspace_home_url();
            ?>
            <div class="bcai-clean-footer" role="contentinfo">
                <div class="bcai-clean-footer-inner">
                    <div class="bcai-clean-footer-brand">
                        <img src="<?php echo esc_url( self::shield_url() ); ?>" width="28" height="28" alt="Brand Compliance AI" />
                        <span>Brand Compliance AI &middot; Enterprise Marketing Governance Platform</span>
                    </div>
                    <div class="bcai-clean-footer-links">
                        <a href="<?php echo esc_url( $workspace_url ); ?>">Compliance Workspace</a>
                        <a href="<?php echo esc_url( home_url( '/campaign-reference-documents/' ) ); ?>">Reference Documents</a>
                        <?php if ( is_user_logged_in() ) : ?>
                            <a href="<?php echo esc_url( wp_logout_url( home_url( '/' ) ) ); ?>">Sign Out</a>
                        <?php else : ?>
                            <a href="<?php echo esc_url( wp_login_url() ); ?>">Sign In</a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <?php
        }
    }

    BCAI_UI_Polish::init();
}
