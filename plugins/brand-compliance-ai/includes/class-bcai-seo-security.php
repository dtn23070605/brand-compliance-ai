<?php
/**
 * Brand Compliance AI — Technical SEO, Security Hardening & Performance Module
 * Aligned with INS3281 Lecture 08 (Tuning and Securing Website):
 *  - On-Page & Technical SEO: JSON-LD Schema (SoftwareApplication + Organization),
 *    canonical / meta / Open Graph / Twitter fallbacks (yields cleanly when Yoast SEO is active),
 *    smart robots.txt & strict X-Robots-Tag: noindex, nofollow on private compliance endpoints.
 *  - Security Hardening: Built-in Limit Login Attempts (brute-force protection), XML-RPC disabled,
 *    WP version hidden, hardened HTTP security headers.
 *  - Homepage SEO Upgrade: Semantic H1/H2/H3 public overview for client & search engine indexing.
 */

if (!defined('ABSPATH')) {
    exit;
}

class BCAI_SEO_Security {

    const MAX_LOGIN_ATTEMPTS  = 5;
    const LOCKOUT_SECONDS     = 900; // 15 minutes
    const HOMEPAGE_OPT_VER    = 'bcai_seo_homepage_version';
    const CURRENT_HOME_VER    = '2.0';

    public static function init() {
        // Security hardening (Lecture 08 Slides 5 & 16)
        add_filter('xmlrpc_enabled', '__return_false');
        remove_action('wp_head', 'wp_generator');
        remove_action('wp_head', 'wlwmanifest_link');
        remove_action('wp_head', 'rsd_link');
        add_action('send_headers', array(__CLASS__, 'send_security_and_robots_headers'));

        // Built-in Limit Login Attempts (brute-force lockout)
        add_filter('authenticate', array(__CLASS__, 'check_login_lockout'), 30, 3);
        add_action('wp_login_failed', array(__CLASS__, 'record_failed_login'), 10, 1);
        add_action('wp_login', array(__CLASS__, 'clear_failed_login'), 10, 2);

        // Technical SEO (Lecture 08 Slides 13–15)
        add_filter('robots_txt', array(__CLASS__, 'filter_robots_txt'), 99, 2);
        add_action('wp_head', array(__CLASS__, 'output_seo_head_tags'), 5);
        add_action('wp_head', array(__CLASS__, 'output_json_ld_schema'), 20);

        // Ensure private admin-post compliance endpoints emit X-Robots-Tag: noindex
        add_action('admin_post_bcai_serve_artwork', array(__CLASS__, 'emit_private_noindex_header'), 1);
        add_action('admin_post_bcai_download_released_asset', array(__CLASS__, 'emit_private_noindex_header'), 1);
        add_action('admin_post_bcai_download_reference_document', array(__CLASS__, 'emit_private_noindex_header'), 1);

        // One-time upgrade of static Home page content to SEO-structured landing copy
        add_action('init', array(__CLASS__, 'maybe_upgrade_seo_homepage'), 25);
    }

    /**
     * Detect whether Yoast SEO is active so we never emit duplicate meta/OG tags.
     */
    public static function is_yoast_active() {
        return defined('WPSEO_VERSION') || class_exists('WPSEO_Frontend', false);
    }

    /**
     * Detect whether current frontend request is a private/member-only route.
     */
    private static function is_private_frontend_route() {
        if (is_admin() || (isset($GLOBALS['pagenow']) && $GLOBALS['pagenow'] === 'wp-login.php')) {
            return true;
        }
        if (is_page('campaign-reference-documents')) {
            return true;
        }
        $uri = isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '';
        return strpos($uri, 'campaign-reference-documents') !== false;
    }

    /**
     * Send hardened HTTP security headers and noindex headers on private pages.
     */
    public static function send_security_and_robots_headers() {
        if (headers_sent()) {
            return;
        }
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: SAMEORIGIN');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('Permissions-Policy: camera=(), microphone=(), geolocation=()');

        if (self::is_private_frontend_route()) {
            header('X-Robots-Tag: noindex, nofollow, noarchive', true);
        }
    }

    public static function emit_private_noindex_header() {
        if (!headers_sent()) {
            header('X-Robots-Tag: noindex, nofollow, noarchive', true);
        }
    }

    /**
     * Customize virtual robots.txt: allow public pages & sitemaps, block private compliance routes.
     */
    public static function filter_robots_txt($output, $public) {
        if ('0' === (string) $public) {
            return $output;
        }

        $sitemap_url = self::is_yoast_active()
            ? home_url('/sitemap_index.xml')
            : home_url('/wp-sitemap.xml');

        $rules = array(
            'User-agent: *',
            'Allow: /',
            'Disallow: /wp-admin/',
            'Allow: /wp-admin/admin-ajax.php',
            'Disallow: /wp-login.php',
            'Disallow: /campaign-reference-documents/',
            'Disallow: /wp-content/uploads/bcai-private-artworks/',
            'Disallow: /wp-content/uploads/bcai-private-references/',
            'Disallow: /wp-content/uploads/bcai-protected/',
            'Disallow: /*?action=bcai_',
            '',
            'Sitemap: ' . esc_url_raw($sitemap_url),
            '',
        );

        return implode("\n", $rules);
    }

