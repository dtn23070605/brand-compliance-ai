<?php
/**
 * Plugin Name: Brand Compliance AI
 * Description: Maker-Checker marketing asset compliance platform.
 * Version: 1.0.0
 * Author: Brand Compliance AI Team
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!defined('BCAI_DB_VERSION')) {
    define('BCAI_DB_VERSION', '5');
}
require_once __DIR__ . '/includes/class-bcai-private-reference-storage.php';
require_once __DIR__ . '/includes/class-bcai-reference-library.php';
require_once __DIR__ . '/includes/class-bcai-gemini-adapter.php';
require_once __DIR__ . '/includes/class-bcai-ui-polish.php';
require_once __DIR__ . '/includes/class-bcai-workflow-extensions.php';
require_once __DIR__ . '/includes/class-bcai-seo-security.php';

/**
 * Route each role to its dedicated Brand Compliance AI workspace right after login.
 */
function bcai_role_login_redirect($redirect_to, $requested_redirect_to, $user) {
    if (!($user instanceof WP_User)) {
        return $redirect_to;
    }

    // Preserve explicit deep links into specific plugin pages or frontend pages.
    if (
        is_string($requested_redirect_to) &&
        $requested_redirect_to !== '' &&
        strpos($requested_redirect_to, 'page=bcai-') !== false
    ) {
        return $requested_redirect_to;
    }

    if (user_can($user, 'manage_options')) {
        return admin_url('admin.php?page=bcai-dashboard');
    }

    global $wpdb;
    $members_table = $wpdb->prefix . 'bcai_campaign_members';
    $roles = $wpdb->get_col(
        $wpdb->prepare(
            "SELECT DISTINCT role FROM {$members_table} WHERE user_id = %d AND status = 'active'",
            (int) $user->ID
        )
    );

    if (in_array('Checker', (array) $roles, true)) {
        return admin_url('admin.php?page=bcai-assessment');
    }
    if (in_array('Maker', (array) $roles, true)) {
        return admin_url('admin.php?page=bcai-assets');
    }

    return $redirect_to;
}
add_filter('login_redirect', 'bcai_role_login_redirect', 10, 3);



/**
 * Register Brand Compliance AI admin menu.
 */
function bcai_register_admin_menu() {
    add_menu_page(
        'Brand Compliance AI',
        'Brand Compliance AI',
        'manage_options',
        'bcai-dashboard',
        'bcai_render_dashboard',
        'dashicons-shield-alt',
        25
    );
}
add_action('admin_menu', 'bcai_register_admin_menu');

/**
 * Get the current plugin page slug from the admin request.
 */
function bcai_get_admin_page_slug() {
    return isset($_GET['page']) && is_string($_GET['page'])
        ? sanitize_key(wp_unslash($_GET['page']))
        : '';
}

/**
 * Check whether the current request is the Campaign Management list screen.
 */
function bcai_is_campaign_list_screen() {
    return bcai_get_admin_page_slug() === 'bcai-campaigns' && !isset($_GET['campaign_id']);
}

/**
 * Check whether the current request is the Assets screen.
 */
function bcai_is_assets_screen() {
    return bcai_get_admin_page_slug() === 'bcai-assets';
}

/**
 * Check whether the current request is the Asset Assessment screen.
 */
function bcai_is_assessment_screen() {
    return bcai_get_admin_page_slug() === 'bcai-assessment';
}

/**
 * Check whether the current request is the Audit Trail screen.
 */
function bcai_is_audit_screen() {
    return bcai_get_admin_page_slug() === 'bcai-audit';
}

/**
 * Check whether the current request is the Team & Roles screen.
 */
function bcai_is_team_screen() {
    return bcai_get_admin_page_slug() === 'bcai-team';
}

/**
 * Add a custom application shell only to the redesigned plugin screens.
 */
function bcai_add_custom_shell_body_class($classes) {
    $page = bcai_get_admin_page_slug();

    if (
        $page === 'bcai-dashboard' ||
        $page === 'bcai-campaigns' ||
        bcai_is_assets_screen() ||
        bcai_is_assessment_screen() ||
        bcai_is_audit_screen() ||
        bcai_is_team_screen() ||
        $page === 'bcai-reference-library'
    ) {
        $classes .= ' bcai-custom-shell';
    }

    return $classes;
}
add_filter('admin_body_class', 'bcai_add_custom_shell_body_class');

/**
 * Render the shared application navigation and open the page content area.
 */
function bcai_render_app_shell_start($active_page) {
    $is_maker_workspace = bcai_is_maker_workspace();
    if (current_user_can('manage_options')) {
        $brand_page = 'bcai-dashboard';
    } elseif ($is_maker_workspace) {
        $brand_page = 'bcai-assets';
    } else {
        $brand_page = 'bcai-assessment';
    }
    $reference_page_url = bcai_user_has_active_reference_membership()
        ? bcai_get_reference_library_shortcode_permalink()
        : '';
    $workspace_items = array(
        array('dashboard', 'Dashboard', 'bcai-dashboard', 'manage_options', 'dashicons-dashboard'),
        array('campaigns', 'Campaigns', 'bcai-campaigns', 'manage_options', 'dashicons-megaphone'),
        array('assets', $is_maker_workspace ? 'My Assets' : 'Assets', 'bcai-assets', 'read', 'dashicons-format-image'),
        array('assessment', 'Asset Assessment', 'bcai-assessment', 'read', 'dashicons-clipboard'),
    );
    $admin_items = array(
        array('audit', 'Audit Trail', 'bcai-audit', 'manage_options', 'dashicons-list-view'),
        array('reference', 'Reference Library', 'bcai-reference-library', 'manage_options', 'dashicons-media-document'),
        array('team', 'Team & Roles', 'bcai-team', 'manage_options', 'dashicons-groups'),
    );
    ?>
    <div class="bcai-app-shell">
        <aside class="bcai-sidebar">
            <a class="bcai-sidebar-brand" href="<?php echo esc_url(admin_url('admin.php?page=' . $brand_page)); ?>">
                <span class="bcai-brand-mark" aria-hidden="true">
                    <img class="bcai-vnuis-shield" width="32" height="32" src="<?php echo esc_url(BCAI_UI_Polish::shield_url()); ?>" alt="Brand Compliance AI" />
                </span>
                <span class="bcai-brand-text-wrap">
                    <span class="bcai-brand-name">Brand Compliance<span>AI</span></span>
                    <span class="bcai-brand-sub">Governance Platform</span>
                </span>
            </a>

            <p class="bcai-sidebar-label"><?php echo esc_html($is_maker_workspace ? 'MY WORKSPACE' : 'WORKSPACE'); ?></p>
            <nav class="bcai-sidebar-nav" aria-label="Brand Compliance AI navigation">
                <?php foreach ($workspace_items as $item) : ?>
                    <?php if (
                        current_user_can($item[3]) &&
                        !($is_maker_workspace && $item[0] === 'assessment')
                    ) : ?>
                        <a class="<?php echo $active_page === $item[0] ? 'is-active' : ''; ?>"
                           href="<?php echo esc_url(admin_url('admin.php?page=' . $item[2])); ?>"
                           <?php echo $active_page === $item[0] ? 'aria-current="page"' : ''; ?>>
                            <span class="dashicons <?php echo esc_attr($item[4]); ?>" aria-hidden="true"></span>
                            <span><?php echo esc_html($item[1]); ?></span>
                        </a>
                    <?php endif; ?>
                <?php endforeach; ?>
                <?php if ($reference_page_url !== '') : ?>
                    <a href="<?php echo esc_url($reference_page_url); ?>">
                        <span class="dashicons dashicons-media-document" aria-hidden="true"></span>
                        <span>Reference Documents</span>
                    </a>
                <?php endif; ?>
            </nav>

            <?php if (current_user_can('manage_options')) : ?>
                <p class="bcai-sidebar-label bcai-sidebar-admin-label">ADMINISTRATION</p>
                <nav class="bcai-sidebar-nav" aria-label="Administration">
                    <?php foreach ($admin_items as $item) : ?>
                        <a class="<?php echo $active_page === $item[0] ? 'is-active' : ''; ?>"
                           href="<?php echo esc_url(admin_url('admin.php?page=' . $item[2])); ?>"
                           <?php echo $active_page === $item[0] ? 'aria-current="page"' : ''; ?>>
                            <span class="dashicons <?php echo esc_attr($item[4]); ?>" aria-hidden="true"></span>
                            <span><?php echo esc_html($item[1]); ?></span>
                        </a>
                    <?php endforeach; ?>
                </nav>
            <?php endif; ?>

            <?php
            $bcai_current_user = wp_get_current_user();
            $bcai_role_label   = BCAI_UI_Polish::get_current_user_role_label();
            ?>
            <div class="bcai-sidebar-user-card">
                <div class="bcai-sidebar-user-top">
                    <span class="bcai-sidebar-footer-mark" aria-hidden="true">
                        <img width="24" height="24" src="<?php echo esc_url(BCAI_UI_Polish::shield_url()); ?>" alt="Brand Compliance AI" />
                    </span>
                    <div class="bcai-sidebar-user-meta">
                        <div class="bcai-sidebar-user-name"><?php echo esc_html($bcai_current_user->display_name ?: $bcai_current_user->user_login); ?></div>
                        <span class="bcai-sidebar-role-badge"><?php echo esc_html($bcai_role_label); ?></span>
                    </div>
                </div>
                <a class="bcai-sidebar-signout" href="<?php echo esc_url(wp_logout_url(wp_login_url())); ?>">
                    <span class="dashicons dashicons-exit" aria-hidden="true"></span>
                    <span>Sign out</span>
                </a>
            </div>
        </aside>
        <main class="bcai-app-main">
    <?php
}

/**
 * Close the shared application shell.
 */
function bcai_render_app_shell_end() {
    ?>
        </main>
    </div>
    <?php
}

/**
 * Register Audit Trail submenu.
 */
function bcai_register_audit_menu() {

    add_submenu_page(
        'bcai-dashboard',
        'Audit Trail',
        'Audit Trail',
        'manage_options',
        'bcai-audit',
        'bcai_render_audit'
    );
}

add_action('admin_menu', 'bcai_register_audit_menu');
/**
 * Display Audit Trail.
 */
function bcai_render_audit() {

    if (!current_user_can('manage_options')) {
        wp_die('You do not have permission.');
    }

    global $wpdb;

    $logs_table = $wpdb->prefix . 'bcai_audit_logs';
    $campaigns_table = $wpdb->prefix . 'bcai_campaigns';

    $logs = $wpdb->get_results(
        "SELECT *
         FROM {$logs_table}
         ORDER BY id DESC
         LIMIT 200"
    );

    ?>
    <?php bcai_render_app_shell_start('audit'); ?>
    <div class="wrap bcai-audit-page">
        <header class="bcai-app-page-header">
            <div>
                <span class="bcai-eyebrow">ADMINISTRATION</span>
                <h1>Audit Trail</h1>
                <p>Review recorded system activities across campaigns and assets.</p>
            </div>
        </header>

        <section class="bcai-panel bcai-audit-panel" aria-label="Audit records">
            <div class="bcai-panel-heading">
                <div>
                    <h2>Activity records</h2>
                    <p>Recorded actions, related items, and timestamps.</p>
                </div>
            </div>
            <div class="bcai-table-wrapper">
                <table class="widefat striped bcai-audit-table">

            <thead>
                <tr>
                    <th>ID</th>
                    <th>Campaign</th>
                    <th>Asset Version ID</th>
                    <th>User</th>
                    <th>Role</th>
                    <th>Action</th>
                    <th>Details</th>
                    <th>Date & Time</th>
                </tr>
            </thead>

            <tbody>

                <?php if ($logs) : ?>

                    <?php foreach ($logs as $log) : ?>

                        <?php
                        $user = get_userdata($log->actor_id);

                        $campaign = $wpdb->get_row(
                            $wpdb->prepare(
                                "SELECT campaign_name
                                 FROM {$campaigns_table}
                                 WHERE id = %d",
                                $log->campaign_id
                            )
                        );
                        ?>

                        <tr>

                            <td class="bcai-audit-id">
                                <?php echo esc_html($log->id); ?>
                            </td>

                            <td class="bcai-audit-campaign">
                                <?php
                                echo $campaign
                                    ? esc_html($campaign->campaign_name)
                                    : 'Unknown';
                                ?>
                            </td>

                            <td class="bcai-audit-asset">
                                <?php
                                echo $log->asset_version_id
                                    ? '<span>' . esc_html($log->asset_version_id) . '</span>'
                                    : '—';
                                ?>
                            </td>

                            <td class="bcai-audit-user">
                                <?php
                                echo $user
                                    ? esc_html($user->display_name)
                                    : 'Unknown';
                                ?>
                            </td>

                            <td class="bcai-audit-role">
                                <span><?php echo esc_html($log->actor_role); ?></span>
                            </td>

                            <td class="bcai-audit-action">
                                <span class="bcai-audit-action-label"
                                      data-action="<?php echo esc_attr(sanitize_key($log->action)); ?>">
                                    <?php
                                    echo esc_html(
                                        ucwords(str_replace('_', ' ', $log->action))
                                    );
                                    ?>
                                </span>
                            </td>

                            <td class="bcai-audit-details">
                                <?php echo BCAI_UI_Polish::format_audit_details($log->action, $log->details); ?>
                            </td>

                            <td class="bcai-audit-timestamp">
                                <?php echo esc_html($log->created_at); ?>
                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php else : ?>

                    <tr>
                        <td class="bcai-audit-empty" colspan="8">
                            No activity has been recorded yet.
                        </td>
                    </tr>

                <?php endif; ?>

            </tbody>

                </table>
            </div>
        </section>
    </div>
    <?php bcai_render_app_shell_end(); ?>
    <?php
}
/**
 * Render the plugin dashboard.
 */

function bcai_render_dashboard() {

    // Only administrators can access the system dashboard.
    if (!current_user_can('manage_options')) {
        wp_die('You do not have permission to access the Dashboard.');
    }

    global $wpdb;

    $campaigns_table = $wpdb->prefix . 'bcai_campaigns';
    $assets_table = $wpdb->prefix . 'bcai_asset_versions';

    // Get real dashboard statistics.
    $total_campaigns = (int) $wpdb->get_var(
        "SELECT COUNT(*) FROM $campaigns_table"
    );

    $total_assets = (int) $wpdb->get_var(
        "SELECT COUNT(*) FROM $assets_table"
    );

    $pending_reviews = (int) $wpdb->get_var(
        "SELECT COUNT(*) FROM $assets_table WHERE status = 'in_review'"
    );

    $approved_assets = (int) $wpdb->get_var(
        "SELECT COUNT(*) FROM $assets_table WHERE status = 'approved'"
    );

    $released_assets = (int) $wpdb->get_var(
        "SELECT COUNT(*) FROM $assets_table WHERE status = 'released'"
    );

    $workflow_scale = max(
        1,
        $pending_reviews,
        $approved_assets,
        $released_assets
    );
    $pending_width = (int) round($pending_reviews / $workflow_scale * 100);
    $approved_width = (int) round($approved_assets / $workflow_scale * 100);
    $released_width = (int) round($released_assets / $workflow_scale * 100);

    $logs_table = $wpdb->prefix . 'bcai_audit_logs';
    $recent_activities = $wpdb->get_results(
        "SELECT logs.action, logs.details, logs.actor_role,
                logs.asset_version_id, logs.created_at,
                users.display_name AS actor_name,
                campaigns.campaign_name
         FROM {$logs_table} AS logs
         LEFT JOIN {$wpdb->users} AS users
             ON users.ID = logs.actor_id
         LEFT JOIN {$campaigns_table} AS campaigns
             ON campaigns.id = logs.campaign_id
         ORDER BY logs.id DESC
         LIMIT 6"
    );

    $recent_activity_error = $wpdb->last_error;
    $current_user = wp_get_current_user();

    ?>

    <?php bcai_render_app_shell_start('dashboard'); ?>
    <div class="wrap bcai-dashboard-page">
        <header class="bcai-page-heading bcai-app-page-header">
            <div>
                <nav class="bcai-dashboard-breadcrumbs" aria-label="Breadcrumb">
                    <span>Workspace</span>
                    <span class="bcai-dashboard-breadcrumb-separator" aria-hidden="true">/</span>
                    <span aria-current="page">Dashboard</span>
                </nav>
                <span class="bcai-eyebrow">OVERVIEW</span>
                <h1>Dashboard</h1>
                <p>Monitor campaign activity and asset review progress.</p>
            </div>
            <div class="bcai-dashboard-header-tools">
                <a class="button button-primary bcai-header-action"
                   href="<?php echo esc_url(admin_url('admin.php?page=bcai-campaigns')); ?>">
                    Manage campaigns
                </a>
                <div class="bcai-dashboard-account">
                    <span class="dashicons dashicons-admin-users" aria-hidden="true"></span>
                    <span>
                        <strong><?php echo esc_html($current_user->display_name); ?></strong>
                        <small>Administrator access</small>
                    </span>
                </div>
            </div>
        </header>

        <section class="bcai-dashboard-kpis" aria-label="Campaign and asset statistics">
            <div class="bcai-dashboard-kpi-heading">
                <div>
                    <h2>Portfolio overview</h2>
                    <p>Live campaign and asset totals</p>
                </div>
            </div>
            <div class="bcai-kpi-grid bcai-dashboard-kpi-grid">
                <article class="bcai-kpi-card">
                    <span class="bcai-kpi-icon dashicons dashicons-megaphone" aria-hidden="true"></span>
                    <div>
                        <h3>Total Campaigns</h3>
                        <p><?php echo esc_html($total_campaigns); ?></p>
                    </div>
                </article>
                <article class="bcai-kpi-card">
                    <span class="bcai-kpi-icon dashicons dashicons-format-image" aria-hidden="true"></span>
                    <div>
                        <h3>Total Asset Versions</h3>
                        <p><?php echo esc_html($total_assets); ?></p>
                    </div>
                </article>
                <article class="bcai-kpi-card">
                    <span class="bcai-kpi-icon is-pending dashicons dashicons-clock" aria-hidden="true"></span>
                    <div>
                        <h3>Pending Reviews</h3>
                        <p><?php echo esc_html($pending_reviews); ?></p>
                    </div>
                </article>
                <article class="bcai-kpi-card">
                    <span class="bcai-kpi-icon is-approved dashicons dashicons-yes-alt" aria-hidden="true"></span>
                    <div>
                        <h3>Approved Assets</h3>
                        <p><?php echo esc_html($approved_assets); ?></p>
                    </div>
                </article>
                <article class="bcai-kpi-card">
                    <span class="bcai-kpi-icon is-released dashicons dashicons-unlock" aria-hidden="true"></span>
                    <div>
                        <h3>Released Assets</h3>
                        <p><?php echo esc_html($released_assets); ?></p>
                    </div>
                </article>
            </div>
        </section>

        <div class="bcai-dashboard-support-grid">
            <section class="bcai-panel bcai-dashboard-workflow-panel">
                <div class="bcai-panel-heading">
                    <div>
                        <h2>Workflow snapshot</h2>
                        <p>Relative counts for the displayed asset statuses.</p>
                    </div>
                </div>

                <div class="bcai-dashboard-workflow-list">
                    <div class="bcai-dashboard-workflow-item">
                        <div class="bcai-dashboard-workflow-label">
                            <span><span class="bcai-workflow-dot is-pending"></span>Pending reviews</span>
                            <strong><?php echo esc_html($pending_reviews); ?></strong>
                        </div>
                        <div class="bcai-dashboard-workflow-track"
                             role="progressbar"
                             aria-label="Pending reviews compared with the largest displayed status count"
                             aria-valuemin="0"
                             aria-valuemax="<?php echo esc_attr($workflow_scale); ?>"
                             aria-valuenow="<?php echo esc_attr($pending_reviews); ?>">
                            <span class="is-pending"
                                  style="width: <?php echo esc_attr($pending_width); ?>%;"></span>
                        </div>
                    </div>
                    <div class="bcai-dashboard-workflow-item">
                        <div class="bcai-dashboard-workflow-label">
                            <span><span class="bcai-workflow-dot is-approved"></span>Approved</span>
                            <strong><?php echo esc_html($approved_assets); ?></strong>
                        </div>
                        <div class="bcai-dashboard-workflow-track"
                             role="progressbar"
                             aria-label="Approved assets compared with the largest displayed status count"
                             aria-valuemin="0"
                             aria-valuemax="<?php echo esc_attr($workflow_scale); ?>"
                             aria-valuenow="<?php echo esc_attr($approved_assets); ?>">
                            <span class="is-approved"
                                  style="width: <?php echo esc_attr($approved_width); ?>%;"></span>
                        </div>
                    </div>
                    <div class="bcai-dashboard-workflow-item">
                        <div class="bcai-dashboard-workflow-label">
                            <span><span class="bcai-workflow-dot is-released"></span>Released</span>
                            <strong><?php echo esc_html($released_assets); ?></strong>
                        </div>
                        <div class="bcai-dashboard-workflow-track"
                             role="progressbar"
                             aria-label="Released assets compared with the largest displayed status count"
                             aria-valuemin="0"
                             aria-valuemax="<?php echo esc_attr($workflow_scale); ?>"
                             aria-valuenow="<?php echo esc_attr($released_assets); ?>">
                            <span class="is-released"
                                  style="width: <?php echo esc_attr($released_width); ?>%;"></span>
                        </div>
                    </div>
                </div>
                <p class="bcai-dashboard-chart-note">
                    Bars are scaled to the largest of these three counts; they do not represent all asset statuses.
                </p>
            </section>

            <section class="bcai-panel bcai-dashboard-activity-panel">
                <div class="bcai-panel-heading">
                    <div>
                        <h2>Recent activity</h2>
                        <p>Latest recorded campaign and asset actions.</p>
                    </div>
                    <a class="button bcai-dashboard-audit-link"
                       href="<?php echo esc_url(admin_url('admin.php?page=bcai-audit')); ?>">
                        View Audit Trail
                    </a>
                </div>

                <?php if ($recent_activity_error) : ?>
                    <div class="notice notice-error">
                        <p>
                            Could not load recent activity:
                            <?php echo esc_html($recent_activity_error); ?>
                        </p>
                    </div>
                <?php elseif ($recent_activities) : ?>
                    <div class="bcai-table-wrapper">
                        <table class="widefat striped bcai-dashboard-activity-table">
                            <thead>
                                <tr>
                                    <th>Activity</th>
                                    <th>Campaign</th>
                                    <th>User</th>
                                    <th>Role</th>
                                    <th>Date &amp; Time</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($recent_activities as $activity) : ?>
                                    <tr>
                                        <td class="bcai-dashboard-activity-details">
                                            <strong>
                                                <span class="bcai-dashboard-action-badge"
                                                      data-action="<?php echo esc_attr(sanitize_key($activity->action)); ?>">
                                                    <?php
                                                    echo esc_html(
                                                        ucwords(str_replace('_', ' ', $activity->action))
                                                    );
                                                    ?>
                                                </span>
                                            </strong>
                                            <?php if (!empty($activity->details)) : ?>
                                                <span><?php echo esc_html($activity->details); ?></span>
                                            <?php endif; ?>
                                            <?php if ($activity->asset_version_id) : ?>
                                                <small>Asset version #<?php echo esc_html($activity->asset_version_id); ?></small>
                                            <?php endif; ?>
                                        </td>
                                        <td class="bcai-dashboard-activity-campaign">
                                            <?php
                                            echo $activity->campaign_name
                                                ? esc_html($activity->campaign_name)
                                                : 'Unknown';
                                            ?>
                                        </td>
                                        <td class="bcai-dashboard-activity-user">
                                            <?php
                                            echo $activity->actor_name
                                                ? esc_html($activity->actor_name)
                                                : 'Unknown';
                                            ?>
                                        </td>
                                        <td>
                                            <span class="bcai-dashboard-activity-role"
                                                  data-role="<?php echo esc_attr(sanitize_key($activity->actor_role)); ?>">
                                                <?php echo esc_html($activity->actor_role); ?>
                                            </span>
                                        </td>
                                        <td class="bcai-dashboard-activity-time">
                                            <?php echo esc_html($activity->created_at); ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else : ?>
                    <div class="bcai-dashboard-activity-empty">
                        No activity has been recorded yet.
                    </div>
                <?php endif; ?>
            </section>
        </div>
    </div>
    <?php bcai_render_app_shell_end(); ?>

    <?php
}


/**
 * Create the append-only per-check override table.
 */
function bcai_create_assessment_overrides_table() {
    global $wpdb;

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';

    $table = $wpdb->prefix . 'bcai_assessment_overrides';
    $charset_collate = $wpdb->get_charset_collate();
    $sql = "CREATE TABLE $table (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        asset_version_id BIGINT UNSIGNED NOT NULL,
        score_id BIGINT UNSIGNED NOT NULL,
        check_type VARCHAR(50) NOT NULL,
        checker_id BIGINT UNSIGNED NOT NULL,
        original_score INT NOT NULL,
        original_result VARCHAR(30) NOT NULL,
        overridden_result VARCHAR(30) NOT NULL,
        reason TEXT NOT NULL,
        created_at DATETIME NOT NULL,
        PRIMARY KEY  (id),
        KEY asset_version_id (asset_version_id),
        KEY score_id (score_id),
        KEY checker_id (checker_id)
    ) ENGINE=InnoDB $charset_collate;";

    dbDelta($sql);

    $status = $wpdb->get_row(
        $wpdb->prepare(
            'SHOW TABLE STATUS WHERE Name = %s',
            $table
        )
    );

    return $status &&
        isset($status->Engine) &&
        strtolower((string) $status->Engine) === 'innodb';
}

/**
 * Ensure asset versions can refer to their private artwork attachment.
 */
function bcai_ensure_asset_attachment_schema() {
    global $wpdb;

    $table = $wpdb->prefix . 'bcai_asset_versions';
    $column = $wpdb->get_var(
        $wpdb->prepare(
            "SHOW COLUMNS FROM `{$table}` LIKE %s",
            'attachment_id'
        )
    );

    if (!$column) {
        $result = $wpdb->query(
            "ALTER TABLE `{$table}`
             ADD COLUMN attachment_id BIGINT UNSIGNED NULL,
             ADD KEY attachment_id (attachment_id)"
        );

        if ($result === false) {
            return false;
        }
    }

    $column = $wpdb->get_var(
        $wpdb->prepare(
            "SHOW COLUMNS FROM `{$table}` LIKE %s",
            'attachment_id'
        )
    );
    $index = $wpdb->get_var(
        $wpdb->prepare(
            "SHOW INDEX FROM `{$table}` WHERE Key_name = %s",
            'attachment_id'
        )
    );

    if (!$index) {
        $result = $wpdb->query(
            "ALTER TABLE `{$table}` ADD KEY attachment_id (attachment_id)"
        );

        if ($result === false) {
            return false;
        }
    }

    return (bool) $column && (bool) $wpdb->get_var(
        $wpdb->prepare(
            "SHOW INDEX FROM `{$table}` WHERE Key_name = %s",
            'attachment_id'
        )
    );
}

/**
 * Backfill attachment IDs only when an existing upload maps unambiguously.
 */
function bcai_backfill_asset_attachment_ids() {
    global $wpdb;

    $assets_table = $wpdb->prefix . 'bcai_asset_versions';
    $attachments_table = $wpdb->postmeta;
    $assets = $wpdb->get_results(
        "SELECT id, file_path, attachment_id
         FROM {$assets_table}
         WHERE file_path <> ''
         AND file_path NOT LIKE 'private:%'
         ORDER BY id ASC"
    );

    if ($wpdb->last_error !== '') {
        return false;
    }

    $unresolved_ids = array();
    $allowed_mimes = array(
        'image/jpeg',
        'image/png',
        'image/webp',
        'application/pdf'
    );

    foreach ($assets as $asset) {
        $attachment_id = !empty($asset->attachment_id)
            ? (int) $asset->attachment_id
            : attachment_url_to_postid($asset->file_path);
        $attachment = $attachment_id ? get_post($attachment_id) : null;
        $storage_key = $attachment_id
            ? get_post_meta($attachment_id, '_bcai_private_artwork_key', true)
            : '';
        $cleanup_complete = $attachment_id
            ? get_post_meta(
                $attachment_id,
                '_bcai_legacy_public_cleanup_complete',
                true
            )
            : '';
        $files_removed = $attachment_id
            ? get_post_meta(
                $attachment_id,
                '_bcai_legacy_public_files_removed',
                true
            )
            : '';
        $attachment_url = $attachment_id
            ? wp_get_attachment_url($attachment_id)
            : false;
        $file = $attachment_id
            ? get_attached_file($attachment_id)
            : false;
        $relative_file = $attachment_id
            ? get_post_meta($attachment_id, '_wp_attached_file', true)
            : '';

        if (
            $attachment &&
            $attachment->post_type === 'attachment' &&
            is_string($storage_key) &&
            $storage_key !== '' &&
            (
                $cleanup_complete === '1' ||
                $files_removed === '1'
            )
        ) {
            $matching_asset_count = (int) $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT COUNT(*)
                     FROM {$assets_table}
                     WHERE file_path = %s",
                    $asset->file_path
                )
            );

            if ($wpdb->last_error !== '' || $matching_asset_count !== 1) {
                $unresolved_ids[] = (int) $asset->id;
                continue;
            }

            if (empty($asset->attachment_id)) {
                $updated = $wpdb->update(
                    $assets_table,
                    array('attachment_id' => (int) $attachment_id),
                    array(
                        'id' => (int) $asset->id,
                        'attachment_id' => null
                    ),
                    array('%d'),
                    array('%d', '%d')
                );
                $stored_attachment_id = $wpdb->get_var(
                    $wpdb->prepare(
                        "SELECT attachment_id
                         FROM {$assets_table}
                         WHERE id = %d",
                        (int) $asset->id
                    )
                );

                if (
                    $updated === false ||
                    $wpdb->last_error !== '' ||
                    (int) $stored_attachment_id !== (int) $attachment_id
                ) {
                    $unresolved_ids[] = (int) $asset->id;
                    continue;
                }
            }

            $matching_attachment_asset_count = (int) $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT COUNT(*)
                     FROM {$assets_table}
                     WHERE file_path = %s
                     AND attachment_id = %d",
                    $asset->file_path,
                    (int) $attachment_id
                )
            );

            if (
                $wpdb->last_error !== '' ||
                $matching_attachment_asset_count !== 1
            ) {
                $unresolved_ids[] = (int) $asset->id;
                continue;
            }

            $cleanup = bcai_copy_legacy_artwork_to_private(
                $attachment_id,
                $asset->file_path
            );

            if (is_wp_error($cleanup)) {
                $unresolved_ids[] = (int) $asset->id;
            }
            continue;
        }

        if (
            !$attachment ||
            $attachment->post_type !== 'attachment' ||
            !is_string($attachment_url) ||
            $attachment_url !== $asset->file_path ||
            (
                (!is_string($storage_key) || $storage_key === '') &&
                (
                    !is_string($file) ||
                    !is_file($file) ||
                    !is_readable($file)
                )
            ) ||
            (
                (!is_string($relative_file) || $relative_file === '') &&
                (!is_string($storage_key) || $storage_key === '')
            ) ||
            !in_array(get_post_mime_type($attachment_id), $allowed_mimes, true)
        ) {
            $unresolved_ids[] = (int) $asset->id;
            continue;
        }

        $same_attachment_file_count = 1;
        if (is_string($relative_file) && $relative_file !== '') {
            $same_attachment_file_count = (int) $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT COUNT(*)
                     FROM {$attachments_table}
                     WHERE meta_key = %s
                     AND meta_value = %s",
                    '_wp_attached_file',
                    $relative_file
                )
            );
        }
        $same_asset_url_count = (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*)
                 FROM {$assets_table}
                 WHERE file_path = %s",
                $asset->file_path
            )
        );

        if (
            $wpdb->last_error !== '' ||
            $same_attachment_file_count !== 1 ||
            $same_asset_url_count !== 1
        ) {
            $unresolved_ids[] = (int) $asset->id;
            continue;
        }

        if (empty($asset->attachment_id)) {
            $updated = $wpdb->update(
                $assets_table,
                array('attachment_id' => (int) $attachment_id),
                array(
                    'id' => (int) $asset->id,
                    'attachment_id' => null
                ),
                array('%d'),
                array('%d', '%d')
            );

            if ($updated === false) {
                return false;
            }
        }

        $private_copy = bcai_copy_legacy_artwork_to_private(
            (int) $attachment_id,
            $asset->file_path
        );

        if (is_wp_error($private_copy)) {
            $unresolved_ids[] = (int) $asset->id;
        }
    }

    if ($unresolved_ids) {
        $unresolved_ids = array_values(array_unique($unresolved_ids));
        $reported_ids = array_slice($unresolved_ids, 0, 100);
        error_log(
            'Brand Compliance AI: ' . count($unresolved_ids) .
            ' legacy asset version(s) remain unresolved. No public files were removed for unresolved records. ' .
            'Asset version IDs (first 100): ' . implode(',', $reported_ids)
        );

        return false;
    }

    return true;
}

/**
 * Apply the attachment schema migration and conservative backfill.
 */
function bcai_migrate_asset_attachment_schema() {
    return bcai_ensure_asset_attachment_schema() &&
        bcai_backfill_asset_attachment_ids();
}

/**
 * Create database tables when the plugin is activated.
 */
function bcai_create_tables() {
    global $wpdb;

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';

    $charset_collate = $wpdb->get_charset_collate();

    $campaigns = $wpdb->prefix . 'bcai_campaigns';
    $assets = $wpdb->prefix . 'bcai_asset_versions';
    $scores = $wpdb->prefix . 'bcai_scores';
    $decisions = $wpdb->prefix . 'bcai_decisions';
$members = $wpdb->prefix . 'bcai_campaign_members';
$jobs = $wpdb->prefix . 'bcai_scoring_jobs';
$audit = $wpdb->prefix . 'bcai_audit_logs';
    $sql_campaigns = "CREATE TABLE $campaigns (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    campaign_name VARCHAR(255) NOT NULL,
    description TEXT NULL,
    owner_id BIGINT UNSIGNED NOT NULL,
    deadline DATETIME NULL,
    guideline_ids LONGTEXT NULL,
    status VARCHAR(30) NOT NULL DEFAULT 'active',
    created_at DATETIME NOT NULL,
    PRIMARY KEY  (id),
    KEY owner_id (owner_id)
) $charset_collate;";

    $sql_assets = "CREATE TABLE $assets (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        asset_group_id BIGINT UNSIGNED NULL,
        campaign_id BIGINT UNSIGNED NOT NULL,
        version_number INT UNSIGNED NOT NULL,
        file_name VARCHAR(255) NOT NULL,
        file_path TEXT NOT NULL,
        attachment_id BIGINT UNSIGNED NULL,
        uploaded_by BIGINT UNSIGNED NOT NULL,
        status VARCHAR(30) NOT NULL DEFAULT 'draft',
        created_at DATETIME NOT NULL,
        PRIMARY KEY  (id),
        KEY campaign_id (campaign_id),
        KEY attachment_id (attachment_id)
    ) $charset_collate;";

    $sql_scores = "CREATE TABLE $scores (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        asset_version_id BIGINT UNSIGNED NOT NULL,
        check_type VARCHAR(50) NOT NULL,
        score INT NOT NULL,
        reason TEXT NULL,
        rule_reference TEXT NULL,
        model_version VARCHAR(100) NULL,
        prompt_version VARCHAR(100) NULL,
        created_at DATETIME NOT NULL,
        PRIMARY KEY  (id),
        KEY asset_version_id (asset_version_id)
    ) $charset_collate;";

    $sql_decisions = "CREATE TABLE $decisions (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        asset_version_id BIGINT UNSIGNED NOT NULL,
        actor_id BIGINT UNSIGNED NOT NULL,
        actor_role VARCHAR(30) NOT NULL,
        decision VARCHAR(30) NOT NULL,
        reason TEXT NULL,
        created_at DATETIME NOT NULL,
        PRIMARY KEY  (id),
        KEY asset_version_id (asset_version_id)
    ) $charset_collate;";


    $sql_members = "CREATE TABLE $members (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        campaign_id BIGINT UNSIGNED NOT NULL,
        user_id BIGINT UNSIGNED NULL,
        email VARCHAR(255) NOT NULL,
        role VARCHAR(30) NOT NULL,
        status VARCHAR(30) NOT NULL DEFAULT 'pending',
        invited_by BIGINT UNSIGNED NOT NULL,
        created_at DATETIME NOT NULL,
        PRIMARY KEY (id),
        KEY campaign_id (campaign_id),
        KEY user_id (user_id),
        KEY email (email)
    ) $charset_collate;";

    $sql_jobs = "CREATE TABLE $jobs (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        asset_version_id BIGINT UNSIGNED NOT NULL,
        status VARCHAR(30) NOT NULL DEFAULT 'queued',
        attempts INT UNSIGNED NOT NULL DEFAULT 0,
        last_error TEXT NULL,
        requested_by BIGINT UNSIGNED NOT NULL,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL,
        PRIMARY KEY (id),
        KEY asset_version_id (asset_version_id),
        KEY status (status)
    ) $charset_collate;";
    $sql_audit = "CREATE TABLE $audit (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        campaign_id BIGINT UNSIGNED NOT NULL,
        asset_version_id BIGINT UNSIGNED NULL,
        actor_id BIGINT UNSIGNED NOT NULL,
        actor_role VARCHAR(30) NOT NULL,
        action VARCHAR(50) NOT NULL,
        details TEXT NULL,
        created_at DATETIME NOT NULL,
        PRIMARY KEY (id),
        KEY campaign_id (campaign_id),
        KEY asset_version_id (asset_version_id),
        KEY actor_id (actor_id),
        KEY action (action)
    ) $charset_collate;";
    dbDelta($sql_campaigns);
    dbDelta($sql_assets);
    dbDelta($sql_scores);
    dbDelta($sql_decisions);
    dbDelta($sql_members);
    dbDelta($sql_jobs);
    dbDelta($sql_audit);

    if (!bcai_create_assessment_overrides_table()) {
        wp_die('Could not create the Checker assessment override table.');
    }

    if (!bcai_migrate_asset_attachment_schema()) {
        wp_die('Could not migrate artwork attachment records.');
    }

    delete_option('bcai_db_migration_retry_state');
    update_option('bcai_db_version', BCAI_DB_VERSION);
}

register_activation_hook(__FILE__, 'bcai_create_tables');

/**
 * Upgrade plugin tables when the stored database version is outdated.
 */
function bcai_maybe_upgrade_database() {
    $stored_version = (string) get_option('bcai_db_version', '0');

    if (version_compare($stored_version, BCAI_DB_VERSION, '>=')) {
        return;
    }

    $retry_state = get_option('bcai_db_migration_retry_state', array());
    $retry_at = is_array($retry_state) && isset($retry_state['retry_at'])
        ? (int) $retry_state['retry_at']
        : 0;

    if ($retry_at > time()) {
        return;
    }

    if (!bcai_create_assessment_overrides_table()) {
        wp_die('Brand Compliance AI could not create the Checker assessment override table.');
    }

    if (!bcai_migrate_asset_attachment_schema()) {
        $attempts = is_array($retry_state) && isset($retry_state['attempts'])
            ? (int) $retry_state['attempts'] + 1
            : 1;
        $delay = (int) min(
            86400,
            300 * pow(2, min($attempts - 1, 8))
        );
        update_option(
            'bcai_db_migration_retry_state',
            array(
                'attempts' => $attempts,
                'retry_at' => time() + $delay
            )
        );
        error_log(
            'Brand Compliance AI: database version ' . BCAI_DB_VERSION .
            ' was not recorded because artwork migration has unresolved records; retry scheduled in ' .
            $delay . ' seconds.'
        );

        return;
    }

    delete_option('bcai_db_migration_retry_state');
    update_option('bcai_db_version', BCAI_DB_VERSION);
}
add_action('admin_init', 'bcai_maybe_upgrade_database', 5);

/**
 * Ensure the Audit Trail table exists.
 */
function bcai_ensure_audit_table() {

    if (get_option('bcai_audit_table_created')) {
        return;
    }

    global $wpdb;

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';

    $table = $wpdb->prefix . 'bcai_audit_logs';
    $charset_collate = $wpdb->get_charset_collate();

    $sql = "CREATE TABLE $table (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        campaign_id BIGINT UNSIGNED NOT NULL,
        asset_version_id BIGINT UNSIGNED NULL,
        actor_id BIGINT UNSIGNED NOT NULL,
        actor_role VARCHAR(30) NOT NULL,
        action VARCHAR(50) NOT NULL,
        details TEXT NULL,
        created_at DATETIME NOT NULL,
        PRIMARY KEY (id),
        KEY campaign_id (campaign_id),
        KEY asset_version_id (asset_version_id),
        KEY actor_id (actor_id),
        KEY action (action)
    ) $charset_collate;";

    dbDelta($sql);

    if ($wpdb->get_var($wpdb->prepare(
        "SHOW TABLES LIKE %s",
        $table
    )) === $table) {
        update_option('bcai_audit_table_created', 1);
    }
}

add_action('admin_init', 'bcai_ensure_audit_table');
/**
 * Record an activity in the Audit Trail.
 */
function bcai_log_activity(
    $campaign_id,
    $asset_version_id,
    $action,
    $details = '',
    $actor_role = null
) {

    global $wpdb;

    $table = $wpdb->prefix . 'bcai_audit_logs';

    $user_id = get_current_user_id();

    $role = is_string($actor_role) && $actor_role !== ''
        ? $actor_role
        : bcai_get_campaign_role(
            $campaign_id,
            $user_id
        );

    if (!$role) {
        $role = 'Unknown';
    }

    $inserted = $wpdb->insert(
        $table,
        array(
            'campaign_id' => absint($campaign_id),
            'asset_version_id' => $asset_version_id
                ? absint($asset_version_id)
                : null,
            'actor_id' => $user_id,
            'actor_role' => sanitize_text_field($role),
            'action' => sanitize_text_field($action),
            'details' => sanitize_textarea_field($details),
            'created_at' => current_time('mysql')
        ),
        array(
            '%d',
            '%d',
            '%d',
            '%s',
            '%s',
            '%s',
            '%s'
        )
    );

    return $inserted !== false;
}

/**
 * Get the current user's active role in a campaign.
 */
function bcai_get_campaign_role($campaign_id, $user_id = 0) {

    if (!current_user_can('read')) {
        return false;
    }

    // WordPress administrators have full access.
    if (current_user_can('manage_options')) {
        return 'Admin';
    }

    global $wpdb;

    $table = $wpdb->prefix . 'bcai_campaign_members';

    if (!$user_id) {
        $user_id = get_current_user_id();
    }

    $role = $wpdb->get_var(
        $wpdb->prepare(
            "SELECT role
             FROM $table
             WHERE campaign_id = %d
             AND user_id = %d
             AND status = 'active'
             LIMIT 1",
            $campaign_id,
            $user_id
        )
    );

    return $role ? $role : false;
}

/**
 * Check whether the current user has an allowed campaign role.
 */
function bcai_user_can_campaign($campaign_id, $allowed_roles) {

    $role = bcai_get_campaign_role($campaign_id);

    if (!$role) {
        return false;
    }

    return in_array($role, $allowed_roles, true);
}

/**
 * Check whether the current user has Maker-only campaign membership.
 */
function bcai_is_maker_workspace() {

    if (!current_user_can('read') || current_user_can('manage_options')) {
        return false;
    }

    global $wpdb;

    $members_table = $wpdb->prefix . 'bcai_campaign_members';
    $roles = $wpdb->get_col(
        $wpdb->prepare(
            "SELECT DISTINCT role
             FROM $members_table
             WHERE user_id = %d
             AND status = 'active'",
            get_current_user_id()
        )
    );

    return in_array('Maker', $roles, true) &&
        !in_array('Checker', $roles, true) &&
        !in_array('Admin', $roles, true);
}

/**
 * Check whether the current non-administrator has active reference membership.
 */
function bcai_user_has_active_reference_membership() {
    if (
        !is_user_logged_in() ||
        !current_user_can('read') ||
        current_user_can('manage_options')
    ) {
        return false;
    }

    global $wpdb;

    $members_table = $wpdb->prefix . 'bcai_campaign_members';
    $campaigns_table = $wpdb->prefix . 'bcai_campaigns';
    $membership_count = $wpdb->get_var(
        $wpdb->prepare(
            "SELECT COUNT(DISTINCT c.id)
             FROM `$campaigns_table` c
             INNER JOIN `$members_table` m ON m.campaign_id = c.id
             WHERE m.user_id = %d
             AND m.status = 'active'
             AND m.role IN ('Maker', 'Checker', 'Admin')",
            get_current_user_id()
        )
    );

    return (int) $membership_count > 0;
}

/**
 * Find the published, public page that contains the member-library shortcode.
 */
function bcai_get_reference_library_shortcode_permalink() {
    static $permalink = null;

    if ($permalink !== null) {
        return $permalink;
    }

    $permalink = '';
    global $wpdb;

    $pages = $wpdb->get_results(
        $wpdb->prepare(
            "SELECT ID, post_content
             FROM {$wpdb->posts}
             WHERE post_type = %s
             AND post_status = %s
             AND post_password = ''
             AND post_content LIKE %s
             ORDER BY ID ASC",
            'page',
            'publish',
            '%' . $wpdb->esc_like('[bcai_reference_library') . '%'
        )
    );

    foreach ($pages as $page) {
        if (!has_shortcode($page->post_content, 'bcai_reference_library')) {
            continue;
        }

        $candidate_permalink = get_permalink((int) $page->ID);
        if (is_string($candidate_permalink) && $candidate_permalink !== '') {
            $permalink = $candidate_permalink;
            break;
        }
    }

    return $permalink;
}




/**
 * Register Campaign Management submenu.
 */
function bcai_register_campaign_menu() {
    add_submenu_page(
        'bcai-dashboard',
        'Campaign Management',
        'Campaigns',
        'read',
        'bcai-campaigns',
        'bcai_render_campaigns'
    );
}
/**
 * Register Team & Roles submenu.
 */
function bcai_register_team_menu() {

    add_submenu_page(
        'bcai-dashboard',
        'Team & Roles',
        'Team & Roles',
        'manage_options',
        'bcai-team',
        'bcai_render_team'
    );
}

/**
 * Invite a member to a campaign.
 */




function bcai_invite_member() {

    if (!current_user_can('manage_options')) {
        wp_die('You do not have permission.');
    }

    check_admin_referer('bcai_invite_member');

    global $wpdb;

    $table = $wpdb->prefix . 'bcai_campaign_members';
    $campaigns_table = $wpdb->prefix . 'bcai_campaigns';

$campaign_id = isset($_POST['campaign_id']) ? absint($_POST['campaign_id']) : 0;
    $email = sanitize_email(
wp_unslash(isset($_POST['email']) ? $_POST['email'] : '')    );

    $role = sanitize_text_field(
wp_unslash(isset($_POST['role']) ? $_POST['role'] : '')    );

    $allowed_roles = array('Maker', 'Checker', 'Admin');

    $campaign = $wpdb->get_var(
        $wpdb->prepare(

            "SELECT id FROM $campaigns_table WHERE id = %d",
            $campaign_id
        )
    );

    if (!$campaign) {
        wp_die('Campaign not found.');
    }

    if (!is_email($email)) {
        wp_die('Please enter a valid email address.');
    }

    if (!in_array($role, $allowed_roles, true)) {
        wp_die('Invalid role selected.');
    }

    // Prevent duplicate invitations.
    $existing = $wpdb->get_var(
    $wpdb->prepare(
        "SELECT id FROM " . $table . " WHERE campaign_id = %d AND email = %s",
        $campaign_id,
        $email
    )
);

    if ($existing) {
        wp_die('This email has already been invited to this campaign.');
    }

    // Link the invitation to an existing WordPress account if available.
    $user = get_user_by('email', $email);

    $result = $wpdb->insert(
        $table,
        array(
            'campaign_id' => $campaign_id,
            'user_id'     => $user ? $user->ID : null,
            'email'       => $email,
            'role'        => $role,
            'status'      => 'pending',
            'invited_by'  => get_current_user_id(),
            'created_at'  => current_time('mysql')
        ),
        array('%d', '%d', '%s', '%s', '%s', '%d', '%s')
    );

    if ($result === false) {
        wp_die('Could not save invitation: ' . esc_html($wpdb->last_error));
    }

    // Attempt to send an invitation email.
    $subject = 'Brand Compliance AI - Campaign Invitation';

    $message = "You have been invited to join a campaign.\n\n";
    $message .= "Campaign ID: " . $campaign_id . "\n";
    $message .= "Assigned role: " . $role . "\n";
    $message .= "Please contact the campaign administrator for access.";

    wp_mail($email, $subject, $message);

    wp_safe_redirect(
        admin_url('admin.php?page=bcai-team&campaign_id=' . $campaign_id . '&invited=1')
    );

    exit;
}
/**
 * Update a campaign member's role.
 */
function bcai_update_member_role() {

    if (!current_user_can('manage_options')) {
        wp_die('You do not have permission.');
    }

    check_admin_referer('bcai_update_member_role');

    global $wpdb;

    $table = $wpdb->prefix . 'bcai_campaign_members';

    $member_id = absint($_POST['member_id'] ?? 0);
    $campaign_id = absint($_POST['campaign_id'] ?? 0);

    $role = sanitize_text_field(
        wp_unslash($_POST['role'] ?? '')
    );

    $allowed_roles = array('Maker', 'Checker', 'Admin');

    if (!in_array($role, $allowed_roles, true)) {
        wp_die('Invalid role.');
    }

    $wpdb->update(
        $table,
        array('role' => $role),
        array(
            'id' => $member_id,
            'campaign_id' => $campaign_id
        ),
        array('%s'),
        array('%d', '%d')
    );

    wp_safe_redirect(
        admin_url('admin.php?page=bcai-team&campaign_id=' . $campaign_id . '&updated=1')
    );

    exit;
}

/**
 * Activate a linked campaign member.
 */
function bcai_activate_member() {

    if (!current_user_can('manage_options')) {
        wp_die('You do not have permission.');
    }

    check_admin_referer('bcai_activate_member');

    global $wpdb;

    $table = $wpdb->prefix . 'bcai_campaign_members';

    $member_id = absint($_POST['member_id'] ?? 0);
    $campaign_id = absint($_POST['campaign_id'] ?? 0);

    $member = $wpdb->get_row(
        $wpdb->prepare(
            "SELECT * FROM $table
             WHERE id = %d AND campaign_id = %d",
            $member_id,
            $campaign_id
        )
    );

    if (!$member || !$member->user_id || !get_userdata($member->user_id)) {
        wp_die('Member is not linked to a valid WordPress account.');
    }

    if ($member->status !== 'pending') {
        wp_die('This member is not pending activation.');
    }

    $wpdb->update(
        $table,
        array('status' => 'active'),
        array('id' => $member_id),
        array('%s'),
        array('%d')
    );

    wp_safe_redirect(
        admin_url('admin.php?page=bcai-team&campaign_id=' . $campaign_id . '&activated=1')
    );

    exit;
}

/**
 * Display Team & Roles page.
 */
function bcai_render_team() {

    if (!current_user_can('manage_options')) {
        wp_die('You do not have permission.');
    }

    global $wpdb;

    $campaigns_table = $wpdb->prefix . 'bcai_campaigns';
    $members_table = $wpdb->prefix . 'bcai_campaign_members';

    $campaigns = $wpdb->get_results(
        "SELECT * FROM $campaigns_table ORDER BY id DESC"
    );

    $campaign_id = absint($_GET['campaign_id'] ?? 0);

    if (!$campaign_id && !empty($campaigns)) {
        $campaign_id = (int) $campaigns[0]->id;
    }

    
    if ($campaign_id) {
        $members = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM $members_table
                 WHERE campaign_id = %d
                 ORDER BY id DESC",
                $campaign_id
            )
        );

        // Automatically link pending invitations to WordPress users.
        foreach ($members as $member) {

            if (empty($member->user_id)) {

                $matched_user = get_user_by('email', $member->email);

                if ($matched_user) {

                    $wpdb->update(
                        $members_table,
                        array('user_id' => $matched_user->ID),
                        array('id' => $member->id),
                        array('%d'),
                        array('%d')
                    );

                    $member->user_id = $matched_user->ID;
                }
            }
        }
    }


    ?>

    <?php bcai_render_app_shell_start('team'); ?>
    <div class="wrap bcai-team-page">
        <header class="bcai-app-page-header">
            <div>
                <span class="bcai-eyebrow">ADMINISTRATION</span>
                <h1>Team &amp; Roles</h1>
                <p>Manage campaign team members, invitations, and assigned roles.</p>
            </div>
        </header>

        <?php if (isset($_GET['invited'])) : ?>
            <div class="notice notice-success is-dismissible">
                <p>Invitation saved successfully.</p>
            </div>
        <?php endif; ?>

        <?php if (isset($_GET['updated'])) : ?>
            <div class="notice notice-success is-dismissible">
                <p>Member role updated successfully.</p>
            </div>
        <?php endif; ?>

        <section class="bcai-panel bcai-team-campaign-panel">
            <div class="bcai-panel-heading">
                <div>
                    <h2>Select Campaign</h2>
                    <p>Choose a campaign to view and manage its members.</p>
                </div>
            </div>
            <form class="bcai-team-campaign-form" method="get">
                <input type="hidden" name="page" value="bcai-team">

                <select name="campaign_id" onchange="this.form.submit()">

                    <?php foreach ($campaigns as $campaign) : ?>

                        <option value="<?php echo esc_attr($campaign->id); ?>"
                            <?php selected($campaign_id, $campaign->id); ?>>

                            <?php echo esc_html($campaign->campaign_name); ?>

                        </option>

                    <?php endforeach; ?>

                </select>
            </form>
        </section>

        <?php if ($campaign_id) : ?>

            <section class="bcai-panel bcai-team-invite-panel">
                <div class="bcai-panel-heading">
                    <div>
                        <h2>Invite Team Member</h2>
                        <p>Send a campaign invitation and assign a workspace role.</p>
                    </div>
                </div>

                <form class="bcai-team-invite-form" method="post"
                  action="<?php echo esc_url(admin_url('admin-post.php')); ?>">

                <input type="hidden" name="action"
                       value="bcai_invite_member">

                <input type="hidden" name="campaign_id"
                       value="<?php echo esc_attr($campaign_id); ?>">

                <?php wp_nonce_field('bcai_invite_member'); ?>

                <table class="form-table">

                    <tr>
                        <th>
                            <label for="member_email">Email Address</label>
                        </th>

                        <td>
                            <input type="email"
                                   id="member_email"
                                   name="email"
                                   class="regular-text"
                                   required>
                        </td>
                    </tr>

                    <tr>
                        <th>
                            <label for="member_role">Role</label>
                        </th>

                        <td>
                            <select name="role" id="member_role" required>

                                <option value="">Select Role</option>
                                <option value="Maker">Maker</option>
                                <option value="Checker">Checker</option>
                                <option value="Admin">Admin</option>

                            </select>
                        </td>
                    </tr>

                </table>

                <?php submit_button('Send Invitation'); ?>

                </form>
            </section>

            <section class="bcai-panel bcai-team-members-panel">
                <div class="bcai-panel-heading">
                    <div>
                        <h2>Team Members &amp; Invitations</h2>
                        <p>Review membership, role assignments, and activation status.</p>
                    </div>
                </div>
                <div class="bcai-table-wrapper">
                    <table class="widefat striped bcai-team-members-table">

                <thead>
                    <tr>
                        <th>Email</th>
                        <th>WordPress User</th>
                        <th>Role</th>
                        <th>Status</th>
                        <th>Change Role</th>
                        <th>Activation</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if ($members) : ?>

                        <?php foreach ($members as $member) : ?>

                            <tr>

                                <td class="bcai-team-email">
                                    <?php echo esc_html($member->email); ?>
                                </td>

                                <td class="bcai-team-user">
                                    <?php
                                    $member_user = $member->user_id
                                        ? get_userdata($member->user_id)
                                        : false;

                                    echo $member_user
                                        ? esc_html($member_user->display_name)
                                        : 'Not linked';
                                    ?>
                                </td>

                                <td class="bcai-team-role">
                                    <span data-role="<?php echo esc_attr(sanitize_key($member->role)); ?>">
                                        <?php echo esc_html($member->role); ?>
                                    </span>
                                </td>

                                <td class="bcai-team-status">
                                    <span data-status="<?php echo esc_attr(sanitize_key($member->status)); ?>">
                                        <?php echo esc_html($member->status); ?>
                                    </span>
                                </td>

                                <td class="bcai-team-role-control">

                                    <form class="bcai-team-inline-form" method="post"
                                          action="<?php echo esc_url(admin_url('admin-post.php')); ?>">

                                        <input type="hidden" name="action"
                                               value="bcai_update_member_role">

                                        <input type="hidden" name="member_id"
                                               value="<?php echo esc_attr($member->id); ?>">

                                        <input type="hidden" name="campaign_id"
                                               value="<?php echo esc_attr($campaign_id); ?>">

                                        <?php wp_nonce_field('bcai_update_member_role'); ?>

                                        <select name="role">

                                            <option value="Maker"
                                                <?php selected($member->role, 'Maker'); ?>>
                                                Maker
                                            </option>

                                            <option value="Checker"
                                                <?php selected($member->role, 'Checker'); ?>>
                                                Checker
                                            </option>

                                            <option value="Admin"
                                                <?php selected($member->role, 'Admin'); ?>>
                                                Admin
                                            </option>

                                        </select>

                                        <button type="submit" class="button">
                                            Update
                                        </button>

                                    </form>

                               
                                </td>

                               

                                <td class="bcai-team-activation-control">
                                    <?php if ($member->status === 'pending' && $member->user_id) : ?>

                                        <form class="bcai-team-activation-form" method="post"
                                              action="<?php echo esc_url(admin_url('admin-post.php')); ?>">

                                            <input type="hidden" name="action"
                                                   value="bcai_activate_member">

                                            <input type="hidden" name="member_id"
                                                   value="<?php echo esc_attr($member->id); ?>">

                                            <input type="hidden" name="campaign_id"
                                                   value="<?php echo esc_attr($campaign_id); ?>">

                                            <?php wp_nonce_field('bcai_activate_member'); ?>

                                            <button type="submit" class="button button-primary">
                                                Activate
                                            </button>

                                        </form>

                                    <?php else : ?>

                                        <?php echo esc_html($member->status); ?>

                                    <?php endif; ?>
                                </td>

                            </tr>

                        <?php endforeach; ?>



                    <?php else : ?>

                        <tr>
                            <td colspan="6">
    No assets uploaded for this campaign yet.
</td>
                        </tr>

                    <?php endif; ?>

                </tbody>

                    </table>
                </div>
            </section>

        <?php else : ?>

            <section class="bcai-panel bcai-team-empty-panel">
                <p>Please create a campaign before managing team members.</p>
            </section>

        <?php endif; ?>

    </div>
    <?php bcai_render_app_shell_end(); ?>
    <?php
}
add_action('admin_post_bcai_update_member_role', 'bcai_update_member_role');
add_action('admin_post_bcai_invite_member', 'bcai_invite_member');
add_action('admin_menu', 'bcai_register_team_menu');
add_action('admin_menu', 'bcai_register_campaign_menu');
add_action('admin_post_bcai_activate_member', 'bcai_activate_member');

/**
 * Register Asset Management submenu.
 */
function bcai_register_asset_menu() {

    add_submenu_page(
        'bcai-dashboard',
        'Upload Asset',
        'Assets',
        'read',
        'bcai-assets',
        'bcai_render_assets'
    );
}
add_action('admin_menu', 'bcai_register_asset_menu');

/**
 * Register Asset Assessment submenu.
 */
function bcai_register_assessment_menu() {

    add_submenu_page(
        'bcai-dashboard',
        'Asset Assessment',
        'Asset Assessment',
    'read',
        'bcai-assessment',
        'bcai_render_assessment'
    );

}

/**
 * Render the Asset Assessment page.
 */
function bcai_render_assessment() {
        if (!current_user_can('read')) {
        wp_die('You do not have permission.');
    }

    global $wpdb;

    $campaigns_table = $wpdb->prefix . 'bcai_campaigns';
    $assets_table = $wpdb->prefix . 'bcai_asset_versions';
    $scores_table = $wpdb->prefix . 'bcai_scores';
    $jobs_table = $wpdb->prefix . 'bcai_scoring_jobs';
    $members_table = $wpdb->prefix . 'bcai_campaign_members';
    $audit_table = $wpdb->prefix . 'bcai_audit_logs';
    $overrides_table = $wpdb->prefix . 'bcai_assessment_overrides';
    $is_admin_workspace = current_user_can('manage_options');
    $is_checker_workspace = !$is_admin_workspace;

    if ($is_admin_workspace) {

    $campaigns = $wpdb->get_results(
        "SELECT id, campaign_name
         FROM {$campaigns_table}
         ORDER BY id DESC"
    );

} else {

    $campaigns = $wpdb->get_results(
        $wpdb->prepare(
            "SELECT DISTINCT c.id, c.campaign_name
             FROM {$campaigns_table} c
             INNER JOIN {$members_table} m
                 ON c.id = m.campaign_id
             WHERE m.user_id = %d
             AND m.status = 'active'
             AND m.role = 'Checker'
             ORDER BY c.id DESC",
            get_current_user_id()
        )
    );
}
if (!$is_admin_workspace && empty($campaigns)) {
    wp_die('You do not have permission to access Asset Assessment.');
}
    $selected_campaign = isset($_GET['campaign_id'])
        ? absint($_GET['campaign_id'])
        : 0;

    $selected_asset = isset($_GET['asset_id'])
        ? absint($_GET['asset_id'])
        : 0;

    if (!$selected_campaign && !empty($campaigns)) {
        $selected_campaign = (int) $campaigns[0]->id;
    }
if (
    !$is_admin_workspace &&
    $selected_campaign &&
    !bcai_user_can_campaign($selected_campaign, array('Checker'))
) {
    wp_die('You do not have permission to view this campaign.');
}

$review_queue = array();

if ($is_checker_workspace) {
    $review_queue = $wpdb->get_results(
        $wpdb->prepare(
            "SELECT a.id, a.file_name, a.campaign_id, c.campaign_name,
                    a.version_number, a.status,
                    (
                        SELECT logs.created_at
                        FROM {$audit_table} logs
                        WHERE logs.asset_version_id = a.id
                        AND logs.action = 'submit'
                        ORDER BY logs.id DESC
                        LIMIT 1
                    ) AS submitted_at
             FROM {$assets_table} a
             INNER JOIN {$campaigns_table} c
                 ON c.id = a.campaign_id
             WHERE a.status = 'in_review'
             AND a.uploaded_by <> %d
             AND EXISTS (
                 SELECT 1
                 FROM {$members_table} m
                 WHERE m.campaign_id = a.campaign_id
                 AND m.user_id = %d
                 AND m.status = 'active'
                 AND m.role = 'Checker'
             )
             ORDER BY a.created_at DESC, a.id DESC",
            get_current_user_id(),
            get_current_user_id()
        )
    );
}
    bcai_render_app_shell_start('assessment');
    echo '<div class="wrap bcai-assessment-page">';
    echo '<header class="bcai-page-heading bcai-app-page-header">';
echo '<div class="bcai-assessment-header-copy">';
echo '<nav class="bcai-assessment-breadcrumbs" aria-label="Breadcrumb">';
echo '<span>Workspace</span><span aria-hidden="true">/</span>';
echo '<span aria-current="page">Asset Assessment</span>';
echo '</nav>';
echo '<span class="bcai-eyebrow">REVIEW WORKSPACE</span>';
    echo '<h1>Asset Assessment</h1>';
echo '<p>Review campaign assets, assessment results, and Checker decisions.</p></div>';
    echo '</header>';
// Checker decision notice.
if (isset($_GET['decision_saved'])) {
    echo '<div class="notice notice-success is-dismissible">';
    echo '<p>Checker decision saved successfully.</p>';
    echo '</div>';
}

if (isset($_GET['override_saved'])) {
    echo '<div class="notice notice-success is-dismissible">';
    echo '<p>Individual assessment check override saved and recorded in the Audit Trail.</p>';
    echo '</div>';
}

// Admin release notice.
if (isset($_GET['released'])) {
    echo '<div class="notice notice-success is-dismissible">';
    echo '<p>Asset released successfully!</p>';
    echo '</div>';
}

// AI Scoring job notice.
if (isset($_GET['job_created'])) {
    echo '<div class="notice notice-info is-dismissible">';
    $notice_provider = bcai_get_ai_provider_adapter();
    $notice_ready = !is_wp_error($notice_provider) && $notice_provider->is_configured() && $notice_provider->is_ready();
    if ($notice_ready) {
        if (isset($_GET['async_queued'])) {
            echo '<p>AI scoring job queued in the background. Results will appear automatically below once Gemini completes the assessment.</p>';
        } else {
            echo '<p>AI scoring job processed. Review the Scoring Job status and AI Assessment Results below.</p>';
        }
    } else {
        echo '<p>Scoring job created. The AI provider is not configured yet, so no AI scores have been generated. Please check the Scoring Job status below.</p>';
    }
    echo '</div>';
}
    if (!$is_checker_workspace) {
        // Admin campaign selection.
        echo '<section class="bcai-panel bcai-assessment-filter-panel">';
        echo '<div class="bcai-panel-heading"><div>';
        echo '<h2>Select Campaign</h2>';
        echo '<p>Choose a campaign to view its assets and assessment information.</p>';
        echo '</div></div>';
        echo '<form class="bcai-assessment-filter-form" method="get" action="">';
        echo '<input type="hidden" name="page" value="bcai-assessment">';
        echo '<div class="bcai-field"><label for="campaign_id">Campaign</label>';
        echo '<select name="campaign_id" id="campaign_id">';

        foreach ($campaigns as $campaign) {
            echo '<option value="' . esc_attr($campaign->id) . '" '
                . selected($selected_campaign, $campaign->id, false)
                . '>'
                . esc_html($campaign->campaign_name)
                . '</option>';
        }

        echo '</select></div>';
        echo '<div class="bcai-form-actions"><button type="submit" class="button button-primary">View Campaign</button></div>';
        echo '</form>';
        echo '</section>';
    }

    if (!$selected_campaign) {
        echo '<section class="bcai-panel bcai-assessment-empty-state">';
        echo '<p>No campaigns available.</p>';
        echo '</section>';
        echo '</div>';
        bcai_render_app_shell_end();
        return;
    }

    if ($is_checker_workspace) {
        echo '<section class="bcai-panel bcai-assessment-assets-panel bcai-review-queue-panel">';
        echo '<div class="bcai-panel-heading"><div>';
        echo '<h2>Review Queue</h2>';
        echo '<p>Assets awaiting your decision across campaigns where you are an active Checker.</p>';
        echo '</div></div>';

        if (empty($review_queue)) {
            echo '<p class="bcai-assessment-empty-message">No assets are currently waiting for your review.</p>';
        } else {
            echo '<div class="bcai-table-wrapper">';
            echo '<table class="widefat striped bcai-assessment-assets-table bcai-assessment-review-queue-table">';
            echo '<thead><tr>';
            echo '<th>Asset ID</th>';
            echo '<th>Asset Name</th>';
            echo '<th>Campaign</th>';
            echo '<th>Version</th>';
            echo '<th>Submission Date</th>';
            echo '<th>Status</th>';
            echo '<th>Action</th>';
            echo '</tr></thead><tbody>';

            foreach ($review_queue as $queue_item) {
                $submitted_at = !empty($queue_item->submitted_at)
                    ? mysql2date(
                        get_option('date_format') . ' ' . get_option('time_format'),
                        $queue_item->submitted_at
                    )
                    : 'Not recorded';
                $assessment_url = add_query_arg(
                    array(
                        'page' => 'bcai-assessment',
                        'campaign_id' => $queue_item->campaign_id,
                        'asset_id' => $queue_item->id
                    ),
                    admin_url('admin.php')
                );

                echo '<tr' . (
                    (int) $queue_item->id === $selected_asset
                        ? ' class="is-selected"'
                        : ''
                ) . '>';
                echo '<td>' . esc_html($queue_item->id) . '</td>';
                echo '<td class="bcai-assessment-asset-name-cell"><span class="bcai-assessment-asset-name" title="' .
                    esc_attr($queue_item->file_name) . '">' .
                    esc_html($queue_item->file_name) . '</span></td>';
                echo '<td><span class="bcai-review-queue-campaign-name" title="' .
                    esc_attr($queue_item->campaign_name) . '">' .
                    esc_html($queue_item->campaign_name) . '</span></td>';
                echo '<td>v' . esc_html($queue_item->version_number) . '</td>';
                echo '<td class="bcai-review-queue-submitted-at">' .
                    esc_html($submitted_at) . '</td>';
                echo '<td><span class="bcai-status" data-status="' .
                    esc_attr(sanitize_key($queue_item->status)) . '">' .
                    esc_html(ucwords(str_replace('_', ' ', $queue_item->status))) .
                    '</span></td>';
                echo '<td><a class="button button-primary bcai-assessment-view-button" href="' .
                    esc_url($assessment_url) . '">View Assessment</a></td>';
                echo '</tr>';
            }

            echo '</tbody></table>';
            echo '</div>';
        }

        echo '</section>';
    } else {
        // Preserve the Admin campaign-wide asset list.
        $assets = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT id, file_name, version_number, status, uploaded_by
                 FROM {$assets_table}
                 WHERE campaign_id = %d
                 ORDER BY id DESC",
                $selected_campaign
            )
        );
        echo '<section class="bcai-panel bcai-assessment-assets-panel">';
        echo '<div class="bcai-panel-heading"><div>';
        echo '<h2>Campaign Assets</h2>';
        echo '<p>Available assets for the selected campaign.</p>';
        echo '</div></div>';

        if (empty($assets)) {
            echo '<p class="bcai-assessment-empty-message">No assets found for this campaign.</p>';
            echo '</section>';
            echo '</div>';
            bcai_render_app_shell_end();
            return;
        }

        echo '<div class="bcai-table-wrapper">';
        echo '<table class="widefat striped bcai-assessment-assets-table">';
        echo '<thead><tr>';
        echo '<th>Asset ID</th>';
        echo '<th>File Name</th>';
        echo '<th>Version</th>';
        echo '<th>Asset Status</th>';
        echo '<th>Action</th>';
        echo '</tr></thead><tbody>';

        foreach ($assets as $asset) {
            echo '<tr' . (
                (int) $asset->id === $selected_asset
                    ? ' class="is-selected"'
                    : ''
            ) . '>';

            echo '<td>' . esc_html($asset->id) . '</td>';
            echo '<td class="bcai-assessment-asset-name-cell"><span class="bcai-assessment-asset-name" title="' .
                esc_attr($asset->file_name) . '">' . esc_html($asset->file_name) . '</span></td>';
            echo '<td>v' . esc_html($asset->version_number) . '</td>';
            echo '<td><span class="bcai-status" data-status="' .
                esc_attr(sanitize_key($asset->status)) . '">' .
                esc_html($asset->status) . '</span></td>';

            $assessment_url = add_query_arg(
                array(
                    'page' => 'bcai-assessment',
                    'campaign_id' => $selected_campaign,
                    'asset_id' => $asset->id
                ),
                admin_url('admin.php')
            );

            echo '<td><a class="button button-primary bcai-assessment-view-button" href="' .
                esc_url($assessment_url) .
                '">View Assessment</a></td>';

            echo '</tr>';
        }

        echo '</tbody></table>';
        echo '</div>';
        echo '</section>';
    }

    if ($selected_asset) {

        $asset = $wpdb->get_row(
    $wpdb->prepare(
        "SELECT id, campaign_id, file_name, file_path, version_number,
                status, uploaded_by, attachment_id
         FROM {$assets_table}
         WHERE id = %d AND campaign_id = %d",
        $selected_asset,
        $selected_campaign
    )
);

        if ($asset) {

            $assessment_validation = bcai_get_assessment_validation($asset);
            $assessment_blocked_message = 'Checker decisions and Admin release are blocked because the AI assessment is unsuccessful or incomplete. ' .
                $assessment_validation['message'];
            $can_override_checks =
                !current_user_can('manage_options') &&
                bcai_user_can_campaign(
                    (int) $asset->campaign_id,
                    array('Checker')
                ) &&
                $asset->status === 'in_review' &&
                (int) $asset->uploaded_by !== get_current_user_id() &&
                $assessment_validation['valid'];
            $current_overrides = array();
            $asset_overrides = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT score_id, overridden_result, reason, checker_id, created_at
                     FROM {$overrides_table}
                     WHERE asset_version_id = %d
                     ORDER BY id DESC",
                    $asset->id
                )
            );

            if ($wpdb->last_error !== '') {
                wp_die('Could not load the saved assessment check overrides.');
            }

            foreach ($asset_overrides as $asset_override) {
                $override_score_id = (int) $asset_override->score_id;

                if (!isset($current_overrides[$override_score_id])) {
                    $current_overrides[$override_score_id] = $asset_override;
                }
            }

            echo '<section class="bcai-panel bcai-assessment-detail-panel">';
            echo '<div class="bcai-panel-heading"><div>';
            echo '<h2>Assessment Details</h2>';
            echo '<p>Asset information and recorded assessment workflow.</p>';
            echo '</div></div>';
            echo '<div class="bcai-assessment-summary-grid">';
            echo '<div class="bcai-assessment-summary-item"><span>Asset</span><strong class="bcai-assessment-summary-file-name" title="' .
                esc_attr($asset->file_name) . '">' . esc_html($asset->file_name) . '</strong></div>';
            echo '<div class="bcai-assessment-summary-item"><span>Version</span><strong>v' .
                esc_html($asset->version_number) . '</strong></div>';
            echo '<div class="bcai-assessment-summary-item"><span>Asset Status</span><span class="bcai-status" data-status="' .
                esc_attr(sanitize_key($asset->status)) . '">' .
                esc_html($asset->status) . '</span></div>';
            echo '</div>';

            echo '<div class="bcai-assessment-preview-layout">';
            echo '<section class="bcai-assessment-subpanel bcai-artwork-preview-panel">';
            echo '<div class="bcai-assessment-section-heading"><h3>Artwork Preview</h3></div>';

            if (!$asset->attachment_id) {
                echo '<p class="bcai-assessment-empty-message">This legacy artwork could not be matched reliably to a Media Library attachment.</p>';
            } elseif (bcai_user_can_view_artwork($asset)) {
                $private_file = bcai_get_private_artwork_file(
                    $asset->attachment_id,
                    $asset->file_path
                );
                if (is_wp_error($private_file)) {
                    echo '<p class="bcai-assessment-empty-message">' .
                        esc_html($private_file->get_error_message()) . '</p>';
                } else {
                    $preview_url = bcai_get_artwork_access_url($asset->id);

                    if (in_array($private_file['mime_type'], array('image/jpeg', 'image/png', 'image/webp'), true)) {
                        echo '<div class="bcai-artwork-preview-frame">';
                        echo '<img src="' . esc_url($preview_url) . '" alt="' .
                            esc_attr($asset->file_name) . '" loading="lazy">';
                        echo '</div>';
                    } elseif ($private_file['mime_type'] === 'application/pdf') {
                        echo '<iframe class="bcai-artwork-preview-pdf" src="' .
                            esc_url($preview_url) . '" title="Artwork preview: ' .
                            esc_attr($asset->file_name) . '" loading="lazy" sandbox></iframe>';
                    } else {
                        echo '<p class="bcai-assessment-empty-message">The private artwork format is not supported for preview.</p>';
                    }
                }
            } else {
                echo '<p class="bcai-assessment-empty-message">You do not have permission to preview this artwork.</p>';
            }

            echo '</section>';
            echo '<div class="bcai-assessment-workflow-column">';

            if ($asset->status === 'scoring_failed') {
                echo '<p class="bcai-assessment-pending-note">AI scoring failed. Checker decisions and release are blocked until a valid assessment is available.</p>';
            }

            // Latest scoring job.
            $job = $wpdb->get_row(
                $wpdb->prepare(
                    "SELECT *
                     FROM {$jobs_table}
                     WHERE asset_version_id = %d
                     ORDER BY id DESC
                     LIMIT 1",
                    $selected_asset
                )
            );

            echo '<section class="bcai-assessment-subpanel bcai-scoring-job-panel">';
            echo '<div class="bcai-assessment-section-heading"><h3>Scoring Job</h3></div>';

            if ($job) {

                echo '<div class="bcai-scoring-job-facts">';
                echo '<p><span>Latest Job ID</span><strong>' .
                    esc_html($job->id) . '</strong></p>';

                echo '<p><span>Job Status</span><span class="bcai-status" data-status="' .
                    esc_attr(sanitize_key($job->status)) . '">' .
                    esc_html($job->status) . '</span></p>';

                echo '<p><span>Attempts</span><strong>' .
                    esc_html($job->attempts) . '</strong></p>';

                if (!empty($job->last_error)) {
                    echo '<p class="bcai-scoring-job-error"><span>Last Error</span><strong>' .
                        esc_html($job->last_error) . '</strong></p>';
                }

                echo '</div>';

                if (class_exists('BCAI_Workflow_Extensions', false)) {
                    BCAI_Workflow_Extensions::render_async_job_poller($selected_asset, $job, true);
                }

            } else {
                echo '<p class="bcai-assessment-empty-message">No scoring job has been created.</p>';
            }

            // Run assessment form.
if (current_user_can('manage_options')) :
            echo '<form class="bcai-assessment-run-form" method="post" action="' .
                esc_url(admin_url('admin-post.php')) . '">';

            echo '<input type="hidden" name="action" value="bcai_create_scoring_job">';
            echo '<input type="hidden" name="asset_id" value="' .
                esc_attr($selected_asset) . '">';

            wp_nonce_field(
                'bcai_create_scoring_job_' . $selected_asset
            );

$provider_for_btn = bcai_get_ai_provider_adapter();
$provider_is_ready = !is_wp_error($provider_for_btn) && $provider_for_btn->is_configured() && $provider_for_btn->is_ready();
if ($job && $job->status === 'failed') {
    if (!$provider_is_ready) {
        echo '<p class="submit"><button type="button" class="button" disabled aria-disabled="true">Retry AI Assessment</button></p>';
        echo '<p class="description">Retry is unavailable until an AI provider is configured.</p>';
    } else {
        submit_button('Retry AI Assessment');
    }
} else {
    submit_button('Run AI Assessment');
}
            echo '</form>';
endif;
            echo '</section>';
            // Display existing AI scores.
            $scores = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT *
                     FROM {$scores_table}
                     WHERE asset_version_id = %d
                     ORDER BY id DESC",
                    $selected_asset
                )
            );

            echo '<section class="bcai-assessment-subpanel bcai-assessment-results-panel">';
            echo '<div class="bcai-assessment-section-heading"><h3>AI Assessment Results</h3></div>';

            if (!$assessment_validation['valid']) {
                echo '<p class="bcai-assessment-pending-note">' .
                    esc_html($assessment_blocked_message) .
                    '</p>';
            }

            if (!empty($scores)) {
                $first_score = $scores[0];
                $meta_model  = !empty($first_score->model_version) ? (string) $first_score->model_version : '';
                $meta_prompt = !empty($first_score->prompt_version) ? (string) $first_score->prompt_version : '';
                $meta_time   = !empty($first_score->created_at) ? (string) $first_score->created_at : '';
                if ($meta_model !== '' || $meta_prompt !== '') {
                    echo '<div class="bcai-model-meta-bar">';
                    if ($meta_model !== '') {
                        echo '<span><strong>AI Model:</strong> <code>' . esc_html($meta_model) . '</code></span>';
                    }
                    if ($meta_prompt !== '') {
                        echo '<span><strong>Prompt Version:</strong> <code>' . esc_html($meta_prompt) . '</code></span>';
                    }
                    if ($meta_time !== '') {
                        echo '<span><strong>Scored At:</strong> ' . esc_html($meta_time) . '</span>';
                    }
                    echo '<span><strong>Note:</strong> Advisory pre-screen &mdash; human Checker authority applies.</span>';
                    echo '</div>';
                }

                echo '<div class="bcai-table-wrapper">';
                echo '<table class="widefat striped bcai-assessment-results-table">';
                echo '<thead><tr>';
                echo '<th>Check Type</th>';
                echo '<th>Score</th>';
                echo '<th>Original AI Result</th>';
                echo '<th>Current Override</th>';
                echo '<th>Reason</th>';
                echo '<th>Rule Reference</th>';
                echo '<th>Checker Action</th>';
                echo '</tr></thead><tbody>';

                foreach ($scores as $score) {

                    $original_score = is_numeric($score->score)
                        ? (int) $score->score
                        : -1;
                    $value = $original_score;

                    if (!$assessment_validation['source_documents_valid']) {
                        $value = min($value, 70);
                    }

                    $original_result = $assessment_validation['valid']
                        ? bcai_get_assessment_result_label($original_score)
                        : 'Unverified';
                    $original_result = $original_result ?: 'Unverified';
                    $score_row_id = isset($score->id)
                        ? (int) $score->id
                        : 0;
                    $score_row_valid =
                        $score_row_id > 0 &&
                        trim((string) $score->check_type) !== '' &&
                        $original_score >= 0 &&
                        $original_score <= 100 &&
                        trim((string) $score->reason) !== '' &&
                        trim((string) $score->rule_reference) !== '';
                    $current_override = isset($current_overrides[$score_row_id])
                        ? $current_overrides[$score_row_id]
                        : null;

                    $score_band_slug = $value >= 71 ? 'pass' : ($value >= 31 ? 'review' : 'fail');
                    $score_pct       = max(0, min(100, (int) $value));
                    echo '<tr>';
                    echo '<td><span class="bcai-assessment-check-type">' .
                        esc_html($score->check_type) . '</span></td>';
                    echo '<td class="bcai-assessment-score-value">';
                    echo '<div class="bcai-score-meter">';
                    echo '<span class="bcai-score-pill" data-band="' . esc_attr($score_band_slug) . '">' . esc_html($value) . '<small>/100</small></span>';
                    echo '<div class="bcai-score-bar-track"><div class="bcai-score-bar-fill" data-band="' . esc_attr($score_band_slug) . '" style="width:' . esc_attr($score_pct) . '%;"></div></div>';
                    echo '</div></td>';
                    echo '<td><span class="bcai-assessment-result-badge" data-result="' .
                        esc_attr(sanitize_title($original_result)) . '">' .
                        esc_html($original_result) . '</span></td>';
                    echo '<td class="bcai-assessment-current-override-cell">';
                    if ($current_override) {
                        echo '<span class="bcai-assessment-result-badge" data-result="' .
                            esc_attr(sanitize_title($current_override->overridden_result)) . '">' .
                            esc_html($current_override->overridden_result) . '</span>';
                        echo '<small>Checker reason: ' .
                            esc_html($current_override->reason) . '</small>';
                    } else {
                        echo '<span class="bcai-assessment-no-override">—</span>';
                    }
                    echo '</td>';
                    echo '<td class="bcai-assessment-evidence-cell">' .
                        esc_html($score->reason) . '</td>';
                    echo '<td class="bcai-assessment-evidence-cell">' .
                        esc_html($score->rule_reference) . '</td>';
                    echo '<td class="bcai-assessment-override-action-cell">';

                    if ($can_override_checks && $score_row_valid) {
                        $override_nonce_action = 'bcai_override_assessment_check_' .
                            $selected_asset . '_' . $score_row_id;
                        $result_select_id = 'bcai-override-result-' . $score_row_id;
                        $reason_id = 'bcai-override-reason-' . $score_row_id;

                        echo '<form class="bcai-assessment-override-form" method="post" action="' .
                            esc_url(admin_url('admin-post.php')) . '">';
                        echo '<input type="hidden" name="action" value="bcai_override_assessment_check">';
                        echo '<input type="hidden" name="asset_id" value="' .
                            esc_attr($selected_asset) . '">';
                        echo '<input type="hidden" name="score_id" value="' .
                            esc_attr($score_row_id) . '">';
                        wp_nonce_field($override_nonce_action);
                        echo '<label class="screen-reader-text" for="' .
                            esc_attr($result_select_id) . '">New result for ' .
                            esc_html($score->check_type) . '</label>';
                        echo '<select id="' . esc_attr($result_select_id) .
                            '" name="overridden_result" required>';
                        echo '<option value="">Select result</option>';
                        echo '<option value="Pass">Pass</option>';
                        echo '<option value="Human Review">Human Review</option>';
                        echo '<option value="Fail">Fail</option>';
                        echo '</select>';
                        echo '<label class="screen-reader-text" for="' .
                            esc_attr($reason_id) . '">Reason for overriding ' .
                            esc_html($score->check_type) . '</label>';
                        echo '<textarea id="' . esc_attr($reason_id) .
                            '" name="reason" rows="2" required placeholder="Reason for override"></textarea>';
                        echo '<button type="submit" class="button button-primary">Save Override</button>';
                        echo '</form>';
                    } elseif (!$assessment_validation['valid']) {
                        echo '<span class="bcai-assessment-override-unavailable">Assessment must be valid.</span>';
                    } elseif (!$score_row_valid) {
                        echo '<span class="bcai-assessment-override-unavailable">This check is incomplete or invalid.</span>';
                    } else {
                        echo '<span class="bcai-assessment-override-unavailable">Unavailable</span>';
                    }

                    echo '</td>';
                    echo '</tr>';
                }

                echo '</tbody></table>';
                echo '</div>';

            } else {

                echo '<p class="bcai-assessment-empty-message">No AI scores available yet. '
                    . 'Pending results must not be treated as Pass.</p>';
            }
            echo '</section>';

// Print Release Receipt & Export section (for released assets).
if (
    $asset->status === 'released' &&
    class_exists('BCAI_Workflow_Extensions', false)
) {
    BCAI_Workflow_Extensions::render_release_receipt_panel($asset);
}

// Admin release section.
if (
    current_user_can('manage_options') &&
    $asset->status === 'approved'
) {

    echo '<section class="bcai-assessment-action-panel bcai-admin-release-panel">';
    echo '<div class="bcai-assessment-section-heading"><h3>Admin Release</h3></div>';

    $release_blockers = array();
    $manual_fallback_approved = class_exists('BCAI_Workflow_Extensions', false) &&
        BCAI_Workflow_Extensions::has_manual_fallback_checker_approval($asset);

    if (!bcai_has_approved_checker_decision($asset)) {
        $release_blockers[] = 'A recorded Checker approval is required before release.';
    }

    if (
        !$assessment_validation['valid'] &&
        !($assessment_validation['source_documents_valid'] && $manual_fallback_approved)
    ) {
        $release_blockers[] = $assessment_validation['message'];
    }

    if (empty($release_blockers)) {
        if ($manual_fallback_approved && !$assessment_validation['valid']) {
            echo '<p>This asset has a documented <strong>Manual Review Fallback</strong> Checker approval (AI unavailable) and valid campaign guidelines, and is ready for official print release.</p>';
        } else {
            echo '<p>This asset has a valid Checker approval and assessment and is ready for release.</p>';
        }

        echo '<form class="bcai-assessment-action-form" method="post" action="' .
            esc_url(admin_url('admin-post.php')) . '">';

        echo '<input type="hidden" name="action" value="bcai_release_asset">';

        echo '<input type="hidden" name="asset_id" value="' .
            esc_attr($selected_asset) . '">';

        wp_nonce_field('bcai_release_asset_' . $selected_asset);

        echo '<button type="submit" class="button button-primary bcai-release-action">';
        echo 'Release Asset';
        echo '</button>';

        echo '</form>';
    } else {
        foreach ($release_blockers as $release_blocker) {
            echo '<p class="bcai-assessment-pending-note">' .
                esc_html($release_blocker) .
                '</p>';
        }
    }
    echo '</section>';
}

                    // Checker decision section.
      
if (
    bcai_user_can_campaign($selected_campaign, array('Checker')) &&
    $asset->status === 'in_review' &&
    (int) $asset->uploaded_by !== get_current_user_id()
) {

    echo '<section class="bcai-assessment-action-panel bcai-checker-decision-panel">';
    echo '<div class="bcai-assessment-section-heading"><h3>Checker Decision</h3></div>';

    if (!$assessment_validation['valid']) {
        echo '<p class="bcai-assessment-pending-note">' .
            esc_html($assessment_blocked_message) .
            '</p>';

        if (
            class_exists('BCAI_Workflow_Extensions', false) &&
            BCAI_Workflow_Extensions::is_manual_fallback_eligible($asset, $job, $assessment_validation)
        ) {
            BCAI_Workflow_Extensions::render_manual_fallback_form($selected_asset);
        }
    } else {

    // Approve form.
    echo '<form class="bcai-assessment-action-form" method="post" action="' .
        esc_url(admin_url('admin-post.php')) . '">';

    echo '<input type="hidden" name="action" value="bcai_submit_decision">';

    echo '<input type="hidden" name="asset_id" value="' .
        esc_attr($selected_asset) . '">';

    echo '<input type="hidden" name="decision" value="approve">';

    wp_nonce_field('bcai_submit_decision_' . $selected_asset);

    echo '<button type="submit" class="button button-primary bcai-approve-action">';
    echo 'Approve Asset';
    echo '</button>';

    echo '</form>';

    // Reject form.
    echo '<form class="bcai-assessment-reject-form" method="post" action="' .
        esc_url(admin_url('admin-post.php')) .
        '">';

    echo '<input type="hidden" name="action" value="bcai_submit_decision">';

    echo '<input type="hidden" name="asset_id" value="' .
        esc_attr($selected_asset) . '">';

    echo '<input type="hidden" name="decision" value="reject">';

    wp_nonce_field('bcai_submit_decision_' . $selected_asset);

    echo '<p><label for="rejection_reason"><strong>Rejection Reason:</strong></label></p>';

    echo '<textarea id="rejection_reason"
        name="reason"
        rows="4"
        class="large-text"
        required></textarea>';

    echo '<button type="submit" class="button bcai-button-danger bcai-reject-action">';
    echo 'Reject Asset';
    echo '</button>';

    echo '</form>';
    }

    echo '</section>';

} elseif ($asset->status === 'in_review') {

    if (!$assessment_validation['valid']) {
        echo '<p class="bcai-assessment-pending-note">' .
            esc_html($assessment_blocked_message) .
            '</p>';
    } else {
        echo '<p class="bcai-assessment-pending-note">This asset is waiting for an eligible Checker decision.</p>';
    }

}
            echo '</div>';
            echo '</div>';
            echo '</section>';
        }

    }

    echo '</div>';
    bcai_render_app_shell_end();
}

add_action('admin_menu', 'bcai_register_assessment_menu');

/**
 * Contract for provider adapters used by AI assessment workers.
 */
interface BCAI_AI_Provider_Adapter {
    public function get_provider_id();
    public function is_configured();
    public function is_ready();

    /**
     * Return normalized checks with check_type, score, reason, and rule_reference,
     * plus model_version and prompt_version, or return WP_Error.
     */
    public function assess($assessment_input);
}

/**
 * Gemini multimodal adapter powered by BCAI_Gemini_Client.
 */
class BCAI_Gemini_AI_Provider_Adapter implements BCAI_AI_Provider_Adapter {
    public function get_provider_id() {
        return 'gemini';
    }

    public function is_configured() {
        return class_exists('BCAI_Gemini_Client', false) && BCAI_Gemini_Client::is_configured();
    }

    public function is_ready() {
        return $this->is_configured();
    }

    /**
     * Return normalized checks plus model_version & prompt_version, or WP_Error.
     */
    public function assess($assessment_input) {
        if (!class_exists('BCAI_Gemini_Client', false)) {
            return new WP_Error(
                'bcai_gemini_client_missing',
                'Gemini client module is not loaded.'
            );
        }

        return BCAI_Gemini_Client::assess($assessment_input);
    }
}

/**
 * Resolve the configured adapter without exposing provider credentials.
 */
function bcai_get_ai_provider_adapter() {
    $adapter = apply_filters(
        'bcai_ai_provider_adapter',
        new BCAI_Gemini_AI_Provider_Adapter()
    );

    if (!($adapter instanceof BCAI_AI_Provider_Adapter)) {
        return new WP_Error(
            'bcai_ai_provider_adapter_invalid',
            'The selected AI provider adapter is not supported.'
        );
    }

    return $adapter;
}

/**
 * Return the complete set of mandatory AI assessment checks.
 */
function bcai_get_required_assessment_check_types() {
    return array(
        'Foreign Logos',
        'Brand and Compliance Documents',
        'MAS Advertising Rules'
    );
}

/**
 * Validate that an asset has a complete, successful AI assessment.
 */
function bcai_get_assessment_validation($asset) {

    global $wpdb;

    $issues = array();
    $source_documents_valid = false;

    if (
        !is_object($asset) ||
        empty($asset->id) ||
        empty($asset->campaign_id)
    ) {
        return array(
            'valid' => false,
            'source_documents_valid' => false,
            'message' => 'The asset or its campaign could not be verified.'
        );
    }

    $campaigns_table = $wpdb->prefix . 'bcai_campaigns';
    $campaign = $wpdb->get_row(
        $wpdb->prepare(
            "SELECT guideline_ids
             FROM {$campaigns_table}
             WHERE id = %d",
            $asset->campaign_id
        )
    );

    if ($campaign) {
        $guideline_ids = json_decode($campaign->guideline_ids ?: '[]', true);

        if (is_array($guideline_ids) && !empty($guideline_ids)) {
            $source_documents_valid = true;
            $allowed_extensions = array('pdf', 'doc', 'docx');

            foreach ($guideline_ids as $guideline_id) {
                $guideline_id = absint($guideline_id);
                $attachment = $guideline_id ? get_post($guideline_id) : null;
                $file_path = $guideline_id ? get_attached_file($guideline_id) : false;
                $extension = is_string($file_path)
                    ? strtolower(pathinfo($file_path, PATHINFO_EXTENSION))
                    : '';

                if (
                    !$attachment ||
                    $attachment->post_type !== 'attachment' ||
                    !is_string($file_path) ||
                    !in_array($extension, $allowed_extensions, true) ||
                    !is_file($file_path) ||
                    !is_readable($file_path) ||
                    filesize($file_path) < 1
                ) {
                    $source_documents_valid = false;
                    break;
                }
            }
        }
    }

    if (!$source_documents_valid) {
        $issues[] = 'Required campaign guideline/source documents are missing or inaccessible. Scores are capped at 70 and the asset cannot be approved or released.';
    }

    $jobs_table = $wpdb->prefix . 'bcai_scoring_jobs';
    $job = $wpdb->get_row(
        $wpdb->prepare(
            "SELECT id, status, last_error
             FROM {$jobs_table}
             WHERE asset_version_id = %d
             ORDER BY id DESC
             LIMIT 1",
            $asset->id
        )
    );

    if (!$job) {
        $issues[] = 'No successful AI assessment job exists for this asset.';
    } elseif ($job->status !== 'completed') {
        if ($job->status === 'failed' && !empty($job->last_error)) {
            $issues[] = 'The AI assessment failed: ' . sanitize_text_field($job->last_error);
        } else {
            $issues[] = 'The AI assessment has not completed successfully.';
        }
    }

    $provider = bcai_get_ai_provider_adapter();

    if (is_wp_error($provider)) {
        $issues[] = 'The AI provider adapter is unavailable, so a successful assessment cannot be verified.';
    } elseif (!$provider->is_configured()) {
        $issues[] = 'The AI provider is not configured, so a successful assessment cannot be verified.';
    } elseif (!$provider->is_ready()) {
        $issues[] = 'The AI provider adapter is not implemented, so a successful assessment cannot be verified.';
    }

    $required_check_types = bcai_get_required_assessment_check_types();

    $scores_table = $wpdb->prefix . 'bcai_scores';
    $scores = $wpdb->get_results(
        $wpdb->prepare(
            "SELECT check_type, score, reason, rule_reference
             FROM {$scores_table}
             WHERE asset_version_id = %d",
            $asset->id
        )
    );

    $completed_check_types = array();

    if (empty($scores)) {
        $issues[] = 'No AI assessment results are available.';
    } else {
        foreach ($scores as $score) {
            $check_type = trim((string) $score->check_type);
            $value = is_numeric($score->score) ? (int) $score->score : -1;

            if (
                $check_type === '' ||
                $value < 0 ||
                $value > 100 ||
                trim((string) $score->reason) === '' ||
                trim((string) $score->rule_reference) === ''
            ) {
                $issues[] = 'One or more AI assessment results are incomplete or invalid.';
                break;
            }

            if (!in_array($check_type, $required_check_types, true)) {
                $issues[] = 'An AI assessment result contains an unrecognized check type.';
                break;
            }

            if (isset($completed_check_types[$check_type])) {
                $issues[] = 'An AI assessment contains duplicate results for a required check.';
                break;
            }

            $completed_check_types[$check_type] = true;
        }

        foreach ($required_check_types as $required_check_type) {
            if (empty($completed_check_types[$required_check_type])) {
                $issues[] = 'One or more required AI assessment results are missing.';
                break;
            }
        }
    }

    $issues = array_values(array_unique($issues));

    return array(
        'valid' => empty($issues),
        'source_documents_valid' => $source_documents_valid,
        'message' => implode(' ', $issues)
    );
}

/**
 * Convert a validated numeric assessment score to its displayed result label.
 */
function bcai_get_assessment_result_label($score) {
    if (!is_numeric($score)) {
        return false;
    }

    $score = (int) $score;

    if ($score < 0 || $score > 100) {
        return false;
    }

    if ($score >= 71) {
        return 'Pass';
    }

    if ($score >= 31) {
        return 'Human Review';
    }

    return 'Fail';
}

/**
 * Check that both tables participating in an override transaction are InnoDB.
 */
function bcai_assessment_override_tables_support_transactions() {
    global $wpdb;

    $tables = array(
        $wpdb->prefix . 'bcai_assessment_overrides',
        $wpdb->prefix . 'bcai_audit_logs'
    );

    foreach ($tables as $table) {
        $status = $wpdb->get_row(
            $wpdb->prepare(
                'SHOW TABLE STATUS WHERE Name = %s',
                $table
            )
        );

        if (
            !$status ||
            !isset($status->Engine) ||
            strtolower((string) $status->Engine) !== 'innodb'
        ) {
            return false;
        }
    }

    return true;
}

/**
 * Roll back an override transaction and stop with an explicit error.
 */
function bcai_abort_assessment_override($message) {
    global $wpdb;

    $wpdb->query('ROLLBACK');
    wp_die(esc_html($message));
}

/**
 * Confirm an approved Checker decision exists for an asset version.
 */
function bcai_has_approved_checker_decision($asset) {

    if (
        !is_object($asset) ||
        empty($asset->id) ||
        !isset($asset->uploaded_by)
    ) {
        return false;
    }

    global $wpdb;

    $decisions_table = $wpdb->prefix . 'bcai_decisions';
    $decision = $wpdb->get_row(
        $wpdb->prepare(
            "SELECT actor_id
             FROM {$decisions_table}
             WHERE asset_version_id = %d
             AND actor_role = 'Checker'
             AND decision = 'approve'
             ORDER BY id DESC
             LIMIT 1",
            $asset->id
        )
    );

    return $decision &&
        (int) $decision->actor_id !== (int) $asset->uploaded_by;
}

/**
 * Handle Checker approval or rejection of an asset.
 */
function bcai_submit_decision() {

    if (!current_user_can('read')) {
        wp_die('You do not have permission.');
    }

    $asset_id = absint($_POST['asset_id'] ?? 0);

    check_admin_referer('bcai_submit_decision_' . $asset_id);

    if (!$asset_id) {
        wp_die('Invalid asset ID.');
    }

    global $wpdb;

    $assets_table = $wpdb->prefix . 'bcai_asset_versions';
    $decisions_table = $wpdb->prefix . 'bcai_decisions';

    // Get the selected asset.
    $asset = $wpdb->get_row(
        $wpdb->prepare(
            "SELECT * FROM $assets_table WHERE id = %d",
            $asset_id
        )
    );

    if (!$asset) {
        wp_die('Asset not found.');
    }

    // Only an active Checker in this campaign can make a decision.
    if (!bcai_user_can_campaign($asset->campaign_id, array('Checker'))) {
        wp_die('Only the assigned Checker can review this asset.');
    }

    // The uploader cannot review their own asset.
    if ((int) $asset->uploaded_by === get_current_user_id()) {
        wp_die('You cannot review an asset that you uploaded.');
    }

    // Only assets in the review stage can be approved or rejected.
    if ($asset->status === 'scoring_failed') {
        wp_die('AI assessment failed. Checker decisions are blocked until a valid assessment is available.');
    }

    if ($asset->status !== 'in_review') {
        wp_die('This asset is not ready for Checker review.');
    }

    $decision = sanitize_text_field(
        wp_unslash($_POST['decision'] ?? '')
    );

    $reason = sanitize_textarea_field(
        wp_unslash($_POST['reason'] ?? '')
    );

    if (!in_array($decision, array('approve', 'reject'), true)) {
        wp_die('Invalid decision.');
    }

    if ($decision === 'reject' && empty($reason)) {
        wp_die('Please provide a reason for rejection.');
    }

    $assessment_validation = bcai_get_assessment_validation($asset);
    $is_manual_fallback    = isset($_POST['manual_fallback']) && $_POST['manual_fallback'] === '1';

    if (!$assessment_validation['valid']) {
        $fallback_allowed = false;
        if ($is_manual_fallback && class_exists('BCAI_Workflow_Extensions', false)) {
            $jobs_table = $wpdb->prefix . 'bcai_scoring_jobs';
            $latest_job = $wpdb->get_row(
                $wpdb->prepare(
                    "SELECT id, status FROM {$jobs_table} WHERE asset_version_id = %d ORDER BY id DESC LIMIT 1",
                    $asset_id
                )
            );
            $fallback_confirmed = isset($_POST['manual_fallback_confirmed']) && $_POST['manual_fallback_confirmed'] === '1';
            if (
                $fallback_confirmed &&
                trim($reason) !== '' &&
                BCAI_Workflow_Extensions::is_manual_fallback_eligible($asset, $latest_job, $assessment_validation)
            ) {
                $fallback_allowed = true;
                $reason = BCAI_Workflow_Extensions::MANUAL_PREFIX . ' ' . $reason;
            }
        }

        if (!$fallback_allowed) {
            wp_die(esc_html($assessment_validation['message']));
        }
    }

    $new_status = ($decision === 'approve')
        ? 'approved'
        : 'rejected';

    // Update the asset status only if it is still in review.
    $updated = $wpdb->update(
        $assets_table,
        array('status' => $new_status),
        array(
            'id' => $asset_id,
            'status' => 'in_review'
        ),
        array('%s'),
        array('%d', '%s')
    );

    if ($updated !== 1) {
        wp_die('Could not update the asset. Please refresh and try again.');
    }

    // Save the Checker decision.
    $saved = $wpdb->insert(
        $decisions_table,
        array(
            'asset_version_id' => $asset_id,
            'actor_id' => get_current_user_id(),
            'actor_role' => 'Checker',
            'decision' => $decision,
            'reason' => $reason,
            'created_at' => current_time('mysql')
        ),
        array('%d', '%d', '%s', '%s', '%s', '%s')
    );

    if ($saved === false) {

        // Restore the previous status if the decision could not be saved.
        $wpdb->update(
            $assets_table,
            array('status' => 'in_review'),
            array('id' => $asset_id),
            array('%s'),
            array('%d')
        );

        wp_die('Could not save the Checker decision.');
    }
    bcai_log_activity(
        $asset->campaign_id,
        $asset_id,
        $decision,
        $reason
    );
    wp_safe_redirect(
        add_query_arg(
            array(
                'page' => 'bcai-assessment',
                'campaign_id' => $asset->campaign_id,
                'asset_id' => $asset_id,
                'decision_saved' => '1'
            ),
            admin_url('admin.php')
        )
    );

    exit;
}

add_action('admin_post_bcai_submit_decision', 'bcai_submit_decision');

/**
 * Save an append-only override for one individual AI assessment check.
 */
function bcai_override_assessment_check() {
    if (
        !current_user_can('read') ||
        current_user_can('manage_options')
    ) {
        wp_die('Only eligible Checkers can override an assessment check.');
    }

    $asset_id = absint($_POST['asset_id'] ?? 0);
    $score_id = absint($_POST['score_id'] ?? 0);

    if (!$asset_id || !$score_id) {
        wp_die('Invalid asset or assessment check.');
    }

    check_admin_referer(
        'bcai_override_assessment_check_' . $asset_id . '_' . $score_id
    );

    $overridden_result = sanitize_text_field(
        wp_unslash($_POST['overridden_result'] ?? '')
    );
    $reason = trim(
        sanitize_textarea_field(
            wp_unslash($_POST['reason'] ?? '')
        )
    );

    if (!in_array(
        $overridden_result,
        array('Pass', 'Human Review', 'Fail'),
        true
    )) {
        wp_die('Select a valid individual check result.');
    }

    if ($reason === '') {
        wp_die('A reason is required for every assessment check override.');
    }

    if (!bcai_assessment_override_tables_support_transactions()) {
        wp_die('Overrides are unavailable because the override and Audit Trail tables do not both support transactions.');
    }

    global $wpdb;

    if ($wpdb->query('START TRANSACTION') === false) {
        wp_die('Could not start the assessment override transaction.');
    }

    $assets_table = $wpdb->prefix . 'bcai_asset_versions';
    $members_table = $wpdb->prefix . 'bcai_campaign_members';
    $scores_table = $wpdb->prefix . 'bcai_scores';
    $overrides_table = $wpdb->prefix . 'bcai_assessment_overrides';

    $asset = $wpdb->get_row(
        $wpdb->prepare(
            "SELECT id, campaign_id, uploaded_by, status
             FROM {$assets_table}
             WHERE id = %d
             FOR UPDATE",
            $asset_id
        )
    );

    if (!$asset) {
        bcai_abort_assessment_override('Asset not found.');
    }

    $checker_membership_id = $wpdb->get_var(
        $wpdb->prepare(
            "SELECT id
             FROM {$members_table}
             WHERE campaign_id = %d
             AND user_id = %d
             AND role = 'Checker'
             AND status = 'active'
             LIMIT 1
             FOR UPDATE",
            $asset->campaign_id,
            get_current_user_id()
        )
    );

    if (!$checker_membership_id) {
        bcai_abort_assessment_override('An active Checker membership in this campaign is required.');
    }

    if ((int) $asset->uploaded_by === get_current_user_id()) {
        bcai_abort_assessment_override('You cannot override an assessment check for your own upload.');
    }

    if ($asset->status !== 'in_review') {
        bcai_abort_assessment_override('Only assets currently in review can have assessment checks overridden.');
    }

    $score = $wpdb->get_row(
        $wpdb->prepare(
            "SELECT id, asset_version_id, check_type, score, reason, rule_reference
             FROM {$scores_table}
             WHERE id = %d
             AND asset_version_id = %d
             FOR UPDATE",
            $score_id,
            $asset_id
        )
    );

    if (!$score) {
        bcai_abort_assessment_override('The selected assessment check does not belong to this asset version.');
    }

    $assessment_validation = bcai_get_assessment_validation($asset);

    if (!$assessment_validation['valid']) {
        bcai_abort_assessment_override(
            'Assessment check overrides are blocked: ' .
            $assessment_validation['message']
        );
    }

    $original_score = is_numeric($score->score)
        ? (int) $score->score
        : -1;
    $original_result = bcai_get_assessment_result_label($original_score);

    if (
        trim((string) $score->check_type) === '' ||
        $original_result === false ||
        trim((string) $score->reason) === '' ||
        trim((string) $score->rule_reference) === ''
    ) {
        bcai_abort_assessment_override('The selected AI check is incomplete or invalid and cannot be overridden.');
    }

    $created_at = current_time('mysql');
    $override_saved = $wpdb->insert(
        $overrides_table,
        array(
            'asset_version_id' => (int) $asset->id,
            'score_id' => (int) $score->id,
            'check_type' => sanitize_text_field($score->check_type),
            'checker_id' => get_current_user_id(),
            'original_score' => $original_score,
            'original_result' => $original_result,
            'overridden_result' => $overridden_result,
            'reason' => $reason,
            'created_at' => $created_at
        ),
        array('%d', '%d', '%s', '%d', '%d', '%s', '%s', '%s', '%s')
    );

    if ($override_saved !== 1) {
        bcai_abort_assessment_override('Could not save the assessment check override.');
    }

    $audit_details = wp_json_encode(
        array(
            'check_type' => $score->check_type,
            'score_id' => (int) $score->id,
            'original_result' => $original_result,
            'overridden_result' => $overridden_result,
            'reason' => $reason
        )
    );

    if (
        !is_string($audit_details) ||
        !bcai_log_activity(
            (int) $asset->campaign_id,
            (int) $asset->id,
            'check_override',
            $audit_details,
            'Checker'
        )
    ) {
        bcai_abort_assessment_override('Could not record the override in the Audit Trail; no override was saved.');
    }

    if ($wpdb->query('COMMIT') === false) {
        bcai_abort_assessment_override('Could not commit the assessment override and Audit Trail event.');
    }

    wp_safe_redirect(
        add_query_arg(
            array(
                'page' => 'bcai-assessment',
                'campaign_id' => (int) $asset->campaign_id,
                'asset_id' => (int) $asset->id,
                'override_saved' => '1'
            ),
            admin_url('admin.php')
        )
    );

    exit;
}
add_action(
    'admin_post_bcai_override_assessment_check',
    'bcai_override_assessment_check'
);

/**
 * Handle Admin release of an approved asset.
 */
function bcai_release_asset() {

    if (!current_user_can('manage_options')) {
        wp_die('Only Admin can release assets.');
    }

    $asset_id = absint($_POST['asset_id'] ?? 0);

    check_admin_referer('bcai_release_asset_' . $asset_id);

    if (!$asset_id) {
        wp_die('Invalid asset ID.');
    }

    global $wpdb;

    $assets_table = $wpdb->prefix . 'bcai_asset_versions';
    $decisions_table = $wpdb->prefix . 'bcai_decisions';

    $asset = $wpdb->get_row(
        $wpdb->prepare(
            "SELECT * FROM {$assets_table} WHERE id = %d",
            $asset_id
        )
    );

    if (!$asset) {
        wp_die('Asset not found.');
    }

    if ($asset->status === 'scoring_failed') {
        wp_die('AI assessment failed. This asset cannot be released.');
    }

    if ($asset->status !== 'approved') {
        wp_die('Only approved assets can be released.');
    }

    if (!bcai_has_approved_checker_decision($asset)) {
        wp_die('A recorded Checker approval is required before release.');
    }

    $assessment_validation    = bcai_get_assessment_validation($asset);
    $manual_fallback_approved = class_exists('BCAI_Workflow_Extensions', false) &&
        BCAI_Workflow_Extensions::has_manual_fallback_checker_approval($asset);

    if (
        !$assessment_validation['valid'] &&
        !($assessment_validation['source_documents_valid'] && $manual_fallback_approved)
    ) {
        wp_die(esc_html($assessment_validation['message']));
    }

    // Change status from approved to released.
    $updated = $wpdb->update(
        $assets_table,
        array('status' => 'released'),
        array(
            'id' => $asset_id,
            'status' => 'approved'
        ),
        array('%s'),
        array('%d', '%s')
    );

    if ($updated !== 1) {
        wp_die('Could not release this asset. Please refresh and try again.');
    }

    // Record the Admin release action.
    $saved = $wpdb->insert(
        $decisions_table,
        array(
            'asset_version_id' => $asset_id,
            'actor_id' => get_current_user_id(),
            'actor_role' => 'Admin',
            'decision' => 'release',
            'reason' => 'Asset released by Admin.',
            'created_at' => current_time('mysql')
        ),
        array('%d', '%d', '%s', '%s', '%s', '%s')
    );

    if ($saved === false) {

        // Restore approved status if the release record cannot be saved.
        $wpdb->update(
            $assets_table,
            array('status' => 'approved'),
            array('id' => $asset_id),
            array('%s'),
            array('%d')
        );

        wp_die('Could not save the Admin release record.');
    }
    $release_receipt = class_exists('BCAI_Workflow_Extensions', false)
        ? BCAI_Workflow_Extensions::record_release_receipt($asset, get_current_user_id())
        : null;

    $release_log_details = 'Admin released the approved asset.';
    if (is_array($release_receipt) && !empty($release_receipt['release_id'])) {
        $release_log_details = sprintf(
            'Admin released the approved asset. Receipt: %s | SHA-256: %s | Owner Email: %s.',
            $release_receipt['release_id'],
            substr((string) $release_receipt['sha256'], 0, 16) . '...',
            !empty($release_receipt['owner_notified']) ? ('sent to ' . $release_receipt['owner_email']) : 'logged'
        );
    }

    bcai_log_activity(
        $asset->campaign_id,
        $asset_id,
        'release',
        $release_log_details
    );
    wp_safe_redirect(
        add_query_arg(
            array(
                'page' => 'bcai-assessment',
                'campaign_id' => $asset->campaign_id,
                'asset_id' => $asset_id,
                'released' => '1'
            ),
            admin_url('admin.php')
        )
    );

    exit;
}

add_action('admin_post_bcai_release_asset', 'bcai_release_asset');

/**
 * Handle Maker submission of an asset for review.
 */
function bcai_submit_asset_for_review() {

    if (!current_user_can('read')) {
        wp_die('You do not have permission.');
    }

    $asset_id = absint($_POST['asset_id'] ?? 0);

    check_admin_referer('bcai_submit_asset_' . $asset_id);

    if (!$asset_id) {
        wp_die('Invalid asset ID.');
    }

    global $wpdb;

    $assets_table = $wpdb->prefix . 'bcai_asset_versions';

    $asset = $wpdb->get_row(
        $wpdb->prepare(
            "SELECT * FROM $assets_table WHERE id = %d",
            $asset_id
        )
    );

    if (!$asset) {
        wp_die('Asset not found.');
    }

    if (!bcai_user_can_campaign($asset->campaign_id, array('Maker'))) {
        wp_die('Only the assigned Maker can submit this asset.');
    }

    if ((int) $asset->uploaded_by !== get_current_user_id()) {
        wp_die('Only the uploader can submit this asset.');
    }

    if ($asset->status !== 'draft') {
        wp_die('Only draft assets can be submitted.');
    }

    $updated = $wpdb->update(
        $assets_table,
        array('status' => 'in_review'),
        array(
            'id' => $asset_id,
            'status' => 'draft'
        ),
        array('%s'),
        array('%d', '%s')
    );

    if ($updated !== 1) {
        wp_die('Could not submit this asset for review.');
    }
    bcai_log_activity(
        $asset->campaign_id,
        $asset_id,
        'submit',
        'Maker submitted the asset for Checker review.'
    );

    // Automatically enqueue AI pre-screen scoring asynchronously (non-blocking) when provider is ready.
    $queued_job_id   = 0;
    $submit_provider = bcai_get_ai_provider_adapter();
    if (!is_wp_error($submit_provider) && $submit_provider->is_configured() && $submit_provider->is_ready()) {
        if (class_exists('BCAI_Workflow_Extensions', false)) {
            $enqueued = BCAI_Workflow_Extensions::enqueue_scoring_job($asset_id, get_current_user_id());
            if ($enqueued) {
                $queued_job_id = (int) $enqueued;
            }
        }
    }
    $submit_redirect_args = array(
        'page'        => 'bcai-assets',
        'campaign_id' => $asset->campaign_id,
        'submitted'   => '1',
    );
    if ($queued_job_id > 0) {
        $submit_redirect_args['queued_asset'] = $asset_id;
    }
    wp_safe_redirect(
        add_query_arg(
            $submit_redirect_args,
            admin_url('admin.php')
        )
    );

    exit;
}

add_action(
    'admin_post_bcai_submit_asset',
    'bcai_submit_asset_for_review'
);

/**
 * Get a private artwork directory outside the WordPress document root.
 */
function bcai_get_private_artwork_directory() {
    $web_root = realpath(ABSPATH);

    if (!$web_root) {
        return new WP_Error(
            'bcai_artwork_web_root',
            'The WordPress document root could not be resolved.'
        );
    }

    $directory = dirname($web_root) .
        DIRECTORY_SEPARATOR . 'bcai-private-artwork';

    if (is_link($directory)) {
        return new WP_Error(
            'bcai_artwork_storage_link',
            'Private artwork storage cannot be a symbolic link.'
        );
    }

    if (!is_dir($directory) && !wp_mkdir_p($directory)) {
        return new WP_Error(
            'bcai_artwork_storage_create',
            'Private artwork storage could not be created.'
        );
    }

    $resolved_directory = realpath($directory);

    if (!$resolved_directory) {
        return new WP_Error(
            'bcai_artwork_storage_path',
            'Private artwork storage could not be resolved.'
        );
    }

    $normalized_web_root = trailingslashit(
        strtolower(wp_normalize_path($web_root))
    );
    $normalized_storage = trailingslashit(
        strtolower(wp_normalize_path($resolved_directory))
    );

    if (strpos($normalized_storage, $normalized_web_root) === 0) {
        return new WP_Error(
            'bcai_artwork_storage_public',
            'Private artwork storage must be outside the public web root.'
        );
    }

    if (!is_writable($resolved_directory)) {
        return new WP_Error(
            'bcai_artwork_storage_permissions',
            'Private artwork storage is not writable.'
        );
    }

    return $resolved_directory;
}

/**
 * Store an uploaded artwork file without placing it in public uploads.
 */
function bcai_store_private_artwork($temporary_file, $file_name, $mime_type) {
    $directory = bcai_get_private_artwork_directory();

    if (is_wp_error($directory)) {
        return $directory;
    }

    $extension = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
    $allowed_extensions = array(
        'jpg',
        'jpeg',
        'png',
        'webp',
        'pdf'
    );

    if (!in_array($extension, $allowed_extensions, true)) {
        return new WP_Error(
            'bcai_artwork_extension',
            'The artwork file format is not supported.'
        );
    }

    if (!is_uploaded_file($temporary_file)) {
        return new WP_Error(
            'bcai_artwork_upload',
            'The uploaded artwork could not be verified.'
        );
    }

    $storage_key = strtolower(wp_generate_uuid4()) . '.' . $extension;
    $destination = $directory . DIRECTORY_SEPARATOR . $storage_key;

    if (!move_uploaded_file($temporary_file, $destination)) {
        return new WP_Error(
            'bcai_artwork_store',
            'The artwork could not be stored privately.'
        );
    }

    if (!is_file($destination) || !is_readable($destination) || filesize($destination) < 1) {
        wp_delete_file($destination);

        return new WP_Error(
            'bcai_artwork_verify',
            'The privately stored artwork could not be verified.'
        );
    }

    return array(
        'storage_key' => $storage_key,
        'mime_type' => $mime_type
    );
}

/**
 * Create a private WordPress attachment identity without a public file URL.
 */
function bcai_create_private_artwork_attachment($file_name, $mime_type, $storage_key) {
    $attachment_id = wp_insert_attachment(
        array(
            'post_mime_type' => $mime_type,
            'post_title' => sanitize_text_field(
                pathinfo($file_name, PATHINFO_FILENAME)
            ),
            'post_content' => '',
            'post_status' => 'private'
        ),
        false,
        0,
        true
    );

    if (is_wp_error($attachment_id) || !$attachment_id) {
        return is_wp_error($attachment_id)
            ? $attachment_id
            : new WP_Error(
                'bcai_artwork_attachment',
                'Could not register the private artwork attachment.'
            );
    }

    if (!add_post_meta(
        $attachment_id,
        '_bcai_private_artwork_key',
        $storage_key,
        true
    )) {
        wp_delete_post($attachment_id, true);

        return new WP_Error(
            'bcai_artwork_attachment_meta',
            'Could not register the private artwork storage key.'
        );
    }

    return (int) $attachment_id;
}

/**
 * Refuse to remove a public media file referenced outside its own attachment.
 */
function bcai_legacy_artwork_has_other_references($attachment_id, $file_name, $legacy_url = '') {
    global $wpdb;

    $pattern = '%' . $wpdb->esc_like($file_name) . '%';
    $queries = array(
        $wpdb->prepare(
            "SELECT COUNT(*)
             FROM {$wpdb->posts}
             WHERE ID <> %d
             AND (post_content LIKE %s OR guid LIKE %s)",
            $attachment_id,
            $pattern,
            $pattern
        ),
        $wpdb->prepare(
            "SELECT COUNT(*)
             FROM {$wpdb->postmeta}
             WHERE post_id <> %d
             AND meta_value LIKE %s",
            $attachment_id,
            $pattern
        ),
        $wpdb->prepare(
            "SELECT COUNT(*)
             FROM {$wpdb->options}
             WHERE option_value LIKE %s",
            $pattern
        ),
        $wpdb->prepare(
            "SELECT COUNT(*)
             FROM {$wpdb->comments}
             WHERE comment_content LIKE %s",
            $pattern
        ),
        $wpdb->prepare(
            "SELECT COUNT(*)
             FROM {$wpdb->commentmeta}
             WHERE meta_value LIKE %s",
            $pattern
        ),
        $wpdb->prepare(
            "SELECT COUNT(*)
             FROM {$wpdb->usermeta}
             WHERE meta_value LIKE %s",
            $pattern
        )
    );

    foreach ($queries as $query) {
        $reference_count = $wpdb->get_var($query);

        if ($reference_count === null || $reference_count === false || $wpdb->last_error !== '') {
            return new WP_Error(
                'bcai_artwork_reference_check',
                'Could not verify whether the legacy artwork is referenced elsewhere.'
            );
        }

        if ((int) $reference_count > 0) {
            return true;
        }
    }

    $assets_table = $wpdb->prefix . 'bcai_asset_versions';
    $asset_references = $wpdb->get_results(
        $wpdb->prepare(
            "SELECT file_path
             FROM {$assets_table}
             WHERE file_path LIKE %s",
            $pattern
        )
    );

    if (!is_array($asset_references) || $wpdb->last_error !== '') {
        return new WP_Error(
            'bcai_artwork_reference_check',
            'Could not verify whether the artwork is referenced by asset versions.'
        );
    }

    $source_path = is_string($legacy_url)
        ? (string) parse_url($legacy_url, PHP_URL_PATH)
        : '';
    $source_file_name = $source_path !== ''
        ? basename($source_path)
        : '';
    $matching_source_references = 0;

    foreach ($asset_references as $asset_reference) {
        if (
            $source_file_name !== '' &&
            $file_name === $source_file_name &&
            $asset_reference->file_path === $legacy_url
        ) {
            $matching_source_references++;
            continue;
        }

        return true;
    }

    if (
        $source_file_name !== '' &&
        $file_name === $source_file_name &&
        $matching_source_references !== 1
    ) {
        return new WP_Error(
            'bcai_artwork_reference_ambiguous',
            'The legacy asset version reference could not be verified uniquely.'
        );
    }

    return false;
}

/**
 * Validate a path stored relative to the WordPress uploads directory.
 */
function bcai_validate_legacy_artwork_relative_path($path) {
    if (!is_string($path) || $path === '' || strpos($path, "\0") !== false) {
        return new WP_Error(
            'bcai_legacy_artwork_path',
            'A legacy artwork path is invalid.'
        );
    }

    $normalized_path = wp_normalize_path($path);

    if (
        strpos($normalized_path, '/') === 0 ||
        preg_match('/^[a-zA-Z]:\//', $normalized_path)
    ) {
        return new WP_Error(
            'bcai_legacy_artwork_path',
            'A legacy artwork path must be relative to uploads.'
        );
    }

    foreach (explode('/', $normalized_path) as $path_segment) {
        if ($path_segment === '' || $path_segment === '.' || $path_segment === '..') {
            return new WP_Error(
                'bcai_legacy_artwork_path',
                'A legacy artwork path contains an invalid segment.'
            );
        }
    }

    return $normalized_path;
}

/**
 * Copy legacy artwork privately, then remove its public originals and derivatives.
 */
function bcai_copy_legacy_artwork_to_private($attachment_id, $legacy_url) {
    $attachment_id = absint($attachment_id);

    if (!$attachment_id) {
        return new WP_Error(
            'bcai_legacy_artwork_attachment',
            'The legacy artwork attachment ID is invalid.'
        );
    }

    $directory = bcai_get_private_artwork_directory();

    if (is_wp_error($directory)) {
        return $directory;
    }

    $lock_path = $directory . DIRECTORY_SEPARATOR . 'legacy-cleanup.lock';
    $lock = fopen($lock_path, 'c');

    if (!$lock) {
        return new WP_Error(
            'bcai_legacy_artwork_lock',
            'Could not acquire the legacy artwork cleanup lock.'
        );
    }

    if (!flock($lock, LOCK_EX | LOCK_NB)) {
        fclose($lock);

        return new WP_Error(
            'bcai_legacy_artwork_busy',
            'Another legacy artwork cleanup is already in progress.'
        );
    }

    try {
        return bcai_copy_legacy_artwork_to_private_locked(
            $attachment_id,
            $legacy_url
        );
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

/**
 * Perform cleanup while holding the per-attachment lock.
 */
function bcai_copy_legacy_artwork_to_private_locked($attachment_id, $legacy_url) {
    global $wpdb;

    $attachment_id = absint($attachment_id);
    $attachment = $attachment_id ? get_post($attachment_id) : null;
    $existing_key = $attachment_id
        ? get_post_meta($attachment_id, '_bcai_private_artwork_key', true)
        : '';
    $cleanup_complete = $attachment_id
        ? get_post_meta(
            $attachment_id,
            '_bcai_legacy_public_cleanup_complete',
            true
        )
        : '';
    $files_removed = $attachment_id
        ? get_post_meta(
            $attachment_id,
            '_bcai_legacy_public_files_removed',
            true
        )
        : '';

    if (
        !$attachment ||
        $attachment->post_type !== 'attachment' ||
        !is_string($legacy_url) ||
        $legacy_url === ''
    ) {
        return new WP_Error(
            'bcai_legacy_artwork_unverified',
            'The legacy artwork could not be verified for private storage.'
        );
    }

    if ($cleanup_complete === '1' || $files_removed === '1') {
        $private_file = bcai_get_private_artwork_file($attachment_id);

        if (is_wp_error($private_file)) {
            return $private_file;
        }

        update_post_meta(
            $attachment_id,
            '_bcai_legacy_public_files_removed',
            '1'
        );
        $files_removed = get_post_meta(
            $attachment_id,
            '_bcai_legacy_public_files_removed',
            true
        );

        if ($files_removed !== '1') {
            return new WP_Error(
                'bcai_legacy_artwork_cleanup_stage',
                'Legacy artwork cleanup progress could not be recorded.'
            );
        }
    } else {
        $attachment_url = wp_get_attachment_url($attachment_id);
        $source = get_attached_file($attachment_id);
        $relative_file = get_post_meta(
            $attachment_id,
            '_wp_attached_file',
            true
        );
        $uploads = wp_upload_dir();

        if (
            !is_string($attachment_url) ||
            $attachment_url !== $legacy_url ||
            !is_string($source) ||
            !is_string($relative_file) ||
            $relative_file === '' ||
            !empty($uploads['error']) ||
            (int) $attachment->post_parent !== 0
        ) {
            return new WP_Error(
                'bcai_legacy_artwork_unverified',
                'The legacy artwork is attached elsewhere or could not be verified.'
            );
        }

        $relative_file = bcai_validate_legacy_artwork_relative_path($relative_file);

        if (is_wp_error($relative_file)) {
            return $relative_file;
        }

        $uploads_path = realpath($uploads['basedir']);
        $source_path = is_file($source) ? realpath($source) : false;
        $source_directory = realpath(dirname($source));
        $normalized_uploads = $uploads_path
            ? trailingslashit(strtolower(wp_normalize_path($uploads_path)))
            : '';
        $path_to_check = $source_path ? $source_path : $source_directory;
        $normalized_source = $path_to_check
            ? strtolower(wp_normalize_path($path_to_check))
            : '';
        $mime_type = get_post_mime_type($attachment_id);
        $allowed_mimes = array(
            'image/jpeg',
            'image/png',
            'image/webp',
            'application/pdf'
        );

        if (
            !$uploads_path ||
            !$path_to_check ||
            strpos($normalized_source, $normalized_uploads) !== 0 ||
            (is_file($source) && !$source_path) ||
            (is_link($source) && $source_path) ||
            !in_array($mime_type, $allowed_mimes, true)
        ) {
            return new WP_Error(
                'bcai_legacy_artwork_location',
                'The legacy artwork is not in the expected WordPress uploads location.'
            );
        }

        $relative_source_candidate = $uploads_path . DIRECTORY_SEPARATOR .
            str_replace('/', DIRECTORY_SEPARATOR, $relative_file);
        $relative_source_path = realpath($relative_source_candidate);

        if (
            $source_path &&
            (
                !$relative_source_path ||
                strtolower(wp_normalize_path($relative_source_path)) !==
                    strtolower(wp_normalize_path($source_path))
            )
        ) {
            return new WP_Error(
                'bcai_legacy_artwork_path',
                'The attachment file path does not match its uploads metadata.'
            );
        }

        $same_attachment_file_count = 0;
        $same_attachment_file_count = (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*)
                 FROM {$wpdb->postmeta}
                 WHERE meta_key = %s
                 AND meta_value = %s",
                '_wp_attached_file',
                get_post_meta($attachment_id, '_wp_attached_file', true)
            )
        );
        $assets_table = $wpdb->prefix . 'bcai_asset_versions';
        $matching_asset_count = (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*)
                 FROM {$assets_table}
                 WHERE file_path = %s",
                $legacy_url
            )
        );
        $matching_attachment_asset_count = (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*)
                 FROM {$assets_table}
                 WHERE file_path = %s
                 AND attachment_id = %d",
                $legacy_url,
                $attachment_id
            )
        );

        if (
            $wpdb->last_error !== '' ||
            $same_attachment_file_count !== 1 ||
            $matching_asset_count !== 1 ||
            $matching_attachment_asset_count !== 1
        ) {
            return new WP_Error(
                'bcai_legacy_artwork_ambiguous',
                'The legacy artwork is associated with multiple or unverifiable Media Library records.'
            );
        }

        $attachment_metadata = wp_get_attachment_metadata($attachment_id);
        $backup_sizes = get_post_meta(
            $attachment_id,
            '_wp_attachment_backup_sizes',
            true
        );
        $metadata_file = is_array($attachment_metadata) &&
            !empty($attachment_metadata['file'])
            ? wp_normalize_path($attachment_metadata['file'])
            : $relative_file;
        $metadata_file = bcai_validate_legacy_artwork_relative_path($metadata_file);

        if (is_wp_error($metadata_file)) {
            return $metadata_file;
        }

        $metadata_directory = dirname($metadata_file);
        $relative_files = array($relative_file);

        if ($metadata_file !== '') {
            $relative_files[] = $metadata_file;
        }

        if (is_array($attachment_metadata)) {
            if (!empty($attachment_metadata['original_image'])) {
                $original_image = wp_normalize_path(
                    $attachment_metadata['original_image']
                );

                if (basename($original_image) !== $original_image) {
                    return new WP_Error(
                        'bcai_legacy_artwork_path',
                        'A legacy original image path is invalid.'
                    );
                }

                $relative_files[] = wp_normalize_path(
                    ($metadata_directory === '.' ? '' : $metadata_directory . '/') .
                    $original_image
                );
            }

            if (!empty($attachment_metadata['sizes']) && is_array($attachment_metadata['sizes'])) {
                foreach ($attachment_metadata['sizes'] as $size) {
                    if (is_array($size) && !empty($size['file'])) {
                        $size_file = wp_normalize_path($size['file']);

                        if (basename($size_file) !== $size_file) {
                            return new WP_Error(
                                'bcai_legacy_artwork_path',
                                'A legacy thumbnail path is invalid.'
                            );
                        }

                        $relative_files[] = wp_normalize_path(
                            ($metadata_directory === '.' ? '' : $metadata_directory . '/') .
                            $size_file
                        );
                    }
                }
            }
        }

        if (is_array($backup_sizes)) {
            foreach ($backup_sizes as $backup_size) {
                if (is_array($backup_size) && !empty($backup_size['file'])) {
                    $backup_file = wp_normalize_path($backup_size['file']);

                    if (basename($backup_file) !== $backup_file) {
                        return new WP_Error(
                            'bcai_legacy_artwork_path',
                            'A legacy backup image path is invalid.'
                        );
                    }

                    $relative_files[] = wp_normalize_path(
                        ($metadata_directory === '.' ? '' : $metadata_directory . '/') .
                        $backup_file
                    );
                }
            }
        }

        $public_files = array();

        foreach (array_unique($relative_files) as $relative_path) {
            if (
                $relative_path === '' ||
                strpos($relative_path, '../') !== false ||
                strpos($relative_path, '..\\') !== false
            ) {
                return new WP_Error(
                    'bcai_legacy_artwork_path',
                    'A legacy artwork derivative has an invalid path.'
                );
            }

            $relative_path = bcai_validate_legacy_artwork_relative_path(
                $relative_path
            );

            if (is_wp_error($relative_path)) {
                return $relative_path;
            }

            $candidate = $uploads_path . DIRECTORY_SEPARATOR .
                str_replace('/', DIRECTORY_SEPARATOR, $relative_path);

            if (!file_exists($candidate)) {
                continue;
            }

            $resolved_candidate = realpath($candidate);

            if (
                is_link($candidate) ||
                !$resolved_candidate ||
                strpos(
                    strtolower(wp_normalize_path($resolved_candidate)),
                    $normalized_uploads
                ) !== 0 ||
                !is_file($resolved_candidate)
            ) {
                return new WP_Error(
                    'bcai_legacy_artwork_path',
                    'A legacy artwork derivative is outside the uploads directory.'
                );
            }

            $shared = bcai_legacy_artwork_has_other_references(
                $attachment_id,
                basename($relative_path),
                $legacy_url
            );

            if (is_wp_error($shared)) {
                return $shared;
            }

            if ($shared) {
                return new WP_Error(
                    'bcai_legacy_artwork_shared',
                    'A legacy artwork file is referenced elsewhere and was not removed.'
                );
            }

            $public_files[$resolved_candidate] = true;
        }

        $extension = strtolower(
            pathinfo(
                is_string($relative_file) && $relative_file !== ''
                    ? $relative_file
                    : $existing_key,
                PATHINFO_EXTENSION
            )
        );
        $extension_mimes = array(
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'webp' => 'image/webp',
            'pdf' => 'application/pdf'
        );

        if (
            !isset($extension_mimes[$extension]) ||
            $extension_mimes[$extension] !== $mime_type
        ) {
            return new WP_Error(
                'bcai_legacy_artwork_extension',
                'The legacy artwork format is not supported.'
            );
        }

        $directory = bcai_get_private_artwork_directory();

        if (is_wp_error($directory)) {
            return $directory;
        }

        if (!is_string($existing_key) || $existing_key === '') {
            $existing_key = strtolower(wp_generate_uuid4()) . '.' . $extension;

            if (!add_post_meta(
                $attachment_id,
                '_bcai_private_artwork_key',
                $existing_key,
                true
            )) {
                $existing_key = get_post_meta(
                    $attachment_id,
                    '_bcai_private_artwork_key',
                    true
                );
            }
        }

        if (
            !is_string($existing_key) ||
            !preg_match(
                '/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}\.(jpg|jpeg|png|webp|pdf)$/',
                $existing_key
            ) ||
            strtolower(pathinfo($existing_key, PATHINFO_EXTENSION)) !== $extension
        ) {
            return new WP_Error(
                'bcai_legacy_artwork_meta',
                'The private artwork storage key could not be established safely.'
            );
        }

        $destination = $directory . DIRECTORY_SEPARATOR . $existing_key;
        $copy_pending = get_post_meta(
            $attachment_id,
            '_bcai_legacy_private_copy_pending',
            true
        ) === '1';
        $needs_copy = true;

        if (!$copy_pending) {
            $private_file = bcai_get_private_artwork_file($attachment_id);

            if (!is_wp_error($private_file)) {
                $needs_copy = false;
            } elseif (file_exists($destination) || is_link($destination)) {
                return $private_file;
            }
        }

        if ($needs_copy) {
            if (!$source_path || !is_readable($source_path)) {
                return new WP_Error(
                    'bcai_legacy_artwork_missing',
                    'The original legacy artwork file is unavailable for private-copy recovery.'
                );
            }

            $checked_file = wp_check_filetype_and_ext(
                $source_path,
                basename($source_path),
                array(
                    'jpg|jpeg' => 'image/jpeg',
                    'png' => 'image/png',
                    'webp' => 'image/webp',
                    'pdf' => 'application/pdf'
                )
            );

            if (
                empty($checked_file['type']) ||
                $checked_file['type'] !== $mime_type
            ) {
                return new WP_Error(
                    'bcai_legacy_artwork_mime',
                    'The legacy artwork file contents do not match its Media Library MIME type.'
                );
            }

            update_post_meta(
                $attachment_id,
                '_bcai_legacy_private_copy_pending',
                '1'
            );

            if (
                get_post_meta(
                    $attachment_id,
                    '_bcai_legacy_private_copy_pending',
                    true
                ) !== '1'
            ) {
                return new WP_Error(
                    'bcai_legacy_artwork_copy_state',
                    'The private copy recovery state could not be recorded.'
                );
            }

            if (!copy($source_path, $destination)) {
                return new WP_Error(
                    'bcai_legacy_artwork_copy',
                    'The legacy artwork could not be copied to private storage.'
                );
            }

            if (
                !is_file($destination) ||
                !is_readable($destination) ||
                filesize($destination) !== filesize($source_path) ||
                hash_file('sha256', $destination) !== hash_file('sha256', $source_path)
            ) {
                return new WP_Error(
                    'bcai_legacy_artwork_verify',
                    'The private copy of the legacy artwork could not be verified.'
                );
            }

            $private_file = bcai_get_private_artwork_file($attachment_id);

            if (is_wp_error($private_file)) {
                return $private_file;
            }

            delete_post_meta(
                $attachment_id,
                '_bcai_legacy_private_copy_pending'
            );

            if (metadata_exists(
                'post',
                $attachment_id,
                '_bcai_legacy_private_copy_pending'
            )) {
                return new WP_Error(
                    'bcai_legacy_artwork_copy_state',
                    'The private copy recovery state could not be finalized.'
                );
            }
        }

        foreach (array_keys($public_files) as $public_file) {
            $shared = bcai_legacy_artwork_has_other_references(
                $attachment_id,
                basename($public_file),
                $legacy_url
            );

            if (is_wp_error($shared)) {
                return $shared;
            }

            if ($shared) {
                return new WP_Error(
                    'bcai_legacy_artwork_shared',
                    'A legacy artwork file became referenced elsewhere and was not removed.'
                );
            }

            wp_delete_file($public_file);

            if (file_exists($public_file)) {
                return new WP_Error(
                    'bcai_legacy_artwork_cleanup',
                    'A public legacy artwork file could not be removed.'
                );
            }
        }

        update_post_meta(
            $attachment_id,
            '_bcai_legacy_public_files_removed',
            '1'
        );
        $files_removed = get_post_meta(
            $attachment_id,
            '_bcai_legacy_public_files_removed',
            true
        );

        if ($files_removed !== '1') {
            return new WP_Error(
                'bcai_legacy_artwork_cleanup_stage',
                'Legacy artwork cleanup progress could not be recorded.'
            );
        }
    }

    foreach (array('_wp_attached_file', '_wp_attachment_metadata', '_wp_attachment_backup_sizes') as $meta_key) {
        if (metadata_exists('post', $attachment_id, $meta_key)) {
            delete_post_meta($attachment_id, $meta_key);

            if (metadata_exists('post', $attachment_id, $meta_key)) {
                return new WP_Error(
                    'bcai_legacy_artwork_metadata',
                    'Public Media Library file metadata could not be removed.'
                );
            }
        }
    }

    if ($attachment->post_status !== 'private') {
        $updated = wp_update_post(
            array(
                'ID' => $attachment_id,
                'post_status' => 'private'
            ),
            true
        );

        if (is_wp_error($updated) || !$updated) {
            return new WP_Error(
                'bcai_legacy_artwork_status',
                'The legacy Media Library attachment could not be made private.'
            );
        }
    }

    $attachment = get_post($attachment_id);

    if (!$attachment || $attachment->post_status !== 'private') {
        return new WP_Error(
            'bcai_legacy_artwork_status',
            'The legacy Media Library attachment is not in private status.'
        );
    }

    update_post_meta(
        $attachment_id,
        '_bcai_legacy_public_cleanup_complete',
        '1'
    );
    $cleanup_complete = get_post_meta(
        $attachment_id,
        '_bcai_legacy_public_cleanup_complete',
        true
    );

    if ($cleanup_complete !== '1') {
        return new WP_Error(
            'bcai_legacy_artwork_cleanup_marker',
            'Legacy artwork cleanup completion could not be recorded.'
        );
    }

    return true;
}

/**
 * Resolve a private attachment ID to a file under the private storage root.
 */
function bcai_get_private_artwork_file($attachment_id, $legacy_url = '') {
    $attachment_id = absint($attachment_id);
    $attachment = $attachment_id ? get_post($attachment_id) : null;
    $storage_key = $attachment_id
        ? get_post_meta($attachment_id, '_bcai_private_artwork_key', true)
        : '';
    $cleanup_complete = $attachment_id
        ? get_post_meta(
            $attachment_id,
            '_bcai_legacy_public_cleanup_complete',
            true
        )
        : '';
    $has_legacy_attachment_metadata = $attachment_id &&
        (
            metadata_exists('post', $attachment_id, '_wp_attached_file') ||
            metadata_exists('post', $attachment_id, '_wp_attachment_metadata') ||
            metadata_exists('post', $attachment_id, '_wp_attachment_backup_sizes')
        );

    if (
        $attachment &&
        $attachment->post_type === 'attachment' &&
        $legacy_url !== '' &&
        strpos($legacy_url, 'private:') !== 0 &&
        (
            !is_string($storage_key) ||
            $storage_key === '' ||
            $cleanup_complete !== '1' ||
            $attachment->post_status !== 'private' ||
            $has_legacy_attachment_metadata
        )
    ) {
        $copied = bcai_copy_legacy_artwork_to_private(
            $attachment_id,
            $legacy_url
        );

        if (is_wp_error($copied)) {
            return $copied;
        }

        $storage_key = get_post_meta(
            $attachment_id,
            '_bcai_private_artwork_key',
            true
        );
        $attachment = get_post($attachment_id);
    }

    if (
        !$attachment ||
        $attachment->post_type !== 'attachment' ||
        !in_array($attachment->post_status, array('private', 'inherit'), true) ||
        !is_string($storage_key) ||
        !preg_match(
            '/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}\.(jpg|jpeg|png|webp|pdf)$/',
            $storage_key
        )
    ) {
        return new WP_Error(
            'bcai_artwork_not_private',
            'This artwork is not available in private storage.'
        );
    }

    $directory = bcai_get_private_artwork_directory();

    if (is_wp_error($directory)) {
        return $directory;
    }

    $path = realpath($directory . DIRECTORY_SEPARATOR . $storage_key);

    if (
        !$path ||
        strtolower(wp_normalize_path(dirname($path))) !==
            strtolower(wp_normalize_path($directory)) ||
        !is_file($path) ||
        !is_readable($path)
    ) {
        return new WP_Error(
            'bcai_artwork_file_missing',
            'The private artwork file could not be found.'
        );
    }

    $mime_type = get_post_mime_type($attachment_id);
    $extension_mime_types = array(
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'webp' => 'image/webp',
        'pdf' => 'application/pdf'
    );
    $extension = strtolower(pathinfo($storage_key, PATHINFO_EXTENSION));

    if (
        !isset($extension_mime_types[$extension]) ||
        $extension_mime_types[$extension] !== $mime_type
    ) {
        return new WP_Error(
            'bcai_artwork_mime_mismatch',
            'The private artwork MIME type does not match its stored file.'
        );
    }

    return array(
        'path' => $path,
        'mime_type' => $mime_type
    );
}

/**
 * Remove a private artwork file by its validated storage key.
 */
function bcai_delete_private_artwork_file($storage_key) {
    if (
        !is_string($storage_key) ||
        !preg_match(
            '/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}\.(jpg|jpeg|png|webp|pdf)$/',
            $storage_key
        )
    ) {
        return false;
    }

    $directory = bcai_get_private_artwork_directory();

    if (is_wp_error($directory)) {
        return false;
    }

    $path = realpath($directory . DIRECTORY_SEPARATOR . $storage_key);

    if (
        !$path ||
        strtolower(wp_normalize_path(dirname($path))) !==
            strtolower(wp_normalize_path($directory)) ||
        !is_file($path)
    ) {
        return false;
    }

    wp_delete_file($path);

    return !file_exists($path);
}

/**
 * Check whether the current user may view a specific asset's artwork.
 */
function bcai_user_can_view_artwork($asset) {
    if (!current_user_can('read') || !is_object($asset)) {
        return false;
    }

    if (current_user_can('manage_options')) {
        return true;
    }

    if (bcai_user_can_campaign((int) $asset->campaign_id, array('Checker'))) {
        return true;
    }

    return bcai_user_can_campaign((int) $asset->campaign_id, array('Maker')) &&
        (int) $asset->uploaded_by === get_current_user_id();
}

/**
 * Build the authenticated artwork handler URL for an asset version.
 */
function bcai_get_artwork_access_url($asset_version_id) {
    return add_query_arg(
        array(
            'action' => 'bcai_serve_artwork',
            'asset_version_id' => absint($asset_version_id)
        ),
        admin_url('admin-post.php')
    );
}

/**
 * Serve artwork only after independently verifying campaign authorization.
 */
function bcai_serve_artwork() {
    if (!current_user_can('read')) {
        wp_die('You do not have permission to access this artwork.', '', array('response' => 403));
    }

    global $wpdb;

    $asset_version_id = isset($_GET['asset_version_id'])
        ? absint($_GET['asset_version_id'])
        : 0;
    $assets_table = $wpdb->prefix . 'bcai_asset_versions';
    $asset = $asset_version_id
        ? $wpdb->get_row(
            $wpdb->prepare(
                "SELECT id, campaign_id, uploaded_by, file_name, file_path,
                        attachment_id
                 FROM {$assets_table}
                 WHERE id = %d",
                $asset_version_id
            )
        )
        : null;

    if (!$asset || !bcai_user_can_view_artwork($asset)) {
        wp_die('You do not have permission to access this artwork.', '', array('response' => 403));
    }

    $private_file = bcai_get_private_artwork_file(
        $asset->attachment_id,
        $asset->file_path
    );

    if (is_wp_error($private_file)) {
        wp_die(
            esc_html($private_file->get_error_message()),
            '',
            array('response' => 404)
        );
    }

    $allowed_mimes = array(
        'image/jpeg',
        'image/png',
        'image/webp',
        'application/pdf'
    );

    if (!in_array($private_file['mime_type'], $allowed_mimes, true)) {
        wp_die('The artwork file type is not supported.', '', array('response' => 415));
    }

    $file_size = filesize($private_file['path']);

    if ($file_size === false || $file_size < 1) {
        wp_die('The private artwork file could not be read.', '', array('response' => 404));
    }

    nocache_headers();
    header('Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0');
    header('X-Content-Type-Options: nosniff');
    header('Content-Type: ' . $private_file['mime_type']);
    header(
        'Content-Disposition: inline; filename="' .
        str_replace(array('"', "\r", "\n"), '', basename($asset->file_name)) .
        '"'
    );
    header('Content-Length: ' . (string) $file_size);

    readfile($private_file['path']);
    exit;
}
add_action('admin_post_bcai_serve_artwork', 'bcai_serve_artwork');


/**
 * Handle asset upload.
 */
function bcai_upload_asset() {

   if (!current_user_can('read')) {
    wp_die('You do not have permission.');
}
    check_admin_referer('bcai_upload_asset');

    global $wpdb;

    $assets_table = $wpdb->prefix . 'bcai_asset_versions';
    $campaigns_table = $wpdb->prefix . 'bcai_campaigns';

    $campaign_id = absint($_POST['campaign_id'] ?? 0);

    $campaign = $wpdb->get_var(
    $wpdb->prepare(
        "SELECT id FROM " . $campaigns_table . " WHERE id = %d",
        $campaign_id
    )
);

    if (!$campaign) {
        wp_die('Please select a valid campaign.');
    }// Only active Makers and Administrators can upload assets.
if (!bcai_user_can_campaign($campaign_id, array('Maker', ))) {
    wp_die('You do not have permission to upload assets to this campaign.');
}

    if (
        empty($_FILES['asset_file']) ||
        $_FILES['asset_file']['error'] !== UPLOAD_ERR_OK
    ) {
        wp_die('Please select a file to upload.');
    }

    $file = $_FILES['asset_file'];

    // Maximum file size: 10 MB.
    if ($file['size'] > 10 * 1024 * 1024) {
        wp_die('File size must not exceed 10 MB.');
    }

    // Allowed asset formats.
    $allowed_mimes = array(
        'jpg|jpeg' => 'image/jpeg',
        'png'      => 'image/png',
        'webp'     => 'image/webp',
        'pdf'      => 'application/pdf'
    );

    $checked_file = wp_check_filetype_and_ext(
        $file['tmp_name'],
        $file['name'],
        $allowed_mimes
    );

    if (empty($checked_file['type']) || empty($checked_file['ext'])) {
        wp_die('Only JPG, PNG, WEBP and PDF files are allowed.');
    }

    $private_artwork = bcai_store_private_artwork(
        $file['tmp_name'],
        $file['name'],
        $checked_file['type']
    );

    if (is_wp_error($private_artwork)) {
        wp_die(
            'Upload failed: ' .
            esc_html($private_artwork->get_error_message())
        );
    }

    $attachment_id = bcai_create_private_artwork_attachment(
        $file['name'],
        $private_artwork['mime_type'],
        $private_artwork['storage_key']
    );

    if (is_wp_error($attachment_id)) {
        bcai_delete_private_artwork_file($private_artwork['storage_key']);
        wp_die(
            'Could not register uploaded artwork: ' .
            esc_html($attachment_id->get_error_message())
        );
    }

    // New asset starts at version 1.
    $result = $wpdb->insert(
        $assets_table,
        array(
            'asset_group_id' => null,
            'campaign_id'    => $campaign_id,
            'version_number' => 1,
            'file_name'      => sanitize_file_name($file['name']),
            'file_path'      => 'private:' . $private_artwork['storage_key'],
            'attachment_id'  => $attachment_id,
            'uploaded_by'    => get_current_user_id(),
            'status'         => 'draft',
            'created_at'     => current_time('mysql')
        ),
        array('%d', '%d', '%d', '%s', '%s', '%d', '%d', '%s', '%s')
    );

    if ($result === false) {
        wp_delete_post($attachment_id, true);
        bcai_delete_private_artwork_file($private_artwork['storage_key']);
        wp_die('Could not save asset: ' . esc_html($wpdb->last_error));
    }

    // The first version identifies its own asset group.
    $asset_id = $wpdb->insert_id;

    $wpdb->update(
        $assets_table,
        array('asset_group_id' => $asset_id),
        array('id' => $asset_id),
        array('%d'),
        array('%d')
    );
    bcai_log_activity(
        $campaign_id,
        $asset_id,
        'upload',
        'Maker uploaded the first asset version.'
    );
    wp_safe_redirect(
        admin_url(
            'admin.php?page=bcai-assets&campaign_id=' .
            $campaign_id . '&uploaded=1'
        )
    );

    exit;
}
// Register the asset upload handler.
add_action('admin_post_bcai_upload_asset', 'bcai_upload_asset');

/**
 * Handle Maker upload of a new asset version after rejection.
 */
function bcai_upload_new_version() {

    if (!current_user_can('read')) {
        wp_die('You do not have permission.');
    }

    $asset_id = absint($_POST['asset_id'] ?? 0);

    check_admin_referer('bcai_upload_new_version_' . $asset_id);

    if (!$asset_id) {
        wp_die('Invalid asset ID.');
    }

    global $wpdb;

    $assets_table = $wpdb->prefix . 'bcai_asset_versions';

    // Get the rejected asset version.
    $old_asset = $wpdb->get_row(
        $wpdb->prepare(
            "SELECT * FROM {$assets_table} WHERE id = %d",
            $asset_id
        )
    );

    if (!$old_asset) {
        wp_die('Asset not found.');
    }

    // Only an active Maker in this campaign can upload a new version.
    if (!bcai_user_can_campaign($old_asset->campaign_id, array('Maker'))) {
        wp_die('Only the assigned Maker can upload a new version.');
    }

    // Only rejected assets can create a new version.
    if ($old_asset->status !== 'rejected') {
        wp_die('A new version can only be created from a rejected asset.');
    }

    // Only the original uploader can create the next version.
    if ((int) $old_asset->uploaded_by !== get_current_user_id()) {
        wp_die('Only the original Maker can upload a new version.');
    }

    if (
        empty($_FILES['asset_file']) ||
        $_FILES['asset_file']['error'] !== UPLOAD_ERR_OK
    ) {
        wp_die('Please select a file to upload.');
    }

    $file = $_FILES['asset_file'];

    // Maximum file size: 10 MB.
    if ($file['size'] > 10 * 1024 * 1024) {
        wp_die('File size must not exceed 10 MB.');
    }

    $allowed_mimes = array(
        'jpg|jpeg' => 'image/jpeg',
        'png'      => 'image/png',
        'webp'     => 'image/webp',
        'pdf'      => 'application/pdf'
    );

    $checked_file = wp_check_filetype_and_ext(
        $file['tmp_name'],
        $file['name'],
        $allowed_mimes
    );

    if (empty($checked_file['type']) || empty($checked_file['ext'])) {
        wp_die('Only JPG, PNG, WEBP and PDF files are allowed.');
    }

    $private_artwork = bcai_store_private_artwork(
        $file['tmp_name'],
        $file['name'],
        $checked_file['type']
    );

    if (is_wp_error($private_artwork)) {
        wp_die(
            'Upload failed: ' .
            esc_html($private_artwork->get_error_message())
        );
    }

    $attachment_id = bcai_create_private_artwork_attachment(
        $file['name'],
        $private_artwork['mime_type'],
        $private_artwork['storage_key']
    );

    if (is_wp_error($attachment_id)) {
        bcai_delete_private_artwork_file($private_artwork['storage_key']);
        wp_die(
            'Could not register uploaded artwork: ' .
            esc_html($attachment_id->get_error_message())
        );
    }

    // Find the next version number in the same asset group.
    $asset_group_id = $old_asset->asset_group_id
        ? (int) $old_asset->asset_group_id
        : (int) $old_asset->id;

    $next_version = (int) $wpdb->get_var(
        $wpdb->prepare(
            "SELECT MAX(version_number)
             FROM {$assets_table}
             WHERE asset_group_id = %d",
            $asset_group_id
        )
    ) + 1;

    // Insert a new row. Never overwrite the rejected version.
    $inserted = $wpdb->insert(
        $assets_table,
        array(
            'asset_group_id' => $asset_group_id,
            'campaign_id'    => $old_asset->campaign_id,
            'version_number' => $next_version,
            'file_name'      => sanitize_file_name($file['name']),
            'file_path'      => 'private:' . $private_artwork['storage_key'],
            'attachment_id'  => $attachment_id,
            'uploaded_by'    => get_current_user_id(),
            'status'         => 'draft',
            'created_at'     => current_time('mysql')
        ),
        array('%d', '%d', '%d', '%s', '%s', '%d', '%d', '%s', '%s')
    );

    if ($inserted === false) {
        wp_delete_post($attachment_id, true);
        bcai_delete_private_artwork_file($private_artwork['storage_key']);
        wp_die('Could not save the new asset version: ' . esc_html($wpdb->last_error));
    }
    bcai_log_activity(
        $old_asset->campaign_id,
        $wpdb->insert_id,
        'new_version',
        'Maker uploaded a new asset version: v' . $next_version
    );
    wp_safe_redirect(
        admin_url(
            'admin.php?page=bcai-assets&campaign_id=' .
            (int) $old_asset->campaign_id . '&version_uploaded=1'
        )
    );

    exit;
}

add_action('admin_post_bcai_upload_new_version', 'bcai_upload_new_version');
/**
 * Display all versions belonging to one asset group.
 */
function bcai_render_version_history($campaign_id, $asset_group_id) {
        $campaign_id = absint($campaign_id);
    $asset_group_id = absint($asset_group_id);

    if (!$campaign_id || !$asset_group_id) {
        echo '<div class="notice notice-error"><p>Invalid asset history request.</p></div>';
        return;
    }
    if (!bcai_user_can_campaign(
        $campaign_id,
        array('Maker', 'Checker', 'Admin')
    )) {
        echo '<div class="notice notice-error"><p>You do not have permission to view this history.</p></div>';
        return;
    }
    global $wpdb;

    $assets_table = $wpdb->prefix . 'bcai_asset_versions';

    // Confirm that this asset group belongs to the selected campaign.
    $group_exists = $wpdb->get_var(
        $wpdb->prepare(
            "SELECT COUNT(*)
             FROM {$assets_table}
             WHERE asset_group_id = %d
             AND campaign_id = %d",
            $asset_group_id,
            $campaign_id
        )
    );

    if (!$group_exists) {
        echo '<div class="notice notice-error"><p>Asset group not found.</p></div>';
        return;
    }

    // Get all versions in this group.
    $versions = $wpdb->get_results(
        $wpdb->prepare(
            "SELECT *
             FROM {$assets_table}
             WHERE asset_group_id = %d
             AND campaign_id = %d
             ORDER BY version_number ASC",
            $asset_group_id,
            $campaign_id
        )
    );

    echo '<section class="bcai-panel bcai-version-history-panel">';
    echo '<div class="bcai-panel-heading"><div>';
    echo '<h2>Version History</h2>';
    echo '<p>Asset Group ID: ' . esc_html($asset_group_id) . '</p>';
    echo '</div></div>';
    echo '<div class="bcai-table-wrapper">';
    echo '<table class="widefat striped bcai-asset-table bcai-version-table">';
    echo '<thead><tr>';
    echo '<th>Version</th>';
    echo '<th>File Name</th>';
    echo '<th>Uploaded By</th>';
    echo '<th>Uploaded At</th>';
    echo '<th>Status</th>';
    echo '<th>File</th>';
    echo '<th>Compare</th>';
    echo '</tr></thead><tbody>';

    $previous_version = null;
    foreach ($versions as $version) {

        $uploader = get_userdata($version->uploaded_by);

        echo '<tr>';

        echo '<td>v' . esc_html($version->version_number) . '</td>';

        echo '<td>' . esc_html($version->file_name) . '</td>';

        echo '<td>' .
            ($uploader ? esc_html($uploader->display_name) : 'Unknown') .
            '</td>';

        echo '<td>' . esc_html($version->created_at) . '</td>';

        echo '<td><span class="bcai-status" data-status="' .
            esc_attr(sanitize_key($version->status)) . '">' .
            esc_html(ucwords(str_replace('_', ' ', $version->status))) .
            '</span></td>';

        if (
            !empty($version->attachment_id) &&
            bcai_user_can_view_artwork($version)
        ) {
            echo '<td><a href="' .
                esc_url(bcai_get_artwork_access_url($version->id)) .
                '" target="_blank" rel="noopener noreferrer">View File</a></td>';
        } else {
            echo '<td>Unavailable</td>';
        }

        if ($previous_version) {
            $compare_url = add_query_arg(
                array(
                    'page'          => 'bcai-assets',
                    'campaign_id'   => $campaign_id,
                    'history_group' => $asset_group_id,
                    'compare_left'  => (int) $previous_version->id,
                    'compare_right' => (int) $version->id,
                ),
                admin_url('admin.php')
            ) . '#bcai-version-compare';
            echo '<td><a class="button button-small" href="' . esc_url($compare_url) . '">Compare vs v' . esc_html($previous_version->version_number) . '</a></td>';
        } else {
            echo '<td><span style="color:#6b7f90;font-size:12px;">Baseline (v1)</span></td>';
        }

        echo '</tr>';
        $previous_version = $version;
    }

    echo '</tbody></table>';
    echo '</div></section>';

    if (class_exists('BCAI_Workflow_Extensions', false)) {
        BCAI_Workflow_Extensions::render_version_comparison($campaign_id, $asset_group_id, $versions);
    }
}
/**
 * Display Asset Management page.
 */
function bcai_render_assets() {

   if (!current_user_can('read')) {
    wp_die('You do not have permission.');
}
    $is_maker_workspace = bcai_is_maker_workspace();
    global $wpdb;

    $campaigns_table = $wpdb->prefix . 'bcai_campaigns';
    $assets_table = $wpdb->prefix . 'bcai_asset_versions';

    if (current_user_can('manage_options')) {

    $campaigns = $wpdb->get_results(
        "SELECT * FROM $campaigns_table ORDER BY id DESC"
    );

} else {

    $members_table = $wpdb->prefix . 'bcai_campaign_members';

    $campaigns = $wpdb->get_results(
        $wpdb->prepare(
            "SELECT c.*
             FROM $campaigns_table c
             INNER JOIN $members_table m
                 ON c.id = m.campaign_id
             WHERE m.user_id = %d
             AND m.status = 'active'
AND m.role IN ('Maker', 'Checker', 'Admin')  ORDER BY c.id DESC",
            get_current_user_id()
        )
    );
}

    $campaign_id = absint($_GET['campaign_id'] ?? 0);

    if (!$campaign_id && !empty($campaigns)) {
        $campaign_id = (int) $campaigns[0]->id;
    }

// Verify campaign access before loading assets.
if ($campaign_id) {

    if (
        !bcai_user_can_campaign(
            $campaign_id,
            array('Maker', 'Checker', 'Admin')
        )
    ) {
        wp_die('You do not have permission to access this campaign.');
    }
}

$is_maker_assets_view = $campaign_id
    ? bcai_user_can_campaign($campaign_id, array('Maker'))
    : $is_maker_workspace;
$is_checker_assets_view = $campaign_id &&
    !$is_maker_assets_view &&
    !current_user_can('manage_options') &&
    bcai_user_can_campaign($campaign_id, array('Checker'));

$assets = array();
    if ($campaign_id) {
        if ($is_maker_assets_view) {
            $assets = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT * FROM $assets_table
                     WHERE campaign_id = %d
                     AND uploaded_by = %d
                     ORDER BY id DESC",
                    $campaign_id,
                    get_current_user_id()
                )
            );
        } else {
            $assets = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT * FROM $assets_table
                     WHERE campaign_id = %d
                     ORDER BY id DESC",
                    $campaign_id
                )
            );
        }
    }

    ?>

    <?php bcai_render_app_shell_start('assets'); ?>
    <div class="wrap bcai-assets-page<?php echo $is_maker_assets_view ? ' bcai-maker-workspace' : ($is_checker_assets_view ? ' bcai-checker-workspace' : ''); ?>">

        <header class="bcai-page-heading bcai-app-page-header">
            <div>
                <?php if ($is_maker_assets_view) : ?>
                    <nav class="bcai-maker-breadcrumbs" aria-label="Breadcrumb">
                        <span>Workspace</span>
                        <span aria-hidden="true">/</span>
                        <span aria-current="page">My Assets</span>
                    </nav>
                <?php elseif ($is_checker_assets_view) : ?>
                    <nav class="bcai-checker-breadcrumbs" aria-label="Breadcrumb">
                        <span>Workspace</span>
                        <span aria-hidden="true">/</span>
                        <span aria-current="page">Asset Management</span>
                    </nav>
                <?php endif; ?>
                <span class="bcai-eyebrow"><?php echo $is_maker_assets_view ? 'MAKER WORKSPACE' : ($is_checker_assets_view ? 'CHECKER WORKSPACE' : 'ASSET WORKSPACE'); ?></span>
                <h1><?php echo $is_maker_assets_view ? 'My Assets' : 'Asset Management'; ?></h1>
                <p>
                    <?php
                    echo $is_maker_assets_view
                        ? 'Upload, submit and track your campaign asset versions.'
                        : ($is_checker_assets_view
                            ? 'Monitor campaign assets, track versions, and access review details.'
                            : 'Upload and track asset versions within your campaigns.')
                    ?>
                </p>
            </div>
            <?php if ($is_maker_assets_view && !$campaign_id) : ?>
                <div class="bcai-maker-header-actions">
                    <a class="button button-primary bcai-header-action"
                       href="#bcai-select-campaign">
                        Choose a Campaign
                    </a>
                </div>
            <?php endif; ?>
        </header>

        <?php if (isset($_GET['uploaded'])) : ?>
    <div class="notice notice-success is-dismissible">
        <p>Asset uploaded successfully!</p>
    </div>
<?php endif; ?>

<?php if (isset($_GET['submitted'])) : ?>
    <div class="notice notice-success is-dismissible">
        <p>Asset submitted for Checker review successfully! AI compliance pre-screen has been queued in the background.</p>
    </div>
    <?php
    $queued_asset_id = isset($_GET['queued_asset']) ? absint($_GET['queued_asset']) : 0;
    if ($queued_asset_id > 0 && class_exists('BCAI_Workflow_Extensions', false)) {
        $jobs_table_assets = $wpdb->prefix . 'bcai_scoring_jobs';
        $queued_job_row = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM {$jobs_table_assets} WHERE asset_version_id = %d ORDER BY id DESC LIMIT 1",
                $queued_asset_id
            )
        );
        BCAI_Workflow_Extensions::render_async_job_poller($queued_asset_id, $queued_job_row, false);
    }
    ?>
<?php endif; ?>

<?php if (isset($_GET['version_uploaded'])) : ?>
    <div class="notice notice-success is-dismissible">
        <p>New asset version uploaded successfully!</p>
    </div>
<?php endif; ?>
           
        <section id="bcai-select-campaign" class="bcai-panel bcai-campaign-select-panel">
            <div class="bcai-panel-heading">
                <div>
                    <h2><?php echo $is_maker_assets_view ? 'Choose a campaign' : 'Select Campaign'; ?></h2>
                    <p>
                        <?php
                        echo $is_maker_assets_view
                            ? 'Select an assigned campaign to view your uploads and review status.'
                            : ($is_checker_assets_view
                                ? 'Choose a campaign to monitor assets, versions, and review details.'
                                : 'Choose a campaign to view or manage its assets.')
                        ?>
                    </p>
                </div>
            </div>

        <form class="bcai-campaign-selector-form" method="get">

            <input type="hidden" name="page" value="bcai-assets">

            <div class="bcai-field bcai-campaign-select-field">
                <label for="bcai_asset_campaign">Campaign</label>
                <select id="bcai_asset_campaign"
                        name="campaign_id"
                        onchange="this.form.submit()"
                        required>

                    <option value="">
                        <?php echo $is_maker_assets_view ? 'Select an assigned campaign' : 'Select Campaign'; ?>
                    </option>

                    <?php foreach ($campaigns as $campaign) : ?>

                        <option value="<?php echo esc_attr($campaign->id); ?>"
                            <?php selected($campaign_id, $campaign->id); ?>>

                            <?php echo esc_html($campaign->campaign_name); ?>

                        </option>

                    <?php endforeach; ?>

                </select>
            </div>

        </form>
        </section>

        <?php if ($campaign_id) : ?>
            <?php if (bcai_user_can_campaign($campaign_id, array('Maker', ))) : ?>
            <section id="bcai-upload-new-asset" class="bcai-panel bcai-asset-upload-panel">
                <div class="bcai-panel-heading">
                    <div>
                        <h2>Upload New Asset</h2>
                        <p>
                            <?php
                            echo $is_maker_assets_view
                                ? 'New uploads begin as drafts. Submit them when they are ready for review.'
                                : 'Add a file to this campaign for review.';
                            ?>
                        </p>
                    </div>
                </div>

            <form class="bcai-asset-upload-form"
                  method="post"
                  action="<?php echo esc_url(admin_url('admin-post.php')); ?>"
                  enctype="multipart/form-data">

                <input type="hidden"
                       name="action"
                       value="bcai_upload_asset">

                <input type="hidden"
                       name="campaign_id"
                       value="<?php echo esc_attr($campaign_id); ?>">

                <?php wp_nonce_field('bcai_upload_asset'); ?>

                <div class="bcai-field bcai-field-full">
                    <label for="asset_file">Choose Asset File</label>
                    <div id="bcai-maker-upload-area" class="bcai-upload-area">
                            <input type="file"
                                   id="asset_file"
                                   name="asset_file"
                                   accept=".jpg,.jpeg,.png,.webp,.pdf"
                                   required>

                            <p class="bcai-maker-upload-prompt" role="status" aria-live="polite">
                                Drag and drop one file here, or choose a file below.
                            </p>
                            <small class="bcai-maker-upload-formats">
                                JPG, PNG, WEBP or PDF. Maximum file size: 10 MB.
                            </small>
                    </div>
                </div>

                <div class="bcai-form-actions">
                    <?php submit_button('Upload Asset', 'primary', 'submit', false); ?>
                </div>

            </form>
            </section>
            <?php if ($is_maker_assets_view) : ?>
                <script>
                    (function () {
                        var uploadArea = document.getElementById('bcai-maker-upload-area');
                        var fileInput = document.getElementById('asset_file');
                        var prompt = uploadArea
                            ? uploadArea.querySelector('.bcai-maker-upload-prompt')
                            : null;

                        if (!uploadArea || !fileInput || !prompt) {
                            return;
                        }

                        var defaultPrompt = prompt.textContent.trim();

                        uploadArea.addEventListener('dragenter', function (event) {
                            event.preventDefault();
                            uploadArea.classList.add('is-dragover');
                        });

                        uploadArea.addEventListener('dragover', function (event) {
                            event.preventDefault();
                            uploadArea.classList.add('is-dragover');
                        });

                        uploadArea.addEventListener('dragleave', function (event) {
                            if (!uploadArea.contains(event.relatedTarget)) {
                                uploadArea.classList.remove('is-dragover');
                            }
                        });

                        uploadArea.addEventListener('drop', function (event) {
                            event.preventDefault();
                            uploadArea.classList.remove('is-dragover');

                            var files = event.dataTransfer ? event.dataTransfer.files : null;
                            if (!files || !files.length) {
                                return;
                            }

                            if (files.length !== 1) {
                                fileInput.value = '';
                                prompt.textContent = 'Please drop one file at a time.';
                                return;
                            }

                            fileInput.files = files;
                            prompt.textContent = files[0].name + ' is ready to upload.';
                        });

                        fileInput.addEventListener('change', function () {
                            prompt.textContent = fileInput.files.length
                                ? fileInput.files[0].name + ' is ready to upload.'
                                : defaultPrompt;
                        });

                        document.addEventListener('change', function (event) {
                            var versionInput = event.target;
                            if (
                                !versionInput.matches ||
                                !versionInput.matches('.bcai-version-file-input')
                            ) {
                                return;
                            }

                            var picker = versionInput.closest('.bcai-version-file-picker');
                            var filename = picker
                                ? picker.querySelector('.bcai-version-file-name')
                                : null;
                            if (!filename) {
                                return;
                            }

                            var selectedName = versionInput.files.length
                                ? versionInput.files[0].name
                                : 'No file selected';
                            filename.textContent = selectedName;
                            filename.title = versionInput.files.length ? selectedName : '';
                        });
                    })();
                </script>
            <?php endif; ?>
            <?php endif; ?>

            <section class="bcai-panel bcai-asset-list-panel">
                <div class="bcai-panel-heading">
                    <div>
                        <h2><?php echo $is_maker_assets_view ? 'My Assets' : ($is_checker_assets_view ? 'Campaign Assets' : 'Asset List'); ?></h2>
                        <p>
                            <?php
                            echo $is_maker_assets_view
                                ? 'Your uploads, current review statuses and version history.'
                                : ($is_checker_assets_view
                                    ? 'Monitor uploaded assets, versions, owners, and review status.'
                                    : 'Review uploaded files, versions, and available actions.')
                            ?>
                        </p>
                    </div>
                </div>

            <?php if (!$assets && $is_maker_assets_view) : ?>
                <div class="bcai-maker-assets-empty">
                    <span class="dashicons dashicons-format-image" aria-hidden="true"></span>
                    <strong>No uploads in this campaign yet</strong>
                    <span>Use the upload form above to add your first draft asset.</span>
                </div>
            <?php else : ?>
            <div class="bcai-table-wrapper">
            <table class="widefat striped bcai-asset-table bcai-asset-list-table">

                <thead>
                    <tr>
                        <th><?php echo $is_maker_assets_view ? 'Asset / History' : 'Asset ID'; ?></th>
                        <th>File Name</th>
                        <th>Version</th>
                        <th>Uploaded By</th>
                        <th>Status</th>
                        <th>Uploaded At</th>
                        <th>Action</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if ($assets) : ?>

                     
<?php foreach ($assets as $asset) : ?>

    <?php
    $uploader = get_userdata($asset->uploaded_by);
    ?>

    <tr>

       <td class="bcai-asset-id-cell">
    <?php
    $group_id = $asset->asset_group_id
        ? (int) $asset->asset_group_id
        : (int) $asset->id;

    echo '<span class="bcai-asset-id-value">' . esc_html($group_id) . '</span>';
    ?>

    <a class="button button-small bcai-view-history-button"
       href="<?php
       echo esc_url(
           add_query_arg(
               array(
                   'page' => 'bcai-assets',
                   'campaign_id' => $campaign_id,
                   'history_group' => $group_id
               ),
               admin_url('admin.php')
           )
       );
       ?>">
        <?php echo $is_maker_assets_view ? 'Version History' : 'View History'; ?>
    </a>
</td>

        <td class="bcai-asset-file-cell">
            <?php if (
                !empty($asset->attachment_id) &&
                bcai_user_can_view_artwork($asset)
            ) : ?>
                <a class="bcai-asset-file-name"
                   title="<?php echo esc_attr($asset->file_name); ?>"
                   href="<?php echo esc_url(bcai_get_artwork_access_url($asset->id)); ?>"
                   target="_blank" rel="noopener noreferrer">
                    <?php echo esc_html($asset->file_name); ?>
                </a>
            <?php else : ?>
                <span class="bcai-asset-file-name"
                      title="<?php echo esc_attr($asset->file_name); ?>">
                    <?php echo esc_html($asset->file_name); ?>
                </span>
            <?php endif; ?>
        </td>

        <td class="bcai-asset-version-cell">
            <span class="bcai-version-label">v<?php echo esc_html($asset->version_number); ?></span>
        </td>

        <td class="bcai-asset-uploader-cell">
            <?php
            echo $uploader
                ? esc_html($uploader->display_name)
                : 'Unknown';
            ?>
        </td>

        <td>
            <span class="bcai-status" data-status="<?php echo esc_attr(sanitize_key($asset->status)); ?>">
                <?php
                echo esc_html(
                    ($is_maker_assets_view || $is_checker_assets_view)
                        ? ucwords(str_replace('_', ' ', $asset->status))
                        : $asset->status
                );
                ?>
            </span>
        </td>

        <td>
            <?php echo esc_html($asset->created_at); ?>
        </td>

        <td class="<?php echo $is_maker_assets_view ? 'bcai-asset-action-cell' : ''; ?>">

            <?php if (
                $asset->status === 'draft' &&
                (int) $asset->uploaded_by === get_current_user_id() &&
                bcai_user_can_campaign($campaign_id, array('Maker'))
            ) : ?>

                <form class="bcai-asset-action-form" method="post"
                      action="<?php echo esc_url(admin_url('admin-post.php')); ?>">

                    <input type="hidden" name="action"
                           value="bcai_submit_asset">

                    <input type="hidden" name="asset_id"
                           value="<?php echo esc_attr($asset->id); ?>">

                    <?php wp_nonce_field('bcai_submit_asset_' . $asset->id); ?>

                    <button type="submit" class="button button-primary">
                        Submit for Review
                    </button>

                </form>

            <?php elseif (
                $asset->status === 'rejected' &&
                (int) $asset->uploaded_by === get_current_user_id() &&
                bcai_user_can_campaign($campaign_id, array('Maker'))
            ) : ?>

                <form class="bcai-asset-action-form" method="post"
                      action="<?php echo esc_url(admin_url('admin-post.php')); ?>"
                      enctype="multipart/form-data">

                    <input type="hidden" name="action"
                           value="bcai_upload_new_version">

                    <input type="hidden" name="asset_id"
                           value="<?php echo esc_attr($asset->id); ?>">

                    <?php wp_nonce_field('bcai_upload_new_version_' . $asset->id); ?>

                    <label class="bcai-version-file-picker">
                        <span class="bcai-version-file-picker-button">Choose file</span>
                        <span class="bcai-version-file-name" aria-live="polite">No file selected</span>
                        <input class="bcai-version-file-input"
                               type="file"
                               name="asset_file"
                               accept=".jpg,.jpeg,.png,.webp,.pdf"
                               required>
                    </label>

                    <button type="submit" class="button button-primary">
                        Upload New Version
                    </button>

                </form>

            <?php else : ?>

                <?php if ($is_checker_assets_view) : ?>
                    <span class="bcai-checker-no-action" aria-label="No action available">—</span>
                <?php else : ?>
                    —
                <?php endif; ?>

            <?php endif; ?>

        </td>

    </tr>

<?php endforeach; ?>


                    <?php else : ?>

                        <tr>
                            <td colspan="7">
                                <?php echo $is_checker_assets_view
                                    ? 'No assets are available in this campaign yet.'
                                    : 'No assets uploaded for this campaign yet.'; ?>
                            </td>
                        </tr>

                    <?php endif; ?>

                </tbody>

            </table>
            </div>
            <?php endif; ?>
            </section>

            <?php
            if (isset($_GET['history_group'])) {

                $history_group = absint($_GET['history_group']);

                if ($history_group) {
                    bcai_render_version_history(
                        $campaign_id,
                        $history_group
                    );
                }
            }
            ?>
        <?php else : ?>
            <section class="bcai-panel bcai-assets-empty-state">
                <h2>
                    <?php
                    echo $is_maker_assets_view
                        ? 'Choose a campaign to get started'
                        : ($is_checker_assets_view
                            ? 'Choose a campaign to view assets'
                            : 'Select a campaign to continue');
                    ?>
                </h2>
                <p>
                    <?php
                    echo $is_maker_assets_view
                        ? 'Choose one of your assigned campaigns above to upload and track your assets.'
                        : ($is_checker_assets_view
                            ? 'Select a campaign above to monitor its assets and version history.'
                            : 'Please select a campaign to upload and manage assets.');
                    ?>
                </p>

            </section>

        <?php endif; ?>

    </div>

    <?php bcai_render_app_shell_end(); ?>
    <?php
}


/**
 * Create an AI scoring job for an asset version.
 */

/**
 * Create an AI scoring job for an asset version.
 */

/**
 * Process an AI scoring job through the selected provider adapter.
 */
function bcai_process_scoring_job($job_id) {

    global $wpdb;

    $job_id = absint($job_id);

    if (!$job_id) {
        return false;
    }

    $jobs_table = $wpdb->prefix . 'bcai_scoring_jobs';

    // Find the requested job.
    $job = $wpdb->get_row(
        $wpdb->prepare(
            "SELECT * FROM {$jobs_table} WHERE id = %d",
            $job_id
        )
    );

    if (!$job) {
        return false;
    }

    // Only process queued jobs.
    if ($job->status !== 'queued') {
        return false;
    }

    $now = current_time('mysql');

    // Mark the job as processing.
    $updated = $wpdb->update(
        $jobs_table,
        array(
            'status' => 'processing',
            'attempts' => (int) $job->attempts + 1,
            'updated_at' => $now
        ),
        array('id' => $job_id),
        array('%s', '%d', '%s'),
        array('%d')
    );

    if ($updated === false) {
        return false;
    }

    $provider = bcai_get_ai_provider_adapter();
    $assets_table = $wpdb->prefix . 'bcai_asset_versions';
    $scores_table = $wpdb->prefix . 'bcai_scores';
    $asset_row = $wpdb->get_row(
        $wpdb->prepare(
            "SELECT id, campaign_id FROM {$assets_table} WHERE id = %d",
            (int) $job->asset_version_id
        )
    );
    $campaign_id_for_log = $asset_row ? (int) $asset_row->campaign_id : 0;

    if (is_wp_error($provider)) {
        $last_error = 'AI provider is not configured or supported. No scores were generated.';
    } elseif (!$provider->is_configured()) {
        $last_error = 'AI provider is not configured. No scores were generated.';
    } elseif (!$provider->is_ready()) {
        $last_error = 'AI provider is not configured for scoring because its adapter is not implemented yet. No scores were generated.';
    } else {
        $required_checks = bcai_get_required_assessment_check_types();
        $provider_result = $provider->assess(
            array(
                'asset_version_id'     => (int) $job->asset_version_id,
                'required_check_types' => $required_checks,
            )
        );

        if (is_wp_error($provider_result)) {
            $last_error = sanitize_text_field($provider_result->get_error_message());
        } elseif (
            !is_array($provider_result) ||
            empty($provider_result['checks']) ||
            !is_array($provider_result['checks'])
        ) {
            $last_error = 'AI provider returned an empty or malformed assessment.';
        } else {
            $by_type = array();
            $valid_payload = true;
            foreach ($provider_result['checks'] as $chk) {
                $ct = isset($chk['check_type']) ? trim((string) $chk['check_type']) : '';
                $sc = isset($chk['score']) && is_numeric($chk['score']) ? (int) $chk['score'] : -1;
                $rs = isset($chk['reason']) ? trim((string) $chk['reason']) : '';
                $rr = isset($chk['rule_reference']) ? trim((string) $chk['rule_reference']) : '';

                if (
                    !in_array($ct, $required_checks, true) ||
                    isset($by_type[$ct]) ||
                    $sc < 0 || $sc > 100 ||
                    $rs === '' || $rr === ''
                ) {
                    $valid_payload = false;
                    break;
                }
                $by_type[$ct] = array(
                    'check_type'     => $ct,
                    'score'          => $sc,
                    'reason'         => $rs,
                    'rule_reference' => $rr,
                );
            }

            if (!$valid_payload || count($by_type) !== count($required_checks)) {
                $last_error = 'AI provider output failed validation (missing or invalid check entries).';
            } else {
                $model_version  = sanitize_text_field((string) ($provider_result['model_version'] ?? 'gemini'));
                $prompt_version = sanitize_text_field((string) ($provider_result['prompt_version'] ?? 'bcai-gemini-v1.0'));
                $scored_at      = current_time('mysql');

                // Replace any previous scores for this asset version cleanly on retry.
                $wpdb->delete(
                    $scores_table,
                    array('asset_version_id' => (int) $job->asset_version_id),
                    array('%d')
                );

                $insert_ok = true;
                $summary_parts = array();
                foreach ($required_checks as $req_type) {
                    $row = $by_type[$req_type];
                    $ins = $wpdb->insert(
                        $scores_table,
                        array(
                            'asset_version_id' => (int) $job->asset_version_id,
                            'check_type'       => $row['check_type'],
                            'score'            => $row['score'],
                            'reason'           => $row['reason'],
                            'rule_reference'   => $row['rule_reference'],
                            'model_version'    => $model_version,
                            'prompt_version'   => $prompt_version,
                            'created_at'       => $scored_at,
                        ),
                        array('%d', '%s', '%d', '%s', '%s', '%s', '%s', '%s')
                    );
                    if ($ins === false) {
                        $insert_ok = false;
                        break;
                    }
                    $summary_parts[] = $row['check_type'] . ': ' . $row['score'];
                }

                if ($insert_ok) {
                    $wpdb->update(
                        $jobs_table,
                        array(
                            'status'     => 'completed',
                            'last_error' => null,
                            'updated_at' => current_time('mysql'),
                        ),
                        array('id' => $job_id),
                        array('%s', '%s', '%s'),
                        array('%d')
                    );

                    if ($campaign_id_for_log > 0) {
                        bcai_log_activity(
                            $campaign_id_for_log,
                            (int) $job->asset_version_id,
                            'ai_scored',
                            sprintf(
                                'AI assessment completed (%s / %s): %s.',
                                $model_version,
                                $prompt_version,
                                implode('; ', $summary_parts)
                            ),
                            'AI Engine'
                        );
                    }

                    return true;
                }

                $last_error = 'Database error while saving validated AI assessment scores.';
            }
        }
    }

    $wpdb->update(
        $jobs_table,
        array(
            'status' => 'failed',
            'last_error' => $last_error,
            'updated_at' => current_time('mysql')
        ),
        array('id' => $job_id),
        array('%s', '%s', '%s'),
        array('%d')
    );

    if ($campaign_id_for_log > 0) {
        bcai_log_activity(
            $campaign_id_for_log,
            (int) $job->asset_version_id,
            'ai_scoring_failed',
            $last_error,
            'AI Engine'
        );
    }

    return true;
}

function bcai_create_scoring_job() {

    global $wpdb;

    if (!current_user_can('manage_options')) {
        wp_die('You do not have permission.');
    }

    $asset_id = isset($_POST['asset_id'])
        ? absint($_POST['asset_id'])
        : 0;

    check_admin_referer(
        'bcai_create_scoring_job_' . $asset_id
    );

    if (!$asset_id) {
        wp_die('Invalid asset ID.');
    }

    $assets_table = $wpdb->prefix . 'bcai_asset_versions';
    $jobs_table = $wpdb->prefix . 'bcai_scoring_jobs';

    // Confirm that the selected asset exists.
    $asset = $wpdb->get_row(
        $wpdb->prepare(
            "SELECT id, campaign_id FROM {$assets_table} WHERE id = %d",
            $asset_id
        )
    );

    if (!$asset) {
        wp_die('Asset not found.');
    }

    // Enqueue scoring job asynchronously (non-blocking) via WP-Cron + background worker.
    if (class_exists('BCAI_Workflow_Extensions', false)) {
        $job_id = BCAI_Workflow_Extensions::enqueue_scoring_job($asset_id, get_current_user_id());
        if ($job_id === false) {
            wp_die('Could not create the scoring job.');
        }
    } else {
        wp_die('Async scoring engine is unavailable.');
    }

    // Redirect immediately without blocking the HTTP request on AI latency.
    wp_safe_redirect(
        add_query_arg(
            array(
                'page'         => 'bcai-assessment',
                'campaign_id'  => (int) $asset->campaign_id,
                'asset_id'     => $asset_id,
                'job_created'  => '1',
                'async_queued' => '1',
            ),
            admin_url('admin.php')
        )
    );

    exit;

} // Close bcai_create_scoring_job().

add_action(
    'admin_post_bcai_create_scoring_job',
    'bcai_create_scoring_job'
);


add_action('admin_post_bcai_save_campaign', 'bcai_save_campaign');


/**
 * Display Campaign Management page.
 */

/**
 * Display Campaign Detail page.
 */
function bcai_render_campaign_detail() {

  
global $wpdb;

$table = $wpdb->prefix . 'bcai_campaigns';

$campaign_id = absint($_GET['campaign_id'] ?? 0);

// Verify that the current user belongs to the selected campaign.
if (
    $campaign_id &&
    !bcai_user_can_campaign(
        $campaign_id,
        array('Maker', 'Checker', 'Admin')
    )
) {
    wp_die('You do not have permission to access this campaign.');
}

$assets = array();
if (!$campaign_id) {
    wp_die('Invalid campaign ID.');
}

$campaign = $wpdb->get_row(
    $wpdb->prepare(
        "SELECT * FROM $table WHERE id = %d",
        $campaign_id
    )
);

if (!$campaign) {
    echo '<div class="wrap"><h1>Campaign not found</h1></div>';
    return;
}

// Only active campaign members and administrators can view details.
if (
    !bcai_user_can_campaign(
        $campaign_id,
        array('Maker', 'Checker', 'Admin')
    )
) {
    wp_die('You do not have permission to view this campaign.');
}

    if (!$campaign) {
        echo '<div class="wrap"><h1>Campaign not found</h1></div>';
        return;
    }

    $owner = get_userdata($campaign->owner_id);

    $guideline_ids = json_decode(
        $campaign->guideline_ids ?: '[]',
        true
    );

    ?>
    <?php bcai_render_app_shell_start('campaigns'); ?>
    <div class="wrap bcai-campaigns-page">
        <header class="bcai-app-page-header">
            <div>
                <span class="bcai-eyebrow">CAMPAIGN DETAILS</span>
                <h1><?php echo esc_html($campaign->campaign_name); ?></h1>
                <p>Review campaign brief, ownership, deadline, and attached compliance guidelines.</p>
            </div>
            <div>
                <a class="button" href="<?php echo esc_url(admin_url('admin.php?page=bcai-campaigns')); ?>">&larr; Back to Campaigns</a>
            </div>
        </header>

        <section class="bcai-panel">
            <div class="bcai-panel-heading">
                <div>
                    <h2>Campaign Overview</h2>
                    <p>Metadata and regulatory context for this campaign.</p>
                </div>
            </div>

            <div class="bcai-table-wrapper">
                <table class="widefat striped bcai-campaign-detail-table">
                    <tbody>
                    <tr>
                        <th>Campaign Name</th>
                        <td><strong><?php echo esc_html($campaign->campaign_name); ?></strong></td>
                    </tr>
                    <tr>
                        <th>Campaign Owner</th>
                        <td><?php echo $owner ? esc_html($owner->display_name) : 'Unknown'; ?></td>
                    </tr>
                    <tr>
                        <th>Deadline</th>
                        <td><?php echo esc_html($campaign->deadline); ?></td>
                    </tr>
                    <tr>
                        <th>Brief</th>
                        <td><?php echo nl2br(esc_html($campaign->description)); ?></td>
                    </tr>
                    <tr>
                        <th>Status</th>
                        <td><span class="bcai-status" data-status="<?php echo esc_attr(sanitize_key($campaign->status)); ?>"><?php echo esc_html($campaign->status); ?></span></td>
                    </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="bcai-panel">
            <div class="bcai-panel-heading">
                <div>
                    <h2>Guideline Documents</h2>
                    <p>Approved brand &amp; regulatory documents linked to this campaign.</p>
                </div>
            </div>

            <?php if (!empty($guideline_ids)) : ?>
                <ul class="bcai-guideline-list">
                    <?php foreach ($guideline_ids as $attachment_id) : ?>
                        <?php
                        $file_url = wp_get_attachment_url($attachment_id);
                        $file_name = get_the_title($attachment_id);
                        ?>
                        <?php if ($file_url) : ?>
                            <li>
                                <a href="<?php echo esc_url($file_url); ?>" target="_blank" rel="noopener noreferrer">
                                    <span class="dashicons dashicons-media-document" aria-hidden="true"></span>
                                    <span><?php echo esc_html($file_name); ?></span>
                                </a>
                            </li>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </ul>
            <?php else : ?>
                <p>No guideline documents found.</p>
            <?php endif; ?>
        </section>

    </div>
    <?php bcai_render_app_shell_end(); ?>
    <?php
}


function bcai_render_campaigns() {

    // Only WordPress administrators can manage the campaign list.
    if (!current_user_can('manage_options')) {
        if (isset($_GET['campaign_id'])) {
            bcai_render_campaign_detail();
            return;
        }

        wp_die('You do not have permission to access Campaign Management.');
    }

    if (isset($_GET['campaign_id'])) {
        bcai_render_campaign_detail();
        return;
    }

    global $wpdb;

    $table = $wpdb->prefix . 'bcai_campaigns';

    $campaigns = $wpdb->get_results(
        "SELECT * FROM $table ORDER BY id DESC"
    );

    $users = get_users(array(
        'orderby' => 'display_name',
        'order'   => 'ASC'
    ));
    ?>

    <?php bcai_render_app_shell_start('campaigns'); ?>
    <div class="wrap bcai-campaign-page">

        <header class="bcai-page-heading bcai-app-page-header">
            <div>
                <span class="bcai-eyebrow">CAMPAIGN WORKSPACE</span>
                <h1>Campaign Management</h1>
                <p>Create and manage marketing campaigns and their guidelines.</p>
            </div>
            <a class="button button-primary bcai-header-action" href="#bcai-create-campaign">
                New Campaign
            </a>
        </header>

        <?php if (isset($_GET['saved'])) : ?>
            <div class="notice notice-success is-dismissible">
                <p>Campaign created successfully!</p>
            </div>
        <?php endif; ?>

        <!-- Create Campaign Card -->
        <section id="bcai-create-campaign" class="bcai-panel">

            <div class="bcai-panel-heading">
                <div>
                    <h2>Create New Campaign</h2>
                    <p>Enter campaign information and upload the required guidelines.</p>
                </div>
                <span class="bcai-section-number">01</span>
            </div>

            <form class="bcai-campaign-form"
                  method="post"
                  action="<?php echo esc_url(admin_url('admin-post.php')); ?>"
                  enctype="multipart/form-data">

                <input type="hidden" name="action" value="bcai_save_campaign">

                <?php wp_nonce_field('bcai_save_campaign'); ?>

                <div class="bcai-form-grid">

                    <div class="bcai-field bcai-field-full">
                        <label for="campaign_name">Campaign Name <span>*</span></label>
                        <input type="text"
                               id="campaign_name"
                               name="campaign_name"
                               placeholder="Enter campaign name"
                               required>
                    </div>

                    <div class="bcai-field">
                        <label for="owner_id">Campaign Owner <span>*</span></label>
                        <select name="owner_id" id="owner_id" required>
                            <option value="">Select Campaign Owner</option>

                            <?php foreach ($users as $user) : ?>
                                <option value="<?php echo esc_attr($user->ID); ?>"
                                    <?php selected($user->ID, get_current_user_id()); ?>>
                                    <?php echo esc_html($user->display_name); ?>
                                </option>
                            <?php endforeach; ?>

                        </select>
                    </div>

                    <div class="bcai-field">
                        <label for="deadline">Deadline <span>*</span></label>
                        <input type="datetime-local"
                               id="deadline"
                               name="deadline"
                               required>
                    </div>

                    <div class="bcai-field bcai-field-full">
                        <label for="description">Brief</label>
                        <textarea id="description"
                                  name="description"
                                  rows="4"
                                  placeholder="Describe the campaign objectives and requirements..."></textarea>
                    </div>

                    <div class="bcai-field bcai-field-full">
                        <label for="guideline_files">Guideline Documents <span>*</span></label>

                        <div class="bcai-upload-area">
                            <input type="file"
                                   id="guideline_files"
                                   name="guideline_files[]"
                                   accept=".pdf,.doc,.docx"
                                   multiple
                                   required>

                            <p>Upload campaign guideline documents</p>
                            <small>Supported formats: PDF, DOC, DOCX</small>
                        </div>
                    </div>

                </div>

                <div class="bcai-form-actions">
                    <?php submit_button('Create Campaign', 'primary', 'submit', false); ?>
                </div>

            </form>
        </section>

        <!-- Campaign List Card -->
        <section class="bcai-panel bcai-campaign-list-panel">

            <div class="bcai-panel-heading">
                <div>
                    <h2>Campaign List</h2>
                    <p>View and manage campaigns in the system.</p>
                </div>

                <span class="bcai-count">
                    <?php echo esc_html(count($campaigns)); ?> Campaigns
                </span>
            </div>

            <div class="bcai-table-wrapper">
                <table class="widefat striped bcai-campaign-table">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Campaign Name</th>
                            <th>Owner</th>
                            <th>Deadline</th>
                            <th>Status</th>
                        </tr>
                    </thead>

                    <tbody>
                        <?php if ($campaigns) : ?>

                            <?php foreach ($campaigns as $campaign) : ?>
                                <tr>
                                    <td><?php echo esc_html($campaign->id); ?></td>

                                    <td>
                                        <a class="bcai-campaign-link"
                                           href="<?php
                                               echo esc_url(
                                                   admin_url(
                                                       'admin.php?page=bcai-campaigns&campaign_id=' . absint($campaign->id)
                                                   )
                                               );
                                           ?>">
                                            <?php echo esc_html($campaign->campaign_name); ?>
                                        </a>
                                    </td>

                                    <td>
                                        <?php
                                        $owner = get_userdata($campaign->owner_id);
                                        echo $owner
                                            ? esc_html($owner->display_name)
                                            : 'Unknown';
                                        ?>
                                    </td>

                                    <td>
                                        <?php echo esc_html($campaign->deadline ?: 'Not set'); ?>
                                    </td>

                                    <td>
                                        <span class="bcai-status">
                                            <?php echo esc_html(ucfirst($campaign->status)); ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>

                        <?php else : ?>

                            <tr>
                                <td colspan="5">No campaigns found.</td>
                            </tr>

                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

        </section>

    </div>

    <?php bcai_render_app_shell_end(); ?>
    <?php
}


/**
 * Save a new campaign and upload its guideline documents.
 * Only WordPress administrators can create campaigns.
 */
function bcai_save_campaign() {

    // 1. Check permission.
    if (!current_user_can('manage_options')) {
        wp_die('You do not have permission to create campaigns.');
    }

    // 2. Verify form security.
    check_admin_referer('bcai_save_campaign');

    global $wpdb;

    $campaigns_table = $wpdb->prefix . 'bcai_campaigns';
    $members_table = $wpdb->prefix . 'bcai_campaign_members';

    // 3. Get and validate form data.
    $campaign_name = sanitize_text_field(
        wp_unslash($_POST['campaign_name'] ?? '')
    );

    $owner_id = absint($_POST['owner_id'] ?? 0);

    $description = sanitize_textarea_field(
        wp_unslash($_POST['description'] ?? '')
    );

    $deadline_input = sanitize_text_field(
        wp_unslash($_POST['deadline'] ?? '')
    );

    if (!$campaign_name || !$owner_id || !$deadline_input) {
        wp_die('Please complete all required campaign fields.');
    }

    $owner = get_userdata($owner_id);

    if (!$owner) {
        wp_die('Selected Campaign Owner does not exist.');
    }

    // Convert datetime-local value to MySQL datetime.
    $deadline = str_replace('T', ' ', $deadline_input);

    if (strlen($deadline) === 16) {
        $deadline .= ':00';
    }

    $date = DateTime::createFromFormat('Y-m-d H:i:s', $deadline);

    if (!$date || $date->format('Y-m-d H:i:s') !== $deadline) {
        wp_die('Invalid campaign deadline.');
    }

    // 4. Validate uploaded guideline documents.
    if (
        empty($_FILES['guideline_files']['name']) ||
        !is_array($_FILES['guideline_files']['name'])
    ) {
        wp_die('Please upload at least one guideline document.');
    }

    $allowed_extensions = array('pdf', 'doc', 'docx');

    $allowed_mimes = array(

        'pdf'  => 'application/pdf',
        'doc'  => 'application/msword',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'
    );

    $uploaded_ids = array();

    require_once ABSPATH . 'wp-admin/includes/file.php';
    require_once ABSPATH . 'wp-admin/includes/media.php';
    require_once ABSPATH . 'wp-admin/includes/image.php';

    $files = $_FILES['guideline_files'];

    // 5. Upload each document to WordPress Media Library.
    foreach ($files['name'] as $index => $original_name) {

        if (empty($original_name)) {
            continue;
        }

        if ($files['error'][$index] !== UPLOAD_ERR_OK) {
            foreach ($uploaded_ids as $attachment_id) {
                wp_delete_attachment($attachment_id, true);
            }

            wp_die('A guideline document could not be uploaded.');
        }

        $extension = strtolower(
            pathinfo($original_name, PATHINFO_EXTENSION)
        );

        if (!in_array($extension, $allowed_extensions, true)) {
            foreach ($uploaded_ids as $attachment_id) {
                wp_delete_attachment($attachment_id, true);
            }

            wp_die('Only PDF, DOC and DOCX files are allowed.');
        }

        // Prepare one file for WordPress media upload.
        $_FILES['bcai_single_guideline'] = array(
            'name'     => $files['name'][$index],
            'type'     => $files['type'][$index],
            'tmp_name' => $files['tmp_name'][$index],
            'error'    => $files['error'][$index],
            'size'     => $files['size'][$index]
        );

        $attachment_id = media_handle_upload(
            'bcai_single_guideline',
            0,
            array(),
            array(
                'test_form' => false,
                'mimes' => $allowed_mimes
            )
        );

        unset($_FILES['bcai_single_guideline']);

        if (is_wp_error($attachment_id)) {

            foreach ($uploaded_ids as $old_attachment_id) {
                wp_delete_attachment($old_attachment_id, true);
            }

            wp_die(
                'Document upload failed: ' .
                esc_html($attachment_id->get_error_message())
            );
        }

        $uploaded_ids[] = absint($attachment_id);
    }

    if (empty($uploaded_ids)) {
        wp_die('No valid guideline documents were uploaded.');
    }

    // 6. Save campaign information.
    $inserted = $wpdb->insert(
        $campaigns_table,
        array(
            'campaign_name' => $campaign_name,
            'description'   => $description,
            'owner_id'      => $owner_id,
            'deadline'      => $deadline,
            'guideline_ids' => wp_json_encode($uploaded_ids),
            'status'        => 'active',
            'created_at'    => current_time('mysql')
        ),
        array(
            '%s',
            '%s',
            '%d',
            '%s',
            '%s',
            '%s',
            '%s'
        )
    );

    if ($inserted === false) {

        foreach ($uploaded_ids as $attachment_id) {
            wp_delete_attachment($attachment_id, true);
        }

        wp_die('Campaign could not be saved. Please try again.');
    }

    $campaign_id = $wpdb->insert_id;

    // 7. Add Campaign Owner as an active Admin member.
    $member_inserted = $wpdb->insert(
        $members_table,
        array(
            'campaign_id' => $campaign_id,
            'user_id'     => $owner_id,
            'email'       => $owner->user_email,
            'role'        => 'Admin',
            'status'      => 'active',
            'invited_by'  => get_current_user_id(),
            'created_at'  => current_time('mysql')
        ),
        array(
            '%d',
            '%d',
            '%s',
            '%s',
            '%s',
            '%d',
            '%s'
        )
    );

    if ($member_inserted === false) {

        $wpdb->delete(
            $campaigns_table,
            array('id' => $campaign_id),
            array('%d')
        );

        foreach ($uploaded_ids as $attachment_id) {
            wp_delete_attachment($attachment_id, true);
        }

        wp_die('Campaign Owner could not be added to the campaign.');
    }

    // 8. Record the activity in Audit Trail.
    bcai_log_activity(
        $campaign_id,
        null,
        'campaign_created',
        'Campaign "' . $campaign_name . '" was created.'
    );

    // 9. Return to Campaign Management.
    wp_safe_redirect(
        admin_url('admin.php?page=bcai-campaigns&saved=1')
    );

    exit;
}

/**
 * Brand Compliance AI - Shared UI Styling
 * Visual styling only. Does not change business logic or permissions.
 */
function bcai_global_ui_styles() {
    $screen = get_current_screen();

    if (!$screen) {
        return;
    }

    $screen_id = (string) $screen->id;

    // Load styles only on Brand Compliance AI plugin screens.
    if (
        strpos($screen_id, 'bcai-') === false &&
        strpos($screen_id, 'bcai_dashboard') === false
    ) {
        return;
    }
    ?>
    <style>
        /* ===== Brand Compliance AI design tokens ===== */
        body[class*="bcai-"] {
            --bcai-navy: #163249;
            --bcai-teal: #087f80;
            --bcai-teal-dark: #06696a;
            --bcai-workspace: #f3f6f9;
            --bcai-border: #dce4eb;
            --bcai-border-strong: #cbd7df;
            --bcai-text: #24384a;
            --bcai-muted: #64748b;
            --bcai-white: #ffffff;
            --bcai-danger: #b42318;
            --bcai-danger-bg: #fef3f2;
            --bcai-success: #16794b;
            --bcai-success-bg: #ecfdf3;
            --bcai-warning: #9a6700;
            --bcai-warning-bg: #fff8e6;
            --bcai-info: #175cd3;
            --bcai-info-bg: #eff8ff;
            --bcai-radius-sm: 6px;
            --bcai-radius-md: 10px;
            --bcai-radius-lg: 14px;
            --bcai-shadow-card: 0 3px 12px rgba(22, 50, 73, 0.06);
            --bcai-focus-ring: 0 0 0 3px rgba(8, 127, 128, 0.16);
            --bcai-font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
        }

        /* ===== Main workspace ===== */
        body[class*="bcai-"] #wpcontent {
            background: var(--bcai-workspace);
        }

        body[class*="bcai-"] #wpbody-content {
            padding-bottom: 35px;
        }

        body[class*="bcai-"] .wrap {
            box-sizing: border-box;
            max-width: 1440px;
            margin: 24px auto 36px;
            padding: 0 24px;
            color: var(--bcai-text);
            font-family: var(--bcai-font-family);
        }

        /* ===== Page headings ===== */
        body[class*="bcai-"] .wrap > h1 {
            color: var(--bcai-navy);
            font-size: 28px;
            font-weight: 700;
            line-height: 1.2;
            margin: 8px 0 14px;
            letter-spacing: -0.02em;
        }

        body[class*="bcai-"] .wrap h2 {
            color: var(--bcai-navy);
            font-size: 18px;
            font-weight: 650;
            line-height: 1.35;
            margin-top: 22px;
            margin-bottom: 12px;
        }

        body[class*="bcai-"] .wrap h3 {
            color: var(--bcai-navy);
            font-size: 15px;
            font-weight: 650;
            line-height: 1.4;
        }

        body[class*="bcai-"] .wrap p {
            color: var(--bcai-muted);
            line-height: 1.55;
        }

        /* ===== Forms and content cards ===== */
        body[class*="bcai-"] .wrap > form[action*="admin-post.php"] {
            background: var(--bcai-white);
            border: 1px solid var(--bcai-border);
            border-radius: 12px;
            padding: 24px 28px;
            margin: 0 0 25px;
            box-shadow: 0 3px 12px rgba(22, 50, 73, 0.04);
        }

        body[class*="bcai-"] .form-table {
            border-collapse: separate;
            border-spacing: 0 12px;
            margin-top: 0;
        }

        body[class*="bcai-"] .form-table th {
            color: var(--bcai-navy);
            font-weight: 600;
            padding: 14px 18px 14px 0;
            width: 190px;
        }

        body[class*="bcai-"] .form-table td {
            padding: 10px 0;
        }

        body[class*="bcai-"] input[type="text"],
        body[class*="bcai-"] input[type="email"],
        body[class*="bcai-"] input[type="datetime-local"],
        body[class*="bcai-"] input[type="search"],
        body[class*="bcai-"] input[type="file"],
        body[class*="bcai-"] select,
        body[class*="bcai-"] textarea {
            box-sizing: border-box;
            border: 1px solid var(--bcai-border-strong);
            border-radius: var(--bcai-radius-sm);
            color: var(--bcai-text);
            background: var(--bcai-white);
            min-height: 38px;
            padding: 7px 10px;
            box-shadow: none;
            max-width: 100%;
            font: inherit;
            font-size: 13px;
        }

        body[class*="bcai-"] input:focus,
        body[class*="bcai-"] select:focus,
        body[class*="bcai-"] textarea:focus {
            border-color: var(--bcai-teal);
            box-shadow: var(--bcai-focus-ring);
            outline: none;
        }

        body[class*="bcai-"] textarea {
            min-height: 110px;
        }

        /* ===== Buttons ===== */
        body[class*="bcai-"] .button,
        body[class*="bcai-"] .button-primary,
        body[class*="bcai-"] input[type="submit"] {
            box-sizing: border-box;
            border-radius: var(--bcai-radius-sm);
            min-height: 38px;
            padding: 6px 15px;
            font-weight: 600;
            transition: background-color 0.16s ease, border-color 0.16s ease,
                box-shadow 0.16s ease, transform 0.16s ease;
        }

        body[class*="bcai-"] .button-primary,
        body[class*="bcai-"] .button.button-primary,
        body[class*="bcai-"] input[type="submit"] {
            background: var(--bcai-teal);
            border-color: var(--bcai-teal);
            color: #fff;
        }

        body[class*="bcai-"] .button-primary:hover,
        body[class*="bcai-"] .button.button-primary:hover,
        body[class*="bcai-"] input[type="submit"]:hover {
            background: var(--bcai-teal-dark);
            border-color: var(--bcai-teal-dark);
            color: #fff;
            transform: translateY(-1px);
        }

        /* ===== Data tables ===== */
        body[class*="bcai-"] table.widefat {
            width: 100%;
            border: 1px solid var(--bcai-border);
            border-radius: 10px;
            border-spacing: 0;
            overflow: hidden;
            background: #fff;
            box-shadow: 0 3px 12px rgba(22, 50, 73, 0.035);
        }

        body[class*="bcai-"] table.widefat thead th {
            background: #eaf0f5;
            color: var(--bcai-navy);
            font-weight: 700;
            padding: 14px 16px;
            border-bottom: 1px solid var(--bcai-border);
        }

        body[class*="bcai-"] table.widefat tbody td {
            color: var(--bcai-text);
            padding: 13px 16px;
            vertical-align: middle;
            border-bottom: 1px solid #edf1f5;
        }

        body[class*="bcai-"] table.widefat.striped > tbody > :nth-child(odd) {
            background: #f8fafc;
        }

        body[class*="bcai-"] table.widefat tbody tr:hover {
            background: #eef7f7;
        }

        body[class*="bcai-"] table.widefat a:not(.button) {
            color: var(--bcai-teal);
            font-weight: 600;
            text-decoration: none;
        }

        body[class*="bcai-"] table.widefat a:not(.button):hover {
            color: var(--bcai-teal-dark);
            text-decoration: underline;
        }

        /* ===== Separators and notices ===== */
        body[class*="bcai-"] .wrap hr {
            border: 0;
            border-top: 1px solid var(--bcai-border);
            margin: 28px 0;
        }

        body[class*="bcai-"] .notice {
            padding: 8px 12px;
            border: 1px solid var(--bcai-border);
            border-left-width: 4px;
            border-radius: 7px;
            margin: 15px 0 22px;
            background: var(--bcai-white);
            box-shadow: 0 1px 3px rgba(22, 50, 73, 0.04);
        }

        /* Shared page, card, and form components. */
        body[class*="bcai-"] .wrap label {
            color: var(--bcai-text);
            font-size: 13px;
            font-weight: 600;
            line-height: 1.45;
        }

        body[class*="bcai-"] .bcai-page-heading {
            margin: 0 0 20px;
        }

        body[class*="bcai-"] .bcai-page-heading h1 {
            margin: 4px 0;
            color: var(--bcai-navy);
            font-size: 28px;
            font-weight: 700;
            line-height: 1.2;
            letter-spacing: -0.02em;
        }

        body[class*="bcai-"] .bcai-page-heading p {
            margin: 0;
            color: var(--bcai-muted);
            font-size: 13px;
        }

        body[class*="bcai-"] .bcai-eyebrow {
            color: var(--bcai-teal);
            font-size: 10px;
            font-weight: 700;
            letter-spacing: 0.1em;
            text-transform: uppercase;
        }

        body[class*="bcai-"] .bcai-breadcrumbs {
            display: flex;
            flex-wrap: wrap;
            gap: 7px;
            margin: 0 0 10px;
            color: var(--bcai-muted);
            font-size: 12px;
        }

        body[class*="bcai-"] .bcai-breadcrumbs a {
            color: var(--bcai-teal);
            text-decoration: none;
        }

        body[class*="bcai-"] .bcai-breadcrumbs a:hover {
            color: var(--bcai-teal-dark);
            text-decoration: underline;
        }

        body[class*="bcai-"] .bcai-card,
        body[class*="bcai-"] .bcai-panel {
            padding: 20px;
            background: var(--bcai-white);
            border: 1px solid var(--bcai-border);
            border-radius: var(--bcai-radius-md);
            box-shadow: var(--bcai-shadow-card);
        }

        body[class*="bcai-"] .bcai-panel-heading {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            margin-bottom: 14px;
            padding-bottom: 12px;
            border-bottom: 1px solid var(--bcai-border);
        }

        body[class*="bcai-"] .bcai-panel-heading h2 {
            margin: 0 0 3px;
            color: var(--bcai-navy);
            font-size: 17px;
            line-height: 1.35;
        }

        body[class*="bcai-"] .bcai-panel-heading p {
            margin: 0;
            font-size: 12px;
        }

        body[class*="bcai-"] .bcai-form-actions {
            display: flex;
            flex-wrap: wrap;
            justify-content: flex-end;
            gap: 8px;
        }

        body[class*="bcai-"] .bcai-search-field,
        body[class*="bcai-"] .bcai-filter-control,
        body[class*="bcai-"] .search-box input[type="search"] {
            min-width: 180px;
            border-color: var(--bcai-border-strong);
            border-radius: var(--bcai-radius-sm);
            background: var(--bcai-white);
        }

        body[class*="bcai-"] .bcai-filter-row {
            display: flex;
            flex-wrap: wrap;
            align-items: flex-end;
            gap: 10px;
            margin: 0 0 16px;
        }

        /* Shared status and feedback states. */
        body[class*="bcai-"] .bcai-status {
            display: inline-flex;
            align-items: center;
            min-height: 24px;
            padding: 3px 9px;
            color: var(--bcai-teal-dark);
            background: #e8f5f3;
            border: 1px solid #d2e9e6;
            border-radius: 999px;
            font-size: 11px;
            font-weight: 650;
            line-height: 1.25;
            white-space: nowrap;
        }

        body[class*="bcai-"] .bcai-status--draft,
        body[class*="bcai-"] .bcai-status.is-draft,
        body[class*="bcai-"] .bcai-status[data-status="draft"] {
            color: #475467;
            background: #f2f4f7;
            border-color: #e4e7ec;
        }

        body[class*="bcai-"] .bcai-status--in-review,
        body[class*="bcai-"] .bcai-status.is-in-review,
        body[class*="bcai-"] .bcai-status[data-status="in_review"],
        body[class*="bcai-"] .bcai-status--pending,
        body[class*="bcai-"] .bcai-status.is-pending,
        body[class*="bcai-"] .bcai-status[data-status="pending"] {
            color: var(--bcai-warning);
            background: var(--bcai-warning-bg);
            border-color: #f2d89b;
        }

        body[class*="bcai-"] .bcai-status--approved,
        body[class*="bcai-"] .bcai-status.is-approved,
        body[class*="bcai-"] .bcai-status[data-status="approved"],
        body[class*="bcai-"] .bcai-status--active,
        body[class*="bcai-"] .bcai-status.is-active,
        body[class*="bcai-"] .bcai-status[data-status="active"] {
            color: var(--bcai-success);
            background: var(--bcai-success-bg);
            border-color: #abefc6;
        }

        body[class*="bcai-"] .bcai-status--released,
        body[class*="bcai-"] .bcai-status.is-released,
        body[class*="bcai-"] .bcai-status[data-status="released"],
        body[class*="bcai-"] .bcai-status--queued,
        body[class*="bcai-"] .bcai-status.is-queued,
        body[class*="bcai-"] .bcai-status[data-status="queued"],
        body[class*="bcai-"] .bcai-status--processing,
        body[class*="bcai-"] .bcai-status.is-processing,
        body[class*="bcai-"] .bcai-status[data-status="processing"] {
            color: var(--bcai-info);
            background: var(--bcai-info-bg);
            border-color: #b2ddff;
        }

        body[class*="bcai-"] .bcai-status--rejected,
        body[class*="bcai-"] .bcai-status.is-rejected,
        body[class*="bcai-"] .bcai-status[data-status="rejected"],
        body[class*="bcai-"] .bcai-status--failed,
        body[class*="bcai-"] .bcai-status.is-failed,
        body[class*="bcai-"] .bcai-status[data-status="failed"] {
            color: var(--bcai-danger);
            background: var(--bcai-danger-bg);
            border-color: #fecdca;
        }

        body[class*="bcai-"] .notice-success {
            border-left-color: var(--bcai-success);
            background: var(--bcai-success-bg);
        }

        body[class*="bcai-"] .notice-error {
            border-left-color: var(--bcai-danger);
            background: var(--bcai-danger-bg);
        }

        body[class*="bcai-"] .notice-warning {
            border-left-color: var(--bcai-warning);
            background: var(--bcai-warning-bg);
        }

        body[class*="bcai-"] .notice-info {
            border-left-color: var(--bcai-info);
            background: var(--bcai-info-bg);
        }

        body[class*="bcai-"] .bcai-button-danger,
        body[class*="bcai-"] .button.bcai-button-danger {
            color: var(--bcai-danger);
            background: var(--bcai-white);
            border: 1px solid #fecdca;
        }

        body[class*="bcai-"] .bcai-button-danger:hover,
        body[class*="bcai-"] .button.bcai-button-danger:hover {
            color: #ffffff;
            background: var(--bcai-danger);
            border-color: var(--bcai-danger);
        }

        body[class*="bcai-"] .button:not(.button-primary):not(.bcai-button-danger),
        body[class*="bcai-"] .button-secondary {
            color: var(--bcai-navy);
            background: var(--bcai-white);
            border: 1px solid var(--bcai-border-strong);
        }

        body[class*="bcai-"] .button:not(.button-primary):not(.bcai-button-danger):hover,
        body[class*="bcai-"] .button-secondary:hover {
            color: var(--bcai-navy);
            background: var(--bcai-workspace);
            border-color: #aab9c5;
        }

        body[class*="bcai-"] a:focus-visible,
        body[class*="bcai-"] button:focus-visible,
        body[class*="bcai-"] input:focus-visible,
        body[class*="bcai-"] select:focus-visible,
        body[class*="bcai-"] textarea:focus-visible {
            outline: 2px solid var(--bcai-teal);
            outline-offset: 2px;
        }

        /* ===== Plugin navigation item ===== */
        body[class*="bcai-"] #adminmenu #toplevel_page_bcai-dashboard > a {
            background: var(--bcai-navy);
        }

        body[class*="bcai-"] #adminmenu #toplevel_page_bcai-dashboard.current > a,
        body[class*="bcai-"] #adminmenu #toplevel_page_bcai-dashboard:hover > a {
            background: #20465f;
        }

        body[class*="bcai-"] #adminmenu #toplevel_page_bcai-dashboard .wp-submenu li a {
            transition: color 0.15s ease, background-color 0.15s ease;
        }

        body[class*="bcai-"] #adminmenu #toplevel_page_bcai-dashboard .wp-submenu li.current > a,
        body[class*="bcai-"] #adminmenu #toplevel_page_bcai-dashboard .wp-submenu li a:hover,
        body[class*="bcai-"] #adminmenu #toplevel_page_bcai-dashboard .wp-submenu li a:focus {
            color: #ffffff;
            background: #20465f;
        }

        /* ===== Custom application shell on redesigned screens ===== */
        body.bcai-custom-shell #adminmenumain,
        body.bcai-custom-shell #wpfooter {
            display: none !important;
        }

        body.bcai-custom-shell #wpcontent {
            margin-left: 0 !important;
            padding-left: 0 !important;
        }

        body.bcai-custom-shell #wpbody-content {
            padding-bottom: 0;
        }

        body.bcai-custom-shell .bcai-app-shell {
            display: grid !important;
            grid-template-columns: 248px minmax(0, 1fr);
            width: 100%;
            min-height: calc(100vh - 32px);
            background: var(--bcai-workspace);
        }

        body.bcai-custom-shell .bcai-sidebar {
            display: flex;
            flex-direction: column;
            box-sizing: border-box;
            min-width: 0;
            min-height: calc(100vh - 32px);
            padding: 22px 14px 16px;
            color: #e7f0f5;
            background: var(--bcai-navy);
        }

        body.bcai-custom-shell .bcai-sidebar-brand {
            display: flex;
            align-items: center;
            gap: 11px;
            min-height: 42px;
            margin: 0 7px 34px;
            color: #fff;
            text-decoration: none;
        }

        body.bcai-custom-shell .bcai-sidebar-brand:hover {
            color: #fff;
        }

        body.bcai-custom-shell .bcai-brand-mark,
        body.bcai-custom-shell .bcai-sidebar-footer-mark {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex: 0 0 38px;
            width: 38px;
            height: 38px;
            color: #fff;
            background: var(--bcai-teal);
            border-radius: 11px;
            font-size: 13px;
            font-weight: 750;
            letter-spacing: -0.04em;
        }

        body.bcai-custom-shell .bcai-brand-name {
            color: #fff;
            font-size: 14px;
            font-weight: 700;
            letter-spacing: -0.02em;
        }

        body.bcai-custom-shell .bcai-brand-name span {
            color: #66d0c4;
            margin-left: 3px;
        }

        body.bcai-custom-shell .bcai-sidebar-label {
            margin: 0 11px 9px;
            color: #9ab0be;
            font-size: 9px;
            font-weight: 700;
            letter-spacing: 0.12em;
        }

        body.bcai-custom-shell .bcai-sidebar-admin-label {
            margin-top: 25px;
        }

        body.bcai-custom-shell .bcai-sidebar-nav {
            display: grid;
            gap: 4px;
        }

        body.bcai-custom-shell .bcai-sidebar-nav a {
            display: flex;
            align-items: center;
            gap: 12px;
            box-sizing: border-box;
            min-height: 42px;
            padding: 0 11px;
            color: #c8d7e0;
            border: 1px solid transparent;
            border-radius: 8px;
            font-size: 12px;
            font-weight: 550;
            text-decoration: none;
            transition: color 0.15s ease, background-color 0.15s ease,
                border-color 0.15s ease;
        }

        body.bcai-custom-shell .bcai-sidebar-nav a .dashicons {
            width: 18px;
            height: 18px;
            color: #9db4c2;
            font-size: 18px;
            line-height: 18px;
        }

        body.bcai-custom-shell .bcai-sidebar-nav a:hover,
        body.bcai-custom-shell .bcai-sidebar-nav a:focus-visible {
            color: #fff;
            background: rgba(255, 255, 255, 0.08);
        }

        body.bcai-custom-shell .bcai-sidebar-nav a.is-active {
            color: #fff;
            background: rgba(8, 127, 128, 0.28);
            border-color: rgba(111, 205, 194, 0.25);
        }

        body.bcai-custom-shell .bcai-sidebar-nav a.is-active .dashicons {
            color: #7de0d0;
        }

        body.bcai-custom-shell .bcai-sidebar-footer {
            display: flex;
            align-items: center;
            gap: 10px;
            margin: auto 7px 0;
            padding-top: 20px;
            color: #9ab0be;
            font-size: 10px;
        }

        body.bcai-custom-shell .bcai-sidebar-footer-mark {
            flex-basis: 27px;
            width: 27px;
            height: 27px;
            border-radius: 8px;
            font-size: 9px;
        }

        body.bcai-custom-shell .bcai-app-main {
            box-sizing: border-box;
            min-width: 0;
            padding: 30px clamp(20px, 3.2vw, 48px) 48px;
        }

        body.bcai-custom-shell .bcai-app-main > .wrap {
            width: 100%;
            max-width: 1320px;
            margin: 0 auto;
            padding: 0;
        }

        body.bcai-custom-shell .bcai-app-page-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 20px;
            margin: 0 0 25px;
            padding: 0 0 22px;
            border-bottom: 1px solid var(--bcai-border);
        }

        body.bcai-custom-shell .bcai-app-page-header h1 {
            margin: 5px 0 6px;
            color: var(--bcai-navy);
            font-size: 27px;
            font-weight: 700;
            letter-spacing: -0.035em;
            line-height: 1.2;
        }

        body.bcai-custom-shell .bcai-app-page-header p {
            margin: 0;
            color: var(--bcai-muted);
            font-size: 13px;
        }

        body.bcai-custom-shell .bcai-app-page-header .bcai-header-action {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 42px;
            padding: 0 17px;
            border-radius: 7px;
            font-size: 12px;
            text-decoration: none;
            white-space: nowrap;
        }

        body.bcai-custom-shell .bcai-eyebrow {
            font-size: 9px;
            letter-spacing: 0.14em;
        }

        body.toplevel_page_bcai-dashboard #wpadminbar {
            color: var(--bcai-navy);
            background: var(--bcai-white);
            border-bottom: 1px solid var(--bcai-border);
            box-shadow: 0 2px 6px rgba(22, 50, 73, 0.045);
        }

        body.toplevel_page_bcai-dashboard #wpadminbar .ab-item,
        body.toplevel_page_bcai-dashboard #wpadminbar a.ab-item,
        body.toplevel_page_bcai-dashboard #wpadminbar .ab-label,
        body.toplevel_page_bcai-dashboard #wpadminbar .ab-icon:before {
            color: #526574;
        }

        body.toplevel_page_bcai-dashboard #wpadminbar .ab-top-menu > li:hover > .ab-item,
        body.toplevel_page_bcai-dashboard #wpadminbar .ab-top-menu > li.hover > .ab-item,
        body.toplevel_page_bcai-dashboard #wpadminbar .ab-top-menu > li > .ab-item:focus {
            color: var(--bcai-navy);
            background: var(--bcai-workspace);
        }

        body.toplevel_page_bcai-dashboard #wpadminbar .menupop .ab-sub-wrapper {
            background: var(--bcai-white);
            border: 1px solid var(--bcai-border);
            box-shadow: 0 8px 20px rgba(22, 50, 73, 0.1);
        }

        body.toplevel_page_bcai-dashboard #wpadminbar .menupop .ab-submenu .ab-item {
            color: var(--bcai-navy);
        }

        body.toplevel_page_bcai-dashboard #wpadminbar .menupop .ab-submenu .ab-item:hover,
        body.toplevel_page_bcai-dashboard #wpadminbar .menupop .ab-submenu .ab-item:focus {
            color: var(--bcai-teal);
            background: var(--bcai-workspace);
        }

        body.toplevel_page_bcai-dashboard .bcai-sidebar {
            padding: 25px 15px 18px;
            border-right: 1px solid rgba(255, 255, 255, 0.06);
        }

        body.toplevel_page_bcai-dashboard .bcai-sidebar-brand {
            margin-bottom: 36px;
        }

        body.toplevel_page_bcai-dashboard .bcai-sidebar-label {
            margin-left: 12px;
            margin-right: 12px;
            color: #a7bac6;
            font-size: 10px;
            letter-spacing: 0.13em;
        }

        body.toplevel_page_bcai-dashboard .bcai-sidebar-admin-label {
            margin-top: 28px;
        }

        body.toplevel_page_bcai-dashboard .bcai-sidebar-nav a {
            min-height: 43px;
            gap: 11px;
            border-radius: 9px;
            transition: color 0.16s ease, background-color 0.16s ease,
                border-color 0.16s ease, transform 0.16s ease;
        }

        body.toplevel_page_bcai-dashboard .bcai-sidebar-nav a .dashicons {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex: 0 0 18px;
        }

        body.toplevel_page_bcai-dashboard .bcai-sidebar-nav a.is-active {
            box-shadow: inset 3px 0 0 var(--bcai-teal);
        }

        body.toplevel_page_bcai-dashboard .bcai-app-shell {
            grid-template-columns: 236px minmax(0, 1fr);
        }

        body.toplevel_page_bcai-dashboard.bcai-custom-shell .bcai-app-main > .bcai-dashboard-page {
            max-width: 1500px;
        }

        body.toplevel_page_bcai-dashboard .bcai-dashboard-page {
            margin-top: 10px;
        }

        body.toplevel_page_bcai-dashboard .bcai-dashboard-breadcrumbs {
            display: flex;
            align-items: center;
            gap: 9px;
            margin: 0 0 10px;
            color: var(--bcai-muted);
            font-size: 11px;
        }

        body.toplevel_page_bcai-dashboard .bcai-dashboard-breadcrumbs [aria-current="page"] {
            color: var(--bcai-navy);
            font-weight: 600;
        }

        body.toplevel_page_bcai-dashboard .bcai-dashboard-breadcrumb-separator {
            color: #aab8c2;
        }

        body.toplevel_page_bcai-dashboard .bcai-app-page-header h1 {
            margin-top: 0;
            font-size: 32px;
            letter-spacing: -0.04em;
        }

        body.toplevel_page_bcai-dashboard .bcai-app-page-header > div:first-child > p {
            font-size: 13px;
        }

        body.toplevel_page_bcai-dashboard .bcai-dashboard-header-tools {
            display: flex;
            align-items: center;
            justify-content: flex-end;
            gap: 14px;
            flex: 0 0 auto;
        }

        body.toplevel_page_bcai-dashboard .bcai-dashboard-header-tools .bcai-header-action {
            min-height: 40px;
            padding-right: 16px;
            padding-left: 16px;
            border-radius: 8px;
            box-shadow: 0 2px 4px rgba(8, 127, 128, 0.12);
            transition: background-color 0.16s ease, box-shadow 0.16s ease,
                transform 0.16s ease;
        }

        body.toplevel_page_bcai-dashboard .bcai-dashboard-header-tools .bcai-header-action:hover {
            transform: translateY(-1px);
            box-shadow: 0 4px 10px rgba(8, 127, 128, 0.18);
        }

        body.toplevel_page_bcai-dashboard .bcai-dashboard-account {
            display: flex;
            align-items: center;
            gap: 10px;
            min-width: 0;
            padding: 7px 11px;
            background: var(--bcai-white);
            border: 1px solid var(--bcai-border);
            border-radius: 9px;
            box-shadow: 0 1px 2px rgba(22, 50, 73, 0.03);
        }

        body.toplevel_page_bcai-dashboard .bcai-dashboard-account > .dashicons {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex: 0 0 34px;
            width: 34px;
            height: 34px;
            color: var(--bcai-teal);
            background: #e9f5f4;
            border-radius: 50%;
            font-size: 17px;
        }

        body.toplevel_page_bcai-dashboard .bcai-dashboard-account > span:last-child {
            display: grid;
            min-width: 0;
            gap: 2px;
        }

        body.toplevel_page_bcai-dashboard .bcai-dashboard-account strong {
            max-width: 170px;
            overflow: hidden;
            color: var(--bcai-navy);
            font-size: 11px;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        body.toplevel_page_bcai-dashboard .bcai-dashboard-account small {
            color: var(--bcai-muted);
            font-size: 9px;
        }

        /* ===== Dashboard KPI cards ===== */
        body.toplevel_page_bcai-dashboard .bcai-dashboard-kpis {
            display: grid;
            gap: 13px;
        }

        body.toplevel_page_bcai-dashboard .bcai-dashboard-kpi-heading {
            display: flex;
            align-items: flex-end;
            justify-content: space-between;
            gap: 16px;
            margin: 0 0 13px;
        }

        body.toplevel_page_bcai-dashboard .bcai-dashboard-kpi-heading h2 {
            margin: 0 0 3px;
            color: var(--bcai-navy);
            font-size: 15px;
            font-weight: 650;
            letter-spacing: -0.01em;
        }

        body.toplevel_page_bcai-dashboard .bcai-dashboard-kpi-heading p {
            margin: 0;
            color: var(--bcai-muted);
            font-size: 11px;
            line-height: 1.4;
        }

        body.toplevel_page_bcai-dashboard .bcai-kpi-grid {
            display: grid !important;
            width: 100%;
            gap: 15px;
            box-sizing: border-box;
        }

        body.toplevel_page_bcai-dashboard .bcai-dashboard-kpi-grid {
            grid-template-columns: repeat(5, minmax(0, 1fr)) !important;
            gap: 13px;
        }

        body.toplevel_page_bcai-dashboard .bcai-kpi-card {
            display: flex;
            align-items: center;
            gap: 16px;
            box-sizing: border-box;
            min-width: 0;
            max-width: 100%;
            min-height: 112px;
            padding: 17px 16px;
            background: var(--bcai-white);
            border: 1px solid var(--bcai-border);
            border-radius: 11px;
            box-shadow: 0 2px 8px rgba(22, 50, 73, 0.045);
            transition: transform 0.16s ease, box-shadow 0.16s ease,
                border-color 0.16s ease;
        }

        body.toplevel_page_bcai-dashboard .bcai-kpi-card:hover {
            transform: translateY(-1px);
            box-shadow: 0 6px 16px rgba(22, 50, 73, 0.085);
            border-color: #c4d6df;
        }

        body.toplevel_page_bcai-dashboard .bcai-kpi-icon {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex: 0 0 42px;
            width: 42px;
            height: 42px;
            color: var(--bcai-teal);
            background: #e9f5f4;
            border: 1px solid rgba(8, 127, 128, 0.07);
            border-radius: 12px;
            font-size: 20px;
        }

        body.toplevel_page_bcai-dashboard .bcai-kpi-icon.is-pending {
            color: #9a6700;
            background: #fff5d9;
        }

        body.toplevel_page_bcai-dashboard .bcai-kpi-icon.is-approved {
            color: #16794b;
            background: #e8f7ee;
        }

        body.toplevel_page_bcai-dashboard .bcai-kpi-icon.is-released {
            color: #175cd3;
            background: #edf5ff;
        }

        body.toplevel_page_bcai-dashboard .bcai-kpi-card > div {
            min-width: 0;
        }

        body.toplevel_page_bcai-dashboard .bcai-kpi-card h3 {
            margin: 0 0 7px;
            color: var(--bcai-muted);
            font-size: 11px;
            font-weight: 550;
            letter-spacing: 0;
            line-height: 1.3;
        }

        body.toplevel_page_bcai-dashboard .bcai-kpi-card p {
            margin: 0;
            color: var(--bcai-navy);
            font-size: 29px;
            font-weight: 700;
            line-height: 1.1;
            font-variant-numeric: tabular-nums;
            overflow-wrap: anywhere;
        }

        body.toplevel_page_bcai-dashboard .bcai-dashboard-support-grid {
            display: grid;
            grid-template-columns: minmax(260px, 0.72fr) minmax(0, 2fr);
            align-items: start;
            gap: 19px;
            margin-top: 25px;
        }

        body.toplevel_page_bcai-dashboard .bcai-dashboard-support-grid > .bcai-panel {
            box-sizing: border-box;
            min-width: 0;
            margin: 0;
            padding: 22px;
            background: var(--bcai-white);
            border: 1px solid var(--bcai-border);
            border-radius: 12px;
            box-shadow: var(--bcai-shadow-card);
            transition: border-color 0.16s ease, box-shadow 0.16s ease;
        }

        body.toplevel_page_bcai-dashboard .bcai-dashboard-support-grid > .bcai-panel:hover {
            border-color: #d3dee6;
            box-shadow: 0 5px 16px rgba(22, 50, 73, 0.075);
        }

        body.toplevel_page_bcai-dashboard .bcai-dashboard-support-grid .bcai-panel-heading {
            margin: 0 0 19px;
        }

        body.toplevel_page_bcai-dashboard .bcai-dashboard-support-grid .bcai-panel-heading h2 {
            color: var(--bcai-navy);
            font-size: 16px;
            letter-spacing: -0.02em;
        }

        body.toplevel_page_bcai-dashboard .bcai-dashboard-support-grid .bcai-panel-heading p {
            margin-top: 5px;
            font-size: 11px;
        }

        body.toplevel_page_bcai-dashboard .bcai-dashboard-workflow-list {
            display: grid;
            gap: 19px;
        }

        body.toplevel_page_bcai-dashboard .bcai-dashboard-workflow-label {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            margin-bottom: 8px;
            color: var(--bcai-text);
            font-size: 12px;
            line-height: 1.35;
        }

        body.toplevel_page_bcai-dashboard .bcai-dashboard-workflow-label > span {
            display: inline-flex;
            align-items: center;
            gap: 9px;
            min-width: 0;
        }

        body.toplevel_page_bcai-dashboard .bcai-dashboard-workflow-label strong {
            color: var(--bcai-navy);
            font-size: 12px;
            font-weight: 700;
            font-variant-numeric: tabular-nums;
        }

        body.toplevel_page_bcai-dashboard .bcai-workflow-dot {
            flex: 0 0 8px;
            width: 8px;
            height: 8px;
            background: var(--bcai-teal);
            border-radius: 50%;
        }

        body.toplevel_page_bcai-dashboard .bcai-workflow-dot.is-pending,
        body.toplevel_page_bcai-dashboard .bcai-dashboard-workflow-track > span.is-pending {
            background: #d29a22;
        }

        body.toplevel_page_bcai-dashboard .bcai-workflow-dot.is-approved,
        body.toplevel_page_bcai-dashboard .bcai-dashboard-workflow-track > span.is-approved {
            background: #21865b;
        }

        body.toplevel_page_bcai-dashboard .bcai-workflow-dot.is-released,
        body.toplevel_page_bcai-dashboard .bcai-dashboard-workflow-track > span.is-released {
            background: var(--bcai-teal);
        }

        body.toplevel_page_bcai-dashboard .bcai-dashboard-workflow-track {
            height: 7px;
            overflow: hidden;
            background: #edf1f4;
            border-radius: 999px;
            box-shadow: inset 0 1px 2px rgba(25, 45, 62, 0.08);
        }

        body.toplevel_page_bcai-dashboard .bcai-dashboard-workflow-track > span {
            display: block;
            height: 100%;
            min-width: 0;
            border-radius: inherit;
            box-shadow: 0 1px 2px rgba(25, 45, 62, 0.14);
            transition: width 0.25s ease;
        }

        body.toplevel_page_bcai-dashboard .bcai-dashboard-chart-note {
            margin: 19px 0 0;
            padding-top: 12px;
            color: var(--bcai-muted);
            font-size: 10px;
            line-height: 1.5;
            border-top: 1px solid #edf1f4;
        }

        body.toplevel_page_bcai-dashboard .bcai-dashboard-activity-panel .bcai-panel-heading {
            align-items: center;
        }

        body.toplevel_page_bcai-dashboard .bcai-dashboard-audit-link {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 35px;
            padding: 0 12px;
            border-radius: 7px;
            font-size: 10px;
            text-decoration: none;
            white-space: nowrap;
            transition: color 0.16s ease, background-color 0.16s ease,
                border-color 0.16s ease, box-shadow 0.16s ease;
        }

        body.toplevel_page_bcai-dashboard .bcai-dashboard-activity-panel .bcai-table-wrapper {
            width: 100%;
            max-width: 100%;
            min-width: 0;
            overflow-x: auto;
            border: 1px solid var(--bcai-border);
            border-radius: 9px;
            background: var(--bcai-white);
            overscroll-behavior-x: contain;
            -webkit-overflow-scrolling: touch;
            scrollbar-color: #b7c7d1 #f1f5f7;
            scrollbar-width: thin;
        }

        body.toplevel_page_bcai-dashboard .bcai-dashboard-activity-table {
            display: table;
            width: 100%;
            min-width: 800px;
            max-width: none;
            margin: 0;
            border: 0;
            border-collapse: separate;
            border-spacing: 0;
            table-layout: fixed;
            background: var(--bcai-white);
            box-shadow: none;
            white-space: normal;
        }

        body.toplevel_page_bcai-dashboard .bcai-dashboard-activity-table thead th {
            padding: 12px 14px;
            background: #f7f9fb;
            border: 0;
            border-bottom: 1px solid var(--bcai-border);
            color: #647789;
            font-size: 9px;
            font-weight: 700;
            letter-spacing: 0.075em;
            text-align: left;
            text-transform: uppercase;
            white-space: nowrap;
        }

        body.toplevel_page_bcai-dashboard .bcai-dashboard-activity-table tbody td {
            padding: 13px 14px;
            color: var(--bcai-text);
            border: 0;
            border-bottom: 1px solid #e9eef2;
            font-size: 11px;
            line-height: 1.5;
            vertical-align: middle;
            transition: background-color 0.14s ease;
        }

        body.toplevel_page_bcai-dashboard .bcai-dashboard-activity-table.striped > tbody > tr:nth-child(odd) > td {
            background: #fbfcfd;
        }

        body.toplevel_page_bcai-dashboard .bcai-dashboard-activity-table.striped > tbody > tr:hover > td {
            background: #f2f8f8;
        }

        body.toplevel_page_bcai-dashboard .bcai-dashboard-activity-table th:nth-child(1),
        body.toplevel_page_bcai-dashboard .bcai-dashboard-activity-table td:nth-child(1) {
            width: 37%;
        }

        body.toplevel_page_bcai-dashboard .bcai-dashboard-activity-table th:nth-child(2),
        body.toplevel_page_bcai-dashboard .bcai-dashboard-activity-table td:nth-child(2) {
            width: 18%;
        }

        body.toplevel_page_bcai-dashboard .bcai-dashboard-activity-table th:nth-child(3),
        body.toplevel_page_bcai-dashboard .bcai-dashboard-activity-table td:nth-child(3) {
            width: 14%;
        }

        body.toplevel_page_bcai-dashboard .bcai-dashboard-activity-table th:nth-child(4),
        body.toplevel_page_bcai-dashboard .bcai-dashboard-activity-table td:nth-child(4) {
            width: 10%;
        }

        body.toplevel_page_bcai-dashboard .bcai-dashboard-activity-table th:nth-child(5),
        body.toplevel_page_bcai-dashboard .bcai-dashboard-activity-table td:nth-child(5) {
            width: 21%;
        }

        body.toplevel_page_bcai-dashboard .bcai-dashboard-activity-details strong,
        body.toplevel_page_bcai-dashboard .bcai-dashboard-activity-details span,
        body.toplevel_page_bcai-dashboard .bcai-dashboard-activity-details small {
            display: block;
        }

        body.toplevel_page_bcai-dashboard .bcai-dashboard-activity-details strong {
            margin-bottom: 6px;
            color: var(--bcai-navy);
            font-size: 11px;
        }

        body.toplevel_page_bcai-dashboard .bcai-dashboard-activity-details > span:not(.bcai-dashboard-action-badge) {
            color: #536574;
            font-size: 11px;
            line-height: 1.5;
            overflow-wrap: anywhere;
        }

        body.toplevel_page_bcai-dashboard .bcai-dashboard-action-badge {
            display: inline-flex !important;
            align-items: center;
            width: fit-content;
            max-width: 100%;
            padding: 4px 9px;
            color: #526574;
            background: #f0f4f7;
            border: 1px solid #e3eaf0;
            border-radius: 999px;
            font-size: 9px;
            font-weight: 700;
            line-height: 1.3;
            overflow-wrap: anywhere;
        }

        body.toplevel_page_bcai-dashboard .bcai-dashboard-action-badge[data-action="approve"],
        body.toplevel_page_bcai-dashboard .bcai-dashboard-action-badge[data-action="release"] {
            color: #176b48;
            background: #eaf7ef;
            border-color: #d3eddd;
        }

        body.toplevel_page_bcai-dashboard .bcai-dashboard-action-badge[data-action="reject"] {
            color: #a33434;
            background: #fff0ef;
            border-color: #f6d8d5;
        }

        body.toplevel_page_bcai-dashboard .bcai-dashboard-action-badge[data-action="upload"],
        body.toplevel_page_bcai-dashboard .bcai-dashboard-action-badge[data-action="new_version"],
        body.toplevel_page_bcai-dashboard .bcai-dashboard-action-badge[data-action="submit"],
        body.toplevel_page_bcai-dashboard .bcai-dashboard-action-badge[data-action="campaign_created"] {
            color: #086c6d;
            background: #e9f5f4;
            border-color: #d2eae8;
        }

        body.toplevel_page_bcai-dashboard .bcai-dashboard-activity-details small {
            margin-top: 4px;
            color: var(--bcai-teal);
            font-size: 9px;
        }

        body.toplevel_page_bcai-dashboard .bcai-dashboard-activity-campaign,
        body.toplevel_page_bcai-dashboard .bcai-dashboard-activity-user {
            overflow-wrap: anywhere;
        }

        body.toplevel_page_bcai-dashboard .bcai-dashboard-activity-user {
            color: var(--bcai-navy);
            font-weight: 600;
        }

        body.toplevel_page_bcai-dashboard .bcai-dashboard-activity-role {
            display: inline-block;
            padding: 3px 7px;
            color: #526574;
            background: #f0f4f7;
            border: 1px solid #e3eaf0;
            border-radius: 999px;
            font-size: 9px;
            white-space: nowrap;
        }

        body.toplevel_page_bcai-dashboard .bcai-dashboard-activity-role[data-role="maker"] {
            color: #086c6d;
            background: #e9f5f4;
            border-color: #d2eae8;
        }

        body.toplevel_page_bcai-dashboard .bcai-dashboard-activity-role[data-role="checker"] {
            color: #244e78;
            background: #edf4fb;
            border-color: #dce8f4;
        }

        body.toplevel_page_bcai-dashboard .bcai-dashboard-activity-role[data-role="admin"] {
            color: #785b12;
            background: #fff7df;
            border-color: #f2e7bd;
        }

        body.toplevel_page_bcai-dashboard .bcai-dashboard-activity-time {
            color: var(--bcai-muted);
            font-size: 10px !important;
            font-variant-numeric: tabular-nums;
            white-space: nowrap;
        }

        body.toplevel_page_bcai-dashboard .bcai-dashboard-activity-empty {
            padding: 34px 18px;
            color: var(--bcai-muted);
            background: #fbfcfd;
            border: 1px dashed var(--bcai-border-strong);
            border-radius: 9px;
            font-size: 12px;
            text-align: center;
        }

        @media screen and (max-width: 782px) {
            body.toplevel_page_bcai-dashboard table.widefat.bcai-dashboard-activity-table {
                display: table;
                min-width: 800px;
                overflow: visible;
                white-space: normal;
            }
        }

        @media screen and (max-width: 900px) {
            body.bcai-custom-shell .bcai-app-shell {
                grid-template-columns: 218px minmax(0, 1fr);
            }

            body.bcai-custom-shell .bcai-app-main {
                padding-right: 22px;
                padding-left: 22px;
            }

            body.toplevel_page_bcai-dashboard .bcai-app-page-header {
                align-items: flex-start;
            }

            body.toplevel_page_bcai-dashboard.bcai-custom-shell .bcai-app-shell {
                grid-template-columns: 220px minmax(0, 1fr);
            }
        }

        @media screen and (max-width: 1350px) {
            body.toplevel_page_bcai-dashboard .bcai-dashboard-support-grid {
                grid-template-columns: minmax(0, 1fr);
            }
        }

        @media screen and (max-width: 1250px) {
            body.toplevel_page_bcai-dashboard .bcai-dashboard-kpi-grid {
                grid-template-columns: repeat(3, minmax(0, 1fr)) !important;
            }
        }

        @media screen and (max-width: 782px) {
            body.bcai-custom-shell .bcai-app-shell {
                display: block !important;
                min-height: calc(100vh - 46px);
            }

            body.bcai-custom-shell .bcai-sidebar {
                min-height: 0;
                padding: 11px 14px 9px;
            }

            body.bcai-custom-shell .bcai-sidebar-brand {
                min-height: 34px;
                margin: 0 4px 10px;
            }

            body.bcai-custom-shell .bcai-brand-mark {
                flex-basis: 32px;
                width: 32px;
                height: 32px;
                border-radius: 9px;
                font-size: 11px;
            }

            body.bcai-custom-shell .bcai-sidebar-label,
            body.bcai-custom-shell .bcai-sidebar-footer {
                display: none;
            }

            body.bcai-custom-shell .bcai-sidebar-nav {
                display: flex;
                gap: 5px;
                overflow-x: auto;
                padding: 0 0 2px;
                scrollbar-width: thin;
            }

            body.bcai-custom-shell .bcai-sidebar-nav a {
                flex: 0 0 auto;
                min-height: 36px;
                gap: 7px;
                padding: 0 10px;
                font-size: 11px;
            }

            body.bcai-custom-shell .bcai-sidebar-nav a .dashicons {
                font-size: 16px;
                line-height: 16px;
            }

            body.bcai-custom-shell .bcai-sidebar-admin-label {
                margin-top: 4px;
            }

            body.bcai-custom-shell .bcai-app-main {
                padding: 23px 20px 36px;
            }

            body.toplevel_page_bcai-dashboard .bcai-dashboard-kpi-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
                gap: 11px;
            }

            body.toplevel_page_bcai-dashboard .bcai-kpi-card {
                min-height: 100px;
                padding: 15px;
                gap: 12px;
            }

            body.toplevel_page_bcai-dashboard .bcai-kpi-icon {
                flex-basis: 38px;
                width: 38px;
                height: 38px;
                font-size: 18px;
            }

            body.toplevel_page_bcai-dashboard .bcai-dashboard-activity-panel .bcai-panel-heading {
                align-items: flex-start;
                flex-wrap: wrap;
            }
        }

        @media screen and (max-width: 600px) {
            body.toplevel_page_bcai-dashboard .bcai-dashboard-header-tools {
                width: 100%;
                align-items: stretch;
                flex-direction: column;
                gap: 10px;
            }

            body.toplevel_page_bcai-dashboard .bcai-dashboard-header-tools .bcai-header-action {
                width: 100%;
            }

            body.toplevel_page_bcai-dashboard .bcai-dashboard-account {
                justify-content: flex-start;
            }

            body.toplevel_page_bcai-dashboard .bcai-dashboard-kpi-heading {
                margin-bottom: 11px;
            }

            body.toplevel_page_bcai-dashboard .bcai-dashboard-support-grid > .bcai-panel {
                padding: 17px;
            }

            body.toplevel_page_bcai-dashboard .bcai-dashboard-audit-link {
                width: 100%;
            }

            body.bcai-custom-shell .bcai-app-main {
                padding: 20px 14px 28px;
            }

            body.bcai-custom-shell .bcai-app-page-header {
                align-items: flex-start;
                flex-direction: column;
                gap: 14px;
                margin-bottom: 19px;
                padding-bottom: 18px;
            }

            body.bcai-custom-shell .bcai-app-page-header h1 {
                font-size: 24px;
            }

            body.bcai-custom-shell .bcai-app-page-header .bcai-header-action {
                width: 100%;
            }
        }

        @media screen and (max-width: 480px) {
            body.toplevel_page_bcai-dashboard .bcai-dashboard-kpi-grid {
                grid-template-columns: minmax(0, 1fr) !important;
            }

            body.toplevel_page_bcai-dashboard .bcai-kpi-card {
                min-height: 92px;
            }
        }

        /* ===== Responsive layout ===== */
        @media screen and (max-width: 782px) {
            body[class*="bcai-"] .wrap {
                margin: 16px auto 28px;
                padding: 0 12px;
            }

            body[class*="bcai-"] .wrap > h1 {
                font-size: 24px;
            }

            body[class*="bcai-"] .wrap > form[action*="admin-post.php"] {
                padding: 16px;
            }

            body[class*="bcai-"] .form-table th,
            body[class*="bcai-"] .form-table td {
                display: block;
                width: auto;
                padding: 7px 0;
            }

            body[class*="bcai-"] table.widefat {
                display: block;
                overflow-x: auto;
                white-space: nowrap;
            }

            body[class*="bcai-"] .bcai-card,
            body[class*="bcai-"] .bcai-panel {
                padding: 16px;
            }

            body[class*="bcai-"] .bcai-panel-heading {
                align-items: flex-start;
                flex-wrap: wrap;
            }

            body[class*="bcai-"] .bcai-filter-row {
                align-items: stretch;
            }

            body[class*="bcai-"] .bcai-search-field,
            body[class*="bcai-"] .bcai-filter-control {
                min-width: 0;
                width: 100%;
            }
        }

        @media screen and (max-width: 480px) {
            body[class*="bcai-"] .bcai-card,
            body[class*="bcai-"] .bcai-panel {
                padding: 14px;
            }

            body[class*="bcai-"] .bcai-form-actions {
                justify-content: stretch;
            }

            body[class*="bcai-"] .bcai-form-actions .button,
            body[class*="bcai-"] .bcai-form-actions .button-primary {
                flex: 1 1 100%;
            }
        }

        /* Reference Library uses the shared workspace components above. */
        body.bcai-custom-shell .bcai-reference-page-header {
            align-items: flex-start;
            margin-bottom: 22px;
        }

        .bcai-reference-library-page .bcai-reference-tabs {
            display: flex;
            gap: 4px;
            margin: 0 0 20px;
            padding: 4px;
            border: 1px solid var(--bcai-border);
            border-radius: var(--bcai-radius-md);
            background: #eaf0f5;
        }

        .bcai-reference-library-page .bcai-reference-tab {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 40px;
            padding: 0 17px;
            color: var(--bcai-muted);
            border-radius: var(--bcai-radius-sm);
            font-size: 13px;
            font-weight: 650;
            text-decoration: none;
        }

        .bcai-reference-library-page .bcai-reference-tab:hover,
        .bcai-reference-library-page .bcai-reference-tab:focus {
            color: var(--bcai-navy);
            background: rgba(255, 255, 255, 0.7);
        }

        .bcai-reference-library-page .bcai-reference-tab.is-active {
            color: var(--bcai-navy);
            background: var(--bcai-white);
            box-shadow: 0 1px 3px rgba(22, 50, 73, 0.1);
        }

        .bcai-reference-library-page .bcai-reference-sections {
            display: grid;
            gap: 18px;
        }

        .bcai-reference-library-page .bcai-reference-section {
            min-width: 0;
        }

        .bcai-reference-library-page .bcai-reference-section .bcai-panel-heading {
            align-items: flex-start;
            margin-bottom: 16px;
        }

        .bcai-reference-library-page .bcai-reference-section .bcai-panel-heading h2 {
            margin: 0 0 5px;
        }

        .bcai-reference-library-page .bcai-reference-section .bcai-panel-heading p {
            max-width: 760px;
            line-height: 1.55;
        }

        .bcai-reference-library-page .bcai-reference-upload {
            margin: 0 0 18px;
        }

        .bcai-reference-library-page .bcai-reference-upload > summary {
            display: inline-flex;
            align-items: center;
            list-style: none;
            cursor: pointer;
        }

        .bcai-reference-library-page .bcai-reference-upload > summary::-webkit-details-marker {
            display: none;
        }

        .bcai-reference-library-page .bcai-reference-upload[open] > summary {
            margin-bottom: 15px;
        }

        .bcai-reference-library-page .bcai-reference-upload-form {
            padding: 18px;
            border: 1px solid var(--bcai-border);
            border-radius: var(--bcai-radius-md);
            background: #f8fafc;
        }

        .bcai-reference-library-page .bcai-reference-form-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 14px 18px;
        }

        .bcai-reference-library-page .bcai-reference-field {
            min-width: 0;
            margin: 0;
        }

        .bcai-reference-library-page .bcai-reference-field.is-wide {
            grid-column: 1 / -1;
        }

        .bcai-reference-library-page .bcai-reference-field label {
            display: block;
            margin-bottom: 6px;
        }

        .bcai-reference-library-page .bcai-reference-field-label {
            display: block;
            margin-bottom: 6px;
            color: var(--bcai-text);
            font-size: 13px;
            font-weight: 600;
            line-height: 1.45;
        }

        .bcai-reference-library-page .bcai-reference-category-label {
            display: inline-flex;
            align-items: center;
            min-height: 38px;
            color: var(--bcai-muted);
            font-size: 13px;
        }

        .bcai-reference-library-page .bcai-reference-field input:not([type="checkbox"]),
        .bcai-reference-library-page .bcai-reference-field select,
        .bcai-reference-library-page .bcai-reference-field textarea {
            width: 100%;
            max-width: 100%;
        }

        .bcai-reference-library-page .bcai-reference-field small {
            display: block;
            margin-top: 6px;
            color: var(--bcai-muted);
            line-height: 1.5;
        }

        .bcai-reference-library-page .bcai-reference-check {
            display: flex;
            align-items: center;
            gap: 8px;
            color: var(--bcai-text);
            font-size: 13px;
            font-weight: 600;
        }

        .bcai-reference-library-page .bcai-reference-upload-form .submit {
            margin: 16px 0 0;
            padding: 0;
        }

        .bcai-reference-library-page .bcai-reference-campaign-form {
            display: flex;
            align-items: flex-end;
            flex-wrap: wrap;
            gap: 12px;
        }

        .bcai-reference-library-page .bcai-reference-campaign-form label {
            display: block;
            margin-bottom: 6px;
        }

        .bcai-reference-library-page .bcai-reference-campaign-form select {
            min-width: min(360px, 70vw);
        }

        .bcai-reference-library-page .bcai-reference-campaign-form .submit {
            margin: 0;
            padding: 0;
        }

        .bcai-reference-library-page .bcai-reference-table-wrap {
            width: 100%;
            overflow-x: auto;
        }

        .bcai-reference-library-page .bcai-reference-table {
            min-width: 860px;
        }

        .bcai-reference-library-page .bcai-reference-table .bcai-reference-actions {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 6px;
        }

        .bcai-reference-library-page .bcai-reference-table .button {
            min-height: 32px;
            padding: 4px 10px;
            line-height: 1.4;
        }

        .bcai-reference-library-page .bcai-reference-archive-form {
            display: inline;
            margin: 0;
        }

        .bcai-reference-library-page .bcai-reference-status {
            display: inline-flex;
            align-items: center;
            padding: 4px 9px;
            border-radius: 999px;
            background: var(--bcai-warning-bg);
            color: var(--bcai-warning);
            font-size: 11px;
            font-weight: 700;
            text-transform: capitalize;
        }

        .bcai-reference-library-page .bcai-reference-status.is-active {
            background: var(--bcai-success-bg);
            color: var(--bcai-success);
        }

        .bcai-reference-library-page .bcai-reference-status.is-archived {
            background: #eef2f6;
            color: var(--bcai-muted);
        }

        .bcai-reference-library-page .bcai-reference-empty {
            margin: 0;
            padding: 17px;
            border: 1px dashed var(--bcai-border-strong);
            border-radius: var(--bcai-radius-sm);
            background: #f8fafc;
            color: var(--bcai-muted);
        }

        .bcai-reference-library-page .bcai-reference-initialize-form {
            margin-top: 14px;
        }

        @media screen and (max-width: 782px) {
            .bcai-reference-library-page .bcai-reference-tabs {
                display: grid;
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .bcai-reference-library-page .bcai-reference-form-grid {
                grid-template-columns: minmax(0, 1fr);
            }

            .bcai-reference-library-page .bcai-reference-field.is-wide {
                grid-column: auto;
            }

            .bcai-reference-library-page .bcai-reference-campaign-form,
            .bcai-reference-library-page .bcai-reference-campaign-form > div,
            .bcai-reference-library-page .bcai-reference-campaign-form select,
            .bcai-reference-library-page .bcai-reference-campaign-form .submit,
            .bcai-reference-library-page .bcai-reference-campaign-form .button {
                width: 100%;
                min-width: 0;
            }

            .bcai-reference-library-page .bcai-reference-upload-form {
                padding: 14px;
            }
        }
    </style>
    <?php
}
add_action('admin_head', 'bcai_global_ui_styles');

/**
 * Page-specific layouts for plugin administration screens.
 */
function bcai_page_specific_styles() {
    if (
        !bcai_is_campaign_list_screen() &&
        !bcai_is_assets_screen() &&
        !bcai_is_assessment_screen() &&
        !bcai_is_audit_screen() &&
        !bcai_is_team_screen()
    ) {
        return;
    }
    ?>
    <style>
        body[class*="bcai-"] .bcai-assets-page .bcai-campaign-select-panel {
            display: grid;
            grid-template-columns: minmax(190px, 0.8fr) minmax(0, 1.2fr);
            align-items: center;
            gap: 20px;
        }

        body[class*="bcai-"] .bcai-assets-page .bcai-campaign-select-panel .bcai-panel-heading {
            margin: 0;
            padding: 0;
            border: 0;
        }

        body[class*="bcai-"] .bcai-assets-page .bcai-campaign-selector-form,
        body[class*="bcai-"] .bcai-assets-page .bcai-campaign-select-field {
            min-width: 0;
            margin: 0;
        }

        body[class*="bcai-"] .bcai-assets-page .bcai-campaign-select-field select {
            display: block;
            box-sizing: border-box;
            width: 100%;
            min-height: 42px;
        }

        body[class*="bcai-"] .bcai-assets-page .bcai-asset-upload-panel,
        body[class*="bcai-"] .bcai-assets-page .bcai-asset-list-panel,
        body[class*="bcai-"] .bcai-assets-page .bcai-version-history-panel {
            box-sizing: border-box;
            width: 100%;
            margin: 0 0 18px;
            padding: 21px 23px;
            box-shadow: 0 5px 18px rgba(22, 50, 73, 0.045);
        }

        body[class*="bcai-"] .bcai-assets-page .bcai-asset-upload-form {
            width: 100%;
            min-width: 0;
        }

        body[class*="bcai-"] .bcai-assets-page .bcai-asset-upload-form .bcai-field {
            width: 100%;
        }

        body[class*="bcai-"] .bcai-assets-page .bcai-upload-area {
            min-height: 78px;
        }

        body[class*="bcai-"] .bcai-assets-page .bcai-asset-upload-form .bcai-form-actions {
            margin-top: 17px;
            padding-top: 15px;
            border-top: 1px solid var(--bcai-border);
        }

        body[class*="bcai-"] .bcai-assets-page .bcai-asset-upload-form .bcai-form-actions > p.submit {
            margin: 0;
            padding: 0;
        }

        body[class*="bcai-"] .bcai-assets-page .bcai-asset-upload-form .button-primary {
            min-height: 44px;
            padding: 8px 22px;
            border-radius: 7px;
            font-size: 13px;
            box-shadow: 0 3px 8px rgba(8, 127, 128, 0.18);
        }

        body[class*="bcai-"] .bcai-assets-page .bcai-table-wrapper {
            box-sizing: border-box;
            width: 100%;
            max-width: 100%;
            min-width: 0;
            overflow-x: auto;
            border: 1px solid var(--bcai-border);
            border-radius: 8px;
            overscroll-behavior-x: contain;
            -webkit-overflow-scrolling: touch;
        }

        body[class*="bcai-"] .bcai-assets-page .bcai-asset-table {
            display: table;
            width: 100%;
            min-width: 1040px;
            max-width: none;
            margin: 0;
            border: 0;
            border-collapse: separate;
            border-spacing: 0;
            background: var(--bcai-white);
            box-shadow: none;
            white-space: normal;
        }

        body[class*="bcai-"] .bcai-assets-page .bcai-asset-table thead th {
            padding: 14px 14px;
            color: var(--bcai-white);
            background: linear-gradient(90deg, var(--bcai-navy), #20465f);
            border: 0;
            border-bottom: 3px solid var(--bcai-teal);
            font-size: 10px;
            font-weight: 700;
            letter-spacing: 0.06em;
            text-transform: uppercase;
            white-space: nowrap;
        }

        body[class*="bcai-"] .bcai-assets-page .bcai-asset-table tbody td {
            padding: 11px 12px;
            color: var(--bcai-text);
            border: 0;
            border-bottom: 1px solid #e9eef2;
            font-size: 12px;
            line-height: 1.4;
            vertical-align: middle;
        }

        body[class*="bcai-"] .bcai-assets-page .bcai-asset-table.striped > tbody > tr:nth-child(odd) > td {
            background: #f7f9fb;
        }

        body[class*="bcai-"] .bcai-assets-page .bcai-asset-table tbody tr:hover > td {
            background: #edf7f6;
        }

        body[class*="bcai-"] .bcai-assets-page .bcai-asset-list-table {
            box-sizing: border-box;
            min-width: 1080px;
            table-layout: fixed;
            overflow: visible;
        }

        body[class*="bcai-"] .bcai-assets-page .bcai-asset-list-table th:nth-child(1),
        body[class*="bcai-"] .bcai-assets-page .bcai-asset-list-table td:nth-child(1) {
            width: 11%;
            text-align: center;
        }

        body[class*="bcai-"] .bcai-assets-page .bcai-asset-list-table th:nth-child(2),
        body[class*="bcai-"] .bcai-assets-page .bcai-asset-list-table td:nth-child(2) {
            width: 27%;
            text-align: left;
        }

        body[class*="bcai-"] .bcai-assets-page .bcai-asset-list-table th:nth-child(3),
        body[class*="bcai-"] .bcai-assets-page .bcai-asset-list-table td:nth-child(3) {
            width: 7%;
            text-align: center;
        }

        body[class*="bcai-"] .bcai-assets-page .bcai-asset-list-table th:nth-child(4),
        body[class*="bcai-"] .bcai-assets-page .bcai-asset-list-table td:nth-child(4) {
            width: 13%;
            text-align: left;
        }

        body[class*="bcai-"] .bcai-assets-page .bcai-asset-list-table th:nth-child(5),
        body[class*="bcai-"] .bcai-assets-page .bcai-asset-list-table td:nth-child(5) {
            width: 11%;
        }

        body[class*="bcai-"] .bcai-assets-page .bcai-asset-list-table th:nth-child(6),
        body[class*="bcai-"] .bcai-assets-page .bcai-asset-list-table td:nth-child(6) {
            width: 15%;
            white-space: nowrap;
        }

        body[class*="bcai-"] .bcai-assets-page .bcai-asset-list-table td:nth-child(6) {
            font-size: 11px;
        }

        body[class*="bcai-"] .bcai-assets-page .bcai-asset-list-table th:nth-child(7),
        body[class*="bcai-"] .bcai-assets-page .bcai-asset-list-table td:nth-child(7) {
            width: 16%;
            text-align: left;
        }

        body[class*="bcai-"] .bcai-assets-page .bcai-asset-id-value {
            display: block;
            color: var(--bcai-navy);
            font-size: 12px;
            font-weight: 700;
            font-variant-numeric: tabular-nums;
        }

        body[class*="bcai-"] .bcai-assets-page .bcai-asset-list-table .bcai-asset-id-cell {
            padding: 8px 10px;
        }

        body[class*="bcai-"] .bcai-assets-page .bcai-view-history-button {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 24px;
            margin-top: 5px;
            padding: 2px 8px;
            color: var(--bcai-navy);
            background: #fff;
            border: 1px solid var(--bcai-border-strong);
            border-radius: 5px;
            box-shadow: none;
            font-size: 10px;
            font-weight: 600;
            line-height: 1.2;
            text-decoration: none;
        }

        body[class*="bcai-"] .bcai-assets-page .bcai-view-history-button:hover {
            color: var(--bcai-teal-dark);
            background: #f0f8f7;
            border-color: #9dc9c6;
        }

        body[class*="bcai-"] .bcai-assets-page .bcai-asset-file-cell {
            overflow: hidden;
        }

        body[class*="bcai-"] .bcai-assets-page .bcai-asset-file-name {
            display: block;
            max-width: 100%;
            overflow: hidden;
            color: var(--bcai-teal-dark);
            font-size: 12px;
            font-weight: 650;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        body[class*="bcai-"] .bcai-assets-page .bcai-asset-file-name:hover {
            color: var(--bcai-navy);
            text-decoration: underline;
        }

        body[class*="bcai-"] .bcai-assets-page .bcai-asset-version-cell {
            text-align: center;
            font-variant-numeric: tabular-nums;
        }

        body[class*="bcai-"] .bcai-assets-page .bcai-version-label {
            display: inline-block;
            min-width: 28px;
            padding: 4px 7px;
            color: var(--bcai-teal-dark);
            background: #e8f5f3;
            border: 1px solid #d2e9e6;
            border-radius: 5px;
            font-size: 11px;
            font-weight: 700;
            line-height: 1.2;
        }

        body[class*="bcai-"] .bcai-assets-page .bcai-asset-uploader-cell {
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        body[class*="bcai-"] .bcai-assets-page .bcai-asset-action-form {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 7px;
            min-width: 0;
            margin: 0;
        }

        body[class*="bcai-"] .bcai-assets-page .bcai-asset-action-form input[type="file"] {
            box-sizing: border-box;
            width: 190px;
            max-width: 100%;
            min-width: 0;
            padding: 0;
            border: 0;
            background: transparent;
            font-size: 11px;
        }

        body[class*="bcai-"] .bcai-assets-page .bcai-asset-action-form .button {
            padding: 4px 8px;
            font-size: 11px;
            white-space: nowrap;
        }

        body[class*="bcai-"] .bcai-assets-page .bcai-assets-empty-state {
            box-sizing: border-box;
            width: 100%;
            padding: 30px;
            border-style: dashed;
            text-align: center;
        }

        body[class*="bcai-"] .bcai-assets-page .bcai-assets-empty-state h2 {
            margin: 0 0 6px;
        }

        body[class*="bcai-"] .bcai-assets-page .bcai-assets-empty-state p {
            margin: 0;
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-checker-workspace .bcai-app-page-header {
            align-items: flex-end;
            margin-bottom: 24px;
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-checker-workspace .bcai-checker-breadcrumbs {
            display: flex;
            align-items: center;
            gap: 8px;
            margin: 0 0 9px;
            color: var(--bcai-muted);
            font-size: 11px;
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-checker-workspace .bcai-checker-breadcrumbs [aria-current="page"] {
            color: var(--bcai-navy);
            font-weight: 600;
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-checker-workspace .bcai-app-page-header h1 {
            margin-top: 0;
            font-size: 30px;
            letter-spacing: -0.035em;
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-checker-workspace .bcai-app-page-header p {
            max-width: 640px;
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-checker-workspace .bcai-campaign-select-panel {
            grid-template-columns: minmax(210px, 0.85fr) minmax(0, 1.15fr);
            gap: 24px;
            padding: 18px 22px;
            border-radius: 11px;
            box-shadow: 0 2px 8px rgba(22, 50, 73, 0.035);
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-checker-workspace .bcai-campaign-select-panel h2 {
            color: var(--bcai-navy);
            font-size: 14px;
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-checker-workspace .bcai-campaign-select-field label {
            margin-bottom: 7px;
            color: var(--bcai-navy);
            font-size: 11px;
            font-weight: 650;
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-checker-workspace .bcai-campaign-select-field select {
            min-height: 44px;
            padding: 0 12px;
            color: var(--bcai-navy);
            background-color: #fff;
            border-color: #cbd8e0;
            border-radius: 7px;
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-checker-workspace .bcai-campaign-select-field select:focus-visible {
            outline: 3px solid rgba(8, 127, 128, 0.18);
            outline-offset: 2px;
            border-color: var(--bcai-teal);
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-checker-workspace .bcai-asset-list-panel,
        body[class*="bcai-"] .bcai-assets-page.bcai-checker-workspace .bcai-version-history-panel {
            border-radius: 11px;
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-checker-workspace .bcai-asset-list-panel .bcai-panel-heading,
        body[class*="bcai-"] .bcai-assets-page.bcai-checker-workspace .bcai-version-history-panel .bcai-panel-heading {
            margin-bottom: 16px;
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-checker-workspace .bcai-table-wrapper {
            border-radius: 9px;
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-checker-workspace .bcai-asset-list-table {
            min-width: 1080px;
            table-layout: fixed;
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-checker-workspace .bcai-asset-list-table th:nth-child(1),
        body[class*="bcai-"] .bcai-assets-page.bcai-checker-workspace .bcai-asset-list-table td:nth-child(1) {
            width: 12%;
            text-align: center;
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-checker-workspace .bcai-asset-list-table th:nth-child(2),
        body[class*="bcai-"] .bcai-assets-page.bcai-checker-workspace .bcai-asset-list-table td:nth-child(2) {
            width: 30%;
            text-align: left;
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-checker-workspace .bcai-asset-list-table th:nth-child(3),
        body[class*="bcai-"] .bcai-assets-page.bcai-checker-workspace .bcai-asset-list-table td:nth-child(3) {
            width: 8%;
            text-align: center;
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-checker-workspace .bcai-asset-list-table th:nth-child(4),
        body[class*="bcai-"] .bcai-assets-page.bcai-checker-workspace .bcai-asset-list-table td:nth-child(4) {
            width: 14%;
            text-align: left;
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-checker-workspace .bcai-asset-list-table th:nth-child(5),
        body[class*="bcai-"] .bcai-assets-page.bcai-checker-workspace .bcai-asset-list-table td:nth-child(5) {
            width: 12%;
            text-align: center;
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-checker-workspace .bcai-asset-list-table th:nth-child(6),
        body[class*="bcai-"] .bcai-assets-page.bcai-checker-workspace .bcai-asset-list-table td:nth-child(6) {
            width: 15%;
            text-align: left;
            white-space: nowrap;
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-checker-workspace .bcai-asset-list-table td:nth-child(6) {
            color: var(--bcai-muted);
            font-size: 11px;
            font-variant-numeric: tabular-nums;
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-checker-workspace .bcai-asset-list-table th:nth-child(7),
        body[class*="bcai-"] .bcai-assets-page.bcai-checker-workspace .bcai-asset-list-table td:nth-child(7) {
            width: 9%;
            text-align: center;
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-checker-workspace .bcai-asset-list-table tbody td {
            padding: 14px 12px;
            line-height: 1.45;
            vertical-align: middle;
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-checker-workspace .bcai-asset-list-table tbody tr:last-child td {
            border-bottom: 0;
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-checker-workspace .bcai-asset-id-value {
            line-height: 1.35;
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-checker-workspace .bcai-view-history-button {
            display: flex;
            width: fit-content;
            max-width: 100%;
            min-height: 29px;
            margin: 7px auto 0;
            padding: 4px 9px;
            color: var(--bcai-teal-dark);
            background: #f1f8f7;
            border-color: #c9e2df;
            border-radius: 6px;
            font-size: 10px;
            font-weight: 650;
            white-space: nowrap;
            transition: background-color 0.15s ease, border-color 0.15s ease,
                color 0.15s ease;
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-checker-workspace .bcai-view-history-button:hover {
            color: var(--bcai-teal-dark);
            background: #e5f3f1;
            border-color: #a9cfca;
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-checker-workspace .bcai-view-history-button:focus-visible {
            outline: 3px solid rgba(8, 127, 128, 0.2);
            outline-offset: 2px;
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-checker-workspace .bcai-asset-file-cell {
            min-width: 0;
            overflow: hidden;
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-checker-workspace .bcai-asset-file-name {
            box-sizing: border-box;
            width: 100%;
            min-width: 0;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-checker-workspace .bcai-asset-uploader-cell {
            min-width: 0;
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-checker-workspace .bcai-status {
            display: inline-flex;
            align-items: center;
            min-height: 24px;
            padding: 4px 9px;
            font-size: 10px;
            white-space: nowrap;
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-checker-workspace .bcai-checker-no-action {
            color: #9aa8b2;
            font-size: 16px;
            line-height: 1;
        }

        @media screen and (max-width: 782px) {
            body[class*="bcai-"] .bcai-assets-page.bcai-checker-workspace .bcai-campaign-select-panel {
                grid-template-columns: minmax(0, 1fr);
                gap: 14px;
            }

            body[class*="bcai-"] .bcai-assets-page.bcai-checker-workspace .bcai-app-page-header {
                align-items: flex-start;
            }
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace .bcai-app-page-header {
            align-items: flex-end;
            margin-bottom: 24px;
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace #bcai-select-campaign,
        body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace #bcai-upload-new-asset {
            scroll-margin-top: 26px;
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace .bcai-maker-breadcrumbs {
            display: flex;
            align-items: center;
            gap: 8px;
            margin: 0 0 9px;
            color: var(--bcai-muted);
            font-size: 11px;
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace .bcai-maker-breadcrumbs [aria-current="page"] {
            color: var(--bcai-navy);
            font-weight: 600;
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace .bcai-app-page-header h1 {
            margin-top: 0;
            font-size: 30px;
            letter-spacing: -0.035em;
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace .bcai-app-page-header p {
            max-width: 620px;
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace .bcai-maker-header-actions {
            flex: 0 0 auto;
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace .bcai-maker-header-actions .button {
            min-height: 42px;
            padding: 0 17px;
            border-radius: 8px;
            box-shadow: 0 3px 8px rgba(8, 127, 128, 0.16);
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace .bcai-campaign-select-panel {
            padding: 18px 22px;
            border-radius: 11px;
            box-shadow: 0 2px 8px rgba(22, 50, 73, 0.035);
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace .bcai-campaign-select-field label {
            margin-bottom: 7px;
            color: var(--bcai-navy);
            font-size: 11px;
            font-weight: 650;
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace .bcai-campaign-select-field select {
            min-height: 44px;
            padding: 0 12px;
            border-color: #cbd8e0;
            border-radius: 7px;
            color: var(--bcai-navy);
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace .bcai-campaign-select-panel h2 {
            font-size: 14px;
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace .bcai-asset-upload-panel {
            border-color: #cfe3e1;
            box-shadow: 0 4px 14px rgba(8, 127, 128, 0.055);
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace .bcai-asset-upload-panel .bcai-panel-heading {
            margin-bottom: 16px;
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace .bcai-asset-upload-panel h2 {
            font-size: 16px;
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace .bcai-upload-area {
            min-height: 118px;
            padding: 20px 22px;
            background: #f7fbfa;
            border-color: #a9ceca;
            border-radius: 11px;
            cursor: pointer;
            transition: background-color 0.16s ease, border-color 0.16s ease,
                box-shadow 0.16s ease, transform 0.16s ease;
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace .bcai-upload-area input[type="file"] {
            box-sizing: border-box;
            width: 100%;
            max-width: 100%;
            min-width: 0;
            padding: 8px;
            color: var(--bcai-muted);
            background: #fff;
            border: 1px solid #d5e0e6;
            border-radius: 8px;
            font-size: 12px;
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace .bcai-upload-area input[type="file"]:focus-visible {
            outline: 3px solid rgba(8, 127, 128, 0.2);
            outline-offset: 2px;
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace .bcai-upload-area:hover,
        body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace .bcai-upload-area:focus-within,
        body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace .bcai-upload-area.is-dragover {
            background: #eff8f7;
            border-color: var(--bcai-teal);
            box-shadow: 0 0 0 3px rgba(8, 127, 128, 0.09);
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace .bcai-upload-area.is-dragover {
            transform: translateY(-1px);
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace .bcai-maker-upload-prompt {
            margin-bottom: 3px;
            color: var(--bcai-navy);
            font-size: 13px;
            font-weight: 650;
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace .bcai-maker-upload-formats {
            color: var(--bcai-muted);
            font-size: 11px;
            line-height: 1.45;
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace .bcai-upload-area input[type="file"]::file-selector-button {
            margin-right: 10px;
            padding: 7px 12px;
            color: var(--bcai-teal-dark);
            background: #fff;
            border: 1px solid #b7d5d2;
            border-radius: 6px;
            font: inherit;
            font-size: 11px;
            font-weight: 650;
            cursor: pointer;
            transition: background-color 0.15s ease, border-color 0.15s ease,
                color 0.15s ease;
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace .bcai-upload-area input[type="file"]::file-selector-button:hover {
            color: var(--bcai-teal-dark);
            background: #eaf6f4;
            border-color: #84bbb6;
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace .bcai-asset-list-table th:nth-child(1),
        body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace .bcai-asset-list-table td:nth-child(1) {
            text-align: center;
            vertical-align: middle;
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace .bcai-asset-list-table .bcai-asset-id-value {
            line-height: 1.35;
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace .bcai-view-history-button {
            display: flex;
            width: fit-content;
            max-width: 100%;
            min-width: 106px;
            margin: 7px auto 0;
            white-space: nowrap;
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace .bcai-view-history-button:focus-visible {
            outline: 3px solid rgba(8, 127, 128, 0.2);
            outline-offset: 2px;
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace .bcai-asset-file-cell {
            min-width: 0;
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace .bcai-asset-file-name {
            box-sizing: border-box;
            width: 100%;
            min-width: 0;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace .bcai-asset-upload-form .button-primary {
            min-height: 45px;
            padding-right: 23px;
            padding-left: 23px;
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace .bcai-asset-list-panel,
        body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace .bcai-version-history-panel {
            border-radius: 11px;
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace .bcai-asset-list-panel .bcai-panel-heading,
        body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace .bcai-version-history-panel .bcai-panel-heading {
            margin-bottom: 16px;
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace .bcai-asset-list-table {
            min-width: 1000px;
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace .bcai-asset-list-table th:nth-child(4),
        body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace .bcai-asset-list-table td:nth-child(4) {
            display: none;
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace .bcai-asset-list-table th:nth-child(1),
        body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace .bcai-asset-list-table td:nth-child(1) {
            width: 15%;
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace .bcai-asset-list-table th:nth-child(2),
        body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace .bcai-asset-list-table td:nth-child(2) {
            width: 33%;
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace .bcai-asset-list-table th:nth-child(3),
        body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace .bcai-asset-list-table td:nth-child(3) {
            width: 8%;
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace .bcai-asset-list-table th:nth-child(5),
        body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace .bcai-asset-list-table td:nth-child(5) {
            width: 12%;
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace .bcai-asset-list-table th:nth-child(6),
        body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace .bcai-asset-list-table td:nth-child(6) {
            width: 16%;
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace .bcai-asset-list-table th:nth-child(7),
        body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace .bcai-asset-list-table td:nth-child(7) {
            width: 16%;
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace .bcai-view-history-button {
            min-height: 28px;
            margin-top: 8px;
            padding: 4px 8px;
            color: var(--bcai-teal-dark);
            background: #f1f8f7;
            border-color: #c9e2df;
            font-size: 10px;
            font-weight: 650;
            transition: background-color 0.15s ease, border-color 0.15s ease,
                color 0.15s ease;
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace .bcai-view-history-button:hover {
            color: var(--bcai-teal-dark);
            background: #e5f3f1;
            border-color: #a9cfca;
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace .bcai-asset-list-table tbody td {
            padding: 15px 12px;
            line-height: 1.45;
            vertical-align: middle;
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace .bcai-asset-list-table tbody tr:last-child td {
            border-bottom: 0;
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace .bcai-asset-list-table td:nth-child(6) {
            color: var(--bcai-muted);
            font-size: 11px;
            font-variant-numeric: tabular-nums;
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace .bcai-asset-list-table td.bcai-asset-action-cell {
            text-align: left;
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace .bcai-asset-action-form {
            width: 100%;
            align-items: stretch;
            flex-direction: column;
            gap: 8px;
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace .bcai-version-file-picker {
            position: relative;
            display: flex;
            align-items: center;
            gap: 8px;
            box-sizing: border-box;
            width: 100%;
            min-width: 0;
            min-height: 40px;
            margin: 0;
            padding: 5px 7px;
            overflow: hidden;
            color: var(--bcai-muted);
            background: #fff;
            border: 1px solid #d5e0e6;
            border-radius: 7px;
            cursor: pointer;
            transition: background-color 0.15s ease, border-color 0.15s ease,
                box-shadow 0.15s ease;
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace .bcai-version-file-picker:hover,
        body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace .bcai-version-file-picker:focus-within {
            background: #f7fbfa;
            border-color: #84bbb6;
            box-shadow: 0 0 0 3px rgba(8, 127, 128, 0.08);
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace .bcai-version-file-picker-button {
            display: inline-flex;
            flex: 0 0 auto;
            align-items: center;
            min-height: 28px;
            padding: 0 8px;
            color: var(--bcai-teal-dark);
            background: #f1f8f7;
            border: 1px solid #c9e2df;
            border-radius: 5px;
            font-size: 10px;
            font-weight: 650;
            white-space: nowrap;
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace .bcai-version-file-name {
            flex: 1 1 auto;
            min-width: 0;
            overflow: hidden;
            color: var(--bcai-muted);
            font-size: 10px;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace .bcai-version-file-input {
            position: absolute;
            top: 0;
            right: 0;
            bottom: 0;
            left: 0;
            z-index: 2;
            width: 100%;
            height: 100%;
            opacity: 0;
            cursor: pointer;
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace .bcai-asset-action-form .button {
            box-sizing: border-box;
            width: 100%;
            min-height: 34px;
            padding: 6px 9px;
            border-radius: 7px;
            font-size: 11px;
            font-weight: 650;
            text-align: center;
            transition: background-color 0.15s ease, border-color 0.15s ease,
                box-shadow 0.15s ease;
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace .bcai-asset-action-form .button-primary:hover {
            box-shadow: 0 2px 6px rgba(8, 127, 128, 0.16);
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace .bcai-asset-list-table tbody tr:hover > td {
            background: #f0f8f7;
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace .bcai-status {
            min-height: 25px;
            padding: 3px 9px;
            border-radius: 999px;
            font-size: 10px;
            font-weight: 650;
            white-space: nowrap;
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace .bcai-status[data-status="submitted"] {
            color: #086c6d;
            background: #e9f5f4;
            border-color: #c9e6e3;
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace .bcai-maker-assets-empty {
            display: flex;
            align-items: center;
            flex-direction: column;
            gap: 9px;
            padding: 38px 20px;
            color: var(--bcai-muted);
            background: #fbfcfd;
            border: 1px dashed #cbd8e0;
            border-radius: 10px;
            text-align: center;
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace .bcai-maker-assets-empty > .dashicons {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 42px;
            height: 42px;
            color: var(--bcai-teal);
            background: #e9f5f4;
            border-radius: 12px;
            font-size: 20px;
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace .bcai-maker-assets-empty strong {
            color: var(--bcai-navy);
            font-size: 13px;
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace .bcai-maker-assets-empty > span:not(.dashicons) {
            max-width: 420px;
            font-size: 11px;
            line-height: 1.5;
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace .bcai-assets-empty-state {
            padding: 38px 24px;
            border-radius: 11px;
            background: #fbfcfd;
        }

        body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace .bcai-assets-empty-state h2 {
            font-size: 16px;
        }

        @media (max-width: 782px) {
            body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace .bcai-app-page-header {
                align-items: flex-start;
                flex-direction: column;
                gap: 14px;
            }

            body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace .bcai-maker-header-actions,
            body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace .bcai-maker-header-actions .button {
                width: 100%;
            }

            body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace .bcai-campaign-select-panel {
                grid-template-columns: minmax(0, 1fr);
                gap: 12px;
                padding: 17px;
            }

            body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace .bcai-upload-area {
                min-height: 108px;
            }
        }

        @media (max-width: 480px) {
            body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace .bcai-app-page-header h1 {
                font-size: 25px;
            }

            body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace .bcai-campaign-select-panel,
            body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace .bcai-asset-upload-panel,
            body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace .bcai-asset-list-panel,
            body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace .bcai-version-history-panel {
                padding: 15px;
            }

            body[class*="bcai-"] .bcai-assets-page.bcai-maker-workspace .bcai-upload-area {
                grid-template-columns: 30px minmax(0, 1fr);
                column-gap: 9px;
                padding: 12px;
            }
        }

        body[class*="bcai-"] .bcai-assessment-page .notice {
            margin: 0 0 14px;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-app-page-header {
            align-items: flex-end;
            margin-bottom: 27px;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-header-copy {
            min-width: 0;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-breadcrumbs {
            display: flex;
            align-items: center;
            gap: 8px;
            margin: 0 0 9px;
            color: var(--bcai-muted);
            font-size: 11px;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-breadcrumbs [aria-current="page"] {
            color: var(--bcai-navy);
            font-weight: 650;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-filter-panel,
        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-assets-panel,
        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-detail-panel {
            box-sizing: border-box;
            width: 100%;
            margin: 0 0 18px;
            padding: 21px 23px;
            border-radius: 11px;
            box-shadow: 0 5px 18px rgba(22, 50, 73, 0.045);
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-filter-panel .bcai-panel-heading {
            margin: 0 0 14px;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-filter-form {
            display: grid;
            grid-template-columns: minmax(0, 1fr) auto;
            align-items: end;
            gap: 14px;
            margin: 0;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-filter-form .bcai-field {
            min-width: 0;
            margin: 0;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-filter-form label {
            display: block;
            margin-bottom: 6px;
            color: var(--bcai-navy);
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-filter-form select {
            display: block;
            box-sizing: border-box;
            width: 100%;
            min-height: 42px;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-filter-form .bcai-form-actions,
        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-filter-form p.submit {
            margin: 0;
            padding: 0;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-filter-form .button {
            min-height: 42px;
            white-space: nowrap;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-empty-state,
        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-empty-message {
            color: var(--bcai-muted);
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-assets-panel .bcai-panel-heading,
        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-detail-panel > .bcai-panel-heading {
            margin-bottom: 16px;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-table-wrapper {
            box-sizing: border-box;
            width: 100%;
            max-width: 100%;
            min-width: 0;
            overflow-x: auto;
            border: 1px solid var(--bcai-border);
            border-radius: 8px;
            overscroll-behavior-x: contain;
            -webkit-overflow-scrolling: touch;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-assets-table,
        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-results-table {
            display: table;
            width: 100%;
            max-width: none;
            margin: 0;
            border: 0;
            border-collapse: separate;
            border-spacing: 0;
            overflow: visible;
            background: var(--bcai-white);
            box-shadow: none;
            table-layout: fixed;
            white-space: normal;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-assets-table {
            min-width: 800px;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-results-table {
            min-width: 1420px;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-assets-table th,
        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-results-table th {
            padding: 13px 14px;
            color: var(--bcai-white);
            background: linear-gradient(90deg, var(--bcai-navy), #20465f);
            border: 0;
            border-bottom: 3px solid var(--bcai-teal);
            font-size: 10px;
            font-weight: 700;
            letter-spacing: 0.06em;
            text-align: left;
            text-transform: uppercase;
            white-space: nowrap;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-assets-table td,
        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-results-table td {
            padding: 12px 14px;
            color: var(--bcai-text);
            border: 0;
            border-bottom: 1px solid #e9eef2;
            font-size: 12px;
            line-height: 1.45;
            vertical-align: middle;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-assets-table.striped > tbody > tr:nth-child(odd) > td,
        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-results-table.striped > tbody > tr:nth-child(odd) > td {
            background: #f7f9fb;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-assets-table tbody tr:hover > td,
        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-results-table tbody tr:hover > td {
            background: #edf7f6;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-assets-table tbody tr.is-selected > td,
        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-assets-table tbody tr.is-selected:hover > td {
            background: #e8f4f2;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-assets-table tbody tr.is-selected > td:first-child {
            box-shadow: inset 3px 0 var(--bcai-teal);
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-assets-table th:nth-child(1),
        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-assets-table td:nth-child(1) {
            width: 10%;
            font-variant-numeric: tabular-nums;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-assets-table th:nth-child(2),
        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-assets-table td:nth-child(2) {
            width: 40%;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-asset-name-cell {
            min-width: 0;
            overflow: hidden;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-asset-name {
            display: block;
            max-width: 100%;
            overflow: hidden;
            color: var(--bcai-navy);
            font-weight: 600;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-assets-table th:nth-child(3),
        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-assets-table td:nth-child(3) {
            width: 12%;
            white-space: nowrap;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-assets-table th:nth-child(4),
        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-assets-table td:nth-child(4) {
            width: 18%;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-assets-table th:nth-child(5),
        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-assets-table td:nth-child(5) {
            width: 20%;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-assets-table.bcai-assessment-review-queue-table {
            min-width: 1100px;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-review-queue-table th:nth-child(1),
        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-review-queue-table td:nth-child(1) {
            width: 8%;
            text-align: center;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-review-queue-table th:nth-child(2),
        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-review-queue-table td:nth-child(2) {
            width: 23%;
            text-align: left;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-review-queue-table th:nth-child(3),
        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-review-queue-table td:nth-child(3) {
            width: 18%;
            text-align: left;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-review-queue-table th:nth-child(4),
        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-review-queue-table td:nth-child(4) {
            width: 8%;
            text-align: center;
            white-space: nowrap;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-review-queue-table th:nth-child(5),
        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-review-queue-table td:nth-child(5) {
            width: 17%;
            white-space: nowrap;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-review-queue-table th:nth-child(6),
        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-review-queue-table td:nth-child(6) {
            width: 11%;
            text-align: center;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-review-queue-table th:nth-child(7),
        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-review-queue-table td:nth-child(7) {
            width: 15%;
            text-align: center;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-review-queue-campaign-name {
            display: block;
            overflow: hidden;
            color: var(--bcai-navy);
            font-weight: 600;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-review-queue-submitted-at {
            color: var(--bcai-muted);
            font-size: 11px;
            font-variant-numeric: tabular-nums;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-assets-table .button {
            min-height: 32px;
            padding: 5px 10px;
            font-size: 11px;
            white-space: nowrap;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-assets-table .button.bcai-assessment-view-button {
            min-height: 35px;
            padding: 6px 12px;
            border-radius: 7px;
            font-size: 12px;
            font-weight: 650;
            white-space: nowrap;
            transition: background-color 0.15s ease, border-color 0.15s ease,
                box-shadow 0.15s ease, transform 0.15s ease;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-assets-table .button.bcai-assessment-view-button:hover {
            box-shadow: 0 3px 8px rgba(8, 127, 128, 0.18);
            transform: translateY(-1px);
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-assets-table .button.bcai-assessment-view-button:focus-visible {
            outline: 3px solid rgba(8, 127, 128, 0.2);
            outline-offset: 2px;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-summary-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 12px;
            margin: 0 0 20px;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-summary-item {
            display: flex;
            flex-direction: column;
            align-items: flex-start;
            gap: 7px;
            min-width: 0;
            padding: 14px;
            background: #f6f9fb;
            border: 1px solid var(--bcai-border);
            border-radius: 8px;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-summary-item > span:first-child {
            color: var(--bcai-muted);
            font-size: 10px;
            font-weight: 700;
            letter-spacing: 0.06em;
            text-transform: uppercase;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-summary-item strong {
            max-width: 100%;
            color: var(--bcai-navy);
            font-size: 13px;
            overflow-wrap: anywhere;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-summary-file-name {
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-subpanel {
            margin-top: 16px;
            padding: 18px;
            background: #fbfcfd;
            border: 1px solid var(--bcai-border);
            border-radius: 10px;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-preview-layout {
            display: grid;
            grid-template-columns: minmax(260px, 0.78fr) minmax(0, 1.22fr);
            align-items: start;
            gap: 16px;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-workflow-column {
            min-width: 0;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-workflow-column > .bcai-assessment-subpanel {
            margin-top: 0;
            margin-bottom: 16px;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-artwork-preview-panel {
            min-width: 0;
            margin-top: 0;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-artwork-preview-frame {
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 260px;
            max-height: 70vh;
            overflow: auto;
            background: #eef2f5;
            border: 1px solid var(--bcai-border);
            border-radius: 8px;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-artwork-preview-frame img {
            display: block;
            width: 100%;
            max-height: 70vh;
            object-fit: contain;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-artwork-preview-pdf {
            display: block;
            width: 100%;
            height: min(72vh, 900px);
            min-height: 420px;
            background: #eef2f5;
            border: 1px solid var(--bcai-border);
            border-radius: 8px;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-section-heading {
            margin: 0 0 14px;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-section-heading h3 {
            margin: 0;
            color: var(--bcai-navy);
            font-size: 15px;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-scoring-job-facts {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 10px;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-scoring-job-facts p {
            display: flex;
            flex-direction: column;
            gap: 6px;
            min-width: 0;
            margin: 0;
            padding: 12px;
            background: var(--bcai-white);
            border: 1px solid #e7edf1;
            border-radius: 7px;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-scoring-job-facts p > span:first-child {
            color: var(--bcai-muted);
            font-size: 10px;
            font-weight: 650;
            text-transform: uppercase;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-scoring-job-facts strong {
            color: var(--bcai-navy);
            font-size: 12px;
            overflow-wrap: anywhere;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-scoring-job-facts .bcai-scoring-job-error {
            grid-column: 1 / -1;
            background: #fff8e6;
            border-color: #f2d89b;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-run-form {
            margin: 14px 0 0;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-run-form p.submit {
            margin: 0;
            padding: 0;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-results-table th:nth-child(1),
        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-results-table td:nth-child(1) {
            width: 10%;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-results-table th:nth-child(2),
        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-results-table td:nth-child(2) {
            width: 7%;
            text-align: center;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-results-table th:nth-child(3),
        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-results-table td:nth-child(3) {
            width: 12%;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-results-table th:nth-child(4),
        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-results-table td:nth-child(4) {
            width: 13%;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-results-table th:nth-child(5),
        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-results-table td:nth-child(5) {
            width: 20%;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-results-table th:nth-child(6),
        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-results-table td:nth-child(6) {
            width: 18%;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-results-table th:nth-child(7),
        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-results-table td:nth-child(7) {
            width: 20%;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-evidence-cell {
            white-space: normal;
            overflow-wrap: anywhere;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-current-override-cell small {
            display: block;
            margin-top: 6px;
            color: var(--bcai-muted);
            line-height: 1.4;
            overflow-wrap: anywhere;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-override-form {
            display: grid;
            min-width: 210px;
            gap: 7px;
            margin: 0;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-override-form select,
        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-override-form textarea {
            box-sizing: border-box;
            width: 100%;
            min-height: 36px;
            padding: 7px 9px;
            border: 1px solid var(--bcai-border);
            border-radius: 6px;
            color: var(--bcai-text);
            background: var(--bcai-white);
            font: inherit;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-override-form textarea {
            min-height: 58px;
            resize: vertical;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-override-form select:focus,
        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-override-form textarea:focus {
            border-color: var(--bcai-teal);
            outline: 2px solid rgba(8, 127, 128, 0.18);
            outline-offset: 1px;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-override-form .button {
            justify-self: start;
            min-height: 34px;
            padding: 5px 11px;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-override-unavailable {
            color: var(--bcai-muted);
            font-size: 11px;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-check-type {
            display: inline-block;
            min-width: 28px;
            padding: 4px 8px;
            color: var(--bcai-navy);
            background: #edf3f7;
            border: 1px solid #d5e0e8;
            border-radius: 5px;
            font-size: 11px;
            font-weight: 700;
            text-align: center;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-score-value {
            color: var(--bcai-navy);
            font-size: 13px;
            font-weight: 700;
            font-variant-numeric: tabular-nums;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-result-badge {
            display: inline-flex;
            align-items: center;
            min-height: 24px;
            padding: 3px 9px;
            color: var(--bcai-teal-dark);
            background: #e8f5f3;
            border: 1px solid #d2e9e6;
            border-radius: 999px;
            font-size: 10px;
            font-weight: 700;
            white-space: nowrap;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-result-badge[data-result="pass"] {
            color: var(--bcai-success);
            background: var(--bcai-success-bg);
            border-color: #abefc6;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-result-badge[data-result="human-review"] {
            color: var(--bcai-warning);
            background: var(--bcai-warning-bg);
            border-color: #f2d89b;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-result-badge[data-result="fail"] {
            color: var(--bcai-danger);
            background: var(--bcai-danger-bg);
            border-color: #fecdca;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-result-badge[data-result="unverified"] {
            color: #475467;
            background: #f2f4f7;
            border-color: #d0d5dd;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-action-panel {
            margin-top: 16px;
            padding: 18px;
            border: 1px solid var(--bcai-border);
            border-left: 4px solid var(--bcai-teal);
            border-radius: 9px;
            background: var(--bcai-white);
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-admin-release-panel {
            background: #f3faf8;
            border-color: #cfe7e2;
            border-left-color: var(--bcai-teal);
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-checker-decision-panel {
            background: #f8fafc;
            border-left-color: var(--bcai-navy);
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-action-panel > p {
            margin: 0 0 14px;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-action-form,
        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-reject-form {
            margin: 0;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-reject-form {
            margin-top: 14px;
            padding-top: 14px;
            border-top: 1px solid var(--bcai-border);
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-reject-form > p {
            margin: 0 0 6px;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-reject-form textarea {
            box-sizing: border-box;
            width: 100%;
            max-width: 720px;
            min-height: 96px;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-reject-action {
            margin-top: 10px;
        }

        body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-pending-note {
            margin: 16px 0 0;
            padding: 12px 14px;
            color: var(--bcai-info);
            background: var(--bcai-info-bg);
            border: 1px solid #b2ddff;
            border-radius: 7px;
        }

        @media (max-width: 782px) {
            body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-filter-panel,
            body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-assets-panel,
            body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-detail-panel {
                padding: 16px;
            }

            body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-filter-form {
                grid-template-columns: minmax(0, 1fr);
            }

            body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-summary-grid {
                grid-template-columns: minmax(0, 1fr);
            }

            body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-preview-layout {
                grid-template-columns: minmax(0, 1fr);
            }

            body[class*="bcai-"] .bcai-assessment-page .bcai-scoring-job-facts {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-subpanel,
            body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-action-panel {
                padding: 15px;
            }
        }

        @media (max-width: 480px) {
            body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-filter-form .button {
                width: 100%;
            }

            body[class*="bcai-"] .bcai-assessment-page .bcai-scoring-job-facts {
                grid-template-columns: minmax(0, 1fr);
            }

            body[class*="bcai-"] .bcai-assessment-page .bcai-scoring-job-facts .bcai-scoring-job-error {
                grid-column: auto;
            }

            body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-run-form .button,
            body[class*="bcai-"] .bcai-assessment-page .bcai-assessment-action-form .button {
                width: 100%;
            }
        }

        body[class*="bcai-"] .bcai-campaign-page {
            box-sizing: border-box;
            width: 100%;
            min-width: 0;
            max-width: 1440px;
            margin-top: 12px;
            color: var(--bcai-text);
        }

        body[class*="bcai-"] .bcai-campaign-page .bcai-page-heading {
            margin: 0 0 25px;
            padding: 0 0 22px;
            border-left: 0;
            border-bottom: 1px solid var(--bcai-border);
        }

        body[class*="bcai-"] .bcai-campaign-page .bcai-eyebrow {
            display: block;
            color: var(--bcai-teal);
            font-size: 10px;
            font-weight: 700;
            letter-spacing: 1.2px;
            line-height: 1.3;
        }

        body[class*="bcai-"] .bcai-campaign-page .notice {
            margin: 0 0 14px;
        }

        body[class*="bcai-"] .bcai-campaign-page .bcai-panel {
            box-sizing: border-box;
            width: 100%;
            margin: 0 0 18px;
            padding: 21px 23px;
            box-shadow: 0 5px 18px rgba(22, 50, 73, 0.045);
        }

        body[class*="bcai-"] .bcai-campaign-page .bcai-panel-heading {
            gap: 12px;
            margin-bottom: 14px;
            padding-bottom: 11px;
        }

        body[class*="bcai-"] .bcai-campaign-page .bcai-panel-heading > div {
            min-width: 0;
        }

        body[class*="bcai-"] .bcai-campaign-page .bcai-section-number {
            padding: 5px 9px;
            color: var(--bcai-teal);
            background: #e8f5f3;
            border: 1px solid #d2e9e6;
            border-radius: 6px;
            font-size: 11px;
            font-weight: 700;
            line-height: 1.2;
            white-space: nowrap;
        }

        body[class*="bcai-"] .bcai-campaign-page .bcai-form-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            align-items: start;
            width: 100%;
            min-width: 0;
            box-sizing: border-box;
            gap: 15px 18px;
        }

        body[class*="bcai-"] .bcai-campaign-page .bcai-campaign-form {
            width: 100%;
            min-width: 0;
        }

        body[class*="bcai-"] .bcai-campaign-page .bcai-field {
            min-width: 0;
        }

        body[class*="bcai-"] .bcai-campaign-page .bcai-field-full {
            grid-column: 1 / -1;
        }

        body[class*="bcai-"] .bcai-campaign-page .bcai-field label {
            display: block;
            margin-bottom: 6px;
            color: var(--bcai-navy);
            font-size: 12px;
        }

        body[class*="bcai-"] .bcai-campaign-page .bcai-field label span {
            color: #c94f4a;
        }

        body[class*="bcai-"] .bcai-campaign-page .bcai-field input[type="text"],
        body[class*="bcai-"] .bcai-campaign-page .bcai-field input[type="datetime-local"],
        body[class*="bcai-"] .bcai-campaign-page .bcai-field select,
        body[class*="bcai-"] .bcai-campaign-page .bcai-field textarea {
            box-sizing: border-box;
            display: block;
            width: 100%;
            min-width: 0;
            max-width: none;
            min-height: 42px;
            border-radius: 7px;
            font-size: 13px;
        }

        body[class*="bcai-"] .bcai-campaign-page .bcai-field textarea {
            min-height: 88px;
            resize: vertical;
        }

        body[class*="bcai-"] .bcai-upload-area {
            display: grid;
            grid-template-columns: 36px minmax(0, 1fr);
            grid-template-rows: auto auto auto;
            align-items: center;
            box-sizing: border-box;
            width: 100%;
            min-width: 0;
            column-gap: 12px;
            padding: 17px 18px;
            background: linear-gradient(110deg, #eff8f7 0%, #fbfdfd 76%);
            border: 1px dashed #83b9b6;
            border-radius: 10px;
            transition: background-color 0.15s ease, border-color 0.15s ease,
                box-shadow 0.15s ease;
        }

        body[class*="bcai-"] .bcai-upload-area::before {
            content: "\2191";
            grid-column: 1;
            grid-row: 1 / 4;
            display: flex;
            align-items: center;
            justify-content: center;
            width: 34px;
            height: 34px;
            color: var(--bcai-teal);
            background: var(--bcai-white);
            border: 1px solid #d1e4e3;
            border-radius: 8px;
            font-size: 20px;
            font-weight: 700;
            line-height: 1;
        }

        body[class*="bcai-"] .bcai-upload-area:hover,
        body[class*="bcai-"] .bcai-upload-area:focus-within {
            background: #edf7f6;
            border-color: var(--bcai-teal);
        }

        body[class*="bcai-"] .bcai-upload-area:focus-within {
            box-shadow: 0 0 0 3px rgba(8, 127, 128, 0.1);
        }

        body[class*="bcai-"] .bcai-upload-area p {
            grid-column: 2;
            grid-row: 1;
            margin: 0 0 2px;
            color: var(--bcai-navy);
            font-size: 13px;
            font-weight: 650;
            line-height: 1.3;
        }

        body[class*="bcai-"] .bcai-upload-area small {
            grid-column: 2;
            grid-row: 2;
            color: var(--bcai-muted);
            font-size: 11px;
            line-height: 1.3;
        }

        body[class*="bcai-"] .bcai-upload-area input[type="file"] {
            grid-column: 2;
            grid-row: 3;
            display: block;
            box-sizing: border-box;
            width: 100%;
            min-width: 0;
            max-width: 100%;
            margin: 8px 0 0;
            padding: 0;
            color: #43586a;
            background: transparent;
            border: 0;
            font-size: 12px;
        }

        body[class*="bcai-"] .bcai-upload-area input[type="file"]::file-selector-button {
            margin-right: 9px;
            padding: 6px 10px;
            color: var(--bcai-teal);
            background: var(--bcai-white);
            border: 1px solid #bdd8d6;
            border-radius: 5px;
            font: inherit;
            font-weight: 650;
            cursor: pointer;
        }

        body[class*="bcai-"] .bcai-campaign-page .bcai-form-actions {
            margin-top: 17px;
            padding-top: 15px;
            border-top: 1px solid var(--bcai-border);
        }

        body[class*="bcai-"] .bcai-campaign-page .bcai-form-actions > p.submit {
            margin: 0;
            padding: 0;
        }

        body[class*="bcai-"] .bcai-campaign-page .bcai-form-actions .button-primary {
            min-height: 44px;
            padding: 8px 24px;
            border-radius: 7px;
            font-size: 13px;
            box-shadow: 0 3px 8px rgba(8, 127, 128, 0.18);
        }

        body[class*="bcai-"] .bcai-campaign-page .bcai-count {
            padding: 5px 10px;
            color: var(--bcai-teal);
            background: #e8f5f3;
            border: 1px solid #d2e9e6;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 700;
            white-space: nowrap;
        }

        body[class*="bcai-"] .bcai-campaign-page .bcai-table-wrapper {
            box-sizing: border-box;
            width: 100%;
            max-width: 100%;
            min-width: 0;
            overflow-x: auto;
            border: 1px solid var(--bcai-border);
            border-radius: 8px;
            overscroll-behavior-x: contain;
            -webkit-overflow-scrolling: touch;
        }

        body[class*="bcai-"] .bcai-campaign-page .bcai-campaign-table {
            display: table;
            width: 100%;
            min-width: 680px;
            max-width: 100%;
            margin: 0;
            border: 0;
            border-collapse: separate;
            border-spacing: 0;
            background: var(--bcai-white);
            box-shadow: none;
            table-layout: auto;
            white-space: normal;
        }

        body[class*="bcai-"] .bcai-campaign-page .bcai-campaign-table thead th {
            padding: 13px 15px;
            color: var(--bcai-white);
            background: var(--bcai-navy);
            border: 0;
            border-bottom: 2px solid var(--bcai-teal);
            font-size: 10px;
            font-weight: 700;
            letter-spacing: 0.06em;
            text-transform: uppercase;
            white-space: nowrap;
        }

        body[class*="bcai-"] .bcai-campaign-page .bcai-campaign-table tbody td {
            padding: 14px 15px;
            color: #435568;
            background: var(--bcai-white);
            border: 0;
            border-bottom: 1px solid #e9eef2;
            font-size: 12px;
            line-height: 1.4;
            vertical-align: middle;
        }

        body[class*="bcai-"] .bcai-campaign-page .bcai-campaign-table.striped > tbody > tr:nth-child(odd) > td {
            background: #f6f9fb;
        }

        body[class*="bcai-"] .bcai-campaign-page .bcai-campaign-table tbody tr:last-child td {
            border-bottom: 0;
        }

        body[class*="bcai-"] .bcai-campaign-page .bcai-campaign-table tbody tr:hover td {
            background: #edf7f6;
        }

        @media (max-width: 782px) {
            body[class*="bcai-"] .bcai-assets-page .bcai-campaign-select-panel {
                grid-template-columns: minmax(0, 1fr);
                gap: 12px;
                padding: 16px;
            }

            body[class*="bcai-"] .bcai-assets-page .bcai-asset-upload-panel,
            body[class*="bcai-"] .bcai-assets-page .bcai-asset-list-panel,
            body[class*="bcai-"] .bcai-assets-page .bcai-version-history-panel {
                padding: 16px;
            }

            body[class*="bcai-"] .bcai-assets-page .bcai-assets-empty-state {
                padding: 22px 16px;
            }

            body[class*="bcai-"] .bcai-campaign-page .bcai-panel {
                padding: 16px;
            }

            body[class*="bcai-"] .bcai-campaign-page .bcai-panel-heading {
                flex-wrap: wrap;
                align-items: flex-start;
                gap: 9px;
            }

            body[class*="bcai-"] .bcai-campaign-page .bcai-panel-heading > div {
                flex: 1 1 220px;
            }

            body[class*="bcai-"] .bcai-campaign-page .bcai-form-grid {
                grid-template-columns: 1fr;
                gap: 11px;
            }

            body[class*="bcai-"] .bcai-campaign-page .bcai-field-full {
                grid-column: auto;
            }
        }

        @media (max-width: 480px) {
            body[class*="bcai-"] .bcai-assets-page .bcai-asset-upload-panel,
            body[class*="bcai-"] .bcai-assets-page .bcai-asset-list-panel,
            body[class*="bcai-"] .bcai-assets-page .bcai-version-history-panel {
                padding: 14px;
            }

            body[class*="bcai-"] .bcai-assets-page .bcai-asset-upload-form .bcai-form-actions {
                justify-content: stretch;
            }

            body[class*="bcai-"] .bcai-assets-page .bcai-asset-upload-form .button-primary {
                width: 100%;
            }

            body[class*="bcai-"] .bcai-campaign-page .bcai-page-heading h1 {
                font-size: 23px;
            }

            body[class*="bcai-"] .bcai-campaign-page .bcai-panel {
                padding: 14px;
            }

            body[class*="bcai-"] .bcai-campaign-page .bcai-panel-heading {
                flex-direction: column;
                align-items: stretch;
            }

            body[class*="bcai-"] .bcai-campaign-page .bcai-section-number,
            body[class*="bcai-"] .bcai-campaign-page .bcai-count {
                align-self: flex-start;
            }

            body[class*="bcai-"] .bcai-campaign-page .bcai-form-actions {
                justify-content: stretch;
            }

            body[class*="bcai-"] .bcai-campaign-page .bcai-form-actions .button-primary {
                width: 100%;
            }

            body[class*="bcai-"] .bcai-upload-area {
                grid-template-columns: 30px minmax(0, 1fr);
                column-gap: 9px;
                padding: 11px;
            }

            body[class*="bcai-"] .bcai-upload-area::before {
                width: 29px;
                height: 29px;
            }
        }

        body[class*="bcai-"] .bcai-audit-page .bcai-app-page-header {
            margin-bottom: 22px;
        }

        body[class*="bcai-"] .bcai-audit-page .bcai-audit-panel {
            box-sizing: border-box;
            width: 100%;
            margin: 0;
            padding: 22px;
            box-shadow: 0 5px 18px rgba(22, 50, 73, 0.045);
        }

        body[class*="bcai-"] .bcai-audit-page .bcai-audit-panel .bcai-panel-heading {
            margin: 0 0 16px;
        }

        body[class*="bcai-"] .bcai-audit-page .bcai-table-wrapper {
            box-sizing: border-box;
            width: 100%;
            max-width: 100%;
            min-width: 0;
            overflow-x: auto;
            border: 1px solid var(--bcai-border);
            border-radius: 8px;
            overscroll-behavior-x: contain;
            -webkit-overflow-scrolling: touch;
        }

        body[class*="bcai-"] .bcai-audit-page .bcai-audit-table {
            display: table;
            width: 100%;
            min-width: 1140px;
            max-width: none;
            margin: 0;
            border: 0;
            border-collapse: separate;
            border-spacing: 0;
            table-layout: fixed;
            background: var(--bcai-white);
            box-shadow: none;
            white-space: normal;
        }

        body[class*="bcai-"] .bcai-audit-page .bcai-audit-table thead th {
            padding: 14px 13px;
            color: var(--bcai-white);
            background: linear-gradient(90deg, var(--bcai-navy), #20465f);
            border: 0;
            border-bottom: 3px solid var(--bcai-teal);
            font-size: 10px;
            font-weight: 700;
            letter-spacing: 0.06em;
            text-align: left;
            text-transform: uppercase;
            white-space: nowrap;
        }

        body[class*="bcai-"] .bcai-audit-page .bcai-audit-table tbody td {
            padding: 12px 13px;
            color: var(--bcai-text);
            border: 0;
            border-bottom: 1px solid #e9eef2;
            font-size: 12px;
            line-height: 1.45;
            vertical-align: middle;
            white-space: normal;
        }

        body[class*="bcai-"] .bcai-audit-page .bcai-audit-table.striped > tbody > tr:nth-child(odd) > td {
            background: #f7f9fb;
        }

        body[class*="bcai-"] .bcai-audit-page .bcai-audit-table tbody tr:hover > td {
            background: #edf7f6;
        }

        body[class*="bcai-"] .bcai-audit-page .bcai-audit-table th:nth-child(1),
        body[class*="bcai-"] .bcai-audit-page .bcai-audit-table td:nth-child(1) {
            width: 5%;
        }

        body[class*="bcai-"] .bcai-audit-page .bcai-audit-table th:nth-child(2),
        body[class*="bcai-"] .bcai-audit-page .bcai-audit-table td:nth-child(2) {
            width: 17%;
        }

        body[class*="bcai-"] .bcai-audit-page .bcai-audit-table th:nth-child(3),
        body[class*="bcai-"] .bcai-audit-page .bcai-audit-table td:nth-child(3) {
            width: 10%;
        }

        body[class*="bcai-"] .bcai-audit-page .bcai-audit-table th:nth-child(4),
        body[class*="bcai-"] .bcai-audit-page .bcai-audit-table td:nth-child(4) {
            width: 13%;
        }

        body[class*="bcai-"] .bcai-audit-page .bcai-audit-table th:nth-child(5),
        body[class*="bcai-"] .bcai-audit-page .bcai-audit-table td:nth-child(5) {
            width: 9%;
        }

        body[class*="bcai-"] .bcai-audit-page .bcai-audit-table th:nth-child(6),
        body[class*="bcai-"] .bcai-audit-page .bcai-audit-table td:nth-child(6) {
            width: 12%;
        }

        body[class*="bcai-"] .bcai-audit-page .bcai-audit-table th:nth-child(7),
        body[class*="bcai-"] .bcai-audit-page .bcai-audit-table td:nth-child(7) {
            width: 20%;
        }

        body[class*="bcai-"] .bcai-audit-page .bcai-audit-table th:nth-child(8),
        body[class*="bcai-"] .bcai-audit-page .bcai-audit-table td:nth-child(8) {
            width: 14%;
        }

        body[class*="bcai-"] .bcai-audit-page .bcai-audit-id,
        body[class*="bcai-"] .bcai-audit-page .bcai-audit-asset,
        body[class*="bcai-"] .bcai-audit-page .bcai-audit-timestamp {
            font-variant-numeric: tabular-nums;
        }

        body[class*="bcai-"] .bcai-audit-page .bcai-audit-id {
            color: var(--bcai-muted);
            font-size: 11px;
            white-space: nowrap;
        }

        body[class*="bcai-"] .bcai-audit-page .bcai-audit-campaign,
        body[class*="bcai-"] .bcai-audit-page .bcai-audit-user,
        body[class*="bcai-"] .bcai-audit-page .bcai-audit-details {
            overflow-wrap: anywhere;
            word-break: normal;
        }

        body[class*="bcai-"] .bcai-audit-page .bcai-audit-user {
            color: var(--bcai-navy);
            font-weight: 600;
        }

        body[class*="bcai-"] .bcai-audit-page .bcai-audit-asset span,
        body[class*="bcai-"] .bcai-audit-page .bcai-audit-role span {
            display: inline-block;
            padding: 3px 7px;
            color: #526574;
            background: #f0f4f7;
            border: 1px solid #e3eaf0;
            border-radius: 5px;
            font-size: 10px;
            line-height: 1.3;
            white-space: nowrap;
        }

        body[class*="bcai-"] .bcai-audit-page .bcai-audit-action-label {
            display: inline-block;
            max-width: 100%;
            padding: 4px 8px;
            color: #526574;
            background: #f0f4f7;
            border: 1px solid #e3eaf0;
            border-radius: 999px;
            font-size: 10px;
            font-weight: 600;
            line-height: 1.3;
            overflow-wrap: anywhere;
        }

        body[class*="bcai-"] .bcai-audit-page .bcai-audit-action-label[data-action="approve"],
        body[class*="bcai-"] .bcai-audit-page .bcai-audit-action-label[data-action="release"] {
            color: #176b48;
            background: #eaf7ef;
            border-color: #d3eddd;
        }

        body[class*="bcai-"] .bcai-audit-page .bcai-audit-action-label[data-action="reject"] {
            color: #a33434;
            background: #fff0ef;
            border-color: #f6d8d5;
        }

        body[class*="bcai-"] .bcai-audit-page .bcai-audit-action-label[data-action="upload"],
        body[class*="bcai-"] .bcai-audit-page .bcai-audit-action-label[data-action="new_version"],
        body[class*="bcai-"] .bcai-audit-page .bcai-audit-action-label[data-action="submit"],
        body[class*="bcai-"] .bcai-audit-page .bcai-audit-action-label[data-action="campaign_created"] {
            color: #086c6d;
            background: #e9f5f4;
            border-color: #d2eae8;
        }

        body[class*="bcai-"] .bcai-audit-page .bcai-audit-timestamp {
            color: #526574;
            font-size: 11px;
            white-space: nowrap;
        }

        body[class*="bcai-"] .bcai-audit-page .bcai-audit-empty {
            padding: 30px 16px;
            color: var(--bcai-muted);
            text-align: center;
        }

        @media screen and (max-width: 782px) {
            body[class*="bcai-"] .bcai-audit-page .bcai-audit-panel {
                padding: 16px;
            }
        }

        @media screen and (max-width: 480px) {
            body[class*="bcai-"] .bcai-audit-page .bcai-audit-panel {
                padding: 13px;
            }
        }

        body[class*="bcai-"] .bcai-team-page .bcai-team-campaign-panel,
        body[class*="bcai-"] .bcai-team-page .bcai-team-invite-panel,
        body[class*="bcai-"] .bcai-team-page .bcai-team-members-panel,
        body[class*="bcai-"] .bcai-team-page .bcai-team-empty-panel {
            box-sizing: border-box;
            width: 100%;
            margin: 0 0 18px;
            padding: 21px 23px;
            box-shadow: 0 5px 18px rgba(22, 50, 73, 0.045);
        }

        body[class*="bcai-"] .bcai-team-page .bcai-team-campaign-panel {
            display: grid;
            grid-template-columns: minmax(210px, 0.8fr) minmax(0, 1.2fr);
            align-items: center;
            gap: 20px;
        }

        body[class*="bcai-"] .bcai-team-page .bcai-team-campaign-panel .bcai-panel-heading {
            margin: 0;
        }

        body[class*="bcai-"] .bcai-team-page .bcai-team-campaign-form {
            min-width: 0;
            margin: 0;
        }

        body[class*="bcai-"] .bcai-team-page .bcai-team-campaign-form select {
            box-sizing: border-box;
            display: block;
            width: 100%;
            min-height: 42px;
        }

        body[class*="bcai-"] .bcai-team-page .bcai-team-invite-panel .bcai-panel-heading,
        body[class*="bcai-"] .bcai-team-page .bcai-team-members-panel .bcai-panel-heading {
            margin: 0 0 16px;
        }

        body[class*="bcai-"] .bcai-team-page .bcai-team-invite-form {
            width: 100%;
            min-width: 0;
            margin: 0;
        }

        body[class*="bcai-"] .bcai-team-page .bcai-team-invite-form .form-table {
            display: block;
            width: 100%;
            margin: 0;
        }

        body[class*="bcai-"] .bcai-team-page .bcai-team-invite-form .form-table tbody {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 15px;
        }

        body[class*="bcai-"] .bcai-team-page .bcai-team-invite-form .form-table tr {
            display: flex;
            min-width: 0;
            flex-direction: column;
            gap: 6px;
            margin: 0;
        }

        body[class*="bcai-"] .bcai-team-page .bcai-team-invite-form .form-table th,
        body[class*="bcai-"] .bcai-team-page .bcai-team-invite-form .form-table td {
            display: block;
            box-sizing: border-box;
            width: 100%;
            padding: 0 !important;
            text-align: left;
        }

        body[class*="bcai-"] .bcai-team-page .bcai-team-invite-form .form-table th {
            color: var(--bcai-navy);
            font-size: 11px;
            font-weight: 600;
        }

        body[class*="bcai-"] .bcai-team-page .bcai-team-invite-form .form-table td input,
        body[class*="bcai-"] .bcai-team-page .bcai-team-invite-form .form-table td select {
            box-sizing: border-box;
            display: block;
            width: 100%;
            min-height: 42px;
            max-width: none;
        }

        body[class*="bcai-"] .bcai-team-page .bcai-team-invite-form p.submit {
            display: flex;
            justify-content: flex-end;
            margin: 16px 0 0;
            padding: 15px 0 0;
            border-top: 1px solid var(--bcai-border);
        }

        body[class*="bcai-"] .bcai-team-page .bcai-team-invite-form p.submit .button-primary {
            min-height: 42px;
            padding: 0 19px;
            border-radius: 7px;
        }

        body[class*="bcai-"] .bcai-team-page .bcai-table-wrapper {
            box-sizing: border-box;
            width: 100%;
            max-width: 100%;
            min-width: 0;
            overflow-x: auto;
            border: 1px solid var(--bcai-border);
            border-radius: 8px;
            overscroll-behavior-x: contain;
            -webkit-overflow-scrolling: touch;
        }

        body[class*="bcai-"] .bcai-team-page .bcai-team-members-table {
            display: table;
            width: 100%;
            min-width: 1100px;
            max-width: none;
            margin: 0;
            border: 0;
            border-collapse: separate;
            border-spacing: 0;
            table-layout: fixed;
            background: var(--bcai-white);
            box-shadow: none;
            white-space: normal;
        }

        body[class*="bcai-"] .bcai-team-page .bcai-team-members-table thead th {
            padding: 14px 13px;
            color: var(--bcai-white);
            background: linear-gradient(90deg, var(--bcai-navy), #20465f);
            border: 0;
            border-bottom: 3px solid var(--bcai-teal);
            font-size: 10px;
            font-weight: 700;
            letter-spacing: 0.06em;
            text-align: left;
            text-transform: uppercase;
            white-space: nowrap;
        }

        body[class*="bcai-"] .bcai-team-page .bcai-team-members-table tbody td {
            padding: 11px 12px;
            color: var(--bcai-text);
            border: 0;
            border-bottom: 1px solid #e9eef2;
            font-size: 12px;
            line-height: 1.4;
            vertical-align: middle;
        }

        body[class*="bcai-"] .bcai-team-page .bcai-team-members-table.striped > tbody > tr:nth-child(odd) > td {
            background: #f7f9fb;
        }

        body[class*="bcai-"] .bcai-team-page .bcai-team-members-table tbody tr:hover > td {
            background: #edf7f6;
        }

        body[class*="bcai-"] .bcai-team-page .bcai-team-members-table th:nth-child(1),
        body[class*="bcai-"] .bcai-team-page .bcai-team-members-table td:nth-child(1) {
            width: 20%;
        }

        body[class*="bcai-"] .bcai-team-page .bcai-team-members-table th:nth-child(2),
        body[class*="bcai-"] .bcai-team-page .bcai-team-members-table td:nth-child(2) {
            width: 15%;
        }

        body[class*="bcai-"] .bcai-team-page .bcai-team-members-table th:nth-child(3),
        body[class*="bcai-"] .bcai-team-page .bcai-team-members-table td:nth-child(3) {
            width: 9%;
        }

        body[class*="bcai-"] .bcai-team-page .bcai-team-members-table th:nth-child(4),
        body[class*="bcai-"] .bcai-team-page .bcai-team-members-table td:nth-child(4) {
            width: 10%;
        }

        body[class*="bcai-"] .bcai-team-page .bcai-team-members-table th:nth-child(5),
        body[class*="bcai-"] .bcai-team-page .bcai-team-members-table td:nth-child(5) {
            width: 28%;
        }

        body[class*="bcai-"] .bcai-team-page .bcai-team-members-table th:nth-child(6),
        body[class*="bcai-"] .bcai-team-page .bcai-team-members-table td:nth-child(6) {
            width: 18%;
        }

        body[class*="bcai-"] .bcai-team-page .bcai-team-email,
        body[class*="bcai-"] .bcai-team-page .bcai-team-user {
            overflow-wrap: anywhere;
        }

        body[class*="bcai-"] .bcai-team-page .bcai-team-user {
            color: var(--bcai-navy);
            font-weight: 600;
        }

        body[class*="bcai-"] .bcai-team-page .bcai-team-role span,
        body[class*="bcai-"] .bcai-team-page .bcai-team-status span {
            display: inline-block;
            padding: 4px 8px;
            color: #526574;
            background: #f0f4f7;
            border: 1px solid #e3eaf0;
            border-radius: 999px;
            font-size: 10px;
            font-weight: 600;
            line-height: 1.25;
            white-space: nowrap;
        }

        body[class*="bcai-"] .bcai-team-page .bcai-team-role [data-role="maker"] {
            color: #086c6d;
            background: #e9f5f4;
            border-color: #d2eae8;
        }

        body[class*="bcai-"] .bcai-team-page .bcai-team-role [data-role="checker"] {
            color: #244e78;
            background: #edf4fb;
            border-color: #dce8f4;
        }

        body[class*="bcai-"] .bcai-team-page .bcai-team-role [data-role="admin"] {
            color: #785b12;
            background: #fff7df;
            border-color: #f2e7bd;
        }

        body[class*="bcai-"] .bcai-team-page .bcai-team-status [data-status="active"] {
            color: #176b48;
            background: #eaf7ef;
            border-color: #d3eddd;
        }

        body[class*="bcai-"] .bcai-team-page .bcai-team-status [data-status="pending"] {
            color: #8a640c;
            background: #fff7df;
            border-color: #f2e7bd;
        }

        body[class*="bcai-"] .bcai-team-page .bcai-team-inline-form,
        body[class*="bcai-"] .bcai-team-page .bcai-team-activation-form {
            display: flex;
            align-items: center;
            gap: 7px;
            min-width: 0;
            margin: 0;
        }

        body[class*="bcai-"] .bcai-team-page .bcai-team-inline-form select {
            box-sizing: border-box;
            flex: 1 1 auto;
            width: 100%;
            min-width: 110px;
            min-height: 36px;
        }

        body[class*="bcai-"] .bcai-team-page .bcai-team-inline-form .button,
        body[class*="bcai-"] .bcai-team-page .bcai-team-activation-form .button {
            min-height: 36px;
            padding: 0 11px;
            border-radius: 6px;
            white-space: nowrap;
        }

        body[class*="bcai-"] .bcai-team-page .bcai-team-activation-form .button-primary {
            background: var(--bcai-teal);
            border-color: var(--bcai-teal);
        }

        body[class*="bcai-"] .bcai-team-page .bcai-team-empty-panel p {
            margin: 0;
            color: var(--bcai-muted);
        }

        @media screen and (max-width: 900px) {
            body[class*="bcai-"] .bcai-team-page .bcai-team-members-table {
                min-width: 1000px;
            }
        }

        @media screen and (max-width: 782px) {
            body[class*="bcai-"] .bcai-team-page .bcai-team-campaign-panel {
                grid-template-columns: minmax(0, 1fr);
                align-items: stretch;
                gap: 13px;
            }

            body[class*="bcai-"] .bcai-team-page .bcai-team-invite-form .form-table tbody {
                grid-template-columns: minmax(0, 1fr);
                gap: 12px;
            }

            body[class*="bcai-"] .bcai-team-page .bcai-team-inline-form {
                align-items: stretch;
                flex-direction: column;
            }

            body[class*="bcai-"] .bcai-team-page .bcai-team-inline-form select,
            body[class*="bcai-"] .bcai-team-page .bcai-team-inline-form .button {
                width: 100%;
            }
        }

        @media screen and (max-width: 480px) {
            body[class*="bcai-"] .bcai-team-page .bcai-team-campaign-panel,
            body[class*="bcai-"] .bcai-team-page .bcai-team-invite-panel,
            body[class*="bcai-"] .bcai-team-page .bcai-team-members-panel,
            body[class*="bcai-"] .bcai-team-page .bcai-team-empty-panel {
                padding: 14px;
            }

            body[class*="bcai-"] .bcai-team-page .bcai-team-invite-form p.submit .button-primary {
                width: 100%;
            }
        }
    </style>
    <?php
}
add_action('admin_head', 'bcai_page_specific_styles');
