<?php

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('BCAI_Private_Reference_Storage', false)) {
    final class BCAI_Private_Reference_Storage {
        const ACTION = 'bcai_download_reference';
        const MAX_FILE_SIZE = 26214400;
        const STORAGE_DIRECTORY = 'bcai-private-references';

        private static $mime_types = array(
            'pdf' => 'application/pdf',
            'doc' => 'application/msword',
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'webp' => 'image/webp'
        );

        public static function init() {
            add_action(
                'admin_post_' . self::ACTION,
                array(__CLASS__, 'handle_download')
            );
            add_action(
                'admin_post_nopriv_' . self::ACTION,
                array(__CLASS__, 'deny_unauthenticated')
            );
        }

        public static function get_storage_root($create = false) {
            $web_root = realpath(ABSPATH);

            if (!$web_root) {
                return new WP_Error(
                    'bcai_reference_web_root',
                    'The WordPress document root could not be resolved.'
                );
            }

            $root = dirname($web_root) .
                DIRECTORY_SEPARATOR . self::STORAGE_DIRECTORY;

            if (is_link($root)) {
                return new WP_Error(
                    'bcai_reference_storage_link',
                    'Private reference storage cannot be a symbolic link.'
                );
            }

            if ($create && !is_dir($root) && !wp_mkdir_p($root)) {
                return new WP_Error(
                    'bcai_reference_storage_create',
                    'Private reference storage could not be created.'
                );
            }

            if (!is_dir($root)) {
                return new WP_Error(
                    'bcai_reference_storage_missing',
                    'Private reference storage does not exist.'
                );
            }

            $resolved_root = realpath($root);

            if (!$resolved_root || !is_readable($resolved_root)) {
                return new WP_Error(
                    'bcai_reference_storage_path',
                    'Private reference storage could not be resolved.'
                );
            }

            $normalized_web_root = trailingslashit(
                strtolower(wp_normalize_path($web_root))
            );
            $normalized_storage = trailingslashit(
                strtolower(wp_normalize_path($resolved_root))
            );

            if (strpos($normalized_storage, $normalized_web_root) === 0) {
                return new WP_Error(
                    'bcai_reference_storage_public',
                    'Private reference storage must be outside the public web root.'
                );
            }

            if ($create && !is_writable($resolved_root)) {
                return new WP_Error(
                    'bcai_reference_storage_permissions',
                    'Private reference storage is not writable.'
                );
            }

            return $resolved_root;
        }

        public static function validate_storage_key($storage_key) {
            return is_string($storage_key) &&
                preg_match(
                    '/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}\.(pdf|doc|docx|jpg|jpeg|png|webp)$/',
                    $storage_key
                ) === 1;
        }

        public static function validate_file($file_path, $original_name) {
            if (!is_string($file_path) || !is_file($file_path) || !is_readable($file_path)) {
                return new WP_Error(
                    'bcai_reference_file_unreadable',
                    'The reference file could not be read.'
                );
            }

            if (!is_string($original_name) || $original_name === '') {
                return new WP_Error(
                    'bcai_reference_filename',
                    'The reference file name is invalid.'
                );
            }

            $extension = strtolower(pathinfo($original_name, PATHINFO_EXTENSION));

            if (!isset(self::$mime_types[$extension])) {
                return new WP_Error(
                    'bcai_reference_extension',
                    'The reference file extension is not supported.'
                );
            }

            $file_size = filesize($file_path);

            if ($file_size === false || $file_size < 1 || $file_size > self::MAX_FILE_SIZE) {
                return new WP_Error(
                    'bcai_reference_size',
                    'The reference file must be between 1 byte and 25 MB.'
                );
            }

            $signature_mime = self::detect_signature($file_path, $extension);

            if (is_wp_error($signature_mime)) {
                return $signature_mime;
            }

            $detected_mime = self::detect_mime($file_path);

            if (!$detected_mime) {
                $detected_mime = $signature_mime;
            }

            if (!self::mime_matches_extension($detected_mime, $extension)) {
                return new WP_Error(
                    'bcai_reference_mime',
                    'The reference file MIME type does not match its format.'
                );
            }

            return array(
                'extension' => $extension,
                'mime_type' => self::$mime_types[$extension],
                'size_bytes' => (int) $file_size
            );
        }

        public static function store_uploaded_file(
            $temporary_file,
            $original_name,
            $scope,
            $campaign_id = 0
        ) {
            if (!is_user_logged_in() || !current_user_can('manage_options')) {
                return new WP_Error(
                    'bcai_reference_upload_permission',
                    'Only administrators can store reference files.'
                );
            }

            $scope = self::normalize_scope($scope, $campaign_id);

            if (is_wp_error($scope)) {
                return $scope;
            }

            if (!is_string($temporary_file) || !is_uploaded_file($temporary_file)) {
                return new WP_Error(
                    'bcai_reference_upload',
                    'The reference upload could not be verified.'
                );
            }

            $validated_file = self::validate_file($temporary_file, $original_name);

            if (is_wp_error($validated_file)) {
                return $validated_file;
            }

            $directory = self::get_scope_directory(
                $scope['scope'],
                $scope['campaign_id'],
                true
            );

            if (is_wp_error($directory)) {
                return $directory;
            }

            $storage_key = strtolower(wp_generate_uuid4()) .
                '.' . $validated_file['extension'];

            if (!self::validate_storage_key($storage_key)) {
                return new WP_Error(
                    'bcai_reference_storage_key',
                    'A safe reference storage key could not be generated.'
                );
            }

            $destination = $directory . DIRECTORY_SEPARATOR . $storage_key;

            if (file_exists($destination) || !move_uploaded_file($temporary_file, $destination)) {
                return new WP_Error(
                    'bcai_reference_store',
                    'The reference file could not be stored privately.'
                );
            }

            $resolved_file = realpath($destination);
            $resolved_directory = realpath($directory);

            if (
                !$resolved_file ||
                !$resolved_directory ||
                strtolower(wp_normalize_path(dirname($resolved_file))) !==
                    strtolower(wp_normalize_path($resolved_directory)) ||
                !is_file($resolved_file) ||
                !is_readable($resolved_file)
            ) {
                if (!self::remove_stored_file($destination)) {
                    return new WP_Error(
                        'bcai_reference_cleanup',
                        'The stored reference file failed verification and could not be removed.'
                    );
                }

                return new WP_Error(
                    'bcai_reference_verify',
                    'The privately stored reference file could not be verified.'
                );
            }

            $stored_file = self::validate_file($resolved_file, $storage_key);

            if (is_wp_error($stored_file)) {
                if (!self::remove_stored_file($resolved_file)) {
                    return new WP_Error(
                        'bcai_reference_cleanup',
                        'The stored reference file failed validation and could not be removed.'
                    );
                }

                return $stored_file;
            }

            return array(
                'storage_key' => $storage_key,
                'mime_type' => $stored_file['mime_type'],
                'size_bytes' => $stored_file['size_bytes'],
                'original_name' => sanitize_file_name(
                    wp_basename($original_name)
                ),
                'scope' => $scope['scope'],
                'campaign_id' => $scope['campaign_id']
            );
        }

        public static function get_file(
            $storage_key,
            $scope,
            $campaign_id = 0
        ) {
            if (!self::validate_storage_key($storage_key)) {
                return new WP_Error(
                    'bcai_reference_storage_key',
                    'The reference storage key is invalid.'
                );
            }

            $scope = self::normalize_scope($scope, $campaign_id);

            if (is_wp_error($scope)) {
                return $scope;
            }

            $directory = self::get_scope_directory(
                $scope['scope'],
                $scope['campaign_id'],
                false
            );

            if (is_wp_error($directory)) {
                return $directory;
            }

            $candidate = $directory . DIRECTORY_SEPARATOR . $storage_key;
            $path = realpath($candidate);
            $resolved_directory = realpath($directory);

            if (
                !$path ||
                !$resolved_directory ||
                strtolower(wp_normalize_path(dirname($path))) !==
                    strtolower(wp_normalize_path($resolved_directory)) ||
                !is_file($path) ||
                !is_readable($path)
            ) {
                return new WP_Error(
                    'bcai_reference_file_missing',
                    'The private reference file could not be found.'
                );
            }

            $validated_file = self::validate_file($path, $storage_key);

            if (is_wp_error($validated_file)) {
                return $validated_file;
            }

            return array(
                'path' => $path,
                'mime_type' => $validated_file['mime_type'],
                'size_bytes' => $validated_file['size_bytes']
            );
        }

        public static function delete_file(
            $storage_key,
            $scope,
            $campaign_id = 0
        ) {
            if (!is_user_logged_in() || !current_user_can('manage_options')) {
                return new WP_Error(
                    'bcai_reference_delete_permission',
                    'Only administrators can remove a newly stored reference file.'
                );
            }

            if (!self::validate_storage_key($storage_key)) {
                return new WP_Error(
                    'bcai_reference_storage_key',
                    'The reference storage key is invalid.'
                );
            }

            $scope = self::normalize_scope($scope, $campaign_id);
            if (is_wp_error($scope)) {
                return $scope;
            }

            $directory = self::get_scope_directory(
                $scope['scope'],
                $scope['campaign_id'],
                false
            );
            if (is_wp_error($directory)) {
                return $directory;
            }

            $candidate = $directory . DIRECTORY_SEPARATOR . $storage_key;
            if (is_link($candidate)) {
                return new WP_Error(
                    'bcai_reference_file_link',
                    'A symbolic link cannot be removed as a reference file.'
                );
            }

            if (!file_exists($candidate)) {
                return true;
            }

            $path = realpath($candidate);
            $resolved_directory = realpath($directory);
            if (
                !$path ||
                !$resolved_directory ||
                strtolower(wp_normalize_path(dirname($path))) !==
                    strtolower(wp_normalize_path($resolved_directory)) ||
                !is_file($path)
            ) {
                return new WP_Error(
                    'bcai_reference_file_path',
                    'The reference file path could not be safely resolved.'
                );
            }

            wp_delete_file($path);
            if (file_exists($path)) {
                return new WP_Error(
                    'bcai_reference_file_remove',
                    'The newly stored reference file could not be removed.'
                );
            }

            return true;
        }

        public static function get_download_url(
            $storage_key,
            $scope,
            $campaign_id = 0
        ) {
            $scope = self::normalize_scope($scope, $campaign_id);

            if (
                is_wp_error($scope) ||
                !self::validate_storage_key($storage_key) ||
                !self::user_can_access_scope(
                    $scope['scope'],
                    $scope['campaign_id']
                ) ||
                !apply_filters(
                    'bcai_reference_storage_download_allowed',
                    false,
                    $storage_key,
                    $scope['scope'],
                    $scope['campaign_id']
                )
            ) {
                return '';
            }

            $url = add_query_arg(
                array(
                    'action' => self::ACTION,
                    'scope' => $scope['scope'],
                    'campaign_id' => $scope['campaign_id'],
                    'storage_key' => $storage_key
                ),
                admin_url('admin-post.php')
            );

            return wp_nonce_url(
                $url,
                self::get_nonce_action(
                    $scope['scope'],
                    $scope['campaign_id'],
                    $storage_key
                )
            );
        }

        public static function deny_unauthenticated() {
            wp_die(
                'You must be logged in to access this reference file.',
                '',
                array('response' => 401)
            );
        }

        public static function handle_download() {
            if (!is_user_logged_in()) {
                self::deny_unauthenticated();
            }

            $scope_value = isset($_GET['scope']) && is_string($_GET['scope'])
                ? sanitize_key(wp_unslash($_GET['scope']))
                : '';
            $campaign_id = isset($_GET['campaign_id'])
                ? absint($_GET['campaign_id'])
                : 0;
            $storage_key = isset($_GET['storage_key']) && is_string($_GET['storage_key'])
                ? strtolower(wp_unslash($_GET['storage_key']))
                : '';

            $scope = self::normalize_scope($scope_value, $campaign_id);

            if (
                is_wp_error($scope) ||
                !self::validate_storage_key($storage_key)
            ) {
                wp_die(
                    'The reference file request is invalid.',
                    '',
                    array('response' => 400)
                );
            }

            if (!self::user_can_access_scope($scope['scope'], $scope['campaign_id'])) {
                wp_die(
                    'You do not have permission to access this reference file.',
                    '',
                    array('response' => 403)
                );
            }

            $nonce = isset($_GET['_wpnonce']) && is_string($_GET['_wpnonce'])
                ? wp_unslash($_GET['_wpnonce'])
                : '';

            if (!wp_verify_nonce(
                $nonce,
                self::get_nonce_action(
                    $scope['scope'],
                    $scope['campaign_id'],
                    $storage_key
                )
            )) {
                wp_die(
                    'The reference file request could not be verified.',
                    '',
                    array('response' => 403)
                );
            }

            if (!apply_filters(
                'bcai_reference_storage_download_allowed',
                false,
                $storage_key,
                $scope['scope'],
                $scope['campaign_id']
            )) {
                wp_die(
                    'The reference file is not available.',
                    '',
                    array('response' => 404)
                );
            }

            $private_file = self::get_file(
                $storage_key,
                $scope['scope'],
                $scope['campaign_id']
            );

            if (is_wp_error($private_file)) {
                wp_die(
                    esc_html($private_file->get_error_message()),
                    '',
                    array('response' => 404)
                );
            }

            $handle = fopen($private_file['path'], 'rb');

            if (!$handle) {
                wp_die(
                    'The private reference file could not be opened.',
                    '',
                    array('response' => 404)
                );
            }

            $file_stats = fstat($handle);

            if (
                !$file_stats ||
                !isset($file_stats['size']) ||
                $file_stats['size'] < 1 ||
                $file_stats['size'] > self::MAX_FILE_SIZE
            ) {
                fclose($handle);
                wp_die(
                    'The private reference file could not be read.',
                    '',
                    array('response' => 404)
                );
            }

            nocache_headers();
            header('Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0');
            header('Pragma: no-cache');
            header('X-Content-Type-Options: nosniff');
            header('Content-Type: ' . $private_file['mime_type']);
            header(
                'Content-Disposition: attachment; filename="' .
                $storage_key . '"'
            );
            header('Content-Length: ' . (string) $file_stats['size']);

            if (fpassthru($handle) === false) {
                error_log(
                    'Brand Compliance AI: private reference download stream failed.'
                );
            }

            fclose($handle);
            exit;
        }

        private static function normalize_scope($scope, $campaign_id) {
            if (!is_string($scope)) {
                return new WP_Error(
                    'bcai_reference_scope',
                    'The reference scope is invalid.'
                );
            }

            if ($scope === 'system' && absint($campaign_id) === 0) {
                return array(
                    'scope' => 'system',
                    'campaign_id' => 0
                );
            }

            if ($scope === 'campaign' && absint($campaign_id) > 0) {
                return array(
                    'scope' => 'campaign',
                    'campaign_id' => absint($campaign_id)
                );
            }

            return new WP_Error(
                'bcai_reference_scope',
                'The reference scope is invalid.'
            );
        }

        private static function get_scope_directory(
            $scope,
            $campaign_id,
            $create
        ) {
            $scope = self::normalize_scope($scope, $campaign_id);

            if (is_wp_error($scope)) {
                return $scope;
            }

            $root = self::get_storage_root($create);

            if (is_wp_error($root)) {
                return $root;
            }

            if ($scope['scope'] === 'system') {
                $directory = $root . DIRECTORY_SEPARATOR . 'system';
                return self::resolve_directory($directory, $root, $create);
            }

            $campaigns_directory = $root . DIRECTORY_SEPARATOR . 'campaigns';
            $resolved_campaigns = self::resolve_directory(
                $campaigns_directory,
                $root,
                $create
            );

            if (is_wp_error($resolved_campaigns)) {
                return $resolved_campaigns;
            }

            $directory = $resolved_campaigns .
                DIRECTORY_SEPARATOR . (string) $scope['campaign_id'];

            return self::resolve_directory(
                $directory,
                $resolved_campaigns,
                $create
            );
        }

        private static function resolve_directory($directory, $parent, $create) {
            if (is_link($directory)) {
                return new WP_Error(
                    'bcai_reference_storage_link',
                    'Private reference storage cannot contain symbolic links.'
                );
            }

            if ($create && !is_dir($directory) && !wp_mkdir_p($directory)) {
                return new WP_Error(
                    'bcai_reference_storage_create',
                    'The private reference directory could not be created.'
                );
            }

            if (!is_dir($directory)) {
                return new WP_Error(
                    'bcai_reference_storage_missing',
                    'The private reference directory does not exist.'
                );
            }

            $resolved_directory = realpath($directory);
            $resolved_parent = realpath($parent);

            if (
                !$resolved_directory ||
                !$resolved_parent ||
                strtolower(wp_normalize_path(dirname($resolved_directory))) !==
                    strtolower(wp_normalize_path($resolved_parent)) ||
                !is_readable($resolved_directory) ||
                ($create && !is_writable($resolved_directory))
            ) {
                return new WP_Error(
                    'bcai_reference_storage_path',
                    'The private reference directory is not safely accessible.'
                );
            }

            return $resolved_directory;
        }

        private static function user_can_access_scope($scope, $campaign_id) {
            if (!is_user_logged_in()) {
                return false;
            }

            if (current_user_can('manage_options')) {
                return true;
            }

            if (
                !current_user_can('read') ||
                $scope !== 'campaign' ||
                absint($campaign_id) < 1 ||
                !function_exists('bcai_user_can_campaign')
            ) {
                return false;
            }

            return bcai_user_can_campaign(
                absint($campaign_id),
                array('Maker', 'Checker', 'Admin')
            );
        }

        private static function get_nonce_action(
            $scope,
            $campaign_id,
            $storage_key
        ) {
            return self::ACTION . '_' . $scope . '_' .
                absint($campaign_id) . '_' . $storage_key;
        }

        private static function detect_signature($file_path, $extension) {
            $handle = fopen($file_path, 'rb');

            if (!$handle) {
                return new WP_Error(
                    'bcai_reference_file_open',
                    'The reference file could not be inspected.'
                );
            }

            $signature = fread($handle, 12);
            fclose($handle);

            if ($extension === 'pdf') {
                if (!is_string($signature) || substr($signature, 0, 5) !== '%PDF-') {
                    return self::signature_error();
                }

                return 'application/pdf';
            }

            if ($extension === 'doc') {
                $compound_file_signature = "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1";
                $word_document_entry =
                    "W\0o\0r\0d\0D\0o\0c\0u\0m\0e\0n\0t\0\0\0";

                if (
                    substr((string) $signature, 0, 8) !== $compound_file_signature ||
                    !self::file_contains($file_path, $word_document_entry)
                ) {
                    return self::signature_error();
                }

                return 'application/msword';
            }

            if ($extension === 'docx') {
                if (substr((string) $signature, 0, 4) !== "PK\x03\x04") {
                    return self::signature_error();
                }

                $archive_valid = self::is_word_open_xml_archive($file_path);

                if (is_wp_error($archive_valid)) {
                    return $archive_valid;
                }

                if (!$archive_valid) {
                    return self::signature_error();
                }

                return self::$mime_types['docx'];
            }

            if ($extension === 'jpg' || $extension === 'jpeg') {
                if (substr((string) $signature, 0, 3) !== "\xFF\xD8\xFF") {
                    return self::signature_error();
                }

                $image = @getimagesize($file_path);

                if (
                    !is_array($image) ||
                    !isset($image['mime']) ||
                    $image['mime'] !== 'image/jpeg'
                ) {
                    return self::signature_error();
                }

                return 'image/jpeg';
            }

            if ($extension === 'png') {
                if (substr((string) $signature, 0, 8) !== "\x89PNG\x0D\x0A\x1A\x0A") {
                    return self::signature_error();
                }

                $image = @getimagesize($file_path);

                if (
                    !is_array($image) ||
                    !isset($image['mime']) ||
                    $image['mime'] !== 'image/png'
                ) {
                    return self::signature_error();
                }

                return 'image/png';
            }

            if ($extension === 'webp') {
                if (
                    substr((string) $signature, 0, 4) !== 'RIFF' ||
                    substr((string) $signature, 8, 4) !== 'WEBP'
                ) {
                    return self::signature_error();
                }

                $image = @getimagesize($file_path);

                if (
                    !is_array($image) ||
                    !isset($image['mime']) ||
                    $image['mime'] !== 'image/webp'
                ) {
                    return self::signature_error();
                }

                return 'image/webp';
            }

            return self::signature_error();
        }

        private static function detect_mime($file_path) {
            if (class_exists('finfo')) {
                $file_info = new finfo(FILEINFO_MIME_TYPE);
                $mime_type = $file_info->file($file_path);

                return is_string($mime_type) ? $mime_type : false;
            }

            if (function_exists('mime_content_type')) {
                $mime_type = mime_content_type($file_path);

                return is_string($mime_type) ? $mime_type : false;
            }

            return false;
        }

        private static function mime_matches_extension($mime_type, $extension) {
            $mime_type = strtolower($mime_type);
            $allowed_mimes = array(
                'pdf' => array(
                    'application/pdf',
                    'application/x-pdf',
                    'application/octet-stream'
                ),
                'doc' => array(
                    'application/msword',
                    'application/x-ole-storage',
                    'application/vnd.ms-office',
                    'application/x-cfb',
                    'application/cdfv2',
                    'application/octet-stream'
                ),
                'docx' => array(
                    'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                    'application/zip',
                    'application/x-zip',
                    'application/x-zip-compressed',
                    'application/octet-stream'
                ),
                'jpg' => array('image/jpeg', 'application/octet-stream'),
                'jpeg' => array('image/jpeg', 'application/octet-stream'),
                'png' => array('image/png', 'application/octet-stream'),
                'webp' => array('image/webp', 'application/octet-stream')
            );

            return isset($allowed_mimes[$extension]) &&
                in_array($mime_type, $allowed_mimes[$extension], true);
        }

        private static function is_word_open_xml_archive($file_path) {
            $pclzip_file = ABSPATH . 'wp-admin/includes/class-pclzip.php';

            if (!class_exists('PclZip', false) && is_file($pclzip_file)) {
                require_once $pclzip_file;
            }

            if (!class_exists('PclZip', false)) {
                return new WP_Error(
                    'bcai_reference_docx_validator',
                    'DOCX validation is unavailable on this server.'
                );
            }

            $archive = new PclZip($file_path);
            $entries = $archive->listContent();

            if (!is_array($entries)) {
                return false;
            }

            $has_content_types = false;
            $has_document = false;

            foreach ($entries as $entry) {
                if (!isset($entry['filename']) || !is_string($entry['filename'])) {
                    continue;
                }

                $entry_name = str_replace('\\', '/', $entry['filename']);

                if ($entry_name === '[Content_Types].xml') {
                    $has_content_types = true;
                } elseif ($entry_name === 'word/document.xml') {
                    $has_document = true;
                }
            }

            return $has_content_types && $has_document;
        }

        private static function file_contains($file_path, $needle) {
            $handle = fopen($file_path, 'rb');

            if (!$handle) {
                return false;
            }

            $carry = '';
            $overlap = max(0, strlen($needle) - 1);
            $found = false;

            while (!feof($handle)) {
                $chunk = fread($handle, 8192);

                if (!is_string($chunk) || $chunk === '') {
                    break;
                }

                $data = $carry . $chunk;

                if (strpos($data, $needle) !== false) {
                    $found = true;
                    break;
                }

                $carry = $overlap
                    ? substr($data, -$overlap)
                    : '';
            }

            fclose($handle);

            return $found;
        }

        private static function remove_stored_file($path) {
            if (is_file($path)) {
                wp_delete_file($path);
            }

            return !file_exists($path);
        }

        private static function signature_error() {
            return new WP_Error(
                'bcai_reference_signature',
                'The reference file signature does not match its extension.'
            );
        }
    }

    BCAI_Private_Reference_Storage::init();
}