    /**
     * Output SEO meta tags & Open Graph / Twitter Cards (yields cleanly if Yoast SEO is active).
     */
    public static function output_seo_head_tags() {
        if (is_admin()) {
            return;
        }

        if (self::is_private_frontend_route()) {
            echo '<meta name="robots" content="noindex, nofollow, noarchive">' . "\n";
            return;
        }

        if (self::is_yoast_active()) {
            return;
        }

        $site_name = 'Brand Compliance AI';
        $title     = is_front_page()
            ? 'Brand Compliance AI | Enterprise Marketing Asset Governance & MAS Pre-Screening'
            : wp_get_document_title();
        $desc      = 'Enterprise WordPress compliance governance platform with Maker-Checker workflow, Google Gemini multimodal AI pre-screening, MAS financial advertising checks, SHA-256 print release receipts, and immutable audit trails.';
        $url       = is_front_page() ? home_url('/') : get_permalink();
        $og_image  = home_url('/wp-content/plugins/brand-compliance-ai/assets/images/vnuis-logo-full.png');

        echo '<meta name="description" content="' . esc_attr($desc) . '">' . "\n";
        echo '<meta name="robots" content="index, follow, max-image-preview:large">' . "\n";
        if ($url) {
            echo '<link rel="canonical" href="' . esc_url($url) . '">' . "\n";
            echo '<meta property="og:url" content="' . esc_url($url) . '">' . "\n";
        }
        echo '<meta property="og:type" content="website">' . "\n";
        echo '<meta property="og:site_name" content="' . esc_attr($site_name) . '">' . "\n";
        echo '<meta property="og:title" content="' . esc_attr($title) . '">' . "\n";
        echo '<meta property="og:description" content="' . esc_attr($desc) . '">' . "\n";
        echo '<meta property="og:image" content="' . esc_url($og_image) . '">' . "\n";
        echo '<meta name="twitter:card" content="summary_large_image">' . "\n";
        echo '<meta name="twitter:title" content="' . esc_attr($title) . '">' . "\n";
        echo '<meta name="twitter:description" content="' . esc_attr($desc) . '">' . "\n";
        echo '<meta name="twitter:image" content="' . esc_url($og_image) . '">' . "\n";
    }

    /**
     * Always emit rich SoftwareApplication + Organization JSON-LD Schema on the public Homepage.
     */
    public static function output_json_ld_schema() {
        if (is_admin() || self::is_private_frontend_route() || !is_front_page()) {
            return;
        }

        $logo_url = home_url('/wp-content/plugins/brand-compliance-ai/assets/images/vnuis-logo-full.png');
        $schema   = array(
            '@context' => 'https://schema.org',
            '@graph'   => array(
                array(
                    '@type'               => 'SoftwareApplication',
                    'name'                => 'Brand Compliance AI (MAM-DBS Platform)',
                    'applicationCategory' => 'BusinessApplication',
                    'operatingSystem'     => 'Web (WordPress CMS)',
                    'url'                 => home_url('/'),
                    'description'         => 'Marketing Asset Management and Brand Compliance AI governance platform featuring Maker-Checker segregation of duties, Google Gemini multimodal pre-screening against brand guidelines and MAS financial advertising rules, side-by-side version comparison, SHA-256 print release receipts, and immutable audit trails.',
                    'featureList'         => array(
                        'Role-Based Maker-Checker-Admin Governance',
                        'Google Gemini Multimodal AI Compliance Pre-Screening',
                        'MAS Financial Advertising & Foreign Logo Detection',
                        'Side-by-Side Version Comparison & Immutable Version History',
                        'SHA-256 Print Release Receipt & Protected Export',
                        'Immutable Governance Audit Trail & Prompt-Injection Defense',
                    ),
                ),
                array(
                    '@type' => 'Organization',
                    'name'  => 'VNU-IS Capstone Project 1 — Group 6 (Brand Compliance AI)',
                    'url'   => home_url('/'),
                    'logo'  => $logo_url,
                ),
            ),
        );

        echo '<script type="application/ld+json">' . wp_json_encode($schema, JSON_UNESCAPED_SLASHES) . '</script>' . "\n";
    }

