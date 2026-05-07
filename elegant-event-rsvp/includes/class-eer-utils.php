<?php

if (! defined('ABSPATH')) {
    exit;
}

class EER_Utils
{
    public static function now_mysql()
    {
        return current_time('mysql');
    }

    public static function normalize_slug($value)
    {
        return sanitize_title($value);
    }

    public static function normalize_public_url($value)
    {
        $value = trim((string) $value);
        return $value ? esc_url_raw($value) : '';
    }

    public static function site_timezone()
    {
        return wp_timezone();
    }

    public static function get_settings()
    {
        $defaults = [
            'recaptcha_site_key'        => '',
            'recaptcha_secret_key'      => '',
            'recaptcha_score_threshold' => '0.5',
            'rate_limit_minutes'        => '30',
            'email_from_name'           => get_bloginfo('name'),
            'email_from_address'        => get_option('admin_email'),
            'honeypot_field_name'       => 'website_url_confirm',
            'delete_data_on_uninstall'  => '0',
        ];

        return wp_parse_args((array) get_option('eer_settings', []), $defaults);
    }

    public static function clean_emails($emails)
    {
        $items = preg_split('/[,\r\n]+/', (string) $emails);
        $items = array_filter(array_map('trim', $items));
        $items = array_filter($items, 'is_email');
        return array_values(array_unique($items));
    }

    public static function format_datetime_local($datetime)
    {
        if (empty($datetime)) {
            return '';
        }

        try {
            $dt = new DateTime($datetime, self::site_timezone());
            return $dt->format('Y-m-d\TH:i');
        } catch (Exception $e) {
            return '';
        }
    }

    public static function format_datetime_human($datetime)
    {
        if (empty($datetime)) {
            return '—';
        }
        try {
            $dt = new DateTime($datetime, self::site_timezone());
            return $dt->format('Y-m-d H:i');
        } catch (Exception $e) {
            return (string) $datetime;
        }
    }

    public static function event_cutoff_datetime($event)
    {
        try {
            if (! empty($event['cutoff_datetime'])) {
                return new DateTime($event['cutoff_datetime'], self::site_timezone());
            }

            if (! empty($event['event_date'])) {
                $date = new DateTime($event['event_date'], self::site_timezone());
                $days = isset($event['close_days_before']) ? (int) $event['close_days_before'] : 0;
                if ($days > 0) {
                    $date->modify('-' . $days . ' days');
                }
                $date->setTime(0, 0, 0);
                return $date;
            }
        } catch (Exception $e) {
            return null;
        }

        return null;
    }

    public static function is_event_open($event)
    {
        if (empty($event['is_active'])) {
            return false;
        }

        $cutoff = self::event_cutoff_datetime($event);
        if (! $cutoff) {
            return true;
        }

        try {
            $now = new DateTime('now', self::site_timezone());
            return $now < $cutoff;
        } catch (Exception $e) {
            return true;
        }
    }

    public static function current_page_slug()
    {
        if (is_front_page()) {
            return 'home';
        }

        $queried = get_queried_object();
        if ($queried && ! empty($queried->post_name)) {
            return sanitize_title($queried->post_name);
        }
        return '';
    }

