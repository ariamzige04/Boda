<?php

if (! defined('ABSPATH')) {
    exit;
}

class EER_Admin
{
    public function hooks()
    {
        add_action('admin_menu', [$this, 'admin_menu']);
        add_action('admin_init', [$this, 'restrict_event_manager_area'], 1);
        add_action('admin_init', [$this, 'handle_actions']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);
    }

    public function admin_menu()
    {
        $top_slug = 'eer-responses';

        add_menu_page(
            __('RSVP Eventos', 'elegant-event-rsvp'),
            __('RSVP Eventos', 'elegant-event-rsvp'),
            'eer_manage',
            $top_slug,
            [$this, 'render_responses_page'],
            'dashicons-calendar-alt',
            56
        );

        add_submenu_page($top_slug, __('Respuestas', 'elegant-event-rsvp'), __('Respuestas', 'elegant-event-rsvp'), 'eer_manage', 'eer-responses', [$this, 'render_responses_page']);
        add_submenu_page($top_slug, __('Eventos', 'elegant-event-rsvp'), __('Eventos', 'elegant-event-rsvp'), 'eer_manage', 'eer-events', [$this, 'render_events_page']);
        add_submenu_page($top_slug, __('Invitaciones', 'elegant-event-rsvp'), __('Invitaciones', 'elegant-event-rsvp'), 'eer_manage', 'eer-invites', [$this, 'render_invites_page']);

        if (current_user_can('manage_options')) {
            add_submenu_page($top_slug, __('Usuarios de boda', 'elegant-event-rsvp'), __('Usuarios de boda', 'elegant-event-rsvp'), 'manage_options', 'eer-event-users', [$this, 'render_event_users_page']);
            add_submenu_page($top_slug, __('Ajustes', 'elegant-event-rsvp'), __('Ajustes', 'elegant-event-rsvp'), 'manage_options', 'eer-settings', [$this, 'render_settings_page']);
        }

        // Compatibilidad hacia atrás para URLs antiguas: /wp-admin/admin.php?page=eer-dashboard.
        add_submenu_page(null, __('Resumen', 'elegant-event-rsvp'), __('Resumen', 'elegant-event-rsvp'), 'eer_manage', 'eer-dashboard', [$this, 'render_responses_page']);
    }

    public function enqueue_assets($hook)
    {
        if (false === strpos((string) $hook, 'eer-')) {
            return;
        }

        wp_enqueue_style('eer-admin', EER_PLUGIN_URL . 'assets/css/admin.css', [], EER_PLUGIN_VERSION);
        wp_enqueue_script('eer-admin', EER_PLUGIN_URL . 'assets/js/admin.js', [], EER_PLUGIN_VERSION, true);
    }

    public function restrict_event_manager_area()
    {
        if (! is_admin() || ! current_user_can('eer_manage') || current_user_can('manage_options')) {
            return;
        }

        if (wp_doing_ajax()) {
            return;
        }

        $page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
        if ($page && 0 === strpos($page, 'eer-')) {
            return;
        }

        wp_safe_redirect(admin_url('admin.php?page=eer-events'));
        exit;
    }

    public function handle_actions()
    {
        if (! is_admin() || ! current_user_can('eer_manage')) {
            return;
        }

        $action = '';
        if (isset($_POST['eer_action'])) {
            $action = sanitize_key(wp_unslash($_POST['eer_action']));
        } elseif (isset($_GET['eer_action'])) {
            $action = sanitize_key(wp_unslash($_GET['eer_action']));
        }

        if (! $action) {
            return;
        }

        switch ($action) {
            case 'save_event':
                $this->save_event();
                break;
            case 'delete_event':
                $this->delete_event();
                break;
            case 'save_invite':
                $this->save_invite();
                break;
            case 'delete_invite':
                $this->delete_invite();
                break;
            case 'delete_invites_bulk':
                $this->delete_invites_bulk();
                break;
            case 'export_invites':
                $this->export_invites();
                break;
            case 'download_invites_example_csv':
                $this->download_invites_example_csv();
                break;
            case 'import_invites':
                $this->import_invites();
                break;
            case 'generate_invites':
                $this->generate_invites();
                break;
            case 'save_guest':
                $this->save_guest();
                break;
            case 'delete_guest':
                $this->delete_guest();
                break;
            case 'toggle_guest_sent':
                $this->toggle_guest_sent();
                break;
            case 'import_guests':
                $this->import_guests();
                break;
            case 'export_guests':
                $this->export_guests();
                break;
            case 'download_guests_example_csv':
                $this->download_guests_example_csv();
                break;
            case 'generate_guest_invites':
                $this->generate_guest_invites();
                break;
            case 'save_settings':
                if (! current_user_can('manage_options')) {
                    wp_die(esc_html__('No tienes permisos para cambiar estos ajustes.', 'elegant-event-rsvp'));
                }
                $this->save_settings();
                break;
            case 'export_responses':
                $this->export_responses();
                break;
            case 'delete_response':
                $this->delete_response();
                break;
            case 'save_event_user':
                if (! current_user_can('manage_options')) {
                    wp_die(esc_html__('No tienes permisos para gestionar usuarios de boda.', 'elegant-event-rsvp'));
                }
                $this->save_event_user();
                break;
            case 'revoke_event_user':
                if (! current_user_can('manage_options')) {
                    wp_die(esc_html__('No tienes permisos para gestionar usuarios de boda.', 'elegant-event-rsvp'));
                }
                $this->revoke_event_user();
                break;
        }
    }