    /**
     * Resolve client IP safely behind reverse proxies (Railway / Cloudflare / LocalWP).
     */
    private static function get_client_ip() {
        if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            $parts = explode(',', (string) $_SERVER['HTTP_X_FORWARDED_FOR']);
            $ip    = trim($parts[0]);
            if (filter_var($ip, FILTER_VALIDATE_IP)) {
                return $ip;
            }
        }
        return isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : '127.0.0.1';
    }

    private static function get_lockout_key($username) {
        return 'bcai_login_fail_' . md5(self::get_client_ip() . '|' . strtolower(trim((string) $username)));
    }

    public static function check_login_lockout($user, $username, $password) {
        if (empty($username)) {
            return $user;
        }
        $key  = self::get_lockout_key($username);
        $data = get_transient($key);
        if (is_array($data) && !empty($data['count']) && (int) $data['count'] >= self::MAX_LOGIN_ATTEMPTS) {
            $remaining = max(1, (int) ceil(((int) $data['expires'] - time()) / 60));
            return new WP_Error(
                'bcai_login_locked',
                sprintf(
                    '<strong>Security Notice:</strong> Too many failed login attempts. Access is temporarily locked for %d minute(s) to protect compliance accounts.',
                    $remaining
                )
            );
        }
        return $user;
    }

    public static function record_failed_login($username) {
        if (empty($username)) {
            return;
        }
        $key   = self::get_lockout_key($username);
        $data  = get_transient($key);
        $count = (is_array($data) && isset($data['count'])) ? ((int) $data['count'] + 1) : 1;
        set_transient(
            $key,
            array(
                'count'   => $count,
                'expires' => time() + self::LOCKOUT_SECONDS,
            ),
            self::LOCKOUT_SECONDS
        );
    }

    public static function clear_failed_login($user_login, $user) {
        delete_transient(self::get_lockout_key($user_login));
    }

    /**
     * Upgrade the static Front Page content once with rich semantic SEO copy (H1/H2/H3, alt tags, CTAs).
     */
    public static function maybe_upgrade_seo_homepage() {
        if (get_option(self::HOMEPAGE_OPT_VER) === self::CURRENT_HOME_VER) {
            return;
        }
        $front_id = (int) get_option('page_on_front');
        if ($front_id <= 0) {
            return;
        }
        $post = get_post($front_id);
        if (!$post || $post->post_type !== 'page') {
            return;
        }

        $login_url = wp_login_url();
        $ref_url   = home_url('/campaign-reference-documents/');
        $logo_url  = home_url('/wp-content/plugins/brand-compliance-ai/assets/images/vnuis-logo-full.png');

        $html = <<<HTML
<!-- wp:html -->
<div class="bcai-seo-landing">
  <section class="bcai-seo-hero">
    <div class="bcai-seo-hero-top">
      <img src="{$logo_url}" alt="VNU-IS Brand Compliance AI Platform Logo" width="240" height="58" loading="eager">
      <span class="bcai-seo-pill">INS3281 Capstone Project &middot; Group 6</span>
    </div>
    <h1>Brand Compliance AI — Marketing Asset Governance &amp; MAS Pre-Screening Platform</h1>
    <p class="bcai-seo-lead">
      <strong>Brand Compliance AI</strong> is an enterprise WordPress CMS governance platform built for regulated financial marketing teams. It enforces strict <strong>Maker–Checker–Admin segregation of duties</strong>, runs asynchronous <strong>Google Gemini multimodal AI pre-screening</strong> against official brand guidelines and <strong>MAS Financial Advertising Rules</strong>, and seals approved artwork with cryptographic <strong>SHA-256 Print Release Receipts</strong>.
    </p>
    <div class="bcai-seo-cta-row">
      <a class="bcai-seo-btn-primary" href="{$login_url}">Sign In to Governance Workspace</a>
      <a class="bcai-seo-btn-secondary" href="{$ref_url}">Campaign Reference Library</a>
    </div>
  </section>

  <section class="bcai-seo-grid" aria-label="Core Platform Modules">
    <article class="bcai-seo-card">
      <h2>1. Campaign &amp; Version Governance</h2>
      <p>Organize marketing campaigns with attached official brand guideline PDFs, isolated private artwork storage, immutable version history (<code>v1 → v2</code>), and visual <strong>Side-by-Side Version Comparison</strong> with AI score deltas.</p>
    </article>
    <article class="bcai-seo-card">
      <h2>2. Multimodal AI Pre-Screening</h2>
      <p>Asynchronous background scoring powered by <strong>Google Gemini</strong> evaluates every submitted asset across three mandatory checks: <strong>Foreign Logos</strong>, <strong>Brand &amp; Compliance Documents</strong>, and <strong>MAS Advertising Rules</strong>—with prompt-injection defense and Manual Review Fallback.</p>
    </article>
    <article class="bcai-seo-card">
      <h2>3. Independent Maker–Checker Sign-Off</h2>
      <p>Server-side role enforcement prevents uploaders from approving their own work. Checkers can inspect evidence, record justified append-only check overrides, reject with actionable comments, or approve compliant revisions.</p>
    </article>
    <article class="bcai-seo-card">
      <h2>4. Print Release &amp; Immutable Audit Trail</h2>
      <p>Administrators issue official print releases generating unique <strong>Release IDs (<code>REL-YYYYMMDD-XXXXXX</code>)</strong>, SHA-256 integrity digests, protected export downloads, Campaign Owner email alerts, and a tamper-evident audit timeline.</p>
    </article>
  </section>

  <section class="bcai-seo-workflow">
    <h2>End-to-End Compliance Workflow</h2>
    <ol class="bcai-seo-steps">
      <li><strong>Admin Setup:</strong> Create campaign, attach Brand Guidelines &amp; MAS rule PDFs, and assign separated Maker &amp; Checker accounts.</li>
      <li><strong>Maker Upload &amp; Async AI Pre-Screen:</strong> Upload draft artwork and submit for review; Gemini evaluates compliance asynchronously in the background.</li>
      <li><strong>Checker Review &amp; Iteration:</strong> Review AI evidence and rule citations, reject non-compliant drafts for v2 revision, or approve compliant artwork.</li>
      <li><strong>Admin Print Release:</strong> Lock the approved version, generate the SHA-256 Print Release Receipt, export the print-ready file, and notify the Campaign Owner.</li>
    </ol>
  </section>
</div>
<style>
  .bcai-seo-landing { max-width: 1080px; margin: 0 auto 36px; font-family: "IBM Plex Sans", -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif; color: #142E45; }
  .bcai-seo-hero { background: linear-gradient(135deg, #ffffff 0%, #f1f8f9 100%); border: 1px solid #d5e3eb; border-radius: 18px; padding: 34px 36px; box-shadow: 0 10px 28px rgba(20, 46, 69, 0.06); margin-bottom: 26px; }
  .bcai-seo-hero-top { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 14px; margin-bottom: 20px; }
  .bcai-seo-hero-top img { height: 52px; width: auto; display: block; }
  .bcai-seo-pill { padding: 6px 14px; border-radius: 999px; background: #e3f5f5; color: #087E83; font-size: 12.5px; font-weight: 700; letter-spacing: 0.02em; }
  .bcai-seo-hero h1 { font-size: clamp(26px, 3.2vw, 36px); line-height: 1.22; margin: 0 0 14px; color: #142E45; font-weight: 700; }
  .bcai-seo-lead { font-size: 16px; line-height: 1.65; color: #355066; margin: 0 0 24px; max-width: 900px; }
  .bcai-seo-cta-row { display: flex; flex-wrap: wrap; gap: 12px; }
  .bcai-seo-btn-primary { display: inline-block; padding: 12px 22px; border-radius: 10px; background: #087E83; color: #ffffff !important; font-weight: 600; text-decoration: none; transition: background 0.15s ease; }
  .bcai-seo-btn-primary:hover { background: #066367; }
  .bcai-seo-btn-secondary { display: inline-block; padding: 12px 22px; border-radius: 10px; background: #ffffff; color: #142E45 !important; border: 1.5px solid #cbd9e3; font-weight: 600; text-decoration: none; }
  .bcai-seo-btn-secondary:hover { border-color: #087E83; color: #087E83 !important; }
  .bcai-seo-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 18px; margin-bottom: 26px; }
  .bcai-seo-card { background: #ffffff; border: 1px solid #dce6ee; border-radius: 14px; padding: 22px 24px; box-shadow: 0 4px 14px rgba(20, 46, 69, 0.04); }
  .bcai-seo-card h2 { font-size: 17.5px; margin: 0 0 10px; color: #142E45; }
  .bcai-seo-card p { margin: 0; font-size: 14.5px; line-height: 1.6; color: #435e73; }
  .bcai-seo-workflow { background: #142E45; color: #ffffff; border-radius: 16px; padding: 28px 32px; }
  .bcai-seo-workflow h2 { color: #ffffff; margin: 0 0 16px; font-size: 20px; }
  .bcai-seo-steps { margin: 0; padding-left: 20px; display: grid; gap: 10px; font-size: 14.5px; line-height: 1.6; color: #d8e7f0; }
  .bcai-seo-steps strong { color: #7be3e6; }
  @media (max-width: 780px) { .bcai-seo-grid { grid-template-columns: 1fr; } .bcai-seo-hero { padding: 24px 20px; } }
</style>
<!-- /wp:html -->
HTML;

        wp_update_post(
            array(
                'ID'           => $front_id,
                'post_title'   => 'Brand Compliance AI',
                'post_content' => $html,
            )
        );
        update_option(self::HOMEPAGE_OPT_VER, self::CURRENT_HOME_VER, false);
    }
}

BCAI_SEO_Security::init();