    public static function get_client_ip()
    {
        $keys = ['HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'REMOTE_ADDR'];
        foreach ($keys as $key) {
            if (! empty($_SERVER[$key])) {
                $value = sanitize_text_field(wp_unslash($_SERVER[$key]));
                if ('HTTP_X_FORWARDED_FOR' === $key && false !== strpos($value, ',')) {
                    $parts = array_map('trim', explode(',', $value));
                    $value = $parts[0] ?? '';
                }
                return substr($value, 0, 100);
            }
        }
        return '';
    }

    public static function get_user_agent()
    {
        return isset($_SERVER['HTTP_USER_AGENT']) ? substr(sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])), 0, 1000) : '';
    }

    public static function normalize_phone($phone)
    {
        return preg_replace('/\D+/', '', (string) $phone);
    }

    public static function get_fingerprint($event_id, $invite_code, $name, $phone, $ip)
    {
        return md5(implode('|', [
            (int) $event_id,
            strtoupper((string) $invite_code),
            strtolower(trim((string) $name)),
            self::normalize_phone($phone),
            (string) $ip,
        ]));
    }

    public static function invite_usage_modes()
    {
        return [
            'single'   => __('Una sola confirmación', 'elegant-event-rsvp'),
            'reusable' => __('Permitir editar después', 'elegant-event-rsvp'),
        ];
    }

    public static function sanitize_usage_mode($value)
    {
        $value = sanitize_key((string) $value);
        $modes = self::invite_usage_modes();
        return isset($modes[$value]) ? $value : 'single';
    }

    public static function distribution_modes()
    {
        return [
            'individual' => __('Enlace único (para una familia o grupo)', 'elegant-event-rsvp'),
            'shared'     => __('Enlace general (lo pueden usar varias personas)', 'elegant-event-rsvp'),
        ];
    }

    public static function sanitize_distribution_mode($value)
    {
        $value = sanitize_key((string) $value);
        $modes = self::distribution_modes();
        return isset($modes[$value]) ? $value : 'individual';
    }

    public static function invite_link_styles()
    {
        return [
            'short'  => __('Enlace corto y fácil de compartir', 'elegant-event-rsvp'),
            'secure' => __('Enlace seguro con token adicional', 'elegant-event-rsvp'),
        ];
    }

    public static function sanitize_link_style($value, $default = 'short')
    {
        $value = sanitize_key((string) $value);
        $styles = self::invite_link_styles();
        if (isset($styles[$value])) {
            return $value;
        }

        return isset($styles[$default]) ? $default : 'short';
    }

    public static function get_invite_link_style($invite, $default = 'secure')
    {
        return self::sanitize_link_style($invite['link_style'] ?? '', $default);
    }

    public static function generate_code($prefix = 'INV', $length = 6)
    {
        $prefix = strtoupper(preg_replace('/[^A-Z0-9]+/', '', (string) $prefix));
        if (! $prefix) {
            $prefix = 'INV';
        }

        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $random = '';
        $max = strlen($alphabet) - 1;

        for ($i = 0; $i < $length; $i++) {
            try {
                $random .= $alphabet[random_int(0, $max)];
            } catch (Exception $e) {
                $random .= $alphabet[wp_rand(0, $max)];
            }
        }

        return $prefix . '-' . $random;
    }

    public static function sanitize_event_ids($ids)
    {
        $ids = array_map('absint', (array) $ids);
        $ids = array_values(array_filter($ids));
        return array_values(array_unique($ids));
    }

    public static function get_user_assigned_event_ids($user_id = 0)
    {
        $user_id = $user_id ? (int) $user_id : get_current_user_id();
        if (! $user_id) {
            return [];
        }

        return self::sanitize_event_ids(get_user_meta($user_id, 'eer_assigned_event_ids', true));
    }

    public static function normalize_phone_hash($phone)
    {
        $digits = self::normalize_phone($phone);
        return $digits ? hash('sha256', $digits) : null;
    }

    public static function generate_token($length = 32)
    {
        $length = max(16, (int) $length);
        try {
            return substr(bin2hex(random_bytes((int) ceil($length / 2))), 0, $length);
        } catch (Exception $e) {
            return wp_generate_password($length, false, false);
        }
    }

    public static function get_event_public_url($event)
    {
        $custom = trim((string) ($event['public_url'] ?? ''));
        if ($custom) {
            return esc_url_raw($custom);
        }

        $slug = trim((string) ($event['slug'] ?? ''));
        if ('home' === $slug) {
            return home_url('/');
        }

        return home_url('/' . trailingslashit($slug));
    }

    public static function get_confirm_url($event, $invite, $style = null)
    {
        $url = self::get_event_public_url($event);
        $style = self::sanitize_link_style($style ?: self::get_invite_link_style($invite, 'secure'), 'secure');

        $args = [
            'invite' => $invite['code'] ?? '',
        ];

        if ('secure' === $style && ! empty($invite['access_token'])) {
            $args['access'] = $invite['access_token'];
        }

        return add_query_arg($args, $url);
    }

    public static function get_secure_pdf_url($event, $invite, $download = false, $style = null)
    {
        $style = self::sanitize_link_style($style ?: self::get_invite_link_style($invite, 'secure'), 'secure');

        $args = [
            'eer_pdf' => 1,
            'event'   => $event['slug'] ?? '',
            'invite'  => $invite['code'] ?? '',
        ];

        if ('secure' === $style && ! empty($invite['access_token'])) {
            $args['access'] = $invite['access_token'];
        }
        if ($download) {
            $args['download'] = 1;
        }

        return add_query_arg($args, home_url('/'));
    }

    public static function placeholders($response, $event, $invite = null)
    {
        $attendance_label = ! empty($response['attendance_status']) && 'yes' === $response['attendance_status']
            ? __('Sí asistirá', 'elegant-event-rsvp')
            : __('No asistirá', 'elegant-event-rsvp');

        return [
            '{{site_name}}'        => get_bloginfo('name'),
            '{{event_name}}'       => $event['name'] ?? '',
            '{{event_slug}}'       => $event['slug'] ?? '',
            '{{name}}'             => $response['name'] ?? '',
            '{{attendance_label}}' => $attendance_label,
            '{{guest_count}}'      => (string) ($response['guest_count'] ?? ''),
            '{{phone}}'            => $response['phone'] ?? '',
            '{{invite_code}}'      => $response['invite_code'] ?? '',
            '{{submitted_at}}'     => wp_date('Y-m-d H:i:s'),
            '{{admin_url}}'        => admin_url('admin.php?page=eer-responses'),
            '{{confirm_url}}'      => $invite ? self::get_confirm_url($event, $invite) : '',
            '{{pdf_url}}'          => $invite ? self::get_secure_pdf_url($event, $invite) : '',
        ];
    }

    public static function replace_placeholders($text, $response, $event, $invite = null)
    {
        return strtr((string) $text, self::placeholders($response, $event, $invite));
    }
}
