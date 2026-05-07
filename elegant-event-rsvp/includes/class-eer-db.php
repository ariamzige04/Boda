<?php

if (! defined('ABSPATH')) {
    exit;
}

class EER_DB
{
    public static function activate()
    {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $charset_collate = $wpdb->get_charset_collate();
        $events_table    = self::events_table();
        $invites_table   = self::invites_table();
        $responses_table = self::responses_table();
        $guests_table    = self::guests_table();

        $sql_events = "CREATE TABLE {$events_table} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            name VARCHAR(190) NOT NULL,
            slug VARCHAR(190) NOT NULL,
            public_url TEXT NULL,
            description TEXT NULL,
            event_date DATETIME NULL,
            cutoff_datetime DATETIME NULL,
            close_days_before SMALLINT UNSIGNED NOT NULL DEFAULT 7,
            notification_emails TEXT NULL,
            default_max_guests TINYINT UNSIGNED NOT NULL DEFAULT 1,
            default_pdf_attachment_id BIGINT UNSIGNED NULL,
            require_invite_code TINYINT(1) NOT NULL DEFAULT 1,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            success_message TEXT NULL,
            assigned_user_ids LONGTEXT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY slug (slug)
        ) {$charset_collate};";

        $sql_invites = "CREATE TABLE {$invites_table} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            event_id BIGINT UNSIGNED NOT NULL,
            code VARCHAR(100) NOT NULL,
            access_token VARCHAR(120) NULL,
            link_style VARCHAR(20) NOT NULL DEFAULT 'secure',
            distribution_mode VARCHAR(20) NOT NULL DEFAULT 'individual',
            usage_mode VARCHAR(20) NOT NULL DEFAULT 'single',
            label VARCHAR(200) NULL,
            max_guests TINYINT UNSIGNED NOT NULL DEFAULT 1,
            show_assigned_guests TINYINT(1) NOT NULL DEFAULT 1,
            pdf_attachment_id BIGINT UNSIGNED NULL,
            notes TEXT NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY event_code (event_id, code),
            KEY event_id (event_id),
            KEY distribution_mode (distribution_mode),
            KEY link_style (link_style)
        ) {$charset_collate};";

        $sql_responses = "CREATE TABLE {$responses_table} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            event_id BIGINT UNSIGNED NOT NULL,
            guest_id BIGINT UNSIGNED NULL,
            invite_id BIGINT UNSIGNED NULL,
            invite_code VARCHAR(100) NULL,
            name VARCHAR(200) NOT NULL,
            attendance_status VARCHAR(10) NOT NULL,
            guest_count TINYINT UNSIGNED NOT NULL DEFAULT 0,
            attendee_details LONGTEXT NULL,
            phone VARCHAR(50) NULL,
            phone_hash VARCHAR(64) NULL,
            ip_address VARCHAR(100) NULL,
            user_agent TEXT NULL,
            recaptcha_score DECIMAL(4,3) NULL,
            source_url TEXT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY event_id (event_id),
            KEY guest_id (guest_id),
            KEY invite_id (invite_id),
            KEY attendance_status (attendance_status),
            KEY invite_code (invite_code),
            KEY phone_hash (phone_hash),
            KEY created_at (created_at),
            UNIQUE KEY unique_invite_response (invite_id),
            UNIQUE KEY unique_shared_phone (event_id, invite_code, phone_hash)
        ) {$charset_collate};";

        $sql_guests = "CREATE TABLE {$guests_table} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            event_id BIGINT UNSIGNED NOT NULL,
            invite_id BIGINT UNSIGNED NULL,
            is_invite_slot TINYINT(1) NOT NULL DEFAULT 0,
            slot_index TINYINT UNSIGNED NULL,
            name VARCHAR(200) NOT NULL,
            email VARCHAR(190) NULL,
            phone VARCHAR(50) NULL,
            invitation_sent TINYINT(1) NOT NULL DEFAULT 0,
            sent_at DATETIME NULL,
            response_status VARCHAR(10) NULL,
            responded_at DATETIME NULL,
            notes TEXT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY event_id (event_id),
            KEY invite_id (invite_id),
            KEY invite_slot (invite_id, is_invite_slot, slot_index),
            KEY invitation_sent (invitation_sent),
            KEY response_status (response_status)
        ) {$charset_collate};";

        dbDelta($sql_events);
        dbDelta($sql_invites);
        dbDelta($sql_responses);
        dbDelta($sql_guests);

        self::maybe_fix_indexes($responses_table);
        self::maybe_backfill_invite_link_styles($invites_table);
        self::maybe_ensure_invite_display_column($invites_table);
        self::maybe_seed_defaults();
        self::register_roles_and_caps();
        self::schedule_cleanup();
        update_option('eer_db_version', EER_DB_VERSION);
    }

    protected static function maybe_fix_indexes($responses_table)
    {
        global $wpdb;
        $legacy = $wpdb->get_results($wpdb->prepare("SHOW INDEX FROM %i WHERE Key_name = 'unique_event_invite'", $responses_table));
        if (! empty($legacy)) {
            $wpdb->query($wpdb->prepare('ALTER TABLE %i DROP INDEX unique_event_invite', $responses_table));
        }
    }

    protected static function maybe_backfill_invite_link_styles($invites_table)
    {
        global $wpdb;

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT id, link_style FROM %i WHERE link_style IS NULL OR link_style = ''",
                $invites_table
            ),
            ARRAY_A
        );

        if (empty($rows)) {
            return;
        }

        foreach ($rows as $row) {
            $wpdb->update(
                $invites_table,
                [
                    'link_style' => 'secure',
                ],
                [
                    'id' => (int) $row['id'],
                ]
            );
        }
    }

    protected static function maybe_ensure_invite_display_column($invites_table)
    {
        global $wpdb;

        $column = $wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM %i LIKE %s", $invites_table, 'show_assigned_guests'));
        if (! $column) {
            $wpdb->query($wpdb->prepare('ALTER TABLE %i ADD show_assigned_guests TINYINT(1) NOT NULL DEFAULT 1 AFTER max_guests', $invites_table));
        }

        $wpdb->query($wpdb->prepare('UPDATE %i SET show_assigned_guests = 1 WHERE show_assigned_guests IS NULL', $invites_table));
    }

    public static function deactivate()
    {
        wp_clear_scheduled_hook('eer_cleanup_pdf_cache');
    }

    public static function register_roles_and_caps()
    {
        $role = get_role('administrator');
        if ($role && ! $role->has_cap('eer_manage')) {
            $role->add_cap('eer_manage');
        }

        add_role('eer_event_manager', __('Administrador de boda', 'elegant-event-rsvp'), [
            'read'       => true,
            'upload_files' => true,
            'eer_manage' => true,
        ]);
    }

    public static function schedule_cleanup()
    {
        if (! wp_next_scheduled('eer_cleanup_pdf_cache')) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', 'eer_cleanup_pdf_cache');
        }
    }

    public static function maybe_upgrade()
    {
        $installed = (string) get_option('eer_db_version', '0');
        if (version_compare($installed, EER_DB_VERSION, '<')) {
            self::activate();
        }
    }

    public static function maybe_seed_defaults()
    {
        $defaults = [
            'eer_settings' => [
                'recaptcha_site_key'        => '',
                'recaptcha_secret_key'      => '',
                'recaptcha_score_threshold' => '0.5',
                'rate_limit_minutes'        => '30',
                'email_from_name'           => get_bloginfo('name'),
                'email_from_address'        => get_option('admin_email'),
                'honeypot_field_name'       => 'website_url_confirm',
                'delete_data_on_uninstall'  => '0',
            ],
        ];

        foreach ($defaults as $key => $value) {
            if (false === get_option($key)) {
                add_option($key, $value);
            }
        }
    }

    public static function events_table()
    {
        global $wpdb;
        return $wpdb->prefix . 'eer_events';
    }

    public static function invites_table()
    {
        global $wpdb;
        return $wpdb->prefix . 'eer_invites';
    }

    public static function responses_table()
    {
        global $wpdb;
        return $wpdb->prefix . 'eer_responses';
    }

    public static function guests_table()
    {
        global $wpdb;
        return $wpdb->prefix . 'eer_guests';
    }
}
