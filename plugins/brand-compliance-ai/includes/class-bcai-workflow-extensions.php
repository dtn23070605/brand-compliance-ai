<?php
/**
 * Brand Compliance AI — Final Rubric Workflow Extensions:
 *  1. Module 4: Print Release Receipt (REL-YYYYMMDD-XXXXXX + SHA-256), Protected Export Download,
 *               and Campaign Owner wp_mail notification.
 *  2. Module 2: True asynchronous background AI scoring queue (WP-Cron + AJAX background worker/poller)
 *               plus documented Manual Review Fallback when AI scoring fails.
 *  3. Module 1: Side-by-Side Version Comparison (v(n) vs v(n-1)) with artwork previews, score deltas,
 *               and Checker decision history.
 */

if (!defined('ABSPATH')) {
    exit;
}

class BCAI_Workflow_Extensions {

    const CRON_HOOK        = 'bcai_async_scoring_event';
    const RECEIPT_OPT_PREF = 'bcai_release_receipt_';
    const MANUAL_PREFIX    = '[Manual Review Fallback]';

    public static function init() {
        add_action(self::CRON_HOOK, 'bcai_process_scoring_job', 10, 1);
        add_action('admin_post_bcai_download_released_asset', array(__CLASS__, 'handle_download_released_asset'));
        add_action('wp_ajax_bcai_poll_scoring_job', array(__CLASS__, 'handle_ajax_poll_scoring_job'));
        add_action('admin_head', array(__CLASS__, 'output_extension_css'), 99);
    }

