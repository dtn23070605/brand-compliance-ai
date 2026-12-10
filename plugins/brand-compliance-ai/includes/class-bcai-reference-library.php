<?php

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('BCAI_Reference_Library', false)) {
    final class BCAI_Reference_Library {
        const PAGE_SLUG = 'bcai-reference-library';
        const TABLE_SUFFIX = 'bcai_reference_documents';
        const SCHEMA_VERSION_OPTION = 'bcai_reference_db_version';
        const SCHEMA_VERSION = '1';
        const MAX_LIST_ITEMS = 500;

        private static $categories = array(
            'official_client_logo' => 'Official Client Logo',
            'mas_source_document' => 'MAS Source Document',
            'mas_ruleset' => 'MAS Rule Base Document',
            'partner_whitelist' => 'Partner Whitelist Logo',
            'brand_guideline' => 'Brand Guideline',
            'compliance_document' => 'Compliance Document'
        );
        private static $schema_ready = null;

        public static function init() {
            add_action('admin_menu', array(__CLASS__, 'register_admin_menu'), 11);
            add_action(
                'admin_post_bcai_reference_initialize',
                array(__CLASS__, 'handle_initialize')
            );
            add_action(
                'admin_post_bcai_reference_upload',
                array(__CLASS__, 'handle_upload')
            );
            add_action(
                'admin_post_bcai_reference_archive',
                array(__CLASS__, 'handle_archive')
            );
            add_filter(
                'bcai_reference_storage_download_allowed',
                array(__CLASS__, 'filter_download_allowed'),
                10,
                4
            );
            add_shortcode(
                'bcai_reference_library',
                array(__CLASS__, 'render_member_library')
            );
            add_filter(
                'body_class',
                array(__CLASS__, 'filter_member_page_body_class')
            );
            add_action(
                'wp_enqueue_scripts',
                array(__CLASS__, 'enqueue_member_page_styles')
            );
        }

        private static function is_member_reference_page() {
            if (is_admin() || !is_singular()) {
                return false;
            }

            $post = get_post();

            return $post &&
                isset($post->post_content) &&
                has_shortcode($post->post_content, 'bcai_reference_library');
        }

        private static function should_style_member_page() {
            return self::is_member_reference_page() &&
                !current_user_can('manage_options');
        }

        public static function filter_member_page_body_class($classes) {
            if (self::should_style_member_page()) {
                $classes[] = 'bcai-custom-shell';
                $classes[] = 'bcai-reference-member-page';
            }

            return $classes;
        }

        public static function enqueue_member_page_styles() {
            if (!self::should_style_member_page()) {
                return;
            }

            $plugin_file = dirname(__DIR__) . '/brand-compliance-ai.php';
            $style_path = dirname(__DIR__) . '/assets/css/bcai-reference-member.css';
            $style_version = file_exists($style_path)
                ? (string) filemtime($style_path)
                : '1.0.0';

            wp_enqueue_style(
                'bcai-reference-member',
                plugins_url('assets/css/bcai-reference-member.css', $plugin_file),
                array(),
                $style_version
            );
        }

        public static function filter_download_allowed(
            $allowed,
            $storage_key,
            $scope,
            $campaign_id
        ) {
            if (!self::schema_is_ready()) {
                return false;
            }

            global $wpdb;

            $table = self::table_name();
            return (bool) $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT id FROM `$table`
                    WHERE storage_key = %s
                    AND scope = %s
                    AND campaign_id = %d
                    AND status = 'active'
                    LIMIT 1",
                    $storage_key,
                    $scope,
                    absint($campaign_id)
                )
            );
        }

        public static function register_admin_menu() {
            add_submenu_page(
                'bcai-dashboard',
                'Reference Library',
                'Reference Library',
                'manage_options',
                self::PAGE_SLUG,
                array(__CLASS__, 'render_admin_page')
            );
        }

        public static function handle_initialize() {
            self::require_admin_capability();
            check_admin_referer('bcai_reference_initialize');

            global $wpdb;

            require_once ABSPATH . 'wp-admin/includes/upgrade.php';

            $table = self::table_name();
            $charset_collate = $wpdb->get_charset_collate();
            $sql = "CREATE TABLE $table (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                document_group_id char(36) NOT NULL,
                scope varchar(16) NOT NULL,
                category varchar(40) NOT NULL,
                campaign_id bigint(20) unsigned NOT NULL DEFAULT 0,
                display_name varchar(255) NOT NULL,
                storage_key varchar(80) NOT NULL,
                filename varchar(255) NOT NULL,
                mime_type varchar(127) NOT NULL,
                checksum_sha256 char(64) NOT NULL,
                version int(10) unsigned NOT NULL DEFAULT 1,
                ruleset_version varchar(64) NULL,
                source text NULL,
                effective_date date NULL,
                status varchar(20) NOT NULL DEFAULT 'active',
                uploaded_by bigint(20) unsigned NOT NULL,
                is_sample_demo tinyint(1) NOT NULL DEFAULT 0,
                created_at datetime NOT NULL,
                updated_at datetime NOT NULL,
                PRIMARY KEY  (id),
                UNIQUE KEY storage_key (storage_key),
                UNIQUE KEY document_version (document_group_id,version),
                KEY scope_campaign_category_status (scope,campaign_id,category,status),
                KEY document_group_status (document_group_id,status),
                KEY uploaded_by (uploaded_by)
            ) ENGINE=InnoDB $charset_collate;";

            dbDelta($sql);

            if (!self::verify_schema()) {
                error_log('Brand Compliance AI: Reference Library schema verification failed.');
                wp_die(
                    'Reference Library setup did not complete. No documents were uploaded.',
                    '',
                    array('response' => 500)
                );
            }

            update_option(self::SCHEMA_VERSION_OPTION, self::SCHEMA_VERSION, false);

            if (get_option(self::SCHEMA_VERSION_OPTION) !== self::SCHEMA_VERSION) {
                wp_die(
                    'Reference Library setup could not record its schema version.',
                    '',
                    array('response' => 500)
                );
            }

            self::redirect_with_notice('initialized');
        }

        public static function handle_upload() {
            self::require_admin_capability();
            check_admin_referer('bcai_reference_upload');

            if (!self::schema_is_ready()) {
                wp_die(
                    'Initialize the Reference Library before uploading documents.',
                    '',
                    array('response' => 409)
                );
            }

            foreach (
                array(
                    'scope',
                    'campaign_id',
                    'category',
                    'display_name',
                    'source',
                    'effective_date',
                    'ruleset_version',
                    'is_sample_demo',
                    'document_group_id'
                ) as $field
            ) {
                if (isset($_POST[$field]) && !is_string($_POST[$field])) {
                    wp_die(
                        'The Reference Library form contains an invalid field.',
                        '',
                        array('response' => 400)
                    );
                }
            }
            if (
                isset($_POST['campaign_id']) &&
                preg_match('/^\d+$/', $_POST['campaign_id']) !== 1
            ) {
                wp_die(
                    'The Campaign ID is invalid.',
                    '',
                    array('response' => 400)
                );
            }

            $scope = isset($_POST['scope']) && is_string($_POST['scope'])
                ? sanitize_key(wp_unslash($_POST['scope']))
                : '';
            $campaign_id = isset($_POST['campaign_id'])
                ? absint($_POST['campaign_id'])
                : 0;
            $category = isset($_POST['category']) && is_string($_POST['category'])
                ? sanitize_key(wp_unslash($_POST['category']))
                : '';
            $display_name = isset($_POST['display_name']) && is_string($_POST['display_name'])
                ? sanitize_text_field(wp_unslash($_POST['display_name']))
                : '';
            $source = isset($_POST['source']) && is_string($_POST['source'])
                ? sanitize_textarea_field(wp_unslash($_POST['source']))
                : '';
            $effective_date = self::normalize_effective_date(
                isset($_POST['effective_date']) && is_string($_POST['effective_date'])
                    ? wp_unslash($_POST['effective_date'])
                    : ''
            );
            $ruleset_version = isset($_POST['ruleset_version']) && is_string($_POST['ruleset_version'])
                ? sanitize_text_field(wp_unslash($_POST['ruleset_version']))
                : '';
            $is_sample_demo = !isset($_POST['is_sample_demo'])
                ? '0'
                : (
                    is_string($_POST['is_sample_demo'])
                        ? wp_unslash($_POST['is_sample_demo'])
                        : ''
                );
            $document_group_id = isset($_POST['document_group_id']) &&
                is_string($_POST['document_group_id'])
                ? strtolower(sanitize_text_field(wp_unslash($_POST['document_group_id'])))
                : '';

            if (
                !self::valid_scope_category($scope, $campaign_id, $category) ||
                $display_name === '' ||
                strlen($display_name) > 255 ||
                strlen($source) > 4000 ||
                is_wp_error($effective_date) ||
                !in_array($is_sample_demo, array('0', '1'), true) ||
                (
                    in_array($category, array('mas_source_document', 'mas_ruleset'), true) &&
                    $source === ''
                ) ||
                ($category === 'mas_ruleset' && !self::valid_ruleset_version($ruleset_version))
            ) {
                wp_die(
                    'The Reference Library form contains invalid values.',
                    '',
                    array('response' => 400)
                );
            }

            if ($scope === 'campaign' && !self::campaign_exists($campaign_id)) {
                wp_die(
                    'The selected Campaign does not exist.',
                    '',
                    array('response' => 400)
                );
            }

            $existing_document = null;
            if ($document_group_id !== '') {
                if (!self::is_uuid($document_group_id)) {
                    wp_die(
                        'The document version group is invalid.',
                        '',
                        array('response' => 400)
                    );
                }

                $existing_document = self::get_latest_group_document($document_group_id);

                if (
                    !$existing_document ||
                    $existing_document->scope !== $scope ||
                    $existing_document->category !== $category ||
                    (int) $existing_document->campaign_id !== $campaign_id
                ) {
                    wp_die(
                        'The document version group does not match this library scope.',
                        '',
                        array('response' => 400)
                    );
                }
            } else {
                $document_group_id = strtolower(wp_generate_uuid4());
            }

            if (
                !isset($_FILES['reference_file']) ||
                !is_array($_FILES['reference_file']) ||
                !isset($_FILES['reference_file']['error']) ||
                (int) $_FILES['reference_file']['error'] !== UPLOAD_ERR_OK ||
                !isset($_FILES['reference_file']['tmp_name']) ||
                !isset($_FILES['reference_file']['name']) ||
                !is_string($_FILES['reference_file']['name'])
            ) {
                wp_die(
                    'The uploaded reference file could not be received.',
                    '',
                    array('response' => 400)
                );
            }

            $original_name = sanitize_file_name(
                wp_basename(wp_unslash($_FILES['reference_file']['name']))
            );
            $extension = strtolower(pathinfo($original_name, PATHINFO_EXTENSION));

            if (
                $original_name === '' ||
                strlen($original_name) > 255 ||
                !self::extension_matches_category($extension, $category)
            ) {
                wp_die(
                    'This file type is not allowed for the selected category.',
                    '',
                    array('response' => 400)
                );
            }

            $stored_file = BCAI_Private_Reference_Storage::store_uploaded_file(
                $_FILES['reference_file']['tmp_name'],
                $original_name,
                $scope,
                $campaign_id
            );

            if (is_wp_error($stored_file)) {
                wp_die(
                    esc_html($stored_file->get_error_message()),
                    '',
                    array('response' => 400)
                );
            }

            $private_file = BCAI_Private_Reference_Storage::get_file(
                $stored_file['storage_key'],
                $scope,
                $campaign_id
            );

            $checksum = !is_wp_error($private_file)
                ? hash_file('sha256', $private_file['path'])
                : false;

            if (!is_string($checksum) || strlen($checksum) !== 64) {
                $cleanup_succeeded = self::cleanup_new_file(
                    $stored_file['storage_key'],
                    $scope,
                    $campaign_id
                );
                self::fail_after_upload(
                    'The stored file could not be verified.',
                    $cleanup_succeeded
                );
            }

            $saved = self::insert_document_version(
                $document_group_id,
                $scope,
                $category,
                $campaign_id,
                $display_name,
                $stored_file,
                $original_name,
                $checksum,
                $ruleset_version,
                $source,
                $effective_date,
                $is_sample_demo === '1'
            );

            if (is_wp_error($saved)) {
                $cleanup_succeeded = self::cleanup_new_file(
                    $stored_file['storage_key'],
                    $scope,
                    $campaign_id
                );
                self::fail_after_upload(
                    'Reference metadata could not be saved.',
                    $cleanup_succeeded
                );
            }

            self::redirect_with_notice('uploaded');
        }

        public static function handle_archive() {
            self::require_admin_capability();
            check_admin_referer('bcai_reference_archive');

            if (!self::schema_is_ready()) {
                wp_die(
                    'Initialize the Reference Library before archiving documents.',
                    '',
                    array('response' => 409)
                );
            }

            $document_id = isset($_POST['document_id'])
                ? absint($_POST['document_id'])
                : 0;

            if (!$document_id || !self::archive_document($document_id)) {
                wp_die(
                    'The reference document could not be archived.',
                    '',
                    array('response' => 404)
                );
            }

            self::redirect_with_notice('archived');
        }

        public static function render_admin_page() {
            self::require_admin_capability();

            $tab = isset($_GET['tab']) && is_string($_GET['tab'])
                ? sanitize_key(wp_unslash($_GET['tab']))
                : 'system';
            if (!in_array($tab, array('system', 'campaign'), true)) {
                $tab = 'system';
            }
            $group_id = isset($_GET['group']) && is_string($_GET['group'])
                ? strtolower(sanitize_text_field(wp_unslash($_GET['group'])))
                : '';

            bcai_render_app_shell_start('reference');
            echo '<div class="wrap bcai-reference-library-page">';
            echo '<header class="bcai-page-heading bcai-app-page-header bcai-reference-page-header">';
            echo '<div>';
            echo '<nav class="bcai-breadcrumbs" aria-label="Breadcrumb">';
            echo '<a href="' . esc_url(admin_url('admin.php?page=bcai-dashboard')) . '">Workspace</a>';
            echo '<span aria-hidden="true">/</span><span>Administration</span>';
            echo '<span aria-hidden="true">/</span><span aria-current="page">Reference Library</span>';
            echo '</nav>';
            echo '<span class="bcai-eyebrow">REFERENCE MANAGEMENT</span>';
            echo '<h1>Reference Library</h1>';
            echo '<p>Manage official brand references, campaign documents and compliance sources.</p>';
            echo '</div></header>';
            self::render_notice();

            if (!self::schema_is_ready()) {
                echo '<section class="bcai-panel bcai-reference-initialize-panel">';
                self::render_initialize_panel();
                echo '</section></div>';
                bcai_render_app_shell_end();
                return;
            }

            echo '<nav class="bcai-reference-tabs" aria-label="Reference Library sections">';
            self::render_tab_link('system', 'System Library', $tab);
            self::render_tab_link('campaign', 'Campaign Library', $tab);
            echo '</nav>';

            echo '<div class="bcai-reference-sections">';
            if ($tab === 'system') {
                self::render_reference_section(
                    'system',
                    0,
                    $group_id,
                    array('official_client_logo'),
                    'Official Client Logos',
                    'System-wide official client logo references. Upload only approved source files.'
                );
                self::render_reference_section(
                    'system',
                    0,
                    $group_id,
                    array('mas_source_document'),
                    'MAS Source Documents',
                    'Store official MAS source documents as supplied. No rules are inferred or generated here.'
                );
                self::render_reference_section(
                    'system',
                    0,
                    $group_id,
                    array('mas_ruleset'),
                    'MAS Rule Base / Version References',
                    'Keep source documents and their release versions together for reference.'
                );
            } else {
                self::render_campaign_library_admin();
            }
            echo '</div></div>';
            bcai_render_app_shell_end();
        }

        public static function render_member_library() {
            if (!is_user_logged_in() || !current_user_can('read')) {
                return self::render_member_page(
                    '<section class="bcai-panel bcai-reference-empty-state">' .
                    '<p class="bcai-reference-message">You must be signed in to view Campaign reference documents.</p>' .
                    '</section>'
                );
            }

            nocache_headers();

            if (current_user_can('manage_options')) {
                return '<div class="bcai-admin-ref-callout">' .
                    '<p>Administrators manage System and Campaign reference documents inside the Admin Reference Library.</p>' .
                    '<a class="bcai-admin-ref-btn" href="' . esc_url(admin_url('admin.php?page=' . self::PAGE_SLUG)) . '">Open Admin Reference Library &rarr;</a>' .
                    '</div>';
            }

            if (!self::schema_is_ready()) {
                return self::render_member_page(
                    '<section class="bcai-panel bcai-reference-empty-state">' .
                    '<p class="bcai-reference-message">Campaign reference documents are not available yet.</p>' .
                    '</section>'
                );
            }

            $campaigns = self::get_user_campaigns(get_current_user_id());
            if (empty($campaigns)) {
                return self::render_member_page(
                    '<section class="bcai-panel bcai-reference-empty-state">' .
                    '<p class="bcai-reference-message">No active Campaign reference libraries are available to your account.</p>' .
                    '</section>'
                );
            }

            $selected_campaign_id = isset($_GET['bcai_reference_campaign'])
                ? absint($_GET['bcai_reference_campaign'])
                : 0;
            $selected_campaign = null;

            foreach ($campaigns as $campaign) {
                if ((int) $campaign->id === $selected_campaign_id) {
                    $selected_campaign = $campaign;
                    break;
                }
            }

            $output = '<section class="bcai-panel bcai-reference-member-selector">';
            $output .= '<div class="bcai-panel-heading"><div><h2>Choose a Campaign</h2>' .
                '<p>Select an active Campaign to view its reference documents.</p></div></div>';
            $output .= '<form class="bcai-reference-campaign-form" method="get" action="' .
                esc_url(get_permalink()) . '"><div class="bcai-reference-form-field">' .
                '<label for="bcai-reference-campaign">Campaign</label>';
            $output .= '<select id="bcai-reference-campaign" name="bcai_reference_campaign">';
            $output .= '<option value="0">Select a Campaign</option>';

            foreach ($campaigns as $campaign) {
                $output .= '<option value="' . esc_attr((string) $campaign->id) . '"' .
                    selected($selected_campaign_id, (int) $campaign->id, false) . '>' .
                    esc_html($campaign->campaign_name . ' (ID ' . (int) $campaign->id . ')') .
                    '</option>';
            }

            $output .= '</select></div><button class="button button-primary" type="submit">View Documents</button></form></section>';

            if (!$selected_campaign) {
                return self::render_member_page($output);
            }

            if (
                !function_exists('bcai_user_can_campaign') ||
                !bcai_user_can_campaign(
                    $selected_campaign_id,
                    array('Maker', 'Checker', 'Admin')
                )
            ) {
                $output .= '<p class="bcai-reference-message">You do not have access to this Campaign.</p>';

                return self::render_member_page($output);
            }

            return self::render_member_page(
                $output . self::render_member_document_list($selected_campaign_id)
            );
        }

        private static function render_member_page($content) {
            ob_start();
            bcai_render_app_shell_start('reference');
            ?>
            <div class="wrap bcai-member-reference-content">
                <header class="bcai-app-page-header bcai-member-page-header">
                    <div>
                        <nav class="bcai-breadcrumbs" aria-label="Breadcrumb">
                            <span>Workspace</span>
                            <span aria-hidden="true">/</span>
                            <span>Reference Documents</span>
                        </nav>
                        <span class="bcai-eyebrow">CAMPAIGN LIBRARY</span>
                        <h1>Campaign Reference Documents</h1>
                        <p>Access the active guidelines and compliance documents available to your Campaign.</p>
                    </div>
                </header>
                <div class="bcai-member-reference-body">
                    <?php echo $content; ?>
                </div>
            </div>
            <?php
            bcai_render_app_shell_end();

            return ob_get_clean();
        }

        private static function table_name() {
            global $wpdb;

            return $wpdb->prefix . self::TABLE_SUFFIX;
        }

        private static function schema_is_ready() {
            if (self::$schema_ready === null) {
                self::$schema_ready =
                    get_option(self::SCHEMA_VERSION_OPTION, '0') === self::SCHEMA_VERSION &&
                    self::verify_schema();
            }

            return self::$schema_ready;
        }

        private static function verify_schema() {
            global $wpdb;

            $table = self::table_name();
            $found_table = $wpdb->get_var(
                $wpdb->prepare(
                    'SHOW TABLES LIKE %s',
                    $wpdb->esc_like($table)
                )
            );

            if ($found_table !== $table) {
                return false;
            }

            $columns = $wpdb->get_col("SHOW COLUMNS FROM `$table`", 0);
            $required_columns = array(
                'id',
                'document_group_id',
                'scope',
                'category',
                'campaign_id',
                'display_name',
                'storage_key',
                'filename',
                'mime_type',
                'checksum_sha256',
                'version',
                'ruleset_version',
                'source',
                'effective_date',
                'status',
                'uploaded_by',
                'is_sample_demo',
                'created_at',
                'updated_at'
            );

            if (
                !is_array($columns) ||
                count(array_diff($required_columns, $columns)) !== 0
            ) {
                return false;
            }

            $indexes = $wpdb->get_results(
                "SHOW INDEX FROM `$table`",
                ARRAY_A
            );
            $unique_indexes = array();

            if (is_array($indexes)) {
                foreach ($indexes as $index) {
                    if (
                        !isset(
                            $index['Key_name'],
                            $index['Column_name'],
                            $index['Seq_in_index'],
                            $index['Non_unique']
                        ) ||
                        (int) $index['Non_unique'] !== 0
                    ) {
                        continue;
                    }

                    $unique_indexes[$index['Key_name']][(int) $index['Seq_in_index']] =
                        $index['Column_name'];
                }
            }

            foreach ($unique_indexes as $name => $index_columns) {
                ksort($index_columns);
                $unique_indexes[$name] = array_values($index_columns);
            }

            return isset($unique_indexes['storage_key']) &&
                $unique_indexes['storage_key'] === array('storage_key') &&
                isset($unique_indexes['document_version']) &&
                $unique_indexes['document_version'] === array(
                    'document_group_id',
                    'version'
                );
        }

        private static function require_admin_capability() {
            if (!is_user_logged_in() || !current_user_can('manage_options')) {
                wp_die(
                    'You do not have permission to manage the Reference Library.',
                    '',
                    array('response' => 403)
                );
            }
        }

        private static function render_initialize_panel() {
            echo '<div class="notice notice-warning"><p>';
            echo 'Reference Library storage metadata has not been initialized. ';
            echo 'This action creates only the Reference Library metadata table and does not migrate Campaign Guidelines or Artwork.';
            echo '</p></div>';
            echo '<form class="bcai-reference-initialize-form" method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
            echo '<input type="hidden" name="action" value="bcai_reference_initialize">';
            wp_nonce_field('bcai_reference_initialize');
            submit_button('Initialize Reference Library');
            echo '</form>';
        }

        private static function render_tab_link($tab, $label, $active_tab) {
            $is_active = $tab === $active_tab;
            $url = add_query_arg(
                array(
                    'page' => self::PAGE_SLUG,
                    'tab' => $tab
                ),
                admin_url('admin.php')
            );

            echo '<a class="bcai-reference-tab' . ($is_active ? ' is-active' : '') .
                '"' . ($is_active ? ' aria-current="page"' : '') .
                ' href="' . esc_url($url) . '">' . esc_html($label) . '</a>';
        }

        private static function render_reference_section(
            $scope,
            $campaign_id,
            $group_id,
            $categories,
            $title,
            $description
        ) {
            echo '<section class="bcai-panel bcai-reference-section">';
            echo '<div class="bcai-panel-heading"><div>';
            echo '<h2>' . esc_html($title) . '</h2>';
            echo '<p>' . esc_html($description) . '</p>';
            echo '</div></div>';
            self::render_upload_form($scope, $campaign_id, $group_id, $categories);
            self::render_document_list($scope, $campaign_id, false, $categories);
            echo '</section>';
        }

        private static function render_campaign_library_admin() {
            $campaigns = self::get_campaigns();
            $campaign_id = isset($_GET['campaign_id'])
                ? absint($_GET['campaign_id'])
                : 0;

            echo '<section class="bcai-panel bcai-reference-section bcai-reference-campaign-selector">';
            echo '<div class="bcai-panel-heading"><div>';
            echo '<h2>Campaign Library</h2>';
            echo '<p>Choose a Campaign to manage its Partner Whitelist, Brand Guidelines and Compliance Documents.</p>';
            echo '</div></div>';

            if (empty($campaigns)) {
                echo '<p class="bcai-reference-empty">No Campaigns are available.</p>';
                echo '</section>';
                return;
            }

            echo '<form class="bcai-reference-campaign-form" method="get" action="' .
                esc_url(admin_url('admin.php')) . '">';
            echo '<input type="hidden" name="page" value="' . esc_attr(self::PAGE_SLUG) . '">';
            echo '<input type="hidden" name="tab" value="campaign">';
            echo '<div><label for="bcai-reference-admin-campaign">Campaign</label>';
            echo '<select id="bcai-reference-admin-campaign" name="campaign_id">';
            echo '<option value="0">Select a Campaign</option>';

            foreach ($campaigns as $campaign) {
                echo '<option value="' . esc_attr((string) $campaign->id) . '"' .
                    selected($campaign_id, (int) $campaign->id, false) . '>' .
                    esc_html($campaign->campaign_name . ' (ID ' . (int) $campaign->id . ')') .
                    '</option>';
            }

            echo '</select></div>';
            submit_button('Load Campaign', 'secondary', '', false);
            echo '</form>';
            echo '</section>';

            if (!$campaign_id || !self::campaign_exists($campaign_id)) {
                echo '<p class="bcai-reference-empty">Select a Campaign to view or manage its reference documents.</p>';
                return;
            }

            $group_id = isset($_GET['group']) && is_string($_GET['group'])
                ? strtolower(sanitize_text_field(wp_unslash($_GET['group'])))
                : '';
            self::render_reference_section(
                'campaign',
                $campaign_id,
                $group_id,
                array('partner_whitelist'),
                'Partner Whitelist',
                'Campaign-specific partner logos approved for reference in this Campaign.'
            );
            self::render_reference_section(
                'campaign',
                $campaign_id,
                $group_id,
                array('brand_guideline', 'compliance_document'),
                'Campaign Brand Guidelines & Compliance Documents',
                'Manage the source documents that apply to the selected Campaign.'
            );
        }

        private static function render_upload_form(
            $scope,
            $campaign_id,
            $group_id = '',
            $allowed_categories = array()
        ) {
            $latest = null;
            $all_categories = self::categories_for_scope($scope);
            $categories = $allowed_categories
                ? array_intersect_key($all_categories, array_fill_keys($allowed_categories, true))
                : $all_categories;
            if ($group_id !== '' && self::is_uuid($group_id)) {
                $latest = self::get_latest_group_document($group_id);
                if (
                    !$latest ||
                    $latest->scope !== $scope ||
                    (int) $latest->campaign_id !== (int) $campaign_id ||
                    !isset($categories[$latest->category])
                ) {
                    $latest = null;
                    $group_id = '';
                }
            }

            $selected_category = $latest
                ? $latest->category
                : (
                    isset($_GET['category']) && is_string($_GET['category'])
                        ? sanitize_key(wp_unslash($_GET['category']))
                        : ''
                );
            if (!$latest && count($categories) === 1) {
                $selected_category = key($categories);
            }
            if (!isset($categories[$selected_category])) {
                $selected_category = '';
            }

            $display_name = $latest
                ? $latest->display_name
                : (isset($_GET['display_name']) && is_string($_GET['display_name'])
                    ? sanitize_text_field(wp_unslash($_GET['display_name']))
                    : '');
            $source = $latest && $latest->source ? $latest->source : '';
            $effective_date = $latest && $latest->effective_date
                ? $latest->effective_date
                : '';
            $ruleset_version = $latest && $latest->ruleset_version
                ? $latest->ruleset_version
                : '';
            $sample_demo_default = $latest
                ? (int) $latest->is_sample_demo
                : 0;
            $server_upload_limit = wp_max_upload_size();
            $upload_limit_note = $server_upload_limit > 0 &&
                $server_upload_limit < BCAI_Private_Reference_Storage::MAX_FILE_SIZE
                ? ' Current WordPress/PHP request limit: ' . size_format($server_upload_limit) . '.'
                : '';
            $form_suffix = sanitize_html_class(
                $scope . '-' . (int) $campaign_id . '-' . implode('-', array_keys($categories))
            );
            $category_id = 'bcai-reference-category-' . $form_suffix;
            $display_name_id = 'bcai-reference-display-name-' . $form_suffix;
            $file_id = 'bcai-reference-file-' . $form_suffix;
            $ruleset_version_id = 'bcai-reference-ruleset-version-' . $form_suffix;
            $source_id = 'bcai-reference-source-' . $form_suffix;
            $effective_date_id = 'bcai-reference-effective-date-' . $form_suffix;
            $form_category = $latest ? $latest->category : $selected_category;
            if ($form_category === '' && $categories) {
                $form_category = key($categories);
            }
            $has_mas_version = in_array(
                $form_category,
                array('mas_source_document', 'mas_ruleset'),
                true
            );
            $has_source_metadata = in_array(
                $form_category,
                array(
                    'mas_source_document',
                    'mas_ruleset',
                    'partner_whitelist',
                    'brand_guideline',
                    'compliance_document'
                ),
                true
            );
            $source_required = in_array(
                $form_category,
                array('mas_source_document', 'mas_ruleset'),
                true
            );
            $name_label = $form_category === 'official_client_logo'
                ? 'Client / logo name'
                : ($form_category === 'partner_whitelist' ? 'Partner name' : 'Document name');
            $version_label = $form_category === 'mas_source_document'
                ? 'MAS release version'
                : 'MAS Rule Base release version';

            echo '<details class="bcai-reference-upload"><summary class="button button-primary">' .
                ($latest ? 'Upload a New Version' : 'Add Reference Document') .
                '</summary>';
            echo '<form class="bcai-reference-upload-form" method="post" enctype="multipart/form-data" action="' .
                esc_url(admin_url('admin-post.php')) . '">';
            echo '<input type="hidden" name="action" value="bcai_reference_upload">';
            echo '<input type="hidden" name="scope" value="' . esc_attr($scope) . '">';
            echo '<input type="hidden" name="campaign_id" value="' . esc_attr((string) $campaign_id) . '">';
            echo '<input type="hidden" name="document_group_id" value="' . esc_attr($group_id) . '">';
            wp_nonce_field('bcai_reference_upload');
            echo '<div class="bcai-reference-form-grid">';
            if ($latest || count($categories) === 1) {
                $category = $latest ? $latest->category : key($categories);
                echo '<input type="hidden" name="category" value="' .
                    esc_attr($category) . '">';
                if ($latest && count($categories) > 1) {
                    echo '<p class="bcai-reference-field"><span class="bcai-reference-field-label">Category</span>';
                    echo '<span class="bcai-reference-category-label">' .
                        esc_html($categories[$category]) . '</span></p>';
                }
            } else {
                echo '<p class="bcai-reference-field"><label for="' .
                    esc_attr($category_id) . '">Category</label>';
                echo '<select id="' . esc_attr($category_id) . '" name="category" required>';
                echo '<option value="">Select category</option>';
                foreach ($categories as $category => $label) {
                    echo '<option value="' . esc_attr($category) . '"' .
                        selected($selected_category, $category, false) . '>' .
                        esc_html($label) . '</option>';
                }
                echo '</select>';
                echo '</p>';
            }
            echo '<p class="bcai-reference-field"><label for="' . esc_attr($display_name_id) .
                '">' . esc_html($name_label) . '</label>';
            echo '<input id="' . esc_attr($display_name_id) . '" type="text" name="display_name" maxlength="255" required value="' .
                esc_attr($display_name) . '"></p>';
            echo '<p class="bcai-reference-field is-wide"><label for="' . esc_attr($file_id) . '">File</label>';
            echo '<input id="' . esc_attr($file_id) . '" type="file" name="reference_file" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png,.webp" required>';
            echo '<small>Maximum 25 MB. Logos: JPG, JPEG, PNG, WEBP. Documents: PDF, DOC, DOCX.' .
                esc_html($upload_limit_note) . '</small></p>';
            if ($has_mas_version) {
                echo '<p class="bcai-reference-field"><label for="' . esc_attr($ruleset_version_id) .
                    '">' . esc_html($version_label) . '</label>';
                echo '<input id="' . esc_attr($ruleset_version_id) . '" type="text" name="ruleset_version" maxlength="64" value="' .
                    esc_attr($ruleset_version) . '" placeholder="e.g. MAS-2026.1"' .
                    ($form_category === 'mas_ruleset' ? ' required' : '') . '></p>';
            }
            if ($has_source_metadata) {
                echo '<p class="bcai-reference-field"><label for="' . esc_attr($source_id) . '">Source</label>';
                echo '<textarea id="' . esc_attr($source_id) . '" name="source" rows="3" maxlength="4000"' .
                    ($source_required ? ' required' : '') . '>' .
                    esc_textarea($source) . '</textarea></p>';
                echo '<p class="bcai-reference-field"><label for="' . esc_attr($effective_date_id) . '">Effective date</label>';
                echo '<input id="' . esc_attr($effective_date_id) . '" type="date" name="effective_date" value="' .
                    esc_attr($effective_date) . '"></p>';
            }
            echo '<p class="bcai-reference-field is-wide"><label class="bcai-reference-check"><input type="checkbox" name="is_sample_demo" value="1"' .
                checked($sample_demo_default, 1, false) .
                '> SAMPLE / DEMO DATA</label></p>';
            echo '</div>';
            submit_button($latest ? 'Save New Version' : 'Upload Reference');
            echo '</form></details>';
        }

        private static function render_document_list(
            $scope,
            $campaign_id,
            $active_only,
            $categories = array()
        ) {
            $documents = self::get_documents($scope, $campaign_id, $active_only);
            if ($categories) {
                $documents = array_values(array_filter(
                    $documents,
                    function ($document) use ($categories) {
                        return in_array($document->category, $categories, true);
                    }
                ));
            }

            if (empty($documents)) {
                echo '<p class="bcai-reference-empty">No reference documents found in this section.</p>';
                return;
            }

            echo '<div class="bcai-reference-table-wrap"><table class="widefat striped bcai-reference-table"><thead><tr>';
            echo '<th>Name</th><th>Category</th><th>Version</th><th>Source / Effective</th>';
            echo '<th>Status</th><th>Uploaded by / date</th><th>Actions</th>';
            echo '</tr></thead><tbody>';

            foreach ($documents as $document) {
                $download_url = BCAI_Private_Reference_Storage::get_download_url(
                    $document->storage_key,
                    $document->scope,
                    (int) $document->campaign_id
                );
                $uploader = get_userdata((int) $document->uploaded_by);

                echo '<tr>';
                echo '<td><strong>' . esc_html($document->display_name) . '</strong><br>';
                echo '<small>' . esc_html($document->filename) . '</small>';
                if ((int) $document->is_sample_demo === 1) {
                    echo '<br><strong>SAMPLE / DEMO</strong>';
                }
                echo '</td>';
                echo '<td>' . esc_html(self::$categories[$document->category] ?? $document->category) . '</td>';
                echo '<td>' . esc_html((string) $document->version);
                if ($document->ruleset_version) {
                    echo '<br>' . esc_html($document->ruleset_version);
                }
                echo '</td>';
                echo '<td>' . esc_html($document->source ?: '-');
                if ($document->effective_date) {
                    echo '<br>Effective: ' . esc_html($document->effective_date);
                }
                echo '</td>';
                $status_class = sanitize_html_class('is-' . $document->status);
                echo '<td><span class="bcai-reference-status ' . esc_attr($status_class) . '">' .
                    esc_html($document->status) . '</span></td>';
                echo '<td>' . esc_html($uploader ? $uploader->display_name : 'Unknown');
                if (!empty($document->created_at)) {
                    echo '<br><small>' . esc_html(mysql2date(
                        get_option('date_format'),
                        $document->created_at,
                        true
                    )) . '</small>';
                }
                echo '</td>';
                echo '<td><div class="bcai-reference-actions">';
                if ($download_url !== '') {
                    echo '<a class="button" href="' . esc_url($download_url) . '">View / Download</a>';
                }
                if (current_user_can('manage_options')) {
                    $version_url = add_query_arg(
                        array(
                            'page' => self::PAGE_SLUG,
                            'tab' => $scope === 'system' ? 'system' : 'campaign',
                            'campaign_id' => (int) $document->campaign_id,
                            'group' => $document->document_group_id
                        ),
                        admin_url('admin.php')
                    );
                    echo '<a class="button" href="' . esc_url($version_url) . '">Replace Version</a>';
                    if ($document->status === 'active') {
                        self::render_archive_form((int) $document->id);
                    }
                }
                echo '</div></td></tr>';
            }

            echo '</tbody></table></div>';
        }

        private static function render_archive_form($document_id) {
            echo '<form class="bcai-reference-archive-form" method="post" style="display:inline" action="' .
                esc_url(admin_url('admin-post.php')) . '">';
            echo '<input type="hidden" name="action" value="bcai_reference_archive">';
            echo '<input type="hidden" name="document_id" value="' .
                esc_attr((string) $document_id) . '">';
            wp_nonce_field('bcai_reference_archive');
            echo '<button type="submit" class="button button-link-delete">Archive</button>';
            echo '</form>';
        }

        private static function render_member_document_list($campaign_id) {
            $documents = self::get_documents('campaign', $campaign_id, true);

            $output = '<section class="bcai-panel bcai-reference-member-documents">';
            $output .= '<div class="bcai-panel-heading"><div>' .
                '<h2>Campaign Reference Documents</h2>' .
                '<p>Active documents available for the selected Campaign.</p>' .
                '</div></div>';

            if (empty($documents)) {
                return $output .
                    '<p class="bcai-reference-empty">No active reference documents are available for this Campaign.</p>' .
                    '</section>';
            }

            $output .= '<ul class="bcai-member-document-list">';
            foreach ($documents as $document) {
                $download_url = BCAI_Private_Reference_Storage::get_download_url(
                    $document->storage_key,
                    'campaign',
                    $campaign_id
                );
                if ($download_url === '') {
                    continue;
                }

                $output .= '<li class="bcai-member-document"><div class="bcai-member-document-info">' .
                    '<strong>' . esc_html($document->display_name) . '</strong>' .
                    '<span class="bcai-member-document-category">' .
                    esc_html(self::$categories[$document->category] ?? $document->category) .
                    '</span><span class="bcai-member-document-version">Version ' .
                    esc_html((string) $document->version) . '</span>';
                if ((int) $document->is_sample_demo === 1) {
                    $output .= '<span class="bcai-member-document-sample">SAMPLE / DEMO</span>';
                }
                $output .= '</div><a class="button button-primary bcai-member-download" href="' .
                    esc_url($download_url) . '">Download</a></li>';
            }
            $output .= '</ul></section>';

            return $output;
        }

        private static function get_documents($scope, $campaign_id, $active_only) {
            global $wpdb;

            $table = self::table_name();
            $sql = "SELECT * FROM `$table`
                WHERE scope = %s AND campaign_id = %d";
            $values = array($scope, absint($campaign_id));

            if ($active_only) {
                $sql .= " AND status = 'active'";
            }

            $sql .= ' ORDER BY category ASC, display_name ASC, version DESC LIMIT ' .
                (int) self::MAX_LIST_ITEMS;

            return $wpdb->get_results($wpdb->prepare($sql, $values));
        }

        private static function get_campaigns() {
            global $wpdb;

            $table = $wpdb->prefix . 'bcai_campaigns';
            return $wpdb->get_results(
                "SELECT id, campaign_name FROM `$table` ORDER BY campaign_name ASC"
            );
        }

        private static function get_user_campaigns($user_id) {
            global $wpdb;

            $campaigns = $wpdb->prefix . 'bcai_campaigns';
            $members = $wpdb->prefix . 'bcai_campaign_members';
            $sql = "SELECT DISTINCT c.id, c.campaign_name
                FROM `$campaigns` c
                INNER JOIN `$members` m ON m.campaign_id = c.id
                WHERE m.user_id = %d
                AND m.status = 'active'
                AND m.role IN ('Maker', 'Checker', 'Admin')
                ORDER BY c.campaign_name ASC";

            return $wpdb->get_results($wpdb->prepare($sql, absint($user_id)));
        }

        private static function get_latest_group_document($group_id) {
            global $wpdb;

            if (!self::is_uuid($group_id) || !self::table_exists()) {
                return null;
            }

            $table = self::table_name();
            return $wpdb->get_row(
                $wpdb->prepare(
                    "SELECT * FROM `$table`
                    WHERE document_group_id = %s
                    ORDER BY version DESC
                    LIMIT 1",
                    $group_id
                )
            );
        }

        private static function insert_document_version(
            $group_id,
            $scope,
            $category,
            $campaign_id,
            $display_name,
            $stored_file,
            $filename,
            $checksum,
            $ruleset_version,
            $source,
            $effective_date,
            $is_sample_demo
        ) {
            global $wpdb;

            $table = self::table_name();
            if ($wpdb->query('START TRANSACTION') === false) {
                return new WP_Error(
                    'bcai_reference_transaction',
                    'A metadata transaction could not be started.'
                );
            }

            $latest = $wpdb->get_row(
                $wpdb->prepare(
                    "SELECT * FROM `$table`
                    WHERE document_group_id = %s
                    ORDER BY version DESC
                    LIMIT 1
                    FOR UPDATE",
                    $group_id
                )
            );

            if (
                $latest &&
                (
                    $latest->scope !== $scope ||
                    $latest->category !== $category ||
                    (int) $latest->campaign_id !== (int) $campaign_id
                )
            ) {
                $wpdb->query('ROLLBACK');
                return new WP_Error('bcai_reference_group_scope', 'The document group scope changed.');
            }

            $version = $latest ? ((int) $latest->version + 1) : 1;
            if ($latest) {
                $archived = $wpdb->update(
                    $table,
                    array(
                        'status' => 'archived',
                        'updated_at' => current_time('mysql')
                    ),
                    array(
                        'document_group_id' => $group_id,
                        'status' => 'active'
                    ),
                    array('%s', '%s'),
                    array('%s', '%s')
                );

                if ($archived === false) {
                    $wpdb->query('ROLLBACK');
                    return new WP_Error('bcai_reference_archive_previous', 'The previous version could not be archived.');
                }
            }

            $now = current_time('mysql');
            $inserted = $wpdb->insert(
                $table,
                array(
                    'document_group_id' => $group_id,
                    'scope' => $scope,
                    'category' => $category,
                    'campaign_id' => absint($campaign_id),
                    'display_name' => $display_name,
                    'storage_key' => $stored_file['storage_key'],
                    'filename' => $filename,
                    'mime_type' => $stored_file['mime_type'],
                    'checksum_sha256' => $checksum,
                    'version' => $version,
                    'ruleset_version' => in_array(
                        $category,
                        array('mas_source_document', 'mas_ruleset'),
                        true
                    ) ? $ruleset_version : null,
                    'source' => $source !== '' ? $source : null,
                    'effective_date' => $effective_date !== '' ? $effective_date : null,
                    'status' => 'active',
                    'uploaded_by' => get_current_user_id(),
                    'is_sample_demo' => $is_sample_demo ? 1 : 0,
                    'created_at' => $now,
                    'updated_at' => $now
                ),
                array(
                    '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%s',
                    '%d', '%s', '%s', '%s', '%s', '%d', '%d', '%s', '%s'
                )
            );

            if ($inserted !== 1) {
                $wpdb->query('ROLLBACK');
                return new WP_Error('bcai_reference_insert', 'The reference metadata row could not be inserted.');
            }

            if ($wpdb->query('COMMIT') === false) {
                $wpdb->query('ROLLBACK');
                return new WP_Error('bcai_reference_commit', 'The reference metadata transaction could not be committed.');
            }

            return true;
        }

        private static function archive_document($document_id) {
            global $wpdb;

            $table = self::table_name();
            $updated = $wpdb->update(
                $table,
                array(
                    'status' => 'archived',
                    'updated_at' => current_time('mysql')
                ),
                array(
                    'id' => absint($document_id),
                    'status' => 'active'
                ),
                array('%s', '%s'),
                array('%d', '%s')
            );

            return $updated === 1;
        }

        private static function cleanup_new_file($storage_key, $scope, $campaign_id) {
            $removed = BCAI_Private_Reference_Storage::delete_file(
                $storage_key,
                $scope,
                $campaign_id
            );

            return !is_wp_error($removed) && $removed === true;
        }

        private static function fail_after_upload($reason, $cleanup_succeeded) {
            if (!$cleanup_succeeded) {
                error_log('Brand Compliance AI: a new Reference Library file could not be cleaned up after a failed metadata operation.');
                wp_die(
                    esc_html($reason) . ' Cleanup of the newly uploaded private file also failed; an administrator must review storage.',
                    '',
                    array('response' => 500)
                );
            }

            wp_die(
                esc_html($reason) . ' The newly uploaded private file was removed.',
                '',
                array('response' => 500)
            );
        }

        private static function valid_scope_category($scope, $campaign_id, $category) {
            $categories = self::categories_for_scope($scope);

            if (!isset($categories[$category])) {
                return false;
            }

            if ($scope === 'system') {
                return absint($campaign_id) === 0;
            }

            return $scope === 'campaign' && absint($campaign_id) > 0;
        }

        private static function categories_for_scope($scope) {
            if ($scope === 'system') {
                return array(
                    'official_client_logo' => self::$categories['official_client_logo'],
                    'mas_source_document' => self::$categories['mas_source_document'],
                    'mas_ruleset' => self::$categories['mas_ruleset']
                );
            }

            if ($scope === 'campaign') {
                return array(
                    'partner_whitelist' => self::$categories['partner_whitelist'],
                    'brand_guideline' => self::$categories['brand_guideline'],
                    'compliance_document' => self::$categories['compliance_document']
                );
            }

            return array();
        }

        private static function extension_matches_category($extension, $category) {
            $logo_categories = array('official_client_logo', 'partner_whitelist');
            $logo_extensions = array('jpg', 'jpeg', 'png', 'webp');
            $document_extensions = array('pdf', 'doc', 'docx');

            if (in_array($category, $logo_categories, true)) {
                return in_array($extension, $logo_extensions, true);
            }

            return in_array($extension, $document_extensions, true);
        }

        private static function normalize_effective_date($date) {
            if (!is_string($date) || $date === '') {
                return '';
            }

            $parsed = DateTime::createFromFormat('!Y-m-d', $date);
            $errors = DateTime::getLastErrors();

            if (
                !$parsed ||
                ($errors && ($errors['warning_count'] || $errors['error_count'])) ||
                $parsed->format('Y-m-d') !== $date
            ) {
                return new WP_Error('bcai_reference_date', 'The effective date is invalid.');
            }

            return $date;
        }

        private static function valid_ruleset_version($version) {
            return is_string($version) &&
                preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,63}$/', $version) === 1;
        }

        private static function is_uuid($value) {
            return is_string($value) &&
                preg_match(
                    '/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/',
                    $value
                ) === 1;
        }

        private static function campaign_exists($campaign_id) {
            global $wpdb;

            $table = $wpdb->prefix . 'bcai_campaigns';
            return (bool) $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT id FROM `$table` WHERE id = %d LIMIT 1",
                    absint($campaign_id)
                )
            );
        }

        private static function table_exists() {
            global $wpdb;

            $table = self::table_name();
            return $wpdb->get_var(
                $wpdb->prepare(
                    'SHOW TABLES LIKE %s',
                    $wpdb->esc_like($table)
                )
            ) === $table;
        }

        private static function redirect_with_notice($notice) {
            $url = add_query_arg(
                array(
                    'page' => self::PAGE_SLUG,
                    'notice' => sanitize_key($notice)
                ),
                admin_url('admin.php')
            );

            wp_safe_redirect($url);
            exit;
        }

        private static function render_notice() {
            $notice = isset($_GET['notice']) && is_string($_GET['notice'])
                ? sanitize_key(wp_unslash($_GET['notice']))
                : '';
            $messages = array(
                'initialized' => array('success', 'Reference Library metadata is ready.'),
                'uploaded' => array('success', 'Reference document saved privately.'),
                'archived' => array('success', 'Reference document archived. No private file was deleted.')
            );

            if (!isset($messages[$notice])) {
                return;
            }

            echo '<div class="notice notice-' . esc_attr($messages[$notice][0]) . ' is-dismissible"><p>' .
                esc_html($messages[$notice][1]) . '</p></div>';
        }
    }

    BCAI_Reference_Library::init();
}