    public function render_dashboard_page()
    {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('No tienes permisos para ver esta página.', 'elegant-event-rsvp'));
        }

        global $wpdb;
        $events_table = EER_DB::events_table();
        $invites_table = EER_DB::invites_table();
        $guests_table = EER_DB::guests_table();
        $responses_table = EER_DB::responses_table();

        $events_count = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i', $events_table));
        $invites_count = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i', $invites_table));
        $guests_count = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i', $guests_table));
        $yes_count = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i WHERE attendance_status = %s', $responses_table, 'yes'));
        $attendees = (int) $wpdb->get_var($wpdb->prepare('SELECT COALESCE(SUM(guest_count), 0) FROM %i WHERE attendance_status = %s', $responses_table, 'yes'));

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                'SELECT r.*, e.name AS event_name, i.distribution_mode
                 FROM %i r
                 LEFT JOIN %i e ON e.id = r.event_id
                 LEFT JOIN %i i ON i.event_id = r.event_id AND i.code = r.invite_code
                 ORDER BY r.created_at DESC
                 LIMIT 50',
                $responses_table,
                $events_table,
                $invites_table
            ),
            ARRAY_A
        );

        echo '<div class="wrap eer-admin-wrap">';
        echo '<h1>' . esc_html__('Resumen', 'elegant-event-rsvp') . '</h1>';
        $this->maybe_render_notice();
        echo '<div class="eer-cards">';
        $this->stat_card(__('Eventos', 'elegant-event-rsvp'), (string) $events_count);
        $this->stat_card(__('Enlaces creados', 'elegant-event-rsvp'), (string) $invites_count);
        $this->stat_card(__('Invitados en lista', 'elegant-event-rsvp'), (string) $guests_count);
        $this->stat_card(__('Confirmaciones con sí', 'elegant-event-rsvp'), (string) $yes_count);
        $this->stat_card(__('Personas confirmadas', 'elegant-event-rsvp'), (string) $attendees);
        echo '</div>';

        echo '<div class="eer-panel">';
        echo '<h2>' . esc_html__('Respuestas recientes', 'elegant-event-rsvp') . '</h2>';
        echo '<table class="widefat fixed striped eer-table"><thead><tr>';
        echo '<th>' . esc_html__('Evento', 'elegant-event-rsvp') . '</th>';
        echo '<th>' . esc_html__('Nombre', 'elegant-event-rsvp') . '</th>';
        echo '<th>' . esc_html__('Asistencia', 'elegant-event-rsvp') . '</th>';
        echo '<th>' . esc_html__('Asistentes', 'elegant-event-rsvp') . '</th>';
        echo '<th>' . esc_html__('Código', 'elegant-event-rsvp') . '</th>';
        echo '<th>' . esc_html__('Tipo de enlace', 'elegant-event-rsvp') . '</th>';
        echo '<th>' . esc_html__('Fecha', 'elegant-event-rsvp') . '</th>';
        echo '</tr></thead><tbody>';
        if ($rows) {
            foreach ($rows as $row) {
                echo '<tr>';
                echo '<td>' . esc_html($row['event_name'] ?? '—') . '</td>';
                echo '<td>' . esc_html($row['name']) . '</td>';
                $attendance_label = __('No', 'elegant-event-rsvp');
                if ('yes' === ($row['attendance_status'] ?? '')) {
                    $attendance_label = __('Sí', 'elegant-event-rsvp');
                } elseif ('pending' === ($row['attendance_status'] ?? '')) {
                    $attendance_label = __('No ha contestado', 'elegant-event-rsvp');
                }
                echo '<td>' . esc_html($attendance_label) . '</td>';
                echo '<td>' . esc_html((string) $row['guest_count']) . '</td>';
                echo '<td><code>' . esc_html($row['invite_code'] ?: '—') . '</code></td>';
                echo '<td>' . esc_html(! empty($row['distribution_mode']) ? (EER_Utils::distribution_modes()[EER_Utils::sanitize_distribution_mode($row['distribution_mode'])] ?? '—') : '—') . '</td>';
                echo '<td>' . esc_html(EER_Utils::format_datetime_human($row['created_at'])) . '</td>';
                echo '</tr>';
            }
        } else {
            echo '<tr><td colspan="7">' . esc_html__('Aún no hay respuestas registradas.', 'elegant-event-rsvp') . '</td></tr>';
        }
        echo '</tbody></table></div></div>';
    }

    public function render_events_page()
    {
        $events = $this->get_accessible_events();
        if (empty($events)) {
            $this->render_empty_access_page(__('Aún no tienes eventos asignados.', 'elegant-event-rsvp'));
            return;
        }

        $default_event = $events[0];
        $edit_id = isset($_GET['edit']) ? absint($_GET['edit']) : 0;
        if (! current_user_can('manage_options') && ! $edit_id) {
            $edit_id = (int) $default_event['id'];
        }

        $event = [
            'id'                      => 0,
            'name'                    => '',
            'slug'                    => '',
            'public_url'              => '',
            'description'             => '',
            'event_date'              => '',
            'cutoff_datetime'         => '',
            'close_days_before'       => 7,
            'notification_emails'     => '',
            'default_max_guests'      => 1,
            'default_pdf_attachment_id' => 0,
            'require_invite_code'     => 1,
            'is_active'               => 1,
            'success_message'         => __('¡Gracias! Tu confirmación fue registrada correctamente.', 'elegant-event-rsvp'),
        ];

        if ($edit_id) {
            $loaded = $this->get_event($edit_id);
            if ($loaded) {
                $event = array_merge($event, $loaded);
            }
        } elseif (! current_user_can('manage_options')) {
            $event = array_merge($event, $default_event);
        }

        echo '<div class="wrap eer-admin-wrap">';
        echo '<h1>' . esc_html__('Eventos', 'elegant-event-rsvp') . '</h1>';
        $this->maybe_render_notice();
        echo '<div class="eer-grid">';

        echo '<div class="eer-panel">';
        echo '<h2>' . esc_html($event['id'] ? __('Editar evento', 'elegant-event-rsvp') : __('Nuevo evento', 'elegant-event-rsvp')) . '</h2>';
        echo '<form method="post" enctype="multipart/form-data">';
        wp_nonce_field('eer_save_event');
        echo '<input type="hidden" name="eer_action" value="save_event">';
        echo '<input type="hidden" name="id" value="' . esc_attr((string) $event['id']) . '">';
        $this->field_text('name', __('Nombre del evento', 'elegant-event-rsvp'), $event['name'], true);
        $this->field_text('slug', __('Nombre corto del enlace', 'elegant-event-rsvp'), $event['slug'], true, __('Ejemplo: boda-paola-jahziel. Usa home si el formulario estará en la página principal.', 'elegant-event-rsvp'));
        $this->field_text('public_url', __('URL donde está el formulario (opcional)', 'elegant-event-rsvp'), $event['public_url'], false, __('Ejemplo: https://tusitio.com/ o una página específica. Si la dejas vacía, se usará la ruta del nombre corto.', 'elegant-event-rsvp'));
        $this->field_textarea('description', __('Texto de apoyo (opcional)', 'elegant-event-rsvp'), $event['description']);
        $this->field_datetime('event_date', __('Fecha y hora del evento', 'elegant-event-rsvp'), EER_Utils::format_datetime_local($event['event_date']));
        $this->field_datetime('cutoff_datetime', __('Fecha límite manual (opcional)', 'elegant-event-rsvp'), EER_Utils::format_datetime_local($event['cutoff_datetime']), __('Si la llenas, esta fecha tendrá prioridad.', 'elegant-event-rsvp'));
        $this->field_number('close_days_before', __('Cerrar confirmaciones cuántos días antes', 'elegant-event-rsvp'), (int) $event['close_days_before'], 0, 365);
        $this->field_text('notification_emails', __('Correos que recibirán la notificación', 'elegant-event-rsvp'), $event['notification_emails'], false, __('Sepáralos con coma.', 'elegant-event-rsvp'));
        $this->field_number('default_max_guests', __('Máximo por defecto si no usas código', 'elegant-event-rsvp'), (int) $event['default_max_guests'], 1, 99);
        echo '<div class="eer-pdf-info-block">';
        echo '<h3>' . esc_html__('PDF base del evento', 'elegant-event-rsvp') . '</h3>';
        echo '<p class="description">' . esc_html__('Cuando agregues este PDF, el plugin integrará el enlace de confirmación dentro del documento para que el invitado pueda dar clic y abrir el formulario de confirmación.', 'elegant-event-rsvp') . '</p>';
        echo '<p><label for="default_event_pdf"><strong>' . esc_html__('Seleccionar PDF base del evento (opcional)', 'elegant-event-rsvp') . '</strong></label><br>';
        echo '<input type="file" name="default_event_pdf" id="default_event_pdf" accept="application/pdf"></p>';
        if (! empty($event['default_pdf_attachment_id'])) {
            $pdf_url = wp_get_attachment_url((int) $event['default_pdf_attachment_id']);
            echo '<p class="description">' . esc_html__('PDF actual:', 'elegant-event-rsvp') . ' <a href="' . esc_url($pdf_url) . '" target="_blank" rel="noopener">' . esc_html(basename((string) $pdf_url)) . '</a></p>';
            $this->field_checkbox('remove_default_event_pdf', __('Quitar PDF base', 'elegant-event-rsvp'), 0);
        }
        echo '</div>';
        $this->field_checkbox('require_invite_code', __('Pedir código o enlace especial para confirmar', 'elegant-event-rsvp'), (int) $event['require_invite_code']);
        $this->field_checkbox('is_active', __('Evento activo', 'elegant-event-rsvp'), (int) $event['is_active']);
        $this->field_textarea('success_message', __('Mensaje que verá la persona al enviar', 'elegant-event-rsvp'), $event['success_message']);
        submit_button($event['id'] ? __('Guardar cambios', 'elegant-event-rsvp') : __('Crear evento', 'elegant-event-rsvp'));
        echo '</form>';
        echo '</div>';

        echo '<div class="eer-panel">';
        echo '<h2>' . esc_html__('Eventos registrados', 'elegant-event-rsvp') . '</h2>';
        echo '<table class="widefat fixed striped eer-table"><thead><tr>';
        echo '<th>' . esc_html__('Nombre', 'elegant-event-rsvp') . '</th>';
        echo '<th>' . esc_html__('Slug', 'elegant-event-rsvp') . '</th>';
        echo '<th>' . esc_html__('Fecha evento', 'elegant-event-rsvp') . '</th>';
        echo '<th>' . esc_html__('Cierre', 'elegant-event-rsvp') . '</th>';
        echo '<th>' . esc_html__('PDF base', 'elegant-event-rsvp') . '</th>';
        echo '<th>' . esc_html__('Estado', 'elegant-event-rsvp') . '</th>';
        echo '<th>' . esc_html__('Acciones', 'elegant-event-rsvp') . '</th>';
        echo '</tr></thead><tbody>';
        foreach ($events as $row) {
            $edit_url = admin_url('admin.php?page=eer-events&edit=' . (int) $row['id']);
            $delete_url = wp_nonce_url(admin_url('admin.php?page=eer-events&eer_action=delete_event&id=' . (int) $row['id']), 'eer_delete_event');
            echo '<tr>';
            echo '<td>' . esc_html($row['name']) . '</td>';
            echo '<td><code>' . esc_html($row['slug']) . '</code></td>';
            echo '<td>' . esc_html(EER_Utils::format_datetime_human($row['event_date'])) . '</td>';
            echo '<td>' . esc_html(EER_Utils::format_datetime_human($row['cutoff_datetime'])) . '</td>';
            echo '<td>' . (! empty($row['default_pdf_attachment_id']) ? esc_html__('Sí', 'elegant-event-rsvp') : '—') . '</td>';
            echo '<td>' . (! empty($row['is_active']) ? esc_html__('Activo', 'elegant-event-rsvp') : esc_html__('Inactivo', 'elegant-event-rsvp')) . '</td>';
            echo '<td><a class="button button-small" href="' . esc_url($edit_url) . '">' . esc_html__('Editar', 'elegant-event-rsvp') . '</a>';
            if (current_user_can('manage_options')) {
                echo ' <a class="button button-small button-link-delete" href="' . esc_url($delete_url) . '" onclick="return confirm(\'' . esc_js(__('¿Eliminar este evento?', 'elegant-event-rsvp')) . '\');">' . esc_html__('Eliminar', 'elegant-event-rsvp') . '</a>';
            }
            echo '</td></tr>';
        }
        echo '</tbody></table></div></div></div>';
    }

    public function render_invites_page()
    {
        global $wpdb;

        $events = $this->get_accessible_events(['id', 'name', 'slug', 'public_url', 'default_pdf_attachment_id']);
        if (empty($events)) {
            $this->render_empty_access_page(__('Aún no tienes eventos asignados.', 'elegant-event-rsvp'));
            return;
        }

        $allowed_event_ids = array_map('intval', wp_list_pluck($events, 'id'));
        $selected_event = isset($_GET['event_id']) ? absint($_GET['event_id']) : (int) $events[0]['id'];
        if (! in_array($selected_event, $allowed_event_ids, true)) {
            $selected_event = (int) $events[0]['id'];
        }

        $edit_id = isset($_GET['edit']) ? absint($_GET['edit']) : 0;
        $invite = [
            'id'                => 0,
            'event_id'          => $selected_event,
            'code'              => '',
            'access_token'      => '',
            'link_style'        => 'short',
            'distribution_mode' => 'individual',
            'usage_mode'        => 'single',
            'label'             => '',
            'max_guests'        => 1,
            'show_assigned_guests' => 1,
            'pdf_attachment_id' => 0,
            'notes'             => '',
            'is_active'         => 1,
        ];

        if ($edit_id) {
            $loaded = $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE id = %d', EER_DB::invites_table(), $edit_id), ARRAY_A);
            if ($loaded && $this->current_user_can_access_event((int) $loaded['event_id'])) {
                $invite = array_merge($invite, $loaded);
                $selected_event = (int) $invite['event_id'];
            }
        }

        $where = $selected_event ? 'WHERE i.event_id = %d' : '';
        $invite_query = 'SELECT i.*, e.name AS event_name, e.slug AS event_slug, e.public_url AS public_url,
                (SELECT COUNT(*) FROM %i r WHERE r.invite_code = i.code AND r.event_id = i.event_id) AS responses_count,
                (SELECT COUNT(*) FROM %i g WHERE g.invite_id = i.id) AS assigned_guests_count
         FROM %i i
         LEFT JOIN %i e ON e.id = i.event_id
         ' . $where . '
         ORDER BY i.created_at DESC';
        $invite_params = [EER_DB::responses_table(), EER_DB::guests_table(), EER_DB::invites_table(), EER_DB::events_table()];
        if ($selected_event) {
            $invite_params[] = $selected_event;
        }
        $invites = $wpdb->get_results($wpdb->prepare($invite_query, $invite_params), ARRAY_A);
        $assigned_guests = $edit_id ? $this->get_invite_roster((int) $invite['id'], true) : [];
        if (! $edit_id && empty($invite['code'])) {
            $selected_event_data = null;
            foreach ($events as $event_item) {
                if ((int) $event_item['id'] === (int) $selected_event) {
                    $selected_event_data = $event_item;
                    break;
                }
            }
            $invite['code'] = $this->generate_unique_code($selected_event, $selected_event_data['slug'] ?? 'INV');
        }

        echo '<div class="wrap eer-admin-wrap">';
        echo '<h1>' . esc_html__('Invitaciones', 'elegant-event-rsvp') . '</h1>';
        $this->maybe_render_notice();

        echo '<div class="eer-inline-filter"><form method="get">';
        echo '<input type="hidden" name="page" value="eer-invites">';
        echo '<select name="event_id">';
        foreach ($events as $event) {
            echo '<option value="' . esc_attr((string) $event['id']) . '" ' . selected((int) $selected_event, (int) $event['id'], false) . '>' . esc_html($event['name']) . '</option>';
        }
        echo '</select> ';
        submit_button(__('Ver evento', 'elegant-event-rsvp'), 'secondary', '', false);
        echo '</form></div>';

        echo '<div class="eer-grid">';
        echo '<div class="eer-panel">';
        echo '<h2>' . esc_html($edit_id ? __('Editar enlace', 'elegant-event-rsvp') : __('Nuevo enlace o invitación', 'elegant-event-rsvp')) . '</h2>';
        echo '<form method="post" enctype="multipart/form-data">';
        wp_nonce_field('eer_save_invite');
        echo '<input type="hidden" name="eer_action" value="save_invite">';
        echo '<input type="hidden" name="id" value="' . esc_attr((string) $invite['id']) . '">';
        echo '<p><label><strong>' . esc_html__('Evento', 'elegant-event-rsvp') . '</strong><br><select name="event_id" required>';
        foreach ($events as $event) {
            echo '<option value="' . esc_attr((string) $event['id']) . '" ' . selected((int) $invite['event_id'], (int) $event['id'], false) . '>' . esc_html($event['name']) . '</option>';
        }
        echo '</select></label></p>';
        $this->field_select('distribution_mode', __('Cómo se usará este enlace', 'elegant-event-rsvp'), EER_Utils::distribution_modes(), EER_Utils::sanitize_distribution_mode($invite['distribution_mode']));
        $this->field_text('code', __('Código', 'elegant-event-rsvp'), $invite['code'], false, __('El sistema propone uno automáticamente, pero puedes modificarlo antes de guardar.', 'elegant-event-rsvp'));
        $this->field_text('label', __('Nombre del invitado o grupo (opcional)', 'elegant-event-rsvp'), $invite['label'], false, __('Ejemplo: Familia Ramírez, Mesa 4 o amigos del trabajo.', 'elegant-event-rsvp'));
        $this->field_number('max_guests', __('Máximo de personas permitidas', 'elegant-event-rsvp'), (int) $invite['max_guests'], 1, 99);
        echo '<div class="eer-roster-visibility-option" data-eer-roster-visibility-option>';
        $this->field_checkbox('show_assigned_guests', __('Mostrar los invitados permitidos en el formulario de confirmación', 'elegant-event-rsvp'), isset($invite['show_assigned_guests']) ? (int) $invite['show_assigned_guests'] : 1);
        echo '<p class="description">' . esc_html__('Si está activado, el invitado verá una lista para marcar quiénes asistirán. Si lo desactivas, solo verá el número de asistentes.', 'elegant-event-rsvp') . '</p>';
        echo '</div>';
        $this->render_invite_roster_fields($assigned_guests, (int) $invite['max_guests'], EER_Utils::sanitize_distribution_mode($invite['distribution_mode']));
        $this->field_select('usage_mode', __('¿Se puede volver a llenar este enlace?', 'elegant-event-rsvp'), EER_Utils::invite_usage_modes(), EER_Utils::sanitize_usage_mode($invite['usage_mode']));
        $this->field_select('link_style', __('Tipo de enlace a compartir', 'elegant-event-rsvp'), EER_Utils::invite_link_styles(), EER_Utils::sanitize_link_style($invite['link_style'] ?? 'short', 'short'));
        echo '<p class="description">' . esc_html__('Corto: comparte solo el código visible en la URL y se ve más limpio. Seguro: agrega un token adicional para mayor protección.', 'elegant-event-rsvp') . '</p>';
        echo '<p><label for="invite_pdf"><strong>' . esc_html__('PDF específico para este enlace (opcional)', 'elegant-event-rsvp') . '</strong></label><br>';
        echo '<input type="file" name="invite_pdf" id="invite_pdf" accept="application/pdf"></p>';
        if (! empty($invite['pdf_attachment_id'])) {
            $pdf_url = wp_get_attachment_url((int) $invite['pdf_attachment_id']);
            echo '<p class="description">' . esc_html__('PDF actual:', 'elegant-event-rsvp') . ' <a href="' . esc_url($pdf_url) . '" target="_blank" rel="noopener">' . esc_html(basename((string) $pdf_url)) . '</a></p>';
            $this->field_checkbox('remove_pdf', __('Quitar este PDF', 'elegant-event-rsvp'), 0);
        }
        $this->field_checkbox('use_event_default_pdf', __('Usar el PDF base del evento', 'elegant-event-rsvp'), 0);
        $this->field_textarea('notes', __('Notas internas (opcional)', 'elegant-event-rsvp'), $invite['notes']);
        echo '<p class="description">' . esc_html__('El enlace seguro se genera automáticamente al crear la invitación y se conserva al editar para no romper enlaces ya compartidos.', 'elegant-event-rsvp') . '</p>';
        $this->field_checkbox('is_active', __('Enlace activo', 'elegant-event-rsvp'), (int) $invite['is_active']);
        submit_button($edit_id ? __('Guardar cambios', 'elegant-event-rsvp') : __('Guardar enlace', 'elegant-event-rsvp'));
        echo '</form></div>';

        echo '<div class="eer-panel eer-panel-full">';
        echo '<h2>' . esc_html__('Listado de enlaces', 'elegant-event-rsvp') . '</h2>';
        echo '<form method="post">';
        wp_nonce_field('eer_delete_invites_bulk');
        echo '<input type="hidden" name="eer_action" value="delete_invites_bulk">';
        echo '<input type="hidden" name="event_id" value="' . esc_attr((string) $selected_event) . '">';
        echo '<p><button type="submit" class="button button-secondary" onclick="return confirm(\'' . esc_js(__('¿Eliminar los enlaces seleccionados?', 'elegant-event-rsvp')) . '\');">' . esc_html__('Eliminar seleccionados', 'elegant-event-rsvp') . '</button></p>';
        echo '<table class="widefat fixed striped eer-table"><thead><tr>';
        echo '<th style="width:36px"><input type="checkbox" onclick="document.querySelectorAll(\'.eer-bulk-invite\').forEach(function(cb){cb.checked=this.checked;}.bind(this));"></th>';
        echo '<th>' . esc_html__('Código', 'elegant-event-rsvp') . '</th>';
        echo '<th>' . esc_html__('Invitado o grupo', 'elegant-event-rsvp') . '</th>';
        echo '<th>' . esc_html__('Cómo se usa', 'elegant-event-rsvp') . '</th>';
        echo '<th>' . esc_html__('Tipo de enlace', 'elegant-event-rsvp') . '</th>';
        echo '<th>' . esc_html__('Máximo', 'elegant-event-rsvp') . '</th>';
        echo '<th>' . esc_html__('Personas asignadas', 'elegant-event-rsvp') . '</th>';
        echo '<th>' . esc_html__('Respuestas', 'elegant-event-rsvp') . '</th>';
        echo '<th>' . esc_html__('Compartir invitación', 'elegant-event-rsvp') . '</th>';
        echo '<th>' . esc_html__('Estado', 'elegant-event-rsvp') . '</th>';
        echo '<th>' . esc_html__('Acciones', 'elegant-event-rsvp') . '</th>';
        echo '</tr></thead><tbody>';
        if ($invites) {
            foreach ($invites as $row) {
                $edit_url = admin_url('admin.php?page=eer-invites&event_id=' . (int) $row['event_id'] . '&edit=' . (int) $row['id']);
                $delete_url = wp_nonce_url(admin_url('admin.php?page=eer-invites&event_id=' . (int) $row['event_id'] . '&eer_action=delete_invite&id=' . (int) $row['id']), 'eer_delete_invite');
                $event_data = [
                    'slug'       => $row['event_slug'] ?? '',
                    'public_url' => $row['public_url'] ?? '',
                ];
                $selected_link_style = EER_Utils::sanitize_link_style($row['link_style'] ?? 'secure', 'secure');
                $confirm_url = EER_Utils::get_confirm_url($event_data, $row, $selected_link_style);
                $pdf_url = ! empty($row['pdf_attachment_id']) ? EER_Utils::get_secure_pdf_url($event_data, $row, false, $selected_link_style) : '';
                $secure_page_url = EER_Utils::get_confirm_url($event_data, $row, 'secure');
                $secure_pdf_url = ! empty($row['pdf_attachment_id']) ? EER_Utils::get_secure_pdf_url($event_data, $row, false, 'secure') : '';
                echo '<tr>';
                echo '<td><input class="eer-bulk-invite" type="checkbox" name="invite_ids[]" value="' . esc_attr((string) $row['id']) . '"></td>';
                echo '<td><code>' . esc_html($row['code']) . '</code></td>';
                echo '<td>' . esc_html($row['label'] ?: '—') . '</td>';
                echo '<td>' . esc_html(EER_Utils::distribution_modes()[EER_Utils::sanitize_distribution_mode($row['distribution_mode'] ?? 'shared')] ?? '—') . '<br><span class="description">' . esc_html(EER_Utils::invite_usage_modes()[EER_Utils::sanitize_usage_mode($row['usage_mode'] ?? 'single')]) . '</span></td>';
                echo '<td><span class="eer-link-style-badge eer-link-style-' . esc_attr($selected_link_style) . '">' . esc_html(EER_Utils::invite_link_styles()[$selected_link_style] ?? $selected_link_style) . '</span></td>';
                echo '<td>' . esc_html((string) $row['max_guests']) . '</td>';
                echo '<td>' . ('shared' === EER_Utils::sanitize_distribution_mode($row['distribution_mode'] ?? 'individual') ? esc_html__('No aplica', 'elegant-event-rsvp') : esc_html((string) ($row['assigned_guests_count'] ?? 0))) . '</td>';
                echo '<td>' . esc_html((string) $row['responses_count']) . '</td>';
                $share_modal_id = 'eer-share-modal-' . (int) $row['id'];
                $whatsapp_page_url = 'https://wa.me/?text=' . rawurlencode(sprintf(__('Te comparto la página para confirmar asistencia: %s', 'elegant-event-rsvp'), $confirm_url));
                $whatsapp_pdf_url = $pdf_url ? ('https://wa.me/?text=' . rawurlencode(sprintf(__('Te comparto la invitación en PDF: %s', 'elegant-event-rsvp'), $pdf_url))) : '';
                echo '<td><button type="button" class="button button-small button-primary eer-share-open" data-eer-share-target="' . esc_attr($share_modal_id) . '">' . esc_html__('Compartir', 'elegant-event-rsvp') . '</button>';
                echo '<div class="eer-share-modal" id="' . esc_attr($share_modal_id) . '" aria-hidden="true">';
                echo '<div class="eer-share-dialog" role="dialog" aria-modal="true" aria-labelledby="' . esc_attr($share_modal_id) . '-title">';
                echo '<button type="button" class="eer-share-close" data-eer-share-close aria-label="' . esc_attr__('Cerrar', 'elegant-event-rsvp') . '">×</button>';
                echo '<h3 id="' . esc_attr($share_modal_id) . '-title">' . esc_html__('Compartir invitación', 'elegant-event-rsvp') . '</h3>';
                echo '<p class="description">' . esc_html__('Elige qué quieres compartir. La página es para confirmar asistencia; el PDF es la invitación visual.', 'elegant-event-rsvp') . '</p>';
                echo '<div class="eer-share-section"><h4>' . esc_html__('Página para confirmar asistencia', 'elegant-event-rsvp') . '</h4>';
                echo '<div class="eer-share-actions"><a class="button" href="' . esc_url($confirm_url) . '" target="_blank" rel="noopener">' . esc_html__('Abrir página', 'elegant-event-rsvp') . '</a>';
                echo '<button type="button" class="button eer-copy-link" data-eer-copy="' . esc_attr($confirm_url) . '">' . esc_html__('Copiar enlace', 'elegant-event-rsvp') . '</button>';
                echo '<a class="button" href="' . esc_url($whatsapp_page_url) . '" target="_blank" rel="noopener">' . esc_html__('Enviar por WhatsApp', 'elegant-event-rsvp') . '</a></div></div>';
                if ($pdf_url) {
                    echo '<div class="eer-share-section"><h4>' . esc_html__('Invitación en PDF', 'elegant-event-rsvp') . '</h4>';
                    echo '<div class="eer-share-actions"><a class="button" href="' . esc_url($pdf_url) . '" target="_blank" rel="noopener">' . esc_html__('Abrir PDF', 'elegant-event-rsvp') . '</a>';
                    echo '<button type="button" class="button eer-copy-link" data-eer-copy="' . esc_attr($pdf_url) . '">' . esc_html__('Copiar enlace del PDF', 'elegant-event-rsvp') . '</button>';
                    echo '<a class="button" href="' . esc_url($whatsapp_pdf_url) . '" target="_blank" rel="noopener">' . esc_html__('Enviar PDF por WhatsApp', 'elegant-event-rsvp') . '</a></div></div>';
                }
                if ('short' === $selected_link_style) {
                    echo '<div class="eer-share-section eer-share-section-muted"><h4>' . esc_html__('Versión protegida opcional', 'elegant-event-rsvp') . '</h4>';
                    echo '<p class="description">' . esc_html__('Úsala solo si necesitas compartir con protección adicional.', 'elegant-event-rsvp') . '</p>';
                    echo '<div class="eer-share-actions"><a class="button" href="' . esc_url($secure_page_url) . '" target="_blank" rel="noopener">' . esc_html__('Abrir página protegida', 'elegant-event-rsvp') . '</a>';
                    echo '<button type="button" class="button eer-copy-link" data-eer-copy="' . esc_attr($secure_page_url) . '">' . esc_html__('Copiar página protegida', 'elegant-event-rsvp') . '</button>';
                    if ($secure_pdf_url) {
                        echo '<button type="button" class="button eer-copy-link" data-eer-copy="' . esc_attr($secure_pdf_url) . '">' . esc_html__('Copiar PDF protegido', 'elegant-event-rsvp') . '</button>';
                    }
                    echo '</div></div>';
                }
                echo '<div class="eer-share-footer"><button type="button" class="button" data-eer-share-close>' . esc_html__('Cerrar', 'elegant-event-rsvp') . '</button></div>';
                echo '</div></div></td>';
                echo '<td>' . (! empty($row['is_active']) ? esc_html__('Activo', 'elegant-event-rsvp') : esc_html__('Inactivo', 'elegant-event-rsvp')) . '</td>';
                echo '<td><a class="button button-small" href="' . esc_url($edit_url) . '">' . esc_html__('Editar', 'elegant-event-rsvp') . '</a> <a class="button button-small button-link-delete" href="' . esc_url($delete_url) . '" onclick="return confirm(\'' . esc_js(__('¿Eliminar este enlace?', 'elegant-event-rsvp')) . '\');">' . esc_html__('Eliminar', 'elegant-event-rsvp') . '</a></td>';
                echo '</tr>';
            }
        } else {
            echo '<tr><td colspan="11">' . esc_html__('Aún no hay enlaces creados para este evento.', 'elegant-event-rsvp') . '</td></tr>';
        }
        echo '</tbody></table></form></div></div></div>';
    }

    public function render_guests_page()
    {
        $events = $this->get_accessible_events(['id', 'name']);
        if (empty($events)) {
            $this->render_empty_access_page(__('Aún no tienes eventos asignados.', 'elegant-event-rsvp'));
            return;
        }

        $allowed_event_ids = array_map('intval', wp_list_pluck($events, 'id'));
        $selected_event = isset($_GET['event_id']) ? absint($_GET['event_id']) : (int) $events[0]['id'];
        if (! in_array($selected_event, $allowed_event_ids, true)) {
            $selected_event = (int) $events[0]['id'];
        }

        echo '<div class="wrap eer-admin-wrap">';
        echo '<h1>' . esc_html__('Invitados', 'elegant-event-rsvp') . '</h1>';
        $this->maybe_render_notice();
        echo '<div class="eer-panel">';
        echo '<h2>' . esc_html__('Gestión simplificada', 'elegant-event-rsvp') . '</h2>';
        echo '<p>' . esc_html__('La captura de invitados ahora se administra desde “Invitaciones” para evitar duplicar formularios e importadores técnicos.', 'elegant-event-rsvp') . '</p>';
        echo '<p><a class="button button-primary" href="' . esc_url(admin_url('admin.php?page=eer-invites&event_id=' . (int) $selected_event)) . '">' . esc_html__('Ir a Invitaciones', 'elegant-event-rsvp') . '</a></p>';
        echo '</div></div>';
    }

    public function render_responses_page()
    {
        global $wpdb;

        $events = $this->get_accessible_events(['id', 'name']);
        if (empty($events)) {
            $this->render_empty_access_page(__('Aún no tienes eventos asignados.', 'elegant-event-rsvp'));
            return;
        }

        $allowed_event_ids = array_map('intval', wp_list_pluck($events, 'id'));
        $has_event_filter = array_key_exists('event_id', $_GET);
        $stored_event_id = (int) get_user_meta(get_current_user_id(), 'eer_last_responses_event_id', true);
        $event_id = $has_event_filter ? absint(wp_unslash($_GET['event_id'])) : $stored_event_id;
        if ($event_id && ! in_array($event_id, $allowed_event_ids, true)) {
            $event_id = 0;
        }
        if ($has_event_filter || $event_id) {
            update_user_meta(get_current_user_id(), 'eer_last_responses_event_id', (int) $event_id);
        }
        $status = isset($_GET['status']) ? sanitize_key(wp_unslash($_GET['status'])) : '';
        $search = isset($_GET['s']) ? sanitize_text_field(wp_unslash($_GET['s'])) : '';
        $date_from = isset($_GET['date_from']) ? sanitize_text_field(wp_unslash($_GET['date_from'])) : '';
        $date_to = isset($_GET['date_to']) ? sanitize_text_field(wp_unslash($_GET['date_to'])) : '';
        $invite_type = isset($_GET['invite_type']) ? sanitize_key(wp_unslash($_GET['invite_type'])) : '';

        if ('pending' === $status) {
            $rows = $this->get_pending_invite_rows($allowed_event_ids, $event_id, $invite_type, $search, $date_from, $date_to);
        } else {
            $where = ['1=1'];
            $params = [];
            $where[] = 'r.event_id IN (' . implode(',', array_fill(0, count($allowed_event_ids), '%d')) . ')';
            $params = array_merge($params, $allowed_event_ids);

            if ($event_id) {
                $where[] = 'r.event_id = %d';
                $params[] = $event_id;
            }
            if (in_array($status, ['yes', 'no'], true)) {
                $where[] = 'r.attendance_status = %s';
                $params[] = $status;
            }
            if (in_array($invite_type, ['individual', 'shared'], true)) {
                $where[] = 'i.distribution_mode = %s';
                $params[] = $invite_type;
            }
            if ($search) {
                $where[] = '(r.name LIKE %s OR r.phone LIKE %s OR r.invite_code LIKE %s OR g.name LIKE %s)';
                $wild = '%' . $wpdb->esc_like($search) . '%';
                $params = array_merge($params, [$wild, $wild, $wild, $wild]);
            }
            if ($date_from) {
                $where[] = 'DATE(r.created_at) >= %s';
                $params[] = $date_from;
            }
            if ($date_to) {
                $where[] = 'DATE(r.created_at) <= %s';
                $params[] = $date_to;
            }

            $sql = 'SELECT r.*, e.name AS event_name, g.name AS guest_name, i.distribution_mode
                    FROM %i r
                    LEFT JOIN %i e ON e.id = r.event_id
                    LEFT JOIN %i g ON g.id = r.guest_id
                    LEFT JOIN %i i ON i.event_id = r.event_id AND i.code = r.invite_code
                    WHERE ' . implode(' AND ', $where) . '
                    ORDER BY r.created_at DESC';

            $rows = $wpdb->get_results($wpdb->prepare($sql, array_merge([EER_DB::responses_table(), EER_DB::events_table(), EER_DB::guests_table(), EER_DB::invites_table()], $params)), ARRAY_A);
        }

        echo '<div class="wrap eer-admin-wrap">';
        echo '<h1>' . esc_html__('Respuestas', 'elegant-event-rsvp') . '</h1>';
        $this->maybe_render_notice();
        $this->render_responses_summary_cards($event_id ? [$event_id] : $allowed_event_ids);

        echo '<div class="eer-panel">';
        echo '<form method="get" class="eer-filter-grid">';
        $current_admin_page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : 'eer-responses';
        echo '<input type="hidden" name="page" value="' . esc_attr($current_admin_page ?: 'eer-responses') . '">';
        echo '<p><label><strong>' . esc_html__('Evento', 'elegant-event-rsvp') . '</strong><br><select name="event_id"><option value="0">' . esc_html__('Todos los eventos', 'elegant-event-rsvp') . '</option>';
        foreach ($events as $event) {
            echo '<option value="' . esc_attr((string) $event['id']) . '" ' . selected((int) $event_id, (int) $event['id'], false) . '>' . esc_html($event['name']) . '</option>';
        }
        echo '</select></label></p>';
        echo '<p><label><strong>' . esc_html__('Asistencia', 'elegant-event-rsvp') . '</strong><br><select name="status">';
        echo '<option value="">' . esc_html__('Todas', 'elegant-event-rsvp') . '</option>';
        echo '<option value="yes" ' . selected($status, 'yes', false) . '>' . esc_html__('Sí asistirá', 'elegant-event-rsvp') . '</option>';
        echo '<option value="no" ' . selected($status, 'no', false) . '>' . esc_html__('No asistirá', 'elegant-event-rsvp') . '</option>';
        echo '<option value="pending" ' . selected($status, 'pending', false) . '>' . esc_html__('No ha contestado', 'elegant-event-rsvp') . '</option>';
        echo '</select></label></p>';
        echo '<p><label><strong>' . esc_html__('Tipo de enlace', 'elegant-event-rsvp') . '</strong><br><select name="invite_type">';
        echo '<option value="">' . esc_html__('Todos', 'elegant-event-rsvp') . '</option>';
        foreach (EER_Utils::distribution_modes() as $key => $label) {
            echo '<option value="' . esc_attr((string) $key) . '" ' . selected($invite_type, $key, false) . '>' . esc_html($label) . '</option>';
        }
        echo '</select></label></p>';
        echo '<p><label><strong>' . esc_html__('Buscar', 'elegant-event-rsvp') . '</strong><br><input type="search" name="s" value="' . esc_attr($search) . '" placeholder="' . esc_attr__('Nombre, teléfono o código', 'elegant-event-rsvp') . '"></label></p>';
        echo '<p><label><strong>' . esc_html__('Desde', 'elegant-event-rsvp') . '</strong><br><input type="date" name="date_from" value="' . esc_attr($date_from) . '"></label></p>';
        echo '<p><label><strong>' . esc_html__('Hasta', 'elegant-event-rsvp') . '</strong><br><input type="date" name="date_to" value="' . esc_attr($date_to) . '"></label></p>';
        echo '<p class="eer-filter-actions">';
        submit_button(__('Aplicar filtros', 'elegant-event-rsvp'), 'secondary', '', false);
        echo ' <a class="button" href="' . esc_url(admin_url('admin.php?page=eer-responses')) . '">' . esc_html__('Limpiar', 'elegant-event-rsvp') . '</a>';
        echo '</p>';
        echo '<p style="margin-top:10px;"><a class="button button-secondary" href="' . esc_url(wp_nonce_url(add_query_arg([
            'page'         => 'eer-responses',
            'eer_action'   => 'export_responses',
            'event_id'     => $event_id,
            'status'       => $status,
            's'            => $search,
            'date_from'    => $date_from,
            'date_to'      => $date_to,
            'invite_type'  => $invite_type,
        ], admin_url('admin.php')), 'eer_export_responses')) . '">' . esc_html__('Exportar CSV', 'elegant-event-rsvp') . '</a></p>';
        echo '</form></div>';

        echo '<div class="eer-panel">';
        echo '<table class="widefat fixed striped eer-table"><thead><tr>';
        echo '<th>' . esc_html__('Evento', 'elegant-event-rsvp') . '</th>';
        echo '<th>' . esc_html__('Nombre', 'elegant-event-rsvp') . '</th>';
        echo '<th>' . esc_html__('Invitado ligado', 'elegant-event-rsvp') . '</th>';
        echo '<th>' . esc_html__('Asistencia', 'elegant-event-rsvp') . '</th>';
        echo '<th>' . esc_html__('Asistentes', 'elegant-event-rsvp') . '</th>';
        echo '<th>' . esc_html__('Personas', 'elegant-event-rsvp') . '</th>';
        echo '<th>' . esc_html__('Teléfono', 'elegant-event-rsvp') . '</th>';
        echo '<th>' . esc_html__('Código', 'elegant-event-rsvp') . '</th>';
        echo '<th>' . esc_html__('Tipo de enlace', 'elegant-event-rsvp') . '</th>';
        echo '<th>' . esc_html__('Fecha', 'elegant-event-rsvp') . '</th>';
        echo '<th>' . esc_html__('Acciones', 'elegant-event-rsvp') . '</th>';
        echo '</tr></thead><tbody>';
        if ($rows) {
            foreach ($rows as $row) {
                $delete_url = wp_nonce_url(admin_url('admin.php?page=eer-responses&eer_action=delete_response&id=' . (int) $row['id']), 'eer_delete_response');
                echo '<tr>';
                echo '<td>' . esc_html($row['event_name'] ?? '—') . '</td>';
                echo '<td>' . esc_html($row['name']) . '</td>';
                echo '<td>' . esc_html($row['guest_name'] ?: '—') . '</td>';
                $attendance_label = __('No', 'elegant-event-rsvp');
                if ('yes' === ($row['attendance_status'] ?? '')) {
                    $attendance_label = __('Sí', 'elegant-event-rsvp');
                } elseif ('pending' === ($row['attendance_status'] ?? '')) {
                    $attendance_label = __('No ha contestado', 'elegant-event-rsvp');
                }
                echo '<td>' . esc_html($attendance_label) . '</td>';
                echo '<td>' . esc_html((string) $row['guest_count']) . '</td>';
                echo '<td><span class="eer-preline">' . esc_html($this->format_attendee_details($row['attendee_details'] ?? '')) . '</span></td>';
                echo '<td>' . esc_html($row['phone'] ?: '—') . '</td>';
                echo '<td><code>' . esc_html($row['invite_code'] ?: '—') . '</code></td>';
                echo '<td>' . esc_html(! empty($row['distribution_mode']) ? (EER_Utils::distribution_modes()[EER_Utils::sanitize_distribution_mode($row['distribution_mode'])] ?? '—') : '—') . '</td>';
                echo '<td>' . esc_html(EER_Utils::format_datetime_human($row['created_at'])) . '</td>';
                if ('pending' === ($row['attendance_status'] ?? '') && ! empty($row['invite_id'])) {
                    $edit_invite_url = admin_url('admin.php?page=eer-invites&event_id=' . (int) $row['event_id'] . '&edit=' . (int) $row['invite_id']);
                    echo '<td><a class="button button-small" href="' . esc_url($edit_invite_url) . '">' . esc_html__('Editar enlace', 'elegant-event-rsvp') . '</a></td>';
                } else {
                    echo '<td><a class="button button-small button-link-delete" href="' . esc_url($delete_url) . '" onclick="return confirm(\'' . esc_js(__('¿Eliminar esta respuesta?', 'elegant-event-rsvp')) . '\');">' . esc_html__('Eliminar', 'elegant-event-rsvp') . '</a></td>';
                }
                echo '</tr>';
            }
        } else {
            echo '<tr><td colspan="11">' . esc_html__('Aún no hay respuestas registradas.', 'elegant-event-rsvp') . '</td></tr>';
        }
        echo '</tbody></table></div></div>';
    }

    public function render_settings_page()
    {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('No tienes permisos para ver esta página.', 'elegant-event-rsvp'));
        }

        $settings = EER_Utils::get_settings();

        echo '<div class="wrap eer-admin-wrap">';
        echo '<h1>' . esc_html__('Ajustes', 'elegant-event-rsvp') . '</h1>';
        $this->maybe_render_notice();
        echo '<div class="eer-grid"><div class="eer-panel">';
        echo '<form method="post">';
        wp_nonce_field('eer_save_settings');
        echo '<input type="hidden" name="eer_action" value="save_settings">';
        $this->field_text('recaptcha_site_key', __('Clave pública de reCAPTCHA', 'elegant-event-rsvp'), $settings['recaptcha_site_key'] ?? '');
        $this->field_text('recaptcha_secret_key', __('Clave secreta de reCAPTCHA', 'elegant-event-rsvp'), $settings['recaptcha_secret_key'] ?? '');
        $this->field_text('recaptcha_score_threshold', __('Nivel mínimo de seguridad de reCAPTCHA', 'elegant-event-rsvp'), $settings['recaptcha_score_threshold'] ?? '0.5');
        $this->field_number('rate_limit_minutes', __('Minutos de espera entre intentos', 'elegant-event-rsvp'), (int) ($settings['rate_limit_minutes'] ?? 30), 1, 1440);
        $this->field_text('honeypot_field_name', __('Nombre del campo oculto anti-spam', 'elegant-event-rsvp'), $settings['honeypot_field_name'] ?? 'website_url_confirm');
        $this->field_text('email_from_name', __('Nombre del remitente', 'elegant-event-rsvp'), $settings['email_from_name'] ?? '');
        $this->field_text('email_from_address', __('Correo del remitente', 'elegant-event-rsvp'), $settings['email_from_address'] ?? '');
        $this->field_checkbox('delete_data_on_uninstall', __('Eliminar tablas, opciones y metadatos del plugin al desinstalar', 'elegant-event-rsvp'), (int) ($settings['delete_data_on_uninstall'] ?? 0));
        submit_button(__('Guardar ajustes', 'elegant-event-rsvp'));
        echo '</form></div></div></div>';
    }

    public function render_event_users_page()
    {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('No tienes permisos para ver esta página.', 'elegant-event-rsvp'));
        }

        $events = $this->get_accessible_events(['id', 'name']);
        $edit_user_id = isset($_GET['edit_user']) ? absint($_GET['edit_user']) : 0;
        $user_data = [
            'ID'              => 0,
            'user_login'      => '',
            'display_name'    => '',
            'user_email'      => '',
            'assigned_events' => [],
        ];

        if ($edit_user_id) {
            $user = get_user_by('id', $edit_user_id);
            if ($user && in_array('eer_event_manager', (array) $user->roles, true)) {
                $user_data = [
                    'ID'              => (int) $user->ID,
                    'user_login'      => (string) $user->user_login,
                    'display_name'    => (string) $user->display_name,
                    'user_email'      => (string) $user->user_email,
                    'assigned_events' => EER_Utils::get_user_assigned_event_ids((int) $user->ID),
                ];
            }
        }

        $users = get_users([
            'role'    => 'eer_event_manager',
            'orderby' => 'display_name',
            'order'   => 'ASC',
        ]);

        echo '<div class="wrap eer-admin-wrap">';
        echo '<h1>' . esc_html__('Usuarios de boda', 'elegant-event-rsvp') . '</h1>';
        $this->maybe_render_notice();
        echo '<div class="eer-grid">';

        echo '<div class="eer-panel">';
        echo '<h2>' . esc_html($edit_user_id ? __('Editar usuario de boda', 'elegant-event-rsvp') : __('Nuevo usuario de boda', 'elegant-event-rsvp')) . '</h2>';
        echo '<form method="post">';
        wp_nonce_field('eer_save_event_user');
        echo '<input type="hidden" name="eer_action" value="save_event_user">';
        echo '<input type="hidden" name="user_id" value="' . esc_attr((string) $user_data['ID']) . '">';
        $this->field_text('event_user_display_name', __('Nombre para mostrar', 'elegant-event-rsvp'), $user_data['display_name'], true);
        $this->field_text('event_user_email', __('Correo electrónico', 'elegant-event-rsvp'), $user_data['user_email'], true);
        if (! $edit_user_id) {
            $this->field_text('event_user_login', __('Nombre de usuario', 'elegant-event-rsvp'), $user_data['user_login'], true);
        } else {
            echo '<p><strong>' . esc_html__('Nombre de usuario', 'elegant-event-rsvp') . ':</strong> <code>' . esc_html($user_data['user_login']) . '</code></p>';
        }
        echo '<p><label for="event_user_password"><strong>' . esc_html__('Contraseña', 'elegant-event-rsvp') . '</strong></label><br>';
        echo '<input class="regular-text" type="password" name="event_user_password" id="event_user_password" ' . ($edit_user_id ? '' : 'required') . '></p>';
        echo '<p><label for="eer_assigned_event_ids"><strong>' . esc_html__('Eventos asignados', 'elegant-event-rsvp') . '</strong></label><br>';
        echo '<select id="eer_assigned_event_ids" name="assigned_event_ids[]" multiple size="8" style="min-width:320px;max-width:100%;">';
        foreach ($events as $event) {
            echo '<option value="' . esc_attr((string) $event['id']) . '" ' . selected(in_array((int) $event['id'], array_map('intval', (array) $user_data['assigned_events']), true), true, false) . '>' . esc_html($event['name']) . '</option>';
        }
        echo '</select></p>';
        echo '<p class="description">' . esc_html__('Usa Ctrl o Cmd para seleccionar varios eventos.', 'elegant-event-rsvp') . '</p>';
        submit_button($edit_user_id ? __('Guardar usuario', 'elegant-event-rsvp') : __('Crear usuario', 'elegant-event-rsvp'));
        echo '</form></div>';

        echo '<div class="eer-panel">';
        echo '<h2>' . esc_html__('Usuarios con acceso', 'elegant-event-rsvp') . '</h2>';
        echo '<table class="widefat fixed striped eer-table"><thead><tr>';
        echo '<th>' . esc_html__('Usuario', 'elegant-event-rsvp') . '</th>';
        echo '<th>' . esc_html__('Correo', 'elegant-event-rsvp') . '</th>';
        echo '<th>' . esc_html__('Eventos asignados', 'elegant-event-rsvp') . '</th>';
        echo '<th>' . esc_html__('Acciones', 'elegant-event-rsvp') . '</th>';
        echo '</tr></thead><tbody>';
        if ($users) {
            foreach ($users as $user) {
                $assigned_ids = EER_Utils::get_user_assigned_event_ids((int) $user->ID);
                $assigned_names = [];
                foreach ($events as $event) {
                    if (in_array((int) $event['id'], $assigned_ids, true)) {
                        $assigned_names[] = $event['name'];
                    }
                }
                $edit_url = admin_url('admin.php?page=eer-event-users&edit_user=' . (int) $user->ID);
                $revoke_url = wp_nonce_url(admin_url('admin.php?page=eer-event-users&eer_action=revoke_event_user&user_id=' . (int) $user->ID), 'eer_revoke_event_user');
                echo '<tr>';
                echo '<td>' . esc_html($user->display_name) . '<br><span class="description">' . esc_html($user->user_login) . '</span></td>';
                echo '<td>' . esc_html($user->user_email) . '</td>';
                echo '<td>' . esc_html($assigned_names ? implode(', ', $assigned_names) : __('Sin eventos asignados', 'elegant-event-rsvp')) . '</td>';
                echo '<td><a class="button button-small" href="' . esc_url($edit_url) . '">' . esc_html__('Editar', 'elegant-event-rsvp') . '</a> <a class="button button-small button-link-delete" href="' . esc_url($revoke_url) . '" onclick="return confirm(\'' . esc_js(__('¿Revocar el acceso de este usuario de boda?', 'elegant-event-rsvp')) . '\');">' . esc_html__('Revocar acceso', 'elegant-event-rsvp') . '</a></td>';
                echo '</tr>';
            }
        } else {
            echo '<tr><td colspan="4">' . esc_html__('Todavía no hay usuarios de boda configurados.', 'elegant-event-rsvp') . '</td></tr>';
        }
        echo '</tbody></table></div></div></div>';
    }

    protected function save_event()
    {
        check_admin_referer('eer_save_event');
        global $wpdb;

        $table = EER_DB::events_table();
        $id = absint($_POST['id'] ?? 0);

        if ($id && ! $this->current_user_can_access_event($id)) {
            $this->redirect_notice('eer-events', 'error', __('No tienes permisos para editar ese evento.', 'elegant-event-rsvp'));
        }
        if (! $id && ! current_user_can('manage_options')) {
            $this->redirect_notice('eer-events', 'error', __('Solo un administrador puede crear eventos nuevos.', 'elegant-event-rsvp'));
        }

        $name = sanitize_text_field(wp_unslash($_POST['name'] ?? ''));
        $slug = EER_Utils::normalize_slug(wp_unslash($_POST['slug'] ?? ''));
        if (! $name || ! $slug) {
            $this->redirect_notice('eer-events', 'error', __('El nombre y el slug son obligatorios.', 'elegant-event-rsvp'));
        }

        $existing = $id ? $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE id = %d', $table, $id), ARRAY_A) : null;
        $pdf_attachment_id = ! empty($existing['default_pdf_attachment_id']) ? (int) $existing['default_pdf_attachment_id'] : 0;
        if (! empty($_POST['remove_default_event_pdf'])) {
            $pdf_attachment_id = 0;
        }
        $upload_result = $this->handle_pdf_upload('default_event_pdf');
        if (is_wp_error($upload_result)) {
            $this->redirect_notice('eer-events', 'error', $upload_result->get_error_message());
        }
        if ($upload_result) {
            $pdf_attachment_id = (int) $upload_result;
        }

        $data = [
            'name'                      => $name,
            'slug'                      => $slug,
            'public_url'                => EER_Utils::normalize_public_url(wp_unslash($_POST['public_url'] ?? '')),
            'description'               => sanitize_textarea_field(wp_unslash($_POST['description'] ?? '')),
            'event_date'                => $this->clean_datetime(wp_unslash($_POST['event_date'] ?? '')),
            'cutoff_datetime'           => $this->clean_datetime(wp_unslash($_POST['cutoff_datetime'] ?? '')),
            'close_days_before'         => max(0, absint($_POST['close_days_before'] ?? 7)),
            'notification_emails'       => implode(', ', EER_Utils::clean_emails(wp_unslash($_POST['notification_emails'] ?? ''))),
            'default_max_guests'        => max(1, absint($_POST['default_max_guests'] ?? 1)),
            'default_pdf_attachment_id' => $pdf_attachment_id ?: null,
            'require_invite_code'       => empty($_POST['require_invite_code']) ? 0 : 1,
            'is_active'                 => empty($_POST['is_active']) ? 0 : 1,
            'success_message'           => sanitize_textarea_field(wp_unslash($_POST['success_message'] ?? '')),
            'updated_at'                => EER_Utils::now_mysql(),
        ];

        if ($id) {
            $result = $wpdb->update($table, $data, ['id' => $id]);
            $message = __('Evento actualizado correctamente.', 'elegant-event-rsvp');
        } else {
            $data['created_at'] = EER_Utils::now_mysql();
            $result = $wpdb->insert($table, $data);
            $message = __('Evento creado correctamente.', 'elegant-event-rsvp');
        }

        if (false === $result) {
            $this->redirect_notice('eer-events', 'error', __('No fue posible guardar el evento. Revisa si el slug ya existe.', 'elegant-event-rsvp'));
        }

        $this->redirect_notice('eer-events', 'success', $message);
    }

    protected function delete_event()
    {
        check_admin_referer('eer_delete_event');
        if (! current_user_can('manage_options')) {
            $this->redirect_notice('eer-events', 'error', __('Solo un administrador puede eliminar eventos.', 'elegant-event-rsvp'));
        }

        global $wpdb;
        $id = isset($_GET['id']) ? absint(wp_unslash($_GET['id'])) : 0;
        if ($id) {
            $wpdb->delete(EER_DB::events_table(), ['id' => $id]);
        }
        $this->redirect_notice('eer-events', 'success', __('Evento eliminado.', 'elegant-event-rsvp'));
    }

    protected function save_invite()
    {
        check_admin_referer('eer_save_invite');
        global $wpdb;

        $table = EER_DB::invites_table();
        $id = absint($_POST['id'] ?? 0);
        $event_id = absint($_POST['event_id'] ?? 0);
        $event = $this->get_event($event_id);
        if (! $event) {
            $this->redirect_notice('eer-invites', 'error', __('Debes seleccionar un evento válido.', 'elegant-event-rsvp'));
        }
        if (! $this->current_user_can_access_event($event_id)) {
            $this->redirect_notice('eer-invites', 'error', __('No tienes permisos para gestionar ese evento.', 'elegant-event-rsvp'));
        }

        $existing = $id ? $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE id = %d', $table, $id), ARRAY_A) : null;
        $code = strtoupper(sanitize_text_field(wp_unslash($_POST['code'] ?? '')));
        if (! $code) {
            $code = $this->generate_unique_code($event_id, $event['slug'] ?? 'INV');
        }

        // Se conserva el token al editar para no romper enlaces seguros ya compartidos.
        $access_token = ! empty($existing['access_token']) ? (string) $existing['access_token'] : EER_Utils::generate_token(32);

        $pdf_attachment_id = ! empty($existing['pdf_attachment_id']) ? (int) $existing['pdf_attachment_id'] : 0;
        if (! empty($_POST['remove_pdf'])) {
            $pdf_attachment_id = 0;
        }
        if (! empty($_POST['use_event_default_pdf']) && ! empty($event['default_pdf_attachment_id'])) {
            $pdf_attachment_id = (int) $event['default_pdf_attachment_id'];
        }
        $upload_result = $this->handle_pdf_upload('invite_pdf');
        if (is_wp_error($upload_result)) {
            $this->redirect_notice('eer-invites&event_id=' . $event_id, 'error', $upload_result->get_error_message());
        }
        if ($upload_result) {
            $pdf_attachment_id = (int) $upload_result;
        }

        $distribution_mode = EER_Utils::sanitize_distribution_mode(wp_unslash($_POST['distribution_mode'] ?? 'individual'));

        $data = [
            'event_id'          => $event_id,
            'code'              => $code,
            'access_token'      => $access_token,
            'link_style'        => EER_Utils::sanitize_link_style(wp_unslash($_POST['link_style'] ?? 'short'), 'short'),
            'distribution_mode' => $distribution_mode,
            'usage_mode'        => EER_Utils::sanitize_usage_mode(wp_unslash($_POST['usage_mode'] ?? 'single')),
            'label'             => sanitize_text_field(wp_unslash($_POST['label'] ?? '')),
            'max_guests'        => max(1, absint($_POST['max_guests'] ?? 1)),
            'show_assigned_guests' => ('individual' === $distribution_mode && ! empty($_POST['show_assigned_guests'])) ? 1 : 0,
            'pdf_attachment_id' => $pdf_attachment_id ?: null,
            'notes'             => sanitize_textarea_field(wp_unslash($_POST['notes'] ?? '')),
            'is_active'         => empty($_POST['is_active']) ? 0 : 1,
            'updated_at'        => EER_Utils::now_mysql(),
        ];

        if ($id) {
            $result = $wpdb->update($table, $data, ['id' => $id]);
            $message = __('Invitación actualizada correctamente.', 'elegant-event-rsvp');
        } else {
            $data['created_at'] = EER_Utils::now_mysql();
            $result = $wpdb->insert($table, $data);
            $message = __('Invitación creada correctamente.', 'elegant-event-rsvp');
        }

        if (false === $result) {
            $this->redirect_notice('eer-invites&event_id=' . $event_id, 'error', __('No fue posible guardar la invitación. Revisa si el código ya existe dentro del mismo evento.', 'elegant-event-rsvp'));
        }

        $saved_invite_id = $id ?: (int) $wpdb->insert_id;
        $this->sync_invite_roster($event_id, $saved_invite_id, (int) $data['max_guests'], $data['distribution_mode']);

        $this->redirect_notice('eer-invites&event_id=' . $event_id, 'success', $message);
    }

    protected function delete_invite()
    {
        check_admin_referer('eer_delete_invite');
        global $wpdb;
        $id = isset($_GET['id']) ? absint(wp_unslash($_GET['id'])) : 0;
        $event_id = isset($_GET['event_id']) ? absint(wp_unslash($_GET['event_id'])) : 0;
        if (! $this->current_user_can_access_event($event_id)) {
            $this->redirect_notice('eer-invites', 'error', __('No tienes permisos para gestionar ese evento.', 'elegant-event-rsvp'));
        }
        if ($id) {
            $wpdb->delete(EER_DB::invites_table(), ['id' => $id]);
        }
        $this->redirect_notice('eer-invites&event_id=' . $event_id, 'success', __('Enlace eliminado.', 'elegant-event-rsvp'));
    }

    protected function delete_invites_bulk()
    {
        check_admin_referer('eer_delete_invites_bulk');
        global $wpdb;

        $event_id = isset($_POST['event_id']) ? absint(wp_unslash($_POST['event_id'])) : 0;
        $ids = isset($_POST['invite_ids']) ? array_map('absint', (array) $_POST['invite_ids']) : [];
        $ids = array_values(array_filter($ids));

        if (! $this->current_user_can_access_event($event_id)) {
            $this->redirect_notice('eer-invites', 'error', __('No tienes permisos para gestionar ese evento.', 'elegant-event-rsvp'));
        }
        if (! $ids) {
            $this->redirect_notice('eer-invites&event_id=' . $event_id, 'error', __('No seleccionaste ningún enlace para eliminar.', 'elegant-event-rsvp'));
        }

        $placeholders = implode(',', array_fill(0, count($ids), '%d'));
        $wpdb->query($wpdb->prepare('DELETE FROM %i WHERE id IN (' . $placeholders . ')', array_merge([EER_DB::invites_table()], $ids)));
        $this->redirect_notice('eer-invites&event_id=' . $event_id, 'success', __('Los enlaces seleccionados fueron eliminados.', 'elegant-event-rsvp'));
    }

    protected function import_invites()
    {
        check_admin_referer('eer_import_invites');
        global $wpdb;

        $event_id = absint($_POST['event_id'] ?? 0);
        $event = $this->get_event($event_id);
        if (! $event) {
            $this->redirect_notice('eer-invites&event_id=' . $event_id, 'error', __('Selecciona un evento válido.', 'elegant-event-rsvp'));
        }
        if (! $this->current_user_can_access_event($event_id)) {
            $this->redirect_notice('eer-invites', 'error', __('No tienes permisos para gestionar ese evento.', 'elegant-event-rsvp'));
        }

        $rows = $this->get_uploaded_csv_rows('csv_file');
        if (is_wp_error($rows)) {
            $this->redirect_notice('eer-invites&event_id=' . $event_id, 'error', $rows->get_error_message());
        }

        $processed = 0;
        foreach ($rows as $item) {
            $code = strtoupper(sanitize_text_field($item['code'] ?? ''));
            if (! $code) {
                $code = $this->generate_unique_code($event_id, $event['slug'] ?? 'INV');
            }

            $data = [
                'event_id'          => $event_id,
                'code'              => $code,
                'access_token'      => EER_Utils::generate_token(32),
                'link_style'        => EER_Utils::sanitize_link_style($item['link_style'] ?? 'short', 'short'),
                'distribution_mode' => EER_Utils::sanitize_distribution_mode($item['distribution_mode'] ?? 'individual'),
                'usage_mode'        => EER_Utils::sanitize_usage_mode($item['usage_mode'] ?? 'single'),
                'label'             => sanitize_text_field($item['label'] ?? ''),
                'max_guests'        => max(1, absint($item['max_guests'] ?? 1)),
                'notes'             => sanitize_textarea_field($item['notes'] ?? ''),
                'is_active'         => isset($item['is_active']) ? (int) ((string) $item['is_active'] !== '0') : 1,
                'updated_at'        => EER_Utils::now_mysql(),
            ];

            if (! empty($_POST['import_use_event_default_pdf']) && ! empty($event['default_pdf_attachment_id'])) {
                $data['pdf_attachment_id'] = (int) $event['default_pdf_attachment_id'];
            }

            $existing = $wpdb->get_var($wpdb->prepare('SELECT id FROM %i WHERE event_id = %d AND code = %s', EER_DB::invites_table(), $event_id, $code));
            if ($existing) {
                $current = $wpdb->get_row($wpdb->prepare('SELECT access_token, pdf_attachment_id, link_style FROM %i WHERE id = %d', EER_DB::invites_table(), (int) $existing), ARRAY_A);
                $data['access_token'] = ! empty($current['access_token']) ? $current['access_token'] : $data['access_token'];
                if (empty($item['link_style']) && ! empty($current['link_style'])) {
                    $data['link_style'] = EER_Utils::sanitize_link_style($current['link_style'], 'secure');
                }
                if (empty($data['pdf_attachment_id']) && ! empty($current['pdf_attachment_id'])) {
                    $data['pdf_attachment_id'] = (int) $current['pdf_attachment_id'];
                }
                $wpdb->update(EER_DB::invites_table(), $data, ['id' => (int) $existing]);
            } else {
                $data['created_at'] = EER_Utils::now_mysql();
                $wpdb->insert(EER_DB::invites_table(), $data);
            }
            $processed++;
        }

        /* translators: %d: number of invite rows processed from the CSV import. */
        $this->redirect_notice('eer-invites&event_id=' . $event_id, 'success', sprintf(__('Importación completada. Registros procesados: %d', 'elegant-event-rsvp'), $processed));
    }

    protected function generate_invites()
    {
        check_admin_referer('eer_generate_invites');
        global $wpdb;

        $event_id = absint($_POST['event_id'] ?? 0);
        $event = $this->get_event($event_id);
        if (! $event) {
            $this->redirect_notice('eer-invites', 'error', __('Debes seleccionar un evento válido.', 'elegant-event-rsvp'));
        }
        if (! $this->current_user_can_access_event($event_id)) {
            $this->redirect_notice('eer-invites', 'error', __('No tienes permisos para gestionar ese evento.', 'elegant-event-rsvp'));
        }

        $quantity = max(1, min(500, absint($_POST['batch_quantity'] ?? 1)));
        $max_guests = max(1, absint($_POST['batch_max_guests'] ?? 1));
        $distribution_mode = EER_Utils::sanitize_distribution_mode(wp_unslash($_POST['batch_distribution_mode'] ?? 'individual'));
        $usage_mode = EER_Utils::sanitize_usage_mode(wp_unslash($_POST['batch_usage_mode'] ?? 'single'));
        $link_style = EER_Utils::sanitize_link_style(wp_unslash($_POST['batch_link_style'] ?? 'short'), 'short');
        $prefix = sanitize_text_field(wp_unslash($_POST['batch_prefix'] ?? ''));
        if (! $prefix) {
            $prefix = (string) ($event['slug'] ?? 'INV');
        }

        $created = 0;
        for ($i = 1; $i <= $quantity; $i++) {
            $wpdb->insert(EER_DB::invites_table(), [
                'event_id'          => $event_id,
                'code'              => $this->generate_unique_code($event_id, $prefix),
                'access_token'      => EER_Utils::generate_token(32),
                'link_style'        => $link_style,
                'distribution_mode' => $distribution_mode,
                'usage_mode'        => $usage_mode,
                'label'             => sanitize_text_field($prefix . ' ' . $i),
                'max_guests'        => $max_guests,
                'pdf_attachment_id' => (! empty($_POST['batch_use_event_default_pdf']) && ! empty($event['default_pdf_attachment_id'])) ? (int) $event['default_pdf_attachment_id'] : null,
                'notes'             => '',
                'is_active'         => 1,
                'created_at'        => EER_Utils::now_mysql(),
                'updated_at'        => EER_Utils::now_mysql(),
            ]);
            $created++;
        }

        /* translators: %d: number of invites generated automatically. */
        $this->redirect_notice('eer-invites&event_id=' . $event_id, 'success', sprintf(__('Se generaron %d invitaciones automáticamente.', 'elegant-event-rsvp'), $created));
    }

    protected function save_guest()
    {
        check_admin_referer('eer_save_guest');
        global $wpdb;

        $table = EER_DB::guests_table();
        $id = absint($_POST['id'] ?? 0);
        $event_id = absint($_POST['event_id'] ?? 0);
        if ($event_id && ! $this->current_user_can_access_event($event_id)) {
            $this->redirect_notice('eer-guests', 'error', __('No tienes permisos para gestionar ese evento.', 'elegant-event-rsvp'));
        }
        $name = sanitize_text_field(wp_unslash($_POST['guest_name'] ?? ''));
        if (! $event_id || ! $name) {
            $this->redirect_notice('eer-guests&event_id=' . $event_id, 'error', __('El evento y el nombre del invitado son obligatorios.', 'elegant-event-rsvp'));
        }

        $existing = $id ? $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE id = %d', $table, $id), ARRAY_A) : null;
        $sent = empty($_POST['invitation_sent']) ? 0 : 1;
        $sent_at = $sent ? (! empty($existing['sent_at']) ? $existing['sent_at'] : EER_Utils::now_mysql()) : null;

        $data = [
            'event_id'        => $event_id,
            'invite_id'       => max(0, absint($_POST['invite_id'] ?? 0)) ?: null,
            'name'            => $name,
            'email'           => sanitize_email(wp_unslash($_POST['guest_email'] ?? '')),
            'phone'           => sanitize_text_field(wp_unslash($_POST['guest_phone'] ?? '')),
            'invitation_sent' => $sent,
            'sent_at'         => $sent_at,
            'notes'           => sanitize_textarea_field(wp_unslash($_POST['guest_notes'] ?? '')),
            'updated_at'      => EER_Utils::now_mysql(),
        ];

        if ($id) {
            $result = $wpdb->update($table, $data, ['id' => $id]);
            $message = __('Invitado actualizado correctamente.', 'elegant-event-rsvp');
        } else {
            $data['created_at'] = EER_Utils::now_mysql();
            $result = $wpdb->insert($table, $data);
            $message = __('Invitado creado correctamente.', 'elegant-event-rsvp');
        }

        if (false === $result) {
            $this->redirect_notice('eer-guests&event_id=' . $event_id, 'error', __('No fue posible guardar el invitado.', 'elegant-event-rsvp'));
        }

        $this->redirect_notice('eer-guests&event_id=' . $event_id, 'success', $message);
    }

    protected function delete_guest()
    {
        check_admin_referer('eer_delete_guest');
        global $wpdb;
        $id = isset($_GET['id']) ? absint(wp_unslash($_GET['id'])) : 0;
        $event_id = isset($_GET['event_id']) ? absint(wp_unslash($_GET['event_id'])) : 0;
        if (! $this->current_user_can_access_event($event_id)) {
            $this->redirect_notice('eer-guests', 'error', __('No tienes permisos para gestionar ese evento.', 'elegant-event-rsvp'));
        }
        if ($id) {
            $wpdb->delete(EER_DB::guests_table(), ['id' => $id]);
        }
        $this->redirect_notice('eer-guests&event_id=' . $event_id, 'success', __('Invitado eliminado.', 'elegant-event-rsvp'));
    }

    protected function toggle_guest_sent()
    {
        check_admin_referer('eer_toggle_guest_sent');
        global $wpdb;
        $id = isset($_GET['id']) ? absint(wp_unslash($_GET['id'])) : 0;
        $event_id = isset($_GET['event_id']) ? absint(wp_unslash($_GET['event_id'])) : 0;
        if (! $this->current_user_can_access_event($event_id)) {
            $this->redirect_notice('eer-guests', 'error', __('No tienes permisos para gestionar ese evento.', 'elegant-event-rsvp'));
        }
        if ($id) {
            $guest = $wpdb->get_row($wpdb->prepare('SELECT invitation_sent FROM %i WHERE id = %d', EER_DB::guests_table(), $id), ARRAY_A);
            if ($guest) {
                $new = empty($guest['invitation_sent']) ? 1 : 0;
                $wpdb->update(EER_DB::guests_table(), [
                    'invitation_sent' => $new,
                    'sent_at'         => $new ? EER_Utils::now_mysql() : null,
                    'updated_at'      => EER_Utils::now_mysql(),
                ], ['id' => $id]);
            }
        }
        $this->redirect_notice('eer-guests&event_id=' . $event_id, 'success', __('Estado de envío actualizado.', 'elegant-event-rsvp'));
    }

    protected function import_guests()
    {
        check_admin_referer('eer_import_guests');
        global $wpdb;

        $event_id = absint($_POST['event_id'] ?? 0);
        if (! $event_id) {
            $this->redirect_notice('eer-guests&event_id=' . $event_id, 'error', __('Selecciona un evento válido.', 'elegant-event-rsvp'));
        }
        if (! $this->current_user_can_access_event($event_id)) {
            $this->redirect_notice('eer-guests', 'error', __('No tienes permisos para gestionar ese evento.', 'elegant-event-rsvp'));
        }

        $bulk_invite_id = max(0, absint($_POST['bulk_invite_id'] ?? 0));
        $rows = $this->get_uploaded_csv_rows('csv_file');
        if (is_wp_error($rows)) {
            $this->redirect_notice('eer-guests&event_id=' . $event_id, 'error', $rows->get_error_message());
        }

        $processed = 0;
        foreach ($rows as $item) {
            $name = sanitize_text_field($item['name'] ?? $item['full_name'] ?? '');
            if (! $name) {
                continue;
            }

            $invite_id = $bulk_invite_id;
            if (! $invite_id && ! empty($item['invite_code'])) {
                $invite_id = (int) $wpdb->get_var($wpdb->prepare('SELECT id FROM %i WHERE event_id = %d AND code = %s', EER_DB::invites_table(), $event_id, strtoupper(sanitize_text_field($item['invite_code']))));
            }

            $sent_status = isset($item['sent_status']) ? (int) ((string) $item['sent_status'] === '1' || strtolower((string) $item['sent_status']) === 'sent') : 0;
            $wpdb->insert(EER_DB::guests_table(), [
                'event_id'        => $event_id,
                'invite_id'       => $invite_id ?: null,
                'name'            => $name,
                'email'           => sanitize_email($item['email'] ?? ''),
                'phone'           => sanitize_text_field($item['phone'] ?? ''),
                'invitation_sent' => $sent_status,
                'sent_at'         => $sent_status ? EER_Utils::now_mysql() : null,
                'notes'           => sanitize_textarea_field($item['notes'] ?? ''),
                'created_at'      => EER_Utils::now_mysql(),
                'updated_at'      => EER_Utils::now_mysql(),
            ]);
            $processed++;
        }

        /* translators: %d: number of guest rows processed from the CSV import. */
        $this->redirect_notice('eer-guests&event_id=' . $event_id, 'success', sprintf(__('Importación completada. Invitados procesados: %d', 'elegant-event-rsvp'), $processed));
    }

    protected function generate_guest_invites()
    {
        check_admin_referer('eer_generate_guest_invites');
        global $wpdb;

        $event_id = absint($_POST['event_id'] ?? 0);
        $event = $this->get_event($event_id);
        if (! $event) {
            $this->redirect_notice('eer-guests', 'error', __('Debes seleccionar un evento válido.', 'elegant-event-rsvp'));
        }
        if (! $this->current_user_can_access_event($event_id)) {
            $this->redirect_notice('eer-guests', 'error', __('No tienes permisos para gestionar ese evento.', 'elegant-event-rsvp'));
        }

        $prefix = sanitize_text_field(wp_unslash($_POST['guest_invite_prefix'] ?? ''));
        if (! $prefix) {
            $prefix = (string) ($event['slug'] ?? 'INV');
        }
        $max_guests = max(1, absint($_POST['guest_invite_max_guests'] ?? 1));
        $usage_mode = EER_Utils::sanitize_usage_mode(wp_unslash($_POST['guest_invite_usage_mode'] ?? 'single'));
        $link_style = EER_Utils::sanitize_link_style(wp_unslash($_POST['guest_invite_link_style'] ?? 'short'), 'short');

        $guests = $wpdb->get_results($wpdb->prepare('SELECT * FROM %i WHERE event_id = %d AND (invite_id IS NULL OR invite_id = 0)', EER_DB::guests_table(), $event_id), ARRAY_A);
        $created = 0;
        foreach ($guests as $guest) {
            $invite_data = [
                'event_id'          => $event_id,
                'code'              => $this->generate_unique_code($event_id, $prefix),
                'access_token'      => EER_Utils::generate_token(32),
                'link_style'        => $link_style,
                'distribution_mode' => 'individual',
                'usage_mode'        => $usage_mode,
                'label'             => sanitize_text_field($guest['name']),
                'max_guests'        => $max_guests,
                'pdf_attachment_id' => ! empty($event['default_pdf_attachment_id']) ? (int) $event['default_pdf_attachment_id'] : null,
                'notes'             => sanitize_textarea_field('Generada automáticamente para invitado #' . (int) $guest['id']),
                'is_active'         => 1,
                'created_at'        => EER_Utils::now_mysql(),
                'updated_at'        => EER_Utils::now_mysql(),
            ];

            $inserted = $wpdb->insert(EER_DB::invites_table(), $invite_data);
            if (false !== $inserted) {
                $invite_id = (int) $wpdb->insert_id;
                $wpdb->update(EER_DB::guests_table(), [
                    'invite_id'  => $invite_id,
                    'updated_at' => EER_Utils::now_mysql(),
                ], ['id' => (int) $guest['id']]);
                $created++;
            }
        }

        /* translators: %d: number of secure invite links generated for unassigned guests. */
        $this->redirect_notice('eer-guests&event_id=' . $event_id, 'success', sprintf(__('Se generaron %d invitaciones seguras para invitados sin asignación.', 'elegant-event-rsvp'), $created));
    }

    protected function save_settings()
    {
        check_admin_referer('eer_save_settings');
        $settings = [
            'recaptcha_site_key'        => sanitize_text_field(wp_unslash($_POST['recaptcha_site_key'] ?? '')),
            'recaptcha_secret_key'      => sanitize_text_field(wp_unslash($_POST['recaptcha_secret_key'] ?? '')),
            'recaptcha_score_threshold' => sanitize_text_field(wp_unslash($_POST['recaptcha_score_threshold'] ?? '0.5')),
            'rate_limit_minutes'        => max(1, absint($_POST['rate_limit_minutes'] ?? 30)),
            'honeypot_field_name'       => sanitize_key(wp_unslash($_POST['honeypot_field_name'] ?? 'website_url_confirm')),
            'email_from_name'           => sanitize_text_field(wp_unslash($_POST['email_from_name'] ?? '')),
            'email_from_address'        => sanitize_email(wp_unslash($_POST['email_from_address'] ?? '')),
            'delete_data_on_uninstall'  => empty($_POST['delete_data_on_uninstall']) ? '0' : '1',
        ];
        update_option('eer_settings', $settings);
        $this->redirect_notice('eer-settings', 'success', __('Ajustes guardados correctamente.', 'elegant-event-rsvp'));
    }

    protected function get_pending_invite_rows($allowed_event_ids, $event_id = 0, $invite_type = '', $search = '', $date_from = '', $date_to = '')
    {
        global $wpdb;

        $allowed_event_ids = array_values(array_filter(array_map('intval', (array) $allowed_event_ids)));
        if (empty($allowed_event_ids)) {
            return [];
        }

        $where = [];
        $params = [];
        $where[] = 'i.event_id IN (' . implode(',', array_fill(0, count($allowed_event_ids), '%d')) . ')';
        $params = array_merge($params, $allowed_event_ids);
        $where[] = 'i.is_active = 1';
        $where[] = 'r.id IS NULL';

        $event_id = absint($event_id);
        if ($event_id) {
            $where[] = 'i.event_id = %d';
            $params[] = $event_id;
        }
        if (in_array($invite_type, ['individual', 'shared'], true)) {
            $where[] = 'i.distribution_mode = %s';
            $params[] = $invite_type;
        }
        if ($search) {
            $where[] = '(i.code LIKE %s OR i.label LIKE %s OR g.name LIKE %s OR g.email LIKE %s OR g.phone LIKE %s)';
            $wild = '%' . $wpdb->esc_like($search) . '%';
            $params = array_merge($params, [$wild, $wild, $wild, $wild, $wild]);
        }
        if ($date_from) {
            $where[] = 'DATE(i.created_at) >= %s';
            $params[] = $date_from;
        }
        if ($date_to) {
            $where[] = 'DATE(i.created_at) <= %s';
            $params[] = $date_to;
        }

        $sql = "SELECT NULL AS id, i.event_id, g.id AS guest_id, i.id AS invite_id, i.code AS invite_code,
                       CASE
                           WHEN g.name IS NOT NULL AND g.name <> '' THEN g.name
                           WHEN i.label IS NOT NULL AND i.label <> '' THEN i.label
                           ELSE CONCAT('Invitación ', i.code)
                       END AS name,
                       'pending' AS attendance_status, 0 AS guest_count, '' AS attendee_details,
                       COALESCE(g.phone, '') AS phone, i.created_at, e.name AS event_name,
                       g.name AS guest_name, i.distribution_mode
                FROM %i i
                LEFT JOIN %i e ON e.id = i.event_id
                LEFT JOIN %i g ON g.invite_id = i.id AND g.is_invite_slot = 1
                LEFT JOIN %i r ON r.event_id = i.event_id AND (r.invite_id = i.id OR r.invite_code = i.code)
                WHERE " . implode(' AND ', $where) . "
                ORDER BY i.created_at DESC, CASE WHEN g.slot_index IS NULL THEN 999 ELSE g.slot_index END ASC, g.id ASC";

        return $wpdb->get_results($wpdb->prepare($sql, array_merge([EER_DB::invites_table(), EER_DB::events_table(), EER_DB::guests_table(), EER_DB::responses_table()], $params)), ARRAY_A);
    }

    protected function export_responses()
    {
        check_admin_referer('eer_export_responses');
        global $wpdb;

        $search = isset($_GET['s']) ? sanitize_text_field(wp_unslash($_GET['s'])) : '';
        $event_id = isset($_GET['event_id']) ? absint(wp_unslash($_GET['event_id'])) : 0;
        $status = isset($_GET['status']) ? sanitize_key(wp_unslash($_GET['status'])) : '';
        $date_from = isset($_GET['date_from']) ? sanitize_text_field(wp_unslash($_GET['date_from'])) : '';
        $date_to = isset($_GET['date_to']) ? sanitize_text_field(wp_unslash($_GET['date_to'])) : '';
        $invite_type = isset($_GET['invite_type']) ? sanitize_key(wp_unslash($_GET['invite_type'])) : '';

        $allowed_event_ids = $this->get_accessible_event_ids();
        if (empty($allowed_event_ids)) {
            wp_die(esc_html__('No tienes permisos para exportar datos de eventos.', 'elegant-event-rsvp'));
        }
        if ($event_id && ! in_array($event_id, $allowed_event_ids, true)) {
            wp_die(esc_html__('No tienes permisos para exportar ese evento.', 'elegant-event-rsvp'));
        }

        if ('pending' === $status) {
            $rows = $this->get_pending_invite_rows($allowed_event_ids, $event_id, $invite_type, $search, $date_from, $date_to);
            foreach ($rows as &$row) {
                $row['linked_guest'] = $row['guest_name'] ?? '';
                $row['attendee_list'] = '';
                $row['invite_type'] = ! empty($row['distribution_mode']) ? (EER_Utils::distribution_modes()[EER_Utils::sanitize_distribution_mode($row['distribution_mode'])] ?? '') : '';
            }
            unset($row);
            $this->stream_csv_download(
                'eer-responses-pending-' . gmdate('Ymd-His') . '.csv',
                ['event_name', 'name', 'linked_guest', 'attendance_status', 'guest_count', 'attendee_list', 'phone', 'invite_code', 'invite_type', 'created_at'],
                $rows
            );
        }

        $where = ['1=1'];
        $params = [];
        $where[] = 'r.event_id IN (' . implode(',', array_fill(0, count($allowed_event_ids), '%d')) . ')';
        $params = array_merge($params, $allowed_event_ids);

        if ($event_id) {
            $where[] = 'r.event_id = %d';
            $params[] = $event_id;
        }
        if (in_array($status, ['yes', 'no'], true)) {
            $where[] = 'r.attendance_status = %s';
            $params[] = $status;
        }
        if (in_array($invite_type, ['individual', 'shared'], true)) {
            $where[] = 'i.distribution_mode = %s';
            $params[] = $invite_type;
        }
        if ($search) {
            $where[] = '(r.name LIKE %s OR r.phone LIKE %s OR r.invite_code LIKE %s OR g.name LIKE %s)';
            $wild = '%' . $wpdb->esc_like($search) . '%';
            $params = array_merge($params, [$wild, $wild, $wild, $wild]);
        }
        if ($date_from) {
            $where[] = 'DATE(r.created_at) >= %s';
            $params[] = $date_from;
        }
        if ($date_to) {
            $where[] = 'DATE(r.created_at) <= %s';
            $params[] = $date_to;
        }

        $sql = 'SELECT e.name AS event_name, r.name, g.name AS linked_guest, r.attendance_status, r.guest_count, r.attendee_details, r.phone, r.invite_code, i.distribution_mode, r.created_at
                FROM %i r
                LEFT JOIN %i e ON e.id = r.event_id
                LEFT JOIN %i g ON g.id = r.guest_id
                LEFT JOIN %i i ON i.event_id = r.event_id AND i.code = r.invite_code
                WHERE ' . implode(' AND ', $where) . '
                ORDER BY r.created_at DESC';
        $rows = $wpdb->get_results($wpdb->prepare($sql, array_merge([EER_DB::responses_table(), EER_DB::events_table(), EER_DB::guests_table(), EER_DB::invites_table()], $params)), ARRAY_A);

        foreach ($rows as &$row) {
            $row['attendee_list'] = $this->format_attendee_details($row['attendee_details'] ?? '');
            $row['invite_type'] = ! empty($row['distribution_mode']) ? (EER_Utils::distribution_modes()[EER_Utils::sanitize_distribution_mode($row['distribution_mode'])] ?? '') : '';
        }
        unset($row);

        $this->stream_csv_download(
            'eer-responses-' . gmdate('Ymd-His') . '.csv',
            ['event_name', 'name', 'linked_guest', 'attendance_status', 'guest_count', 'attendee_list', 'phone', 'invite_code', 'invite_type', 'created_at'],
            $rows
        );
    }

    protected function delete_response()
    {
        check_admin_referer('eer_delete_response');
        global $wpdb;
        $id = isset($_GET['id']) ? absint(wp_unslash($_GET['id'])) : 0;
        if ($id) {
            $response = $wpdb->get_row($wpdb->prepare('SELECT guest_id, event_id FROM %i WHERE id = %d', EER_DB::responses_table(), $id), ARRAY_A);
            if (! empty($response['event_id']) && ! $this->current_user_can_access_event((int) $response['event_id'])) {
                $this->redirect_notice('eer-responses', 'error', __('No tienes permisos para eliminar esa respuesta.', 'elegant-event-rsvp'));
            }
            if (! empty($response['guest_id'])) {
                $wpdb->update(EER_DB::guests_table(), [
                    'response_status' => null,
                    'responded_at'    => null,
                    'updated_at'      => EER_Utils::now_mysql(),
                ], ['id' => (int) $response['guest_id']]);
            }
            $wpdb->delete(EER_DB::responses_table(), ['id' => $id]);
        }
        $this->redirect_notice('eer-responses', 'success', __('Respuesta eliminada.', 'elegant-event-rsvp'));
    }

    protected function save_event_user()
    {
        check_admin_referer('eer_save_event_user');

        $user_id = absint($_POST['user_id'] ?? 0);
        $display_name = sanitize_text_field(wp_unslash($_POST['event_user_display_name'] ?? ''));
        $user_email = sanitize_email(wp_unslash($_POST['event_user_email'] ?? ''));
        $password = isset($_POST['event_user_password']) ? (string) wp_unslash($_POST['event_user_password']) : '';
        $assigned_events = EER_Utils::sanitize_event_ids(isset($_POST['assigned_event_ids']) ? wp_unslash($_POST['assigned_event_ids']) : []);

        if (! $display_name || ! is_email($user_email)) {
            $this->redirect_notice('eer-event-users', 'error', __('Debes capturar un nombre y un correo válido.', 'elegant-event-rsvp'));
        }

        if ($user_id) {
            $update = [
                'ID'           => $user_id,
                'display_name' => $display_name,
                'user_email'   => $user_email,
            ];
            if ($password) {
                $update['user_pass'] = $password;
            }
            $result = wp_update_user($update);
            if (is_wp_error($result)) {
                $this->redirect_notice('eer-event-users', 'error', $result->get_error_message());
            }
            $user = get_user_by('id', $user_id);
            if ($user) {
                $user->set_role('eer_event_manager');
            }
            update_user_meta($user_id, 'eer_assigned_event_ids', $assigned_events);
            $this->redirect_notice('eer-event-users', 'success', __('Usuario de boda actualizado correctamente.', 'elegant-event-rsvp'));
        }

        $user_login = sanitize_user(wp_unslash($_POST['event_user_login'] ?? ''), true);
        if (! $user_login || ! $password) {
            $this->redirect_notice('eer-event-users', 'error', __('Para crear el usuario necesitas nombre de usuario y contraseña.', 'elegant-event-rsvp'));
        }
        if (username_exists($user_login) || email_exists($user_email)) {
            $this->redirect_notice('eer-event-users', 'error', __('El nombre de usuario o correo ya existen.', 'elegant-event-rsvp'));
        }

        $new_user_id = wp_insert_user([
            'user_login'   => $user_login,
            'display_name' => $display_name,
            'user_email'   => $user_email,
            'user_pass'    => $password,
            'role'         => 'eer_event_manager',
        ]);

        if (is_wp_error($new_user_id)) {
            $this->redirect_notice('eer-event-users', 'error', $new_user_id->get_error_message());
        }

        update_user_meta($new_user_id, 'eer_assigned_event_ids', $assigned_events);
        $this->redirect_notice('eer-event-users', 'success', __('Usuario de boda creado correctamente.', 'elegant-event-rsvp'));
    }

    protected function revoke_event_user()
    {
        check_admin_referer('eer_revoke_event_user');
        $user_id = absint($_GET['user_id'] ?? 0);
        $user = $user_id ? get_user_by('id', $user_id) : null;
        if ($user && in_array('eer_event_manager', (array) $user->roles, true)) {
            delete_user_meta($user_id, 'eer_assigned_event_ids');
            $user->set_role('subscriber');
        }
        $this->redirect_notice('eer-event-users', 'success', __('Acceso revocado correctamente.', 'elegant-event-rsvp'));
    }


    protected function export_invites()
    {
        check_admin_referer('eer_export_invites');
        global $wpdb;

        $event_id = isset($_GET['event_id']) ? absint(wp_unslash($_GET['event_id'])) : 0;
        if (! $this->current_user_can_access_event($event_id)) {
            $this->redirect_notice('eer-invites', 'error', __('No tienes permisos para exportar ese evento.', 'elegant-event-rsvp'));
        }

        $rows = $wpdb->get_results($wpdb->prepare('SELECT code, max_guests, label, distribution_mode, usage_mode, notes, is_active FROM %i WHERE event_id = %d ORDER BY created_at DESC', EER_DB::invites_table(), $event_id), ARRAY_A);
        $event = $this->get_event($event_id);
        $filename = 'invites-' . sanitize_title($event['slug'] ?? ('event-' . $event_id)) . '.csv';
        $this->stream_csv_download($filename, ['code', 'max_guests', 'label', 'distribution_mode', 'usage_mode', 'notes', 'is_active'], $rows);
    }

    protected function export_guests()
    {
        check_admin_referer('eer_export_guests');
        global $wpdb;

        $event_id = isset($_GET['event_id']) ? absint(wp_unslash($_GET['event_id'])) : 0;
        if (! $this->current_user_can_access_event($event_id)) {
            $this->redirect_notice('eer-guests', 'error', __('No tienes permisos para exportar ese evento.', 'elegant-event-rsvp'));
        }

        $rows = $wpdb->get_results($wpdb->prepare('SELECT g.name, g.email, g.phone, g.notes, i.code AS invite_code, g.invitation_sent AS sent_status FROM %i g LEFT JOIN %i i ON i.id = g.invite_id WHERE g.event_id = %d ORDER BY g.created_at DESC', EER_DB::guests_table(), EER_DB::invites_table(), $event_id), ARRAY_A);
        $event = $this->get_event($event_id);
        $filename = 'guests-' . sanitize_title($event['slug'] ?? ('event-' . $event_id)) . '.csv';
        $this->stream_csv_download($filename, ['name', 'email', 'phone', 'notes', 'invite_code', 'sent_status'], $rows);
    }

    protected function download_invites_example_csv()
    {
        check_admin_referer('eer_download_invites_example_csv');
        $sample_rows = [
            ['code' => 'PAOLA-1A2B3C', 'max_guests' => 1, 'label' => 'Link compartido', 'distribution_mode' => 'shared', 'usage_mode' => 'reusable', 'notes' => 'Invitación rápida para varias personas', 'is_active' => 1],
            ['code' => 'PAOLA-7K8L9M', 'max_guests' => 2, 'label' => 'Familia Pérez', 'distribution_mode' => 'individual', 'usage_mode' => 'single', 'notes' => 'Invitación segura individual', 'is_active' => 1],
        ];
        $this->stream_csv_download('invites-example.csv', ['code', 'max_guests', 'label', 'distribution_mode', 'usage_mode', 'notes', 'is_active'], $sample_rows);
    }

    protected function download_guests_example_csv()
    {
        check_admin_referer('eer_download_guests_example_csv');
        $sample_rows = [
            ['name' => 'Paola Gómez', 'email' => 'paola@example.com', 'phone' => '8112345678', 'notes' => 'Prima', 'invite_code' => 'PAOLA-1A2B3C', 'sent_status' => 1],
            ['name' => 'Ana López', 'email' => '', 'phone' => '8187654321', 'notes' => 'Amiga', 'invite_code' => '', 'sent_status' => 0],
        ];
        $this->stream_csv_download('guests-example.csv', ['name', 'email', 'phone', 'notes', 'invite_code', 'sent_status'], $sample_rows);
    }

    protected function get_uploaded_csv_rows($field_name)
    {
        $csv_path = $this->validate_uploaded_csv($field_name);
        if (is_wp_error($csv_path)) {
            return $csv_path;
        }

        global $wp_filesystem;
        require_once ABSPATH . 'wp-admin/includes/file.php';
        if (! WP_Filesystem() || ! $wp_filesystem || ! $wp_filesystem->exists($csv_path)) {
            return new WP_Error('eer_invalid_csv', __('No se pudo leer el archivo CSV.', 'elegant-event-rsvp'));
        }

        $contents = $wp_filesystem->get_contents($csv_path);
        if (false === $contents || '' === trim((string) $contents)) {
            return new WP_Error('eer_invalid_csv', __('El CSV está vacío.', 'elegant-event-rsvp'));
        }

        $lines = preg_split('/
|
|
/', trim((string) $contents));
        if (empty($lines)) {
            return new WP_Error('eer_invalid_csv', __('El CSV está vacío.', 'elegant-event-rsvp'));
        }

        $header = str_getcsv(array_shift($lines));
        if (empty($header)) {
            return new WP_Error('eer_invalid_csv', __('No se pudo leer el encabezado del CSV.', 'elegant-event-rsvp'));
        }

        $map = array_map('sanitize_key', $header);
        $rows = [];
        foreach ($lines as $line) {
            if ('' === trim($line)) {
                continue;
            }
            $row = str_getcsv($line);
            $rows[] = array_combine($map, array_pad($row, count($map), ''));
        }

        return $rows;
    }

    protected function stream_csv_download($filename, $headers, $rows)
    {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        nocache_headers();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . sanitize_file_name($filename) . '"');

        $lines = [];
        $lines[] = $this->csv_line($headers);
        foreach ($rows as $row) {
            $line = [];
            foreach ($headers as $header_name) {
                $line[] = isset($row[$header_name]) ? (string) $row[$header_name] : '';
            }
            $lines[] = $this->csv_line($line);
        }

        echo implode("
", $lines); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV download stream.
        exit;
    }

    protected function csv_line($values)
    {
        $escaped = array_map(static function ($value) {
            $value = (string) $value;
            $value = str_replace('"', '""', $value);
            return '"' . $value . '"';
        }, (array) $values);

        return implode(',', $escaped);
    }

    protected function handle_pdf_upload($field_name)
    {
        if (empty($_FILES[$field_name]['name']) || empty($_FILES[$field_name]['tmp_name'])) {
            return 0;
        }

        if (! isset($_FILES[$field_name]['error']) || UPLOAD_ERR_OK !== (int) $_FILES[$field_name]['error']) {
            return new WP_Error('eer_invalid_pdf_upload', __('No fue posible subir el PDF.', 'elegant-event-rsvp'));
        }
        if (! is_uploaded_file($_FILES[$field_name]['tmp_name'])) {
            return new WP_Error('eer_invalid_pdf_upload', __('La carga del PDF no es válida.', 'elegant-event-rsvp'));
        }
        if (! empty($_FILES[$field_name]['size']) && (int) $_FILES[$field_name]['size'] > 10 * MB_IN_BYTES) {
            return new WP_Error('eer_invalid_pdf_upload', __('El PDF supera el tamaño máximo permitido de 10 MB.', 'elegant-event-rsvp'));
        }

        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';

        $file_type = wp_check_filetype_and_ext($_FILES[$field_name]['tmp_name'], $_FILES[$field_name]['name']);
        if ('pdf' !== ($file_type['ext'] ?? '')) {
            return new WP_Error('eer_invalid_pdf', __('Solo se permiten archivos PDF.', 'elegant-event-rsvp'));
        }

        $attachment_id = media_handle_upload($field_name, 0, [], [
            'test_form' => false,
            'mimes'     => ['pdf' => 'application/pdf'],
        ]);
        if (is_wp_error($attachment_id)) {
            return $attachment_id;
        }

        return (int) $attachment_id;
    }

    protected function validate_uploaded_csv($field_name)
    {
        if (empty($_FILES[$field_name]['name']) || empty($_FILES[$field_name]['tmp_name'])) {
            return new WP_Error('eer_invalid_csv', __('Selecciona un archivo CSV válido.', 'elegant-event-rsvp'));
        }
        if (! isset($_FILES[$field_name]['error']) || UPLOAD_ERR_OK !== (int) $_FILES[$field_name]['error']) {
            return new WP_Error('eer_invalid_csv', __('No fue posible subir el archivo CSV.', 'elegant-event-rsvp'));
        }
        if (! is_uploaded_file($_FILES[$field_name]['tmp_name'])) {
            return new WP_Error('eer_invalid_csv', __('La carga del archivo CSV no es válida.', 'elegant-event-rsvp'));
        }
        if (! empty($_FILES[$field_name]['size']) && (int) $_FILES[$field_name]['size'] > 5 * MB_IN_BYTES) {
            return new WP_Error('eer_invalid_csv', __('El CSV supera el tamaño máximo permitido de 5 MB.', 'elegant-event-rsvp'));
        }

        $file_type = wp_check_filetype_and_ext($_FILES[$field_name]['tmp_name'], $_FILES[$field_name]['name']);
        if (! in_array($file_type['ext'] ?? '', ['csv', 'txt'], true)) {
            return new WP_Error('eer_invalid_csv', __('Solo se permiten archivos CSV.', 'elegant-event-rsvp'));
        }

        return (string) $_FILES[$field_name]['tmp_name'];
    }

    protected function generate_unique_code($event_id, $prefix)
    {
        global $wpdb;
        $attempts = 0;
        do {
            $attempts++;
            $code = EER_Utils::generate_code($prefix, 6);
            $exists = (int) $wpdb->get_var($wpdb->prepare(
                'SELECT COUNT(*) FROM %i WHERE event_id = %d AND code = %s',
                EER_DB::invites_table(),
                $event_id,
                $code
            ));
        } while ($exists > 0 && $attempts < 30);

        return $code;
    }

    protected function get_event($id)
    {
        global $wpdb;
        return $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE id = %d LIMIT 1', EER_DB::events_table(), $id), ARRAY_A);
    }

    protected function get_accessible_event_ids()
    {
        if (current_user_can('manage_options')) {
            global $wpdb;
            return array_map('intval', $wpdb->get_col($wpdb->prepare('SELECT id FROM %i', EER_DB::events_table())));
        }

        return EER_Utils::get_user_assigned_event_ids();
    }

    protected function get_accessible_events($fields = ['*'])
    {
        global $wpdb;

        $rows = [];
        if (current_user_can('manage_options')) {
            $rows = $wpdb->get_results($wpdb->prepare('SELECT * FROM %i ORDER BY name ASC', EER_DB::events_table()), ARRAY_A);
        } else {
            $ids = $this->get_accessible_event_ids();
            if (empty($ids)) {
                return [];
            }
            $placeholders = implode(',', array_fill(0, count($ids), '%d'));
            $rows = $wpdb->get_results($wpdb->prepare('SELECT * FROM %i WHERE id IN (' . $placeholders . ') ORDER BY name ASC', array_merge([EER_DB::events_table()], $ids)), ARRAY_A);
        }

        if (! is_array($fields) || ['*'] === $fields) {
            return $rows;
        }

        $allowed_fields = array_flip(['id', 'name', 'slug', 'public_url', 'default_pdf_attachment_id', 'description', 'event_date', 'cutoff_datetime', 'close_days_before', 'notification_emails', 'default_max_guests', 'require_invite_code', 'is_active', 'success_message', 'created_at', 'updated_at']);
        $fields = array_values(array_filter(array_map('sanitize_key', $fields), static function ($field) use ($allowed_fields) {
            return isset($allowed_fields[$field]);
        }));
        if (empty($fields)) {
            return $rows;
        }

        return array_map(static function ($row) use ($fields) {
            return array_intersect_key($row, array_flip($fields));
        }, $rows);
    }

    protected function current_user_can_access_event($event_id)
    {
        $event_id = (int) $event_id;
        if (! $event_id) {
            return false;
        }
        if (current_user_can('manage_options')) {
            return true;
        }
        return in_array($event_id, $this->get_accessible_event_ids(), true);
    }

    protected function render_empty_access_page($message)
    {
        echo '<div class="wrap eer-admin-wrap"><h1>' . esc_html__('RSVP Eventos', 'elegant-event-rsvp') . '</h1>';
        $this->maybe_render_notice();
        echo '<div class="notice notice-info"><p>' . esc_html($message) . '</p></div></div>';
    }

    protected function redirect_notice($page, $type, $message)
    {
        wp_safe_redirect(admin_url('admin.php?page=' . $page . '&eer_notice=' . rawurlencode($type) . '&eer_message=' . rawurlencode($message)));
        exit;
    }

    protected function maybe_render_notice()
    {
        if (! isset($_GET['eer_notice'], $_GET['eer_message']) || '' === (string) $_GET['eer_notice'] || '' === (string) $_GET['eer_message']) {
            return;
        }

        $type = sanitize_key(wp_unslash($_GET['eer_notice']));
        $class = 'notice-info';
        if ('success' === $type) {
            $class = 'notice-success';
        } elseif ('error' === $type) {
            $class = 'notice-error';
        }

        $message = isset($_GET['eer_message']) ? sanitize_text_field(wp_unslash($_GET['eer_message'])) : '';
        echo '<div class="notice ' . esc_attr($class) . ' is-dismissible"><p>' . esc_html($message) . '</p></div>';
    }

    protected function stat_card($label, $value)
    {
        echo '<div class="eer-card"><div class="eer-card-value">' . esc_html($value) . '</div><div class="eer-card-label">' . esc_html($label) . '</div></div>';
    }

    protected function render_invite_roster_fields($assigned_guests, $max_guests, $distribution_mode = 'individual')
    {
        $max_guests = max(1, min(99, (int) $max_guests));
        $values = [];
        foreach ((array) $assigned_guests as $guest) {
            $slot = ! empty($guest['slot_index']) ? max(1, (int) $guest['slot_index']) : (count($values) + 1);
            if ($slot > 99) {
                continue;
            }
            $values[$slot] = (string) ($guest['name'] ?? '');
        }

        echo '<div class="eer-invite-roster" data-eer-invite-roster>';
        echo '<h3>' . esc_html__('Nombres de invitados permitidos (opcional)', 'elegant-event-rsvp') . '</h3>';
        echo '<p class="description">' . esc_html__('Captura solo los nombres que ya conoces. Si dejas espacios vacíos, el invitado podrá escribir el nombre del acompañante al confirmar, pero seguirá contando dentro del máximo permitido.', 'elegant-event-rsvp') . '</p>';

        for ($i = 1; $i <= 99; $i++) {
            $value = $values[$i] ?? '';
            echo '<div class="eer-roster-row" data-eer-roster-row="' . esc_attr((string) $i) . '">';
            echo '<p><label for="invite_guest_name_' . esc_attr((string) $i) . '"><strong>' . esc_html(sprintf(__('Invitado %d', 'elegant-event-rsvp'), $i)) . '</strong></label><br>';
            echo '<input class="regular-text" type="text" id="invite_guest_name_' . esc_attr((string) $i) . '" name="invite_guest_names[]" maxlength="200" value="' . esc_attr($value) . '" placeholder="' . esc_attr__('Nombre y apellido (opcional)', 'elegant-event-rsvp') . '"></p>';
            echo '</div>';
        }
        echo '</div>';
    }

    protected function get_invite_roster($invite_id, $slot_only = false)
    {
        global $wpdb;
        $invite_id = (int) $invite_id;
        if (! $invite_id) {
            return [];
        }

        $where = 'invite_id = %d';
        $params = [$invite_id];
        if ($slot_only) {
            $where .= ' AND is_invite_slot = 1';
        }

        return $wpdb->get_results(
            $wpdb->prepare(
                'SELECT * FROM %i WHERE ' . $where . ' ORDER BY CASE WHEN slot_index IS NULL THEN 999 ELSE slot_index END ASC, id ASC',
                array_merge([EER_DB::guests_table()], $params)
            ),
            ARRAY_A
        );
    }

    protected function sync_invite_roster($event_id, $invite_id, $max_guests, $distribution_mode = 'individual')
    {
        global $wpdb;
        $event_id = (int) $event_id;
        $invite_id = (int) $invite_id;
        $max_guests = max(1, min(99, (int) $max_guests));
        $distribution_mode = EER_Utils::sanitize_distribution_mode($distribution_mode);
        if (! $event_id || ! $invite_id) {
            return;
        }

        // Los enlaces generales no necesitan lista de personas asignadas.
        // No borramos registros existentes para no afectar datos históricos; solo dejamos de sincronizar nuevos slots.
        if ('individual' !== $distribution_mode) {
            return;
        }

        $raw_names = isset($_POST['invite_guest_names']) ? (array) wp_unslash($_POST['invite_guest_names']) : [];
        $current_rows = $wpdb->get_results(
            $wpdb->prepare('SELECT * FROM %i WHERE invite_id = %d AND is_invite_slot = 1', EER_DB::guests_table(), $invite_id),
            ARRAY_A
        );
        $current_by_slot = [];
        foreach ($current_rows as $row) {
            $slot = ! empty($row['slot_index']) ? (int) $row['slot_index'] : (count($current_by_slot) + 1);
            if ($slot > 0) {
                $current_by_slot[$slot] = $row;
            }
        }

        for ($slot = 1; $slot <= $max_guests; $slot++) {
            $name = sanitize_text_field($raw_names[$slot - 1] ?? '');
            $existing = $current_by_slot[$slot] ?? null;
            $has_slot_data = ('' !== $name);

            if (! $has_slot_data) {
                if ($existing && empty($existing['response_status'])) {
                    $wpdb->delete(EER_DB::guests_table(), ['id' => (int) $existing['id']]);
                }
                continue;
            }

            $data = [
                'event_id'        => $event_id,
                'invite_id'       => $invite_id,
                'is_invite_slot'  => 1,
                'slot_index'      => $slot,
                'name'            => $name,
                'notes'           => __('Asignado desde la invitación.', 'elegant-event-rsvp'),
                'updated_at'      => EER_Utils::now_mysql(),
            ];

            if ($existing) {
                $wpdb->update(EER_DB::guests_table(), $data, ['id' => (int) $existing['id']]);
            } else {
                $data['email'] = '';
                $data['phone'] = '';
                $data['invitation_sent'] = 0;
                $data['created_at'] = EER_Utils::now_mysql();
                $wpdb->insert(EER_DB::guests_table(), $data);
            }
        }

        // Si se redujo el máximo, no tocamos respuestas. Solo limpiamos slots automáticos sobrantes sin uso.
        foreach ($current_by_slot as $slot => $row) {
            if ($slot <= $max_guests) {
                continue;
            }
            if (empty($row['response_status'])) {
                $wpdb->delete(EER_DB::guests_table(), ['id' => (int) $row['id']]);
            }
        }
    }

    protected function format_attendee_details($attendee_details)
    {
        $items = $this->decode_attendee_details($attendee_details);
        if (empty($items)) {
            return '—';
        }

        $parts = [];
        foreach ($items as $item) {
            $name = trim((string) ($item['name'] ?? ''));
            if ('' === $name) {
                $name = __('Acompañante sin nombre', 'elegant-event-rsvp');
            }
            $parts[] = (! empty($item['attending']) ? '✓ ' : '✕ ') . $name;
        }

        return implode("\n", $parts);
    }

    protected function decode_attendee_details($attendee_details)
    {
        if (empty($attendee_details)) {
            return [];
        }
        $decoded = json_decode((string) $attendee_details, true);
        return is_array($decoded) ? $decoded : [];
    }

    protected function render_responses_summary_cards($event_ids)
    {
        global $wpdb;
        $event_ids = array_values(array_filter(array_map('intval', (array) $event_ids)));
        if (empty($event_ids)) {
            return;
        }

        $placeholders = implode(',', array_fill(0, count($event_ids), '%d'));
        $invite_params = array_merge([EER_DB::invites_table()], $event_ids);
        $guest_params = array_merge([EER_DB::guests_table()], $event_ids);
        $yes_params = array_merge([EER_DB::responses_table()], $event_ids, ['yes']);
        $no_params = array_merge([EER_DB::responses_table()], $event_ids, ['no']);
        $pending_params = array_merge([EER_DB::invites_table(), EER_DB::responses_table()], $event_ids);

        $invites_count = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i WHERE event_id IN (' . $placeholders . ')', $invite_params));
        $guests_count = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i WHERE event_id IN (' . $placeholders . ')', $guest_params));
        $yes_count = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i WHERE event_id IN (' . $placeholders . ') AND attendance_status = %s', $yes_params));
        $no_count = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i WHERE event_id IN (' . $placeholders . ') AND attendance_status = %s', $no_params));
        $attendees = (int) $wpdb->get_var($wpdb->prepare('SELECT COALESCE(SUM(guest_count), 0) FROM %i WHERE event_id IN (' . $placeholders . ') AND attendance_status = %s', $yes_params));
        $pending_count = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i i LEFT JOIN %i r ON r.event_id = i.event_id AND (r.invite_id = i.id OR r.invite_code = i.code) WHERE i.event_id IN (' . $placeholders . ') AND i.is_active = 1 AND r.id IS NULL', $pending_params));

        echo '<div class="eer-cards">';
        $this->stat_card(__('Enlaces creados', 'elegant-event-rsvp'), (string) $invites_count);
        $this->stat_card(__('Invitados registrados', 'elegant-event-rsvp'), (string) $guests_count);
        $this->stat_card(__('Confirmaciones sí', 'elegant-event-rsvp'), (string) $yes_count);
        $this->stat_card(__('Asistentes confirmados', 'elegant-event-rsvp'), (string) $attendees);
        $this->stat_card(__('Confirmaciones no', 'elegant-event-rsvp'), (string) $no_count);
        $this->stat_card(__('Sin respuesta', 'elegant-event-rsvp'), (string) $pending_count);
        echo '</div>';
    }

    protected function field_text($name, $label, $value, $required = false, $description = '')
    {
        echo '<p><label for="' . esc_attr($name) . '"><strong>' . esc_html($label) . '</strong></label><br>';
        echo '<input class="regular-text" type="text" name="' . esc_attr($name) . '" id="' . esc_attr($name) . '" value="' . esc_attr((string) $value) . '" ' . ($required ? 'required' : '') . '></p>';
        if ($description) {
            echo '<p class="description">' . esc_html($description) . '</p>';
        }
    }

    protected function field_textarea($name, $label, $value, $description = '')
    {
        echo '<p><label for="' . esc_attr($name) . '"><strong>' . esc_html($label) . '</strong></label><br>';
        echo '<textarea class="large-text" rows="4" name="' . esc_attr($name) . '" id="' . esc_attr($name) . '">' . esc_textarea((string) $value) . '</textarea></p>';
        if ($description) {
            echo '<p class="description">' . esc_html($description) . '</p>';
        }
    }

    protected function field_number($name, $label, $value, $min = 0, $max = 999)
    {
        echo '<p><label for="' . esc_attr($name) . '"><strong>' . esc_html($label) . '</strong></label><br>';
        echo '<input type="number" min="' . esc_attr((string) $min) . '" max="' . esc_attr((string) $max) . '" name="' . esc_attr($name) . '" id="' . esc_attr($name) . '" value="' . esc_attr((string) $value) . '"></p>';
    }

    protected function field_datetime($name, $label, $value, $description = '')
    {
        echo '<p><label for="' . esc_attr($name) . '"><strong>' . esc_html($label) . '</strong></label><br>';
        echo '<input type="datetime-local" name="' . esc_attr($name) . '" id="' . esc_attr($name) . '" value="' . esc_attr((string) $value) . '"></p>';
        if ($description) {
            echo '<p class="description">' . esc_html($description) . '</p>';
        }
    }

    protected function field_checkbox($name, $label, $checked)
    {
        echo '<p><label><input type="checkbox" name="' . esc_attr($name) . '" value="1" ' . checked((int) $checked, 1, false) . '> ' . esc_html($label) . '</label></p>';
    }

    protected function field_select($name, $label, $options, $value)
    {
        echo '<p><label for="' . esc_attr($name) . '"><strong>' . esc_html($label) . '</strong></label><br>';
        echo '<select name="' . esc_attr($name) . '" id="' . esc_attr($name) . '">';
        foreach ((array) $options as $option_value => $option_label) {
            echo '<option value="' . esc_attr((string) $option_value) . '" ' . selected((string) $value, (string) $option_value, false) . '>' . esc_html((string) $option_label) . '</option>';
        }
        echo '</select></p>';
    }

    protected function clean_datetime($value)
    {
        $value = trim((string) $value);
        if (! $value) {
            return null;
        }
        try {
            $dt = new DateTime($value, EER_Utils::site_timezone());
            return $dt->format('Y-m-d H:i:s');
        } catch (Exception $e) {
            return null;
        }
    }
}