    /**
     * Enqueue an AI scoring job asynchronously via WP-Cron (non-blocking).
     *
     * @param int $asset_id
     * @param int $requested_by
     * @return int|false Job ID on success, false on failure.
     */
    public static function enqueue_scoring_job($asset_id, $requested_by = 0) {
        global $wpdb;

        $asset_id = absint($asset_id);
        if (!$asset_id) {
            return false;
        }

        $jobs_table = $wpdb->prefix . 'bcai_scoring_jobs';

        $active_job = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT id, status FROM {$jobs_table}
                 WHERE asset_version_id = %d
                 AND status IN ('queued', 'processing')
                 ORDER BY id DESC
                 LIMIT 1",
                $asset_id
            )
        );

        if ($active_job) {
            $job_id = (int) $active_job->id;
            if ($active_job->status === 'queued') {
                self::schedule_cron_for_job($job_id);
            }
            return $job_id;
        }

        $now = current_time('mysql');
        $inserted = $wpdb->insert(
            $jobs_table,
            array(
                'asset_version_id' => $asset_id,
                'status'           => 'queued',
                'attempts'         => 0,
                'last_error'       => null,
                'requested_by'     => $requested_by ? absint($requested_by) : get_current_user_id(),
                'created_at'       => $now,
                'updated_at'       => $now,
            ),
            array('%d', '%s', '%d', '%s', '%d', '%s', '%s')
        );

        if ($inserted === false) {
            return false;
        }

        $job_id = (int) $wpdb->insert_id;
        if ($job_id > 0) {
            self::schedule_cron_for_job($job_id);
        }

        return $job_id > 0 ? $job_id : false;
    }

    /**
     * Schedule WP-Cron single event and trigger a non-blocking cron spawn.
     */
    private static function schedule_cron_for_job($job_id) {
        $job_id = absint($job_id);
        if (!$job_id) {
            return;
        }

        if (!wp_next_scheduled(self::CRON_HOOK, array($job_id))) {
            wp_schedule_single_event(time(), self::CRON_HOOK, array($job_id));
        }

        if (function_exists('spawn_cron')) {
            @spawn_cron(time());
        }
    }

    /**
     * AJAX endpoint: returns current scoring job status and optionally processes a stuck queued job
     * asynchronously inside the background XHR request (so page loads never hang on local Windows stacks).
     */
    public static function handle_ajax_poll_scoring_job() {
        if (!current_user_can('read')) {
            wp_send_json_error(array('message' => 'Unauthorized'), 403);
        }

        $asset_id = isset($_REQUEST['asset_id']) ? absint($_REQUEST['asset_id']) : 0;
        $nonce    = isset($_REQUEST['nonce']) ? sanitize_text_field(wp_unslash($_REQUEST['nonce'])) : '';
        $kick     = isset($_REQUEST['kick']) && $_REQUEST['kick'] === '1';

        if (!$asset_id || !wp_verify_nonce($nonce, 'bcai_poll_job_' . $asset_id)) {
            wp_send_json_error(array('message' => 'Invalid request'), 400);
        }

        global $wpdb;
        $assets_table = $wpdb->prefix . 'bcai_asset_versions';
        $jobs_table   = $wpdb->prefix . 'bcai_scoring_jobs';

        $asset = $wpdb->get_row(
            $wpdb->prepare("SELECT id, campaign_id, uploaded_by FROM {$assets_table} WHERE id = %d", $asset_id)
        );
        if (!$asset) {
            wp_send_json_error(array('message' => 'Asset not found'), 404);
        }

        if (
            !current_user_can('manage_options') &&
            !bcai_user_can_campaign((int) $asset->campaign_id, array('Maker', 'Checker', 'Admin'))
        ) {
            wp_send_json_error(array('message' => 'Forbidden'), 403);
        }

        $job = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT id, status, attempts, last_error, updated_at
                 FROM {$jobs_table}
                 WHERE asset_version_id = %d
                 ORDER BY id DESC
                 LIMIT 1",
                $asset_id
            )
        );

        if (!$job) {
            wp_send_json_success(array('status' => 'none'));
        }

        if ($job->status === 'queued' && $kick) {
            // Release PHP session lock if any, so concurrent navigation never stalls.
            if (function_exists('session_status') && session_status() === PHP_SESSION_ACTIVE) {
                @session_write_close();
            }
            @set_time_limit(90);
            bcai_process_scoring_job((int) $job->id);

            $job = $wpdb->get_row(
                $wpdb->prepare(
                    "SELECT id, status, attempts, last_error, updated_at
                     FROM {$jobs_table}
                     WHERE id = %d",
                    (int) $job->id
                )
            );
        }

        wp_send_json_success(
            array(
                'job_id'     => (int) $job->id,
                'status'     => (string) $job->status,
                'attempts'   => (int) $job->attempts,
                'last_error' => $job->last_error ? (string) $job->last_error : '',
                'updated_at' => (string) $job->updated_at,
            )
        );
    }

    /**
     * Render live non-blocking polling banner + inline JS when a scoring job is queued or processing.
     */
    public static function render_async_job_poller($asset_id, $job, $reload_on_done = true) {
        if (!$job || !in_array($job->status, array('queued', 'processing'), true)) {
            return;
        }

        $asset_id = absint($asset_id);
        $nonce    = wp_create_nonce('bcai_poll_job_' . $asset_id);
        $ajax_url = admin_url('admin-ajax.php');

        echo '<div class="bcai-async-banner" id="bcai-async-banner-' . esc_attr($asset_id) . '" role="status" aria-live="polite">';
        echo '<span class="bcai-async-spinner" aria-hidden="true"></span>';
        echo '<div class="bcai-async-copy">';
        echo '<strong>AI Compliance Pre-Screen Running in Background</strong>';
        echo '<span class="bcai-async-sub">Job #' . esc_html($job->id) . ' is currently <code>' . esc_html($job->status) . '</code> via Google Gemini. This page will refresh automatically once scoring completes.</span>';
        echo '</div>';
        echo '</div>';

        ?>
        <script>
        (function() {
            var assetId = <?php echo (int) $asset_id; ?>;
            var nonce = <?php echo wp_json_encode($nonce); ?>;
            var ajaxUrl = <?php echo wp_json_encode($ajax_url); ?>;
            var reloadOnDone = <?php echo $reload_on_done ? 'true' : 'false'; ?>;
            var kicked = false;
            var pollCount = 0;

            function poll() {
                pollCount++;
                var shouldKick = (!kicked && pollCount >= 1) ? '1' : '0';
                if (shouldKick === '1') {
                    kicked = true;
                }
                var url = ajaxUrl + '?action=bcai_poll_scoring_job&asset_id=' + encodeURIComponent(assetId) +
                    '&nonce=' + encodeURIComponent(nonce) + '&kick=' + shouldKick;

                fetch(url, { credentials: 'same-origin' })
                    .then(function(r) { return r.json(); })
                    .then(function(res) {
                        if (!res || !res.success || !res.data) {
                            return;
                        }
                        var st = res.data.status;
                        var banner = document.getElementById('bcai-async-banner-' + assetId);
                        if (st === 'completed' || st === 'failed') {
                            if (banner) {
                                banner.classList.add(st === 'completed' ? 'is-complete' : 'is-failed');
                                var sub = banner.querySelector('.bcai-async-sub');
                                if (sub) {
                                    sub.textContent = st === 'completed'
                                        ? 'AI scoring completed! Refreshing results...'
                                        : 'AI scoring finished with an error. Refreshing to display Manual Review Fallback options...';
                                }
                            }
                            if (reloadOnDone) {
                                window.location.reload();
                            }
                            return;
                        }
                        if (pollCount < 35) {
                            window.setTimeout(poll, 2500);
                        }
                    })
                    .catch(function() {
                        if (pollCount < 20) {
                            window.setTimeout(poll, 3500);
                        }
                    });
            }

            window.setTimeout(poll, 800);
        })();
        </script>
        <?php
    }

    /**
     * Check whether Manual Review Fallback is permitted for an in-review asset whose AI job failed.
     */
    public static function is_manual_fallback_eligible($asset, $job, $assessment_validation) {
        if (!is_object($asset) || $asset->status !== 'in_review') {
            return false;
        }
        if (empty($assessment_validation['source_documents_valid'])) {
            return false;
        }
        if (!$job || $job->status !== 'failed') {
            return false;
        }
        return true;
    }

    /**
     * Confirm whether an asset has a recorded Checker approval saved under Manual Review Fallback.
     */
    public static function has_manual_fallback_checker_approval($asset) {
        if (!is_object($asset) || empty($asset->id)) {
            return false;
        }
        global $wpdb;
        $decisions_table = $wpdb->prefix . 'bcai_decisions';
        $decision = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT actor_id, reason
                 FROM {$decisions_table}
                 WHERE asset_version_id = %d
                 AND actor_role = 'Checker'
                 AND decision = 'approve'
                 ORDER BY id DESC
                 LIMIT 1",
                (int) $asset->id
            )
        );
        if (!$decision || (int) $decision->actor_id === (int) $asset->uploaded_by) {
            return false;
        }
        return strpos((string) $decision->reason, self::MANUAL_PREFIX) === 0;
    }

    /**
     * Render Manual Review Fallback form for Checkers when the latest AI scoring job failed.
     */
    public static function render_manual_fallback_form($asset_id) {
        $asset_id = absint($asset_id);
        ?>
        <div class="bcai-manual-fallback-box">
            <div class="bcai-manual-fallback-header">
                <span class="bcai-fallback-badge">MANUAL REVIEW FALLBACK</span>
                <h4>AI Pre-Screen Unavailable — Proceed with Documented Manual Review</h4>
            </div>
            <p class="bcai-manual-fallback-desc">
                The AI scoring engine failed for this asset version. Rather than blocking the campaign indefinitely,
                an authorized Checker may manually verify the artwork against the attached Campaign Brand Guidelines
                and MAS Advertising Rules and record a mandatory written justification in the Audit Trail.
            </p>
            <form class="bcai-manual-fallback-form" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="bcai_submit_decision">
                <input type="hidden" name="asset_id" value="<?php echo esc_attr($asset_id); ?>">
                <input type="hidden" name="manual_fallback" value="1">
                <?php wp_nonce_field('bcai_submit_decision_' . $asset_id); ?>

                <label class="bcai-manual-fallback-check">
                    <input type="checkbox" name="manual_fallback_confirmed" value="1" required>
                    <span>I confirm I have manually reviewed this artwork against the attached Campaign Guidelines and MAS Financial Advertising Rules without AI scoring.</span>
                </label>

                <p class="bcai-manual-fallback-field">
                    <label for="bcai_manual_fallback_reason"><strong>Manual Review Justification (Required):</strong></label>
                    <textarea id="bcai_manual_fallback_reason" name="reason" rows="3" class="large-text" required
                        placeholder="Summarize your manual compliance verification (logos checked, brand rules verified, MAS risk disclaimer verified, or specific rejection issues)..."></textarea>
                </p>

                <div class="bcai-manual-fallback-actions">
                    <button type="submit" name="decision" value="approve" class="button button-primary bcai-approve-action">
                        Approve via Manual Review Fallback
                    </button>
                    <button type="submit" name="decision" value="reject" class="button bcai-button-danger bcai-reject-action">
                        Reject via Manual Review Fallback
                    </button>
                </div>
            </form>
        </div>
        <?php
    }

    /**
     * Record a Print Release Receipt with SHA-256 file hash and send wp_mail notification to Campaign Owner.
     *
     * @param object $asset
     * @param int    $admin_user_id
     * @return array Receipt payload.
     */
    public static function record_release_receipt($asset, $admin_user_id) {
        global $wpdb;

        $asset_id = (int) $asset->id;
        $campaigns_table = $wpdb->prefix . 'bcai_campaigns';
        $decisions_table = $wpdb->prefix . 'bcai_decisions';

        $campaign = $wpdb->get_row(
            $wpdb->prepare("SELECT * FROM {$campaigns_table} WHERE id = %d", (int) $asset->campaign_id)
        );

        $checker_decision = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT actor_id, reason, created_at
                 FROM {$decisions_table}
                 WHERE asset_version_id = %d
                 AND actor_role = 'Checker'
                 AND decision = 'approve'
                 ORDER BY id DESC
                 LIMIT 1",
                $asset_id
            )
        );

        $admin_user   = get_userdata($admin_user_id);
        $checker_user = $checker_decision ? get_userdata((int) $checker_decision->actor_id) : null;
        $owner_user   = ($campaign && !empty($campaign->owner_id)) ? get_userdata((int) $campaign->owner_id) : null;

        $private_file = bcai_get_private_artwork_file($asset->attachment_id, $asset->file_path);
        $sha256       = 'unavailable';
        $file_size    = 0;
        if (!is_wp_error($private_file) && is_file($private_file['path']) && is_readable($private_file['path'])) {
            $hash = @hash_file('sha256', $private_file['path']);
            if (is_string($hash) && $hash !== '') {
                $sha256 = $hash;
            }
            $file_size = (int) @filesize($private_file['path']);
        }

        $released_at = current_time('mysql');
        $token       = strtoupper(substr(wp_hash($asset_id . '|' . $released_at . '|' . wp_rand()), 0, 6));
        $release_id  = 'REL-' . gmdate('Ymd') . '-' . $token;

        $assessment_mode = ($checker_decision && strpos((string) $checker_decision->reason, self::MANUAL_PREFIX) === 0)
            ? 'Manual Review Fallback (AI Unavailable)'
            : 'AI Pre-Screen + Checker Sign-off';

        $owner_email    = ($owner_user && is_email($owner_user->user_email)) ? $owner_user->user_email : '';
        $owner_name     = $owner_user ? $owner_user->display_name : 'Campaign Owner';
        $campaign_name  = $campaign ? (string) $campaign->campaign_name : ('Campaign #' . (int) $asset->campaign_id);
        $email_sent     = false;

        if ($owner_email !== '') {
            $subject = sprintf(
                '[Brand Compliance AI] Print Release Confirmed: %s (v%d) [%s]',
                $asset->file_name,
                (int) $asset->version_number,
                $release_id
            );
            $download_url = self::get_release_download_url($asset_id);
            $body_lines = array(
                'Hello ' . $owner_name . ',',
                '',
                'An approved marketing asset in your campaign has been officially locked and released for print/distribution.',
                '',
                '--- PRINT RELEASE RECEIPT ---',
                'Release ID:        ' . $release_id,
                'Campaign:          ' . $campaign_name . ' (ID #' . (int) $asset->campaign_id . ')',
                'Asset File:        ' . $asset->file_name,
                'Version:           v' . (int) $asset->version_number . ' (Asset ID #' . $asset_id . ')',
                'SHA-256 Digest:    ' . $sha256,
                'Assessment Mode:   ' . $assessment_mode,
                'Approved By:       ' . ($checker_user ? $checker_user->display_name : 'Assigned Checker'),
                'Released By:       ' . ($admin_user ? $admin_user->display_name : 'Administrator'),
                'Released At:       ' . $released_at,
                '-----------------------------',
                '',
                'You can view the receipt and export the locked release file inside Brand Compliance AI:',
                admin_url('admin.php?page=bcai-assessment&campaign_id=' . (int) $asset->campaign_id . '&asset_id=' . $asset_id),
                '',
                'Regards,',
                'Brand Compliance AI Governance Platform',
            );

            $headers = array('Content-Type: text/plain; charset=UTF-8');
            $email_sent = (bool) wp_mail($owner_email, $subject, implode("\n", $body_lines), $headers);
        }

        $receipt = array(
            'release_id'      => $release_id,
            'asset_id'        => $asset_id,
            'campaign_id'     => (int) $asset->campaign_id,
            'campaign_name'   => $campaign_name,
            'file_name'       => (string) $asset->file_name,
            'version_number'  => (int) $asset->version_number,
            'sha256'          => $sha256,
            'file_size'       => $file_size,
            'assessment_mode' => $assessment_mode,
            'approved_by'     => $checker_user ? $checker_user->display_name : 'Assigned Checker',
            'approved_at'     => $checker_decision ? (string) $checker_decision->created_at : '',
            'released_by'     => $admin_user ? $admin_user->display_name : 'Administrator',
            'released_at'     => $released_at,
            'owner_name'      => $owner_name,
            'owner_email'     => $owner_email,
            'owner_notified'  => $email_sent,
        );

        update_option(self::RECEIPT_OPT_PREF . $asset_id, $receipt, false);

        return $receipt;
    }

    /**
     * Retrieve or synthesize a Print Release Receipt for a released asset.
     */
    public static function get_release_receipt($asset) {
        if (!is_object($asset) || empty($asset->id)) {
            return null;
        }
        $asset_id = (int) $asset->id;
        $stored   = get_option(self::RECEIPT_OPT_PREF . $asset_id, null);
        if (is_array($stored) && !empty($stored['release_id'])) {
            return $stored;
        }

        // Synthesize deterministic read-only receipt for assets released prior to extension install.
        global $wpdb;
        $campaigns_table = $wpdb->prefix . 'bcai_campaigns';
        $decisions_table = $wpdb->prefix . 'bcai_decisions';

        $campaign = $wpdb->get_row(
            $wpdb->prepare("SELECT * FROM {$campaigns_table} WHERE id = %d", (int) $asset->campaign_id)
        );
        $release_dec = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT actor_id, created_at FROM {$decisions_table}
                 WHERE asset_version_id = %d AND decision = 'release'
                 ORDER BY id DESC LIMIT 1",
                $asset_id
            )
        );
        $approve_dec = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT actor_id, reason, created_at FROM {$decisions_table}
                 WHERE asset_version_id = %d AND actor_role = 'Checker' AND decision = 'approve'
                 ORDER BY id DESC LIMIT 1",
                $asset_id
            )
        );

        $admin_user   = $release_dec ? get_userdata((int) $release_dec->actor_id) : null;
        $checker_user = $approve_dec ? get_userdata((int) $approve_dec->actor_id) : null;
        $owner_user   = ($campaign && !empty($campaign->owner_id)) ? get_userdata((int) $campaign->owner_id) : null;

        $private_file = bcai_get_private_artwork_file($asset->attachment_id, $asset->file_path);
        $sha256       = 'unavailable';
        $file_size    = 0;
        if (!is_wp_error($private_file) && is_file($private_file['path']) && is_readable($private_file['path'])) {
            $hash = @hash_file('sha256', $private_file['path']);
            if (is_string($hash) && $hash !== '') {
                $sha256 = $hash;
            }
            $file_size = (int) @filesize($private_file['path']);
        }

        $released_at = $release_dec ? (string) $release_dec->created_at : (string) $asset->created_at;
        $date_stamp  = preg_replace('/[^0-9]/', '', substr($released_at, 0, 10));
        if (strlen($date_stamp) !== 8) {
            $date_stamp = gmdate('Ymd');
        }
        $token = strtoupper(substr(hash('sha256', 'bcai-legacy-release-' . $asset_id . '-' . $released_at), 0, 6));

        return array(
            'release_id'      => 'REL-' . $date_stamp . '-' . $token,
            'asset_id'        => $asset_id,
            'campaign_id'     => (int) $asset->campaign_id,
            'campaign_name'   => $campaign ? (string) $campaign->campaign_name : ('Campaign #' . (int) $asset->campaign_id),
            'file_name'       => (string) $asset->file_name,
            'version_number'  => (int) $asset->version_number,
            'sha256'          => $sha256,
            'file_size'       => $file_size,
            'assessment_mode' => 'AI Pre-Screen + Checker Sign-off',
            'approved_by'     => $checker_user ? $checker_user->display_name : 'Assigned Checker',
            'approved_at'     => $approve_dec ? (string) $approve_dec->created_at : '',
            'released_by'     => $admin_user ? $admin_user->display_name : 'Administrator',
            'released_at'     => $released_at,
            'owner_name'      => $owner_user ? $owner_user->display_name : 'Campaign Owner',
            'owner_email'     => $owner_user ? (string) $owner_user->user_email : '',
            'owner_notified'  => false,
        );
    }

    /**
     * Build signed URL for exporting the locked released artwork file.
     */
    public static function get_release_download_url($asset_id) {
        $asset_id = absint($asset_id);
        return wp_nonce_url(
            add_query_arg(
                array(
                    'action'   => 'bcai_download_released_asset',
                    'asset_id' => $asset_id,
                ),
                admin_url('admin-post.php')
            ),
            'bcai_download_released_asset_' . $asset_id
        );
    }

    /**
     * Stream the locked released artwork file as a verified attachment download.
     */
    public static function handle_download_released_asset() {
        if (!current_user_can('read')) {
            wp_die('You do not have permission to export released assets.', '', array('response' => 403));
        }

        $asset_id = isset($_GET['asset_id']) ? absint($_GET['asset_id']) : 0;
        check_admin_referer('bcai_download_released_asset_' . $asset_id);

        if (!$asset_id) {
            wp_die('Invalid asset ID.', '', array('response' => 400));
        }

        global $wpdb;
        $assets_table = $wpdb->prefix . 'bcai_asset_versions';
        $asset = $wpdb->get_row(
            $wpdb->prepare("SELECT * FROM {$assets_table} WHERE id = %d", $asset_id)
        );

        if (!$asset) {
            wp_die('Asset not found.', '', array('response' => 404));
        }

        if ($asset->status !== 'released') {
            wp_die('Only officially released assets can be exported for print.', '', array('response' => 403));
        }

        if (
            !current_user_can('manage_options') &&
            !bcai_user_can_campaign((int) $asset->campaign_id, array('Maker', 'Checker', 'Admin'))
        ) {
            wp_die('You do not have permission to download this campaign release.', '', array('response' => 403));
        }

        $private_file = bcai_get_private_artwork_file($asset->attachment_id, $asset->file_path);
        if (is_wp_error($private_file) || !is_file($private_file['path']) || !is_readable($private_file['path'])) {
            wp_die('The locked release file could not be read from private storage.', '', array('response' => 404));
        }

        $file_size = filesize($private_file['path']);
        if ($file_size === false || $file_size < 1) {
            wp_die('The locked release file is empty.', '', array('response' => 404));
        }

        $receipt     = self::get_release_receipt($asset);
        $release_tag = ($receipt && !empty($receipt['release_id'])) ? $receipt['release_id'] : ('REL-ASSET-' . $asset_id);
        $clean_name  = sanitize_file_name(basename((string) $asset->file_name));
        $export_name = $release_tag . '_v' . (int) $asset->version_number . '_' . $clean_name;

        $method = isset($_SERVER['REQUEST_METHOD']) ? strtoupper((string) $_SERVER['REQUEST_METHOD']) : 'GET';
        if ($method !== 'HEAD') {
            $dedupe_key = 'bcai_exp_log_' . get_current_user_id() . '_' . $asset_id;
            if (!get_transient($dedupe_key)) {
                set_transient($dedupe_key, 1, 3);
                bcai_log_activity(
                    (int) $asset->campaign_id,
                    $asset_id,
                    'release_export',
                    'Exported locked print release file (' . $release_tag . ').'
                );
            }
        }

        nocache_headers();
        header('Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0');
        header('X-Content-Type-Options: nosniff');
        header('Content-Type: ' . $private_file['mime_type']);
        header('Content-Disposition: attachment; filename="' . str_replace(array('"', "\r", "\n"), '', $export_name) . '"');
        header('Content-Length: ' . (string) $file_size);

        readfile($private_file['path']);
        exit;
    }

    /**
     * Render the Print Release Receipt & Export card on Asset Assessment when status === 'released'.
     */
    public static function render_release_receipt_panel($asset) {
        if (!is_object($asset) || $asset->status !== 'released') {
            return;
        }

        $receipt = self::get_release_receipt($asset);
        if (!$receipt) {
            return;
        }

        $download_url = self::get_release_download_url((int) $asset->id);
        $size_label   = $receipt['file_size'] > 0 ? size_format($receipt['file_size'], 1) : 'Verified';
        ?>
        <section class="bcai-assessment-action-panel bcai-release-receipt-panel" id="bcai-release-receipt">
            <div class="bcai-receipt-header">
                <div>
                    <span class="bcai-receipt-eyebrow">PRINT RELEASE RECEIPT &amp; EXPORT</span>
                    <h3>Official Release Confirmation</h3>
                </div>
                <span class="bcai-receipt-id-badge"><?php echo esc_html($receipt['release_id']); ?></span>
            </div>

            <div class="bcai-receipt-grid">
                <div class="bcai-receipt-item">
                    <span>Release Status</span>
                    <strong>Locked &amp; Released for Print</strong>
                </div>
                <div class="bcai-receipt-item">
                    <span>Campaign</span>
                    <strong><?php echo esc_html($receipt['campaign_name']); ?></strong>
                </div>
                <div class="bcai-receipt-item">
                    <span>Asset &amp; Version</span>
                    <strong><?php echo esc_html($receipt['file_name']); ?> (v<?php echo esc_html($receipt['version_number']); ?> &middot; <?php echo esc_html($size_label); ?>)</strong>
                </div>
                <div class="bcai-receipt-item">
                    <span>Assessment Mode</span>
                    <strong><?php echo esc_html($receipt['assessment_mode']); ?></strong>
                </div>
                <div class="bcai-receipt-item">
                    <span>Approved By (Checker)</span>
                    <strong><?php echo esc_html($receipt['approved_by']); ?><?php echo $receipt['approved_at'] ? ' &middot; ' . esc_html($receipt['approved_at']) : ''; ?></strong>
                </div>
                <div class="bcai-receipt-item">
                    <span>Released By (Admin)</span>
                    <strong><?php echo esc_html($receipt['released_by']); ?> &middot; <?php echo esc_html($receipt['released_at']); ?></strong>
                </div>
                <div class="bcai-receipt-item bcai-receipt-item-wide">
                    <span>SHA-256 Integrity Digest</span>
                    <code class="bcai-sha256-code"><?php echo esc_html($receipt['sha256']); ?></code>
                </div>
                <div class="bcai-receipt-item bcai-receipt-item-wide">
                    <span>Campaign Owner Notification</span>
                    <strong>
                        <?php if (!empty($receipt['owner_notified']) && !empty($receipt['owner_email'])) : ?>
                            <span class="bcai-notify-pill is-sent">Email Sent</span>
                            Notified <?php echo esc_html($receipt['owner_name']); ?> (<code><?php echo esc_html($receipt['owner_email']); ?></code>)
                        <?php elseif (!empty($receipt['owner_email'])) : ?>
                            <span class="bcai-notify-pill">Logged</span>
                            Owner: <?php echo esc_html($receipt['owner_name']); ?> (<code><?php echo esc_html($receipt['owner_email']); ?></code>)
                        <?php else : ?>
                            <span class="bcai-notify-pill">Recorded</span>
                            Logged in immutable Audit Trail
                        <?php endif; ?>
                    </strong>
                </div>
            </div>

            <div class="bcai-receipt-actions">
                <a class="button button-primary bcai-export-release-btn" href="<?php echo esc_url($download_url); ?>">
                    <span class="dashicons dashicons-download" aria-hidden="true"></span>
                    Export Locked Release File
                </a>
                <button type="button" class="button bcai-print-receipt-btn" onclick="window.print();">
                    <span class="dashicons dashicons-printer" aria-hidden="true"></span>
                    Print Receipt
                </button>
            </div>
        </section>
        <?php
    }

    /**
     * Render Side-by-Side Version Comparison (v(n) vs v(n-1)) inside Version History.
     *
     * @param int   $campaign_id
     * @param int   $asset_group_id
     * @param array $versions Ordered ASC by version_number.
     */
    public static function render_version_comparison($campaign_id, $asset_group_id, $versions) {
        if (!is_array($versions) || count($versions) < 2) {
            return;
        }

        $by_id = array();
        foreach ($versions as $v) {
            $by_id[(int) $v->id] = $v;
        }

        $count         = count($versions);
        $default_left  = (int) $versions[$count - 2]->id;
        $default_right = (int) $versions[$count - 1]->id;

        $left_id  = isset($_GET['compare_left']) ? absint($_GET['compare_left']) : $default_left;
        $right_id = isset($_GET['compare_right']) ? absint($_GET['compare_right']) : $default_right;

        if (!isset($by_id[$left_id])) {
            $left_id = $default_left;
        }
        if (!isset($by_id[$right_id])) {
            $right_id = $default_right;
        }

        $left_v  = $by_id[$left_id];
        $right_v = $by_id[$right_id];

        $left_scores  = self::get_scores_map($left_id);
        $right_scores = self::get_scores_map($right_id);
        $left_dec     = self::get_latest_decision($left_id);
        $right_dec    = self::get_latest_decision($right_id);

        $can_open_assessment = current_user_can('manage_options') || bcai_user_can_campaign($campaign_id, array('Checker'));
        ?>
        <section class="bcai-panel bcai-compare-panel" id="bcai-version-compare">
            <div class="bcai-panel-heading bcai-compare-heading">
                <div>
                    <span class="bcai-eyebrow">VERSION COMPARISON</span>
                    <h2>Side-by-Side Comparison (v<?php echo esc_html($left_v->version_number); ?> vs v<?php echo esc_html($right_v->version_number); ?>)</h2>
                    <p>Compare artwork revisions, AI compliance score deltas, and Checker feedback across versions.</p>
                </div>

                <form class="bcai-compare-selector-form" method="get" action="<?php echo esc_url(admin_url('admin.php')); ?>#bcai-version-compare">
                    <input type="hidden" name="page" value="bcai-assets">
                    <input type="hidden" name="campaign_id" value="<?php echo esc_attr($campaign_id); ?>">
                    <input type="hidden" name="history_group" value="<?php echo esc_attr($asset_group_id); ?>">

                    <label>
                        <span>Baseline</span>
                        <select name="compare_left">
                            <?php foreach ($versions as $v) : ?>
                                <option value="<?php echo esc_attr($v->id); ?>" <?php selected($left_id, (int) $v->id); ?>>
                                    v<?php echo esc_html($v->version_number); ?> — <?php echo esc_html($v->file_name); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <span class="bcai-compare-vs">vs</span>
                    <label>
                        <span>Revision</span>
                        <select name="compare_right">
                            <?php foreach ($versions as $v) : ?>
                                <option value="<?php echo esc_attr($v->id); ?>" <?php selected($right_id, (int) $v->id); ?>>
                                    v<?php echo esc_html($v->version_number); ?> — <?php echo esc_html($v->file_name); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <button type="submit" class="button button-primary">Compare</button>
                </form>
            </div>

            <div class="bcai-compare-grid">
                <?php
                self::render_compare_card($left_v, $left_scores, null, $left_dec, 'Baseline Version', $can_open_assessment);
                self::render_compare_card($right_v, $right_scores, $left_scores, $right_dec, 'Compared Revision', $can_open_assessment);
                ?>
            </div>
        </section>
        <?php
    }

    private static function render_compare_card($version, $scores_map, $baseline_scores_map, $decision, $label, $can_open_assessment) {
        $uploader     = get_userdata((int) $version->uploaded_by);
        $can_preview  = !empty($version->attachment_id) && bcai_user_can_view_artwork($version);
        $private_file = $can_preview ? bcai_get_private_artwork_file($version->attachment_id, $version->file_path) : null;
        $preview_url  = $can_preview ? bcai_get_artwork_access_url((int) $version->id) : '';
        $required     = bcai_get_required_assessment_check_types();
        ?>
        <article class="bcai-compare-card">
            <div class="bcai-compare-card-head">
                <div>
                    <span class="bcai-compare-role-tag"><?php echo esc_html($label); ?></span>
                    <h3>v<?php echo esc_html($version->version_number); ?> &mdash; <?php echo esc_html($version->file_name); ?></h3>
                    <p class="bcai-compare-meta">
                        Uploaded by <?php echo esc_html($uploader ? $uploader->display_name : 'Unknown'); ?> &middot; <?php echo esc_html($version->created_at); ?>
                    </p>
                </div>
                <span class="bcai-status" data-status="<?php echo esc_attr(sanitize_key($version->status)); ?>">
                    <?php echo esc_html(ucwords(str_replace('_', ' ', $version->status))); ?>
                </span>
            </div>

            <div class="bcai-compare-preview">
                <?php if ($can_preview && $private_file && !is_wp_error($private_file)) : ?>
                    <?php if (in_array($private_file['mime_type'], array('image/jpeg', 'image/png', 'image/webp'), true)) : ?>
                        <a href="<?php echo esc_url($preview_url); ?>" target="_blank" rel="noopener noreferrer" title="Open full artwork">
                            <img src="<?php echo esc_url($preview_url); ?>" alt="<?php echo esc_attr($version->file_name); ?>">
                        </a>
                    <?php elseif ($private_file['mime_type'] === 'application/pdf') : ?>
                        <iframe src="<?php echo esc_url($preview_url); ?>" title="<?php echo esc_attr($version->file_name); ?>" sandbox></iframe>
                    <?php else : ?>
                        <p class="bcai-compare-empty">Preview unavailable for this file format.</p>
                    <?php endif; ?>
                <?php else : ?>
                    <p class="bcai-compare-empty">Artwork preview restricted or unavailable.</p>
                <?php endif; ?>
            </div>

            <div class="bcai-compare-scores">
                <h4>AI Compliance Scores</h4>
                <?php if (!empty($scores_map)) : ?>
                    <ul class="bcai-compare-score-list">
                        <?php foreach ($required as $check_type) : ?>
                            <?php
                            $row  = isset($scores_map[$check_type]) ? $scores_map[$check_type] : null;
                            $val  = $row ? (int) $row->score : null;
                            $band = ($val === null) ? 'review' : ($val >= 71 ? 'pass' : ($val >= 31 ? 'review' : 'fail'));
                            $delta_html = '';
                            if ($val !== null && is_array($baseline_scores_map) && isset($baseline_scores_map[$check_type])) {
                                $diff = $val - (int) $baseline_scores_map[$check_type]->score;
                                $cls  = $diff > 0 ? 'is-up' : ($diff < 0 ? 'is-down' : 'is-flat');
                                $sign = $diff > 0 ? '+' : '';
                                $delta_html = '<span class="bcai-delta-pill ' . esc_attr($cls) . '">' . esc_html($sign . $diff) . '</span>';
                            }
                            ?>
                            <li>
                                <span class="bcai-compare-check-name"><?php echo esc_html($check_type); ?></span>
                                <span class="bcai-compare-check-vals">
                                    <?php if ($val !== null) : ?>
                                        <span class="bcai-score-pill" data-band="<?php echo esc_attr($band); ?>"><?php echo esc_html($val); ?><small>/100</small></span>
                                        <?php echo $delta_html; // Already escaped above. ?>
                                    <?php else : ?>
                                        <span class="bcai-compare-pending">Pending</span>
                                    <?php endif; ?>
                                </span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php else : ?>
                    <p class="bcai-compare-empty">No AI scores recorded for this version yet.</p>
                <?php endif; ?>
            </div>

            <div class="bcai-compare-decision">
                <h4>Latest Governance Decision</h4>
                <?php if ($decision) : ?>
                    <?php $actor = get_userdata((int) $decision->actor_id); ?>
                    <p>
                        <strong><?php echo esc_html(ucfirst((string) $decision->decision)); ?></strong>
                        by <?php echo esc_html($actor ? $actor->display_name : $decision->actor_role); ?>
                        (<?php echo esc_html($decision->created_at); ?>)
                    </p>
                    <?php if (!empty($decision->reason)) : ?>
                        <blockquote><?php echo esc_html($decision->reason); ?></blockquote>
                    <?php endif; ?>
                <?php else : ?>
                    <p class="bcai-compare-empty">No Checker or Admin decision recorded yet.</p>
                <?php endif; ?>
            </div>

            <?php if ($can_open_assessment) : ?>
                <div class="bcai-compare-card-foot">
                    <a class="button" href="<?php echo esc_url(admin_url('admin.php?page=bcai-assessment&campaign_id=' . (int) $version->campaign_id . '&asset_id=' . (int) $version->id)); ?>">
                        Open Full Assessment &rarr;
                    </a>
                </div>
            <?php endif; ?>
        </article>
        <?php
    }

    private static function get_scores_map($asset_version_id) {
        global $wpdb;
        $scores_table = $wpdb->prefix . 'bcai_scores';
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT check_type, score, reason, rule_reference
                 FROM {$scores_table}
                 WHERE asset_version_id = %d
                 ORDER BY id DESC",
                absint($asset_version_id)
            )
        );
        $map = array();
        foreach ((array) $rows as $row) {
            if (!isset($map[$row->check_type])) {
                $map[$row->check_type] = $row;
            }
        }
        return $map;
    }

    private static function get_latest_decision($asset_version_id) {
        global $wpdb;
        $decisions_table = $wpdb->prefix . 'bcai_decisions';
        return $wpdb->get_row(
            $wpdb->prepare(
                "SELECT actor_id, actor_role, decision, reason, created_at
                 FROM {$decisions_table}
                 WHERE asset_version_id = %d
                 ORDER BY id DESC
                 LIMIT 1",
                absint($asset_version_id)
            )
        );
    }

    /**
     * Output scoped CSS for Release Receipt, Async AI Banner, Manual Review Fallback, and Version Compare.
     */
    public static function output_extension_css() {
        $page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
        if (strpos($page, 'bcai-') !== 0) {
            return;
        }
        ?>
        <style id="bcai-workflow-extensions-css">
            /* Async Scoring Banner */
            .bcai-async-banner {
                display: flex;
                align-items: center;
                gap: 14px;
                padding: 14px 18px;
                margin: 14px 0 18px;
                border-radius: 12px;
                background: linear-gradient(135deg, #f0f9fa 0%, #e6f4f6 100%);
                border: 1px solid #99d5d9;
                color: #103247;
            }
            .bcai-async-banner.is-complete {
                background: #ecfdf5;
                border-color: #6ee7b7;
            }
            .bcai-async-banner.is-failed {
                background: #fef2f2;
                border-color: #fca5a5;
            }
            .bcai-async-spinner {
                width: 22px;
                height: 22px;
                flex: 0 0 22px;
                border-radius: 50%;
                border: 3px solid rgba(8, 126, 131, 0.22);
                border-top-color: #087E83;
                animation: bcaiSpin 0.85s linear infinite;
            }
            @keyframes bcaiSpin { to { transform: rotate(360deg); } }
            .bcai-async-copy {
                display: flex;
                flex-direction: column;
                gap: 3px;
                font-size: 13px;
            }
            .bcai-async-copy strong { font-size: 14px; color: #142E45; }
            .bcai-async-sub { color: #365066; }

            /* Print Release Receipt Panel */
            .bcai-release-receipt-panel {
                background: linear-gradient(180deg, #ffffff 0%, #f6fbfb 100%);
                border: 1.5px solid #087E83 !important;
                border-radius: 14px;
                padding: 22px 24px;
                box-shadow: 0 6px 20px rgba(20, 46, 69, 0.06);
            }
            .bcai-receipt-header {
                display: flex;
                justify-content: space-between;
                align-items: flex-start;
                flex-wrap: wrap;
                gap: 12px;
                padding-bottom: 14px;
                margin-bottom: 16px;
                border-bottom: 1px dashed #c8dce2;
            }
            .bcai-receipt-eyebrow {
                display: block;
                font-size: 11px;
                font-weight: 700;
                letter-spacing: 0.09em;
                color: #087E83;
                margin-bottom: 4px;
            }
            .bcai-receipt-header h3 {
                margin: 0 !important;
                font-size: 18px !important;
                color: #142E45 !important;
            }
            .bcai-receipt-id-badge {
                display: inline-flex;
                align-items: center;
                padding: 6px 12px;
                border-radius: 999px;
                background: #142E45;
                color: #ffffff;
                font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
                font-size: 13px;
                font-weight: 700;
                letter-spacing: 0.03em;
            }
            .bcai-receipt-grid {
                display: grid;
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 12px 18px;
                margin-bottom: 18px;
            }
            .bcai-receipt-item {
                display: flex;
                flex-direction: column;
                gap: 4px;
                padding: 10px 12px;
                border-radius: 10px;
                background: #ffffff;
                border: 1px solid #e2ebf0;
            }
            .bcai-receipt-item-wide {
                grid-column: 1 / -1;
            }
            .bcai-receipt-item > span {
                font-size: 11px;
                font-weight: 600;
                text-transform: uppercase;
                letter-spacing: 0.05em;
                color: #607587;
            }
            .bcai-receipt-item > strong {
                font-size: 13.5px;
                color: #142E45;
                word-break: break-word;
            }
            .bcai-sha256-code {
                font-size: 12px;
                background: #f1f5f9;
                padding: 5px 8px;
                border-radius: 6px;
                color: #0f2940;
                word-break: break-all;
            }
            .bcai-notify-pill {
                display: inline-block;
                padding: 2px 8px;
                margin-right: 6px;
                border-radius: 999px;
                font-size: 11px;
                font-weight: 700;
                background: #e2e8f0;
                color: #334155;
            }
            .bcai-notify-pill.is-sent {
                background: #d1fae5;
                color: #065f46;
            }
            .bcai-receipt-actions {
                display: flex;
                flex-wrap: wrap;
                gap: 10px;
                align-items: center;
            }
            .bcai-export-release-btn,
            .bcai-print-receipt-btn {
                display: inline-flex !important;
                align-items: center;
                gap: 6px;
            }
            .bcai-export-release-btn .dashicons,
            .bcai-print-receipt-btn .dashicons {
                font-size: 16px;
                width: 16px;
                height: 16px;
                line-height: 16px;
            }

            /* Manual Review Fallback Box */
            .bcai-manual-fallback-box {
                margin-top: 14px;
                padding: 18px 20px;
                border-radius: 12px;
                background: #fffbeb;
                border: 1.5px solid #f59e0b;
            }
            .bcai-manual-fallback-header {
                display: flex;
                align-items: center;
                flex-wrap: wrap;
                gap: 10px;
                margin-bottom: 8px;
            }
            .bcai-fallback-badge {
                display: inline-block;
                padding: 3px 9px;
                border-radius: 999px;
                background: #b45309;
                color: #ffffff;
                font-size: 11px;
                font-weight: 700;
                letter-spacing: 0.06em;
            }
            .bcai-manual-fallback-header h4 {
                margin: 0;
                font-size: 15px;
                color: #78350f;
            }
            .bcai-manual-fallback-desc {
                margin: 0 0 12px;
                font-size: 13px;
                color: #78350f;
            }
            .bcai-manual-fallback-check {
                display: flex;
                align-items: flex-start;
                gap: 8px;
                padding: 10px 12px;
                border-radius: 8px;
                background: #ffffff;
                border: 1px solid #fde68a;
                margin-bottom: 12px;
                font-size: 13px;
                color: #142E45;
            }
            .bcai-manual-fallback-check input {
                margin-top: 3px;
            }
            .bcai-manual-fallback-actions {
                display: flex;
                flex-wrap: wrap;
                gap: 10px;
                margin-top: 12px;
            }

            /* Side-by-Side Version Comparison */
            .bcai-compare-panel {
                margin-top: 22px;
            }
            .bcai-compare-heading {
                display: flex;
                flex-wrap: wrap;
                justify-content: space-between;
                align-items: flex-end;
                gap: 16px;
            }
            .bcai-compare-selector-form {
                display: flex;
                flex-wrap: wrap;
                align-items: flex-end;
                gap: 10px;
            }
            .bcai-compare-selector-form label {
                display: flex;
                flex-direction: column;
                gap: 4px;
                font-size: 11.5px;
                font-weight: 600;
                color: #4b6173;
            }
            .bcai-compare-selector-form select {
                max-width: 240px;
            }
            .bcai-compare-vs {
                font-weight: 700;
                color: #087E83;
                padding-bottom: 7px;
            }
            .bcai-compare-grid {
                display: grid;
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 20px;
                margin-top: 16px;
            }
            .bcai-compare-card {
                border: 1px solid #d9e4ec;
                border-radius: 14px;
                background: #ffffff;
                padding: 18px;
                display: flex;
                flex-direction: column;
                gap: 14px;
            }
            .bcai-compare-card-head {
                display: flex;
                justify-content: space-between;
                align-items: flex-start;
                gap: 10px;
            }
            .bcai-compare-role-tag {
                display: inline-block;
                font-size: 10.5px;
                font-weight: 700;
                letter-spacing: 0.08em;
                text-transform: uppercase;
                color: #087E83;
                margin-bottom: 3px;
            }
            .bcai-compare-card-head h3 {
                margin: 0;
                font-size: 15.5px;
                color: #142E45;
                word-break: break-word;
            }
            .bcai-compare-meta {
                margin: 4px 0 0;
                font-size: 12px;
                color: #607587;
            }
            .bcai-compare-preview {
                border: 1px solid #e2ebf0;
                border-radius: 10px;
                background: #f8fafc;
                padding: 10px;
                min-height: 220px;
                display: flex;
                align-items: center;
                justify-content: center;
                overflow: hidden;
            }
            .bcai-compare-preview img {
                max-width: 100%;
                max-height: 280px;
                object-fit: contain;
                border-radius: 6px;
                display: block;
            }
            .bcai-compare-preview iframe {
                width: 100%;
                height: 260px;
                border: 0;
            }
            .bcai-compare-scores h4,
            .bcai-compare-decision h4 {
                margin: 0 0 8px;
                font-size: 12.5px;
                text-transform: uppercase;
                letter-spacing: 0.05em;
                color: #4b6173;
            }
            .bcai-compare-score-list {
                list-style: none;
                margin: 0;
                padding: 0;
                display: flex;
                flex-direction: column;
                gap: 8px;
            }
            .bcai-compare-score-list li {
                display: flex;
                justify-content: space-between;
                align-items: center;
                gap: 10px;
                padding: 8px 10px;
                border-radius: 8px;
                background: #f8fafc;
                border: 1px solid #e7eff4;
                font-size: 13px;
            }
            .bcai-compare-check-vals {
                display: inline-flex;
                align-items: center;
                gap: 6px;
            }
            .bcai-delta-pill {
                display: inline-block;
                padding: 2px 7px;
                border-radius: 999px;
                font-size: 11px;
                font-weight: 700;
            }
            .bcai-delta-pill.is-up { background: #d1fae5; color: #065f46; }
            .bcai-delta-pill.is-down { background: #fee2e2; color: #991b1b; }
            .bcai-delta-pill.is-flat { background: #e2e8f0; color: #475569; }
            .bcai-compare-decision p {
                margin: 0 0 6px;
                font-size: 13px;
                color: #142E45;
            }
            .bcai-compare-decision blockquote {
                margin: 0;
                padding: 8px 12px;
                border-left: 3px solid #087E83;
                background: #f1f7f8;
                border-radius: 0 8px 8px 0;
                font-size: 12.5px;
                color: #274054;
            }
            .bcai-compare-empty {
                margin: 0;
                font-size: 12.5px;
                color: #6b7f90;
                font-style: italic;
            }
            .bcai-compare-card-foot {
                margin-top: auto;
                padding-top: 6px;
            }
            @media (max-width: 960px) {
                .bcai-compare-grid,
                .bcai-receipt-grid {
                    grid-template-columns: 1fr;
                }
            }
        </style>
        <?php
    }
}

BCAI_Workflow_Extensions::init();
