<?php

if (! defined('ABSPATH')) {
    exit;
}

class EER_Privacy
{
    public function hooks()
    {
        add_action('admin_init', [$this, 'register_privacy_content']);
        add_filter('wp_privacy_personal_data_exporters', [$this, 'register_exporter']);
        add_filter('wp_privacy_personal_data_erasers', [$this, 'register_eraser']);
    }

    public function register_privacy_content()
    {
        if (! function_exists('wp_add_privacy_policy_content')) {
            return;
        }

        $content  = '<p>' . esc_html__('Elegant Event RSVP almacena información relacionada con confirmaciones de asistencia a eventos, como nombre, teléfono, estado de asistencia, número de asistentes, personas asignadas/checklist de asistencia, dirección IP, navegador, fecha de respuesta y, opcionalmente, invitados con correo electrónico.', 'elegant-event-rsvp') . '</p>';
        $content .= '<p>' . esc_html__('Si se configura Google reCAPTCHA v3, el formulario envía datos técnicos a Google para validar intentos automatizados. Revisa también la política de privacidad y términos de Google.', 'elegant-event-rsvp') . '</p>';
        $content .= '<p>' . esc_html__('El plugin también puede almacenar PDFs de invitaciones y registros internos de administración del evento.', 'elegant-event-rsvp') . '</p>';

        wp_add_privacy_policy_content(__('Elegant Event RSVP', 'elegant-event-rsvp'), wp_kses_post($content));
    }

    public function register_exporter($exporters)
    {
        $exporters['elegant-event-rsvp-guests'] = [
            'exporter_friendly_name' => __('Elegant Event RSVP - Invitados', 'elegant-event-rsvp'),
            'callback'               => [$this, 'export_guest_data'],
        ];

        return $exporters;
    }

    public function register_eraser($erasers)
    {
        $erasers['elegant-event-rsvp-guests'] = [
            'eraser_friendly_name' => __('Elegant Event RSVP - Invitados', 'elegant-event-rsvp'),
            'callback'             => [$this, 'erase_guest_data'],
        ];

        return $erasers;
    }

    public function export_guest_data($email_address, $page = 1)
    {
        global $wpdb;

        $page = max(1, (int) $page);
        $limit = 200;
        $offset = ($page - 1) * $limit;
        $items = [];

        $rows = $wpdb->get_results($wpdb->prepare(
            'SELECT g.*, e.name AS event_name FROM %i g LEFT JOIN %i e ON e.id = g.event_id WHERE g.email = %s ORDER BY g.id ASC LIMIT %d OFFSET %d',
            EER_DB::guests_table(),
            EER_DB::events_table(),
            sanitize_email($email_address),
            $limit,
            $offset
        ), ARRAY_A);

        foreach ($rows as $row) {
            $items[] = [
                'group_id'    => 'elegant-event-rsvp',
                'group_label' => __('Elegant Event RSVP', 'elegant-event-rsvp'),
                'item_id'     => 'guest-' . (int) $row['id'],
                'data'        => [
                    ['name' => __('Evento', 'elegant-event-rsvp'), 'value' => $row['event_name'] ?? ''],
                    ['name' => __('Nombre', 'elegant-event-rsvp'), 'value' => $row['name'] ?? ''],
                    ['name' => __('Correo', 'elegant-event-rsvp'), 'value' => $row['email'] ?? ''],
                    ['name' => __('Teléfono', 'elegant-event-rsvp'), 'value' => $row['phone'] ?? ''],
                    ['name' => __('Estado de envío', 'elegant-event-rsvp'), 'value' => ! empty($row['invitation_sent']) ? __('Enviada', 'elegant-event-rsvp') : __('Pendiente', 'elegant-event-rsvp')],
                    ['name' => __('Estado de respuesta', 'elegant-event-rsvp'), 'value' => $row['response_status'] ?? ''],
                    ['name' => __('Notas', 'elegant-event-rsvp'), 'value' => $row['notes'] ?? ''],
                    ['name' => __('Creado', 'elegant-event-rsvp'), 'value' => $row['created_at'] ?? ''],
                ],
            ];
        }

        return [
            'data' => $items,
            'done' => count($rows) < $limit,
        ];
    }

    public function erase_guest_data($email_address, $page = 1)
    {
        global $wpdb;

        $updated = 0;
        $rows = $wpdb->get_results($wpdb->prepare(
            'SELECT id FROM %i WHERE email = %s LIMIT 200',
            EER_DB::guests_table(),
            sanitize_email($email_address)
        ), ARRAY_A);

        foreach ($rows as $row) {
            $result = $wpdb->update(EER_DB::guests_table(), [
                'name'       => __('Dato borrado', 'elegant-event-rsvp'),
                'email'      => null,
                'phone'      => null,
                'notes'      => null,
                'updated_at' => EER_Utils::now_mysql(),
            ], ['id' => (int) $row['id']]);

            if (false !== $result) {
                $updated++;
            }
        }

        return [
            'items_removed'  => $updated > 0,
            'items_retained' => false,
            'messages'       => [],
            'done'           => true,
        ];
    }
}
