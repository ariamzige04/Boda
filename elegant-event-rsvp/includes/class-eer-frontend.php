<?php

if (! defined('ABSPATH')) {
    exit;
}

class EER_Frontend
{
    public function hooks()
    {
        add_shortcode('elegant_event_rsvp', [$this, 'render_shortcode']);
        add_action('wp_enqueue_scripts', [$this, 'register_assets']);
        add_action('wp_ajax_eer_submit_rsvp', [$this, 'handle_submit']);
        add_action('wp_ajax_nopriv_eer_submit_rsvp', [$this, 'handle_submit']);
        add_action('template_redirect', [$this, 'maybe_serve_secure_pdf']);
        add_action('eer_cleanup_pdf_cache', [$this, 'cleanup_pdf_cache']);
    }

    public function register_assets()
    {
        wp_register_style('eer-frontend', EER_PLUGIN_URL . 'assets/css/frontend.css', [], EER_PLUGIN_VERSION);
        wp_register_script('eer-frontend', EER_PLUGIN_URL . 'assets/js/frontend.js', [], EER_PLUGIN_VERSION, true);
    }

    public function render_shortcode($atts)
    {
        $atts = shortcode_atts([
            'event' => '',
            'title' => '',
        ], $atts, 'elegant_event_rsvp');

        $event_slug = $atts['event'] ? sanitize_title($atts['event']) : EER_Utils::current_page_slug();
        $event = $this->get_event_by_slug($event_slug);

        if (! $event) {
            return '<div class="eer-form-message eer-form-error">' . esc_html__('No se encontró el evento configurado para este formulario.', 'elegant-event-rsvp') . '</div>';
        }

        wp_enqueue_style('eer-frontend');
        wp_enqueue_script('eer-frontend');

        $settings = EER_Utils::get_settings();
        $invite_code = isset($_GET['invite']) ? strtoupper(sanitize_text_field(wp_unslash($_GET['invite']))) : '';
        $access_token = isset($_GET['access']) ? sanitize_text_field(wp_unslash($_GET['access'])) : '';
        $invite = $invite_code ? $this->get_invite_by_code((int) $event['id'], $invite_code) : null;
        $invite_not_found = $invite_code && ! $invite;
        $invite_access_valid = $invite ? $this->validate_invite_access($invite, $access_token) : true;
        $distribution_mode = $invite ? EER_Utils::sanitize_distribution_mode($invite['distribution_mode'] ?? 'individual') : 'individual';
        $usage_mode = $invite ? EER_Utils::sanitize_usage_mode($invite['usage_mode'] ?? 'single') : 'single';
        $max_guests = $invite ? (int) $invite['max_guests'] : (int) $event['default_max_guests'];
        $show_assigned_guests = $invite ? (int) ($invite['show_assigned_guests'] ?? 1) : 0;
        $is_open = EER_Utils::is_event_open($event);
        $existing_response = ($invite && 'individual' === $distribution_mode) ? $this->get_response_by_invite((int) $event['id'], (int) $invite['id']) : null;
        $guest = $invite ? $this->get_guest_by_invite((int) $invite['id']) : null;
        $assigned_guests = ($invite && 'individual' === $distribution_mode && $show_assigned_guests) ? array_slice($this->get_invite_assigned_guests((int) $invite['id']), 0, max(1, (int) $max_guests)) : [];
        $use_roster_checklist = ! empty($assigned_guests);
        $existing_attendee_details = $this->decode_attendee_details($existing_response['attendee_details'] ?? '');
        $selected_guest_ids = $this->extract_selected_guest_ids($existing_attendee_details);
        $selected_unnamed_count = $this->extract_selected_unnamed_count($existing_attendee_details);
        $existing_assigned_names = $this->extract_assigned_names_by_guest_id($existing_attendee_details);
        $existing_unnamed_names = $this->extract_unnamed_names($existing_attendee_details);

        wp_localize_script('eer-frontend', 'EER_FRONTEND', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce'   => wp_create_nonce('eer_frontend_submit'),
            'siteKey' => $settings['recaptcha_site_key'] ?? '',
            'honeypotField' => $settings['honeypot_field_name'] ?? 'website_url_confirm',
            'strings' => [
                'sending'      => __('Enviando...', 'elegant-event-rsvp'),
                'genericError' => __('No fue posible enviar tu confirmación. Intenta nuevamente.', 'elegant-event-rsvp'),
                'submitLabel'  => __('Enviar confirmación', 'elegant-event-rsvp'),
                'sharedDeviceLocked' => __('Este dispositivo ya registró una confirmación con este enlace.', 'elegant-event-rsvp'),
            ],
        ]);

        $prefill_name = $existing_response['name'] ?? ($guest['name'] ?? '');
        $prefill_phone = $existing_response['phone'] ?? ($guest['phone'] ?? '');
        $show_prefill_hint = $guest && empty($existing_response);

        ob_start();
        ?>
        <div class="eer-wrapper" data-event-id="<?php echo esc_attr((string) $event['id']); ?>">
            <div class="eer-card-shell">

                <?php if ($invite && ! empty($event['require_invite_code']) && $invite_access_valid) : ?>
                    <div class="eer-badge-row">
                        <span class="eer-badge"><?php /* translators: %d: maximum allowed guests for the invite. */ echo esc_html(sprintf(__('Máximo permitido: %d personas', 'elegant-event-rsvp'), (int) $invite['max_guests'])); ?></span>
                    </div>
                <?php endif; ?>

                <?php if ($show_prefill_hint) : ?>
                    <p class="eer-helper"><?php esc_html_e('Ya precargamos los datos principales de esta invitación segura.', 'elegant-event-rsvp'); ?></p>
                <?php endif; ?>

                <?php if ($invite_not_found) : ?>
                    <div class="eer-form-message eer-form-error"><?php esc_html_e('No se encontró una invitación válida para este enlace.', 'elegant-event-rsvp'); ?></div>
                <?php elseif ($invite && ! $invite_access_valid) : ?>
                    <div class="eer-form-message eer-form-error"><?php esc_html_e('El enlace de invitación no es válido o ya no está disponible.', 'elegant-event-rsvp'); ?></div>
                <?php elseif (! $is_open) : ?>
                    <div class="eer-form-message eer-form-warning"><?php esc_html_e('El periodo de confirmación ha terminado para este evento.', 'elegant-event-rsvp'); ?></div>
                <?php elseif ($invite && 'individual' === $distribution_mode && 'single' === $usage_mode && $existing_response) : ?>
                    <div class="eer-form-message eer-form-warning"><?php esc_html_e('Esta invitación ya fue utilizada y no admite nuevos cambios.', 'elegant-event-rsvp'); ?></div>
                <?php else : ?>
                    <form class="eer-form" novalidate
                          data-event-id="<?php echo esc_attr((string) $event['id']); ?>"
                          data-invite-code="<?php echo esc_attr($invite_code); ?>"
                          data-distribution-mode="<?php echo esc_attr($distribution_mode); ?>"
                          data-usage-mode="<?php echo esc_attr($usage_mode); ?>">
                        <input type="hidden" name="action" value="eer_submit_rsvp">
                        <input type="hidden" name="nonce" value="<?php echo esc_attr(wp_create_nonce('eer_frontend_submit')); ?>">
                        <input type="hidden" name="event_id" value="<?php echo esc_attr((string) $event['id']); ?>">
                        <input type="hidden" name="max_guests" value="<?php echo esc_attr((string) $max_guests); ?>">
                        <input type="hidden" name="access_token" value="<?php echo esc_attr($access_token); ?>">

                        <?php if (! empty($event['require_invite_code'])) : ?>
                            <div class="eer-field">
                                <label for="eer-invite-code-<?php echo esc_attr((string) $event['id']); ?>"><?php esc_html_e('Código de invitación', 'elegant-event-rsvp'); ?></label>
                                <input id="eer-invite-code-<?php echo esc_attr((string) $event['id']); ?>" type="text" name="invite_code" value="<?php echo esc_attr($invite_code); ?>" placeholder="<?php echo esc_attr__('Ejemplo: BODA-4A8KQ', 'elegant-event-rsvp'); ?>" <?php echo $invite_code ? 'readonly' : ''; ?> required>
                            </div>
                        <?php endif; ?>

                        <div class="eer-field">
                            <label for="eer-name-<?php echo esc_attr((string) $event['id']); ?>"><?php esc_html_e('Nombre completo', 'elegant-event-rsvp'); ?></label>
                            <input id="eer-name-<?php echo esc_attr((string) $event['id']); ?>" type="text" name="name" maxlength="200" value="<?php echo esc_attr($prefill_name); ?>" placeholder="<?php echo esc_attr__('Ejemplo: Nombre y apellido', 'elegant-event-rsvp'); ?>" required>
                        </div>

                        <div class="eer-field eer-field-hp" aria-hidden="true">
                            <label for="eer-hp-<?php echo esc_attr((string) $event['id']); ?>"><?php esc_html_e('No llenar este campo', 'elegant-event-rsvp'); ?></label>
                            <input id="eer-hp-<?php echo esc_attr((string) $event['id']); ?>" type="text" name="<?php echo esc_attr($settings['honeypot_field_name'] ?? 'website_url_confirm'); ?>" tabindex="-1" autocomplete="off">
                        </div>

                        <div class="eer-field">
                            <span class="eer-label"><?php esc_html_e('¿Asistirá?', 'elegant-event-rsvp'); ?></span>
                            <div class="eer-radio-group">
                                <label><input type="radio" name="attendance_status" value="yes" <?php checked(($existing_response['attendance_status'] ?? 'yes'), 'yes'); ?>> <?php esc_html_e('Sí', 'elegant-event-rsvp'); ?></label>
                                <label><input type="radio" name="attendance_status" value="no" <?php checked(($existing_response['attendance_status'] ?? ''), 'no'); ?>> <?php esc_html_e('No', 'elegant-event-rsvp'); ?></label>
                            </div>
                        </div>

                        <?php if ($use_roster_checklist) : ?>
                            <?php
                            $named_count = count($assigned_guests);
                            $unnamed_slots = max(0, (int) $max_guests - $named_count);
                            $initial_selected_count = ! empty($existing_response) ? (int) ($existing_response['guest_count'] ?? 0) : $named_count;
                            ?>
                            <input type="hidden" name="guest_count" value="<?php echo esc_attr((string) max(0, $initial_selected_count)); ?>" data-eer-guest-count>
                            <div class="eer-field eer-roster-checklist" data-eer-roster-checklist data-max-guests="<?php echo esc_attr((string) $max_guests); ?>">
                                <span class="eer-label"><?php esc_html_e('Invitados de esta invitación', 'elegant-event-rsvp'); ?></span>
                                <p class="eer-helper"><strong><?php esc_html_e('Número de invitados:', 'elegant-event-rsvp'); ?></strong> <?php echo esc_html((string) $max_guests); ?></p>
                                <p class="eer-helper"><?php esc_html_e('Marca únicamente las personas que sí asistirán. Las personas sin marcar quedarán como no asistentes.', 'elegant-event-rsvp'); ?></p>
                                <div class="eer-checklist">
                                    <?php foreach ($assigned_guests as $assigned_guest) : ?>
                                        <?php
                                        $assigned_guest_id = (int) ($assigned_guest['id'] ?? 0);
                                        $assigned_guest_name = trim((string) ($assigned_guest['name'] ?? ''));
                                        $slot_index = (int) ($assigned_guest['slot_index'] ?? 1);
                                        $is_name_editable = ('' === $assigned_guest_name);
                                        $fallback_name = sprintf(__('Acompañante sin nombre %d', 'elegant-event-rsvp'), max(1, $slot_index));
                                        $display_name = $assigned_guest_name !== '' ? $assigned_guest_name : $fallback_name;
                                        $is_checked = empty($existing_response) ? true : in_array($assigned_guest_id, $selected_guest_ids, true);
                                        $typed_name = $existing_assigned_names[$assigned_guest_id] ?? '';
                                        ?>
                                        <label class="eer-check-row<?php echo $is_name_editable ? ' eer-check-row-muted' : ''; ?>">
                                            <input type="checkbox" name="attending_guest_ids[]" value="<?php echo esc_attr((string) $assigned_guest_id); ?>" <?php checked($is_checked); ?>>
                                            <span class="eer-check-content">
                                                <span class="eer-check-name"><?php echo esc_html($display_name); ?></span>
                                                <?php if ($is_name_editable) : ?>
                                                    <input class="eer-optional-guest-name" data-eer-optional-name type="text" name="assigned_guest_names[<?php echo esc_attr((string) $assigned_guest_id); ?>]" maxlength="200" value="<?php echo esc_attr($typed_name); ?>" placeholder="<?php echo esc_attr__('Nombre y apellido (opcional)', 'elegant-event-rsvp'); ?>">
                                                <?php endif; ?>
                                            </span>
                                        </label>
                                    <?php endforeach; ?>
                                    <?php for ($i = 1; $i <= $unnamed_slots; $i++) : ?>
                                        <?php
                                        $is_checked = ! empty($existing_response) && $i <= $selected_unnamed_count;
                                        $typed_name = $existing_unnamed_names[$i] ?? '';
                                        ?>
                                        <label class="eer-check-row eer-check-row-muted">
                                            <input type="checkbox" name="unnamed_guest_slots[]" value="<?php echo esc_attr((string) $i); ?>" <?php checked($is_checked); ?>>
                                            <span class="eer-check-content">
                                                <span class="eer-check-name"><?php echo esc_html(sprintf(__('Acompañante sin nombre %d', 'elegant-event-rsvp'), $i)); ?></span>
                                                <input class="eer-optional-guest-name" data-eer-optional-name type="text" name="unnamed_guest_names[<?php echo esc_attr((string) $i); ?>]" maxlength="200" value="<?php echo esc_attr($typed_name); ?>" placeholder="<?php echo esc_attr__('Nombre y apellido (opcional)', 'elegant-event-rsvp'); ?>">
                                            </span>
                                        </label>
                                    <?php endfor; ?>
                                </div>
                                <?php if ($invite && ! empty($event['require_invite_code']) && $invite_access_valid) : ?>
                                    <p class="eer-helper"><?php /* translators: %d: maximum allowed guests for the invite. */ echo esc_html(sprintf(__('El máximo permitido es %d personas.', 'elegant-event-rsvp'), (int) $invite['max_guests'])); ?></p>
                                <?php endif; ?>
                            </div>
                        <?php else : ?>
                            <div class="eer-field">
                                <label for="eer-guests-<?php echo esc_attr((string) $event['id']); ?>"><?php esc_html_e('Número de asistentes', 'elegant-event-rsvp'); ?></label>
                                <select id="eer-guests-<?php echo esc_attr((string) $event['id']); ?>" name="guest_count" data-selected="<?php echo esc_attr((string) ($existing_response['guest_count'] ?? 1)); ?>" required>
                                    <?php for ($i = 1; $i <= max(1, $max_guests); $i++) : ?>
                                        <option value="<?php echo esc_attr((string) $i); ?>" <?php selected((int) ($existing_response['guest_count'] ?? 1), $i); ?>><?php echo esc_html((string) $i); ?></option>
                                    <?php endfor; ?>
                                </select>
                                <?php if ($invite && ! empty($event['require_invite_code']) && $invite_access_valid) : ?>
                                    <p class="eer-helper"><?php /* translators: %d: maximum allowed guests for the invite. */ echo esc_html(sprintf(__('Puedes confirmar menos personas si lo deseas. El máximo permitido es %d.', 'elegant-event-rsvp'), (int) $invite['max_guests'])); ?></p>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>

                        <div class="eer-field">
                            <label for="eer-phone-<?php echo esc_attr((string) $event['id']); ?>"><?php esc_html_e('Teléfono (opcional)', 'elegant-event-rsvp'); ?></label>
                            <input id="eer-phone-<?php echo esc_attr((string) $event['id']); ?>" type="tel" name="phone" maxlength="50" value="<?php echo esc_attr($prefill_phone); ?>" placeholder="<?php echo esc_attr__('Ejemplo: 8112345678', 'elegant-event-rsvp'); ?>">
                        </div>

                        <button class="eer-submit" type="submit"><?php esc_html_e('Enviar confirmación', 'elegant-event-rsvp'); ?></button>
                        <div class="eer-response" aria-live="polite"></div>
                    </form>
                <?php endif; ?>
            </div>
        </div>
        <?php

        if (! empty($settings['recaptcha_site_key'])) {
            wp_enqueue_script('eer-recaptcha-v3', 'https://www.google.com/recaptcha/api.js?render=' . rawurlencode((string) $settings['recaptcha_site_key']), [], EER_PLUGIN_VERSION, true);
        }

        return ob_get_clean();
    }

    public function handle_submit()
    {
        check_ajax_referer('eer_frontend_submit', 'nonce');

        $event_id = isset($_POST['event_id']) ? absint(wp_unslash($_POST['event_id'])) : 0;
        $event = $this->get_event($event_id);
        if (! $event) {
            wp_send_json_error(['message' => __('Evento no válido.', 'elegant-event-rsvp')], 404);
        }

        if (! EER_Utils::is_event_open($event)) {
            wp_send_json_error(['message' => __('El formulario ya está cerrado para este evento.', 'elegant-event-rsvp')], 400);
        }

        $settings = EER_Utils::get_settings();
        $honeypot_name = sanitize_key($settings['honeypot_field_name'] ?? 'website_url_confirm');
        if ($honeypot_name && ! empty($_POST[$honeypot_name])) {
            wp_send_json_error(['message' => __('El envío fue bloqueado por seguridad.', 'elegant-event-rsvp')], 400);
        }

        $verify = $this->verify_recaptcha($settings);
        if (is_wp_error($verify)) {
            wp_send_json_error(['message' => $verify->get_error_message()], 400);
        }

        $name = sanitize_text_field(wp_unslash($_POST['name'] ?? ''));
        $attendance_status = sanitize_key(wp_unslash($_POST['attendance_status'] ?? 'yes'));
        $phone = sanitize_text_field(wp_unslash($_POST['phone'] ?? ''));
        $invite_code = strtoupper(sanitize_text_field(wp_unslash($_POST['invite_code'] ?? '')));
        $access_token = sanitize_text_field(wp_unslash($_POST['access_token'] ?? ''));
        $posted_max = max(1, absint($_POST['max_guests'] ?? 1));

        if (! $name) {
            wp_send_json_error(['message' => __('El nombre es obligatorio.', 'elegant-event-rsvp')], 400);
        }
        if (! in_array($attendance_status, ['yes', 'no'], true)) {
            wp_send_json_error(['message' => __('La opción de asistencia no es válida.', 'elegant-event-rsvp')], 400);
        }

        $invite = null;
        $guest = null;
        $guest_id = null;
        $assigned_guests = [];
        $attendee_details = [];
        $max_guests = (int) $event['default_max_guests'];
        $distribution_mode = 'individual';
        $usage_mode = 'single';
        $existing_response = null;

        if (! empty($event['require_invite_code'])) {
            if (! $invite_code) {
                wp_send_json_error(['message' => __('Debes ingresar un código válido.', 'elegant-event-rsvp')], 400);
            }

            $invite = $this->get_invite_by_code((int) $event['id'], $invite_code);
            if (! $invite || empty($invite['is_active'])) {
                wp_send_json_error(['message' => __('El código no es válido o está inactivo.', 'elegant-event-rsvp')], 400);
            }
            if (! $this->validate_invite_access($invite, $access_token)) {
                wp_send_json_error(['message' => __('Este código necesita un enlace válido para abrirse.', 'elegant-event-rsvp')], 400);
            }

            $distribution_mode = EER_Utils::sanitize_distribution_mode($invite['distribution_mode'] ?? 'individual');
            $usage_mode = EER_Utils::sanitize_usage_mode($invite['usage_mode'] ?? 'single');
            $max_guests = (int) $invite['max_guests'];
            $show_assigned_guests = (int) ($invite['show_assigned_guests'] ?? 1);
            $assigned_guests = ('individual' === $distribution_mode && $show_assigned_guests) ? array_slice($this->get_invite_assigned_guests((int) $invite['id']), 0, max(1, (int) $max_guests)) : [];

            if ('shared' === $distribution_mode && 'single' === $usage_mode && $this->is_shared_invite_locked_on_device((int) $event['id'], $invite_code)) {
                wp_send_json_error(['message' => __('Este dispositivo ya registró una confirmación con este enlace.', 'elegant-event-rsvp')], 400);
            }

            if ('individual' === $distribution_mode) {
                $existing_response = $this->get_response_by_invite((int) $event['id'], (int) $invite['id']);
                if ($existing_response && 'single' === $usage_mode) {
                    wp_send_json_error(['message' => __('Este enlace ya fue utilizado y no admite nuevos cambios.', 'elegant-event-rsvp')], 400);
                }
                $guest = $this->get_guest_by_invite((int) $invite['id']);
                $guest_id = $guest ? (int) $guest['id'] : null;
            } else {
                $existing_response = $this->get_existing_shared_response_for_submission((int) $event['id'], $invite_code, $phone, $name);
                if ($existing_response && 'single' === $usage_mode) {
                    wp_send_json_error(['message' => __('Este teléfono o nombre ya registró una confirmación con este enlace.', 'elegant-event-rsvp')], 400);
                }
                $guest = $this->find_guest_match_for_submission((int) $event['id'], (int) $invite['id'], $name, $phone);
                $guest_id = $guest ? (int) $guest['id'] : null;
            }
        } else {
            $max_guests = $posted_max;
        }

        if (! empty($assigned_guests)) {
            $roster_result = $this->build_attendee_details_from_submission($assigned_guests, $max_guests, $attendance_status);
            if (is_wp_error($roster_result)) {
                wp_send_json_error(['message' => $roster_result->get_error_message()], 400);
            }
            $guest_count = (int) $roster_result['guest_count'];
            $attendee_details = $roster_result['attendee_details'];
            if (! empty($roster_result['first_attending_guest_id'])) {
                $guest_id = (int) $roster_result['first_attending_guest_id'];
            }
        } else {
            $guest_count = 'yes' === $attendance_status ? max(1, (isset($_POST['guest_count']) ? absint(wp_unslash($_POST['guest_count'])) : 1)) : 0;
        }

        if ('yes' === $attendance_status && $guest_count > $max_guests) {
            /* translators: %d: maximum guests allowed by the invite. */
            wp_send_json_error(['message' => sprintf(__('Tu invitación permite un máximo de %d asistentes.', 'elegant-event-rsvp'), $max_guests)], 400);
        }

        $ip = EER_Utils::get_client_ip();
        $fingerprint = EER_Utils::get_fingerprint((int) $event['id'], $invite_code, $name, $phone, $ip);
        $rate_limit_minutes = max(1, (int) ($settings['rate_limit_minutes'] ?? 30));
        $is_reusable_update = $existing_response && 'reusable' === $usage_mode;

        if (! $is_reusable_update && get_transient('eer_rl_' . $fingerprint)) {
            wp_send_json_error(['message' => __('Ya se recibió un envío reciente desde esta invitación o dispositivo. Espera un momento.', 'elegant-event-rsvp')], 429);
        }

        global $wpdb;
        $data = [
            'event_id'          => (int) $event['id'],
            'guest_id'          => $guest_id ?: null,
            'invite_id'         => ($invite && 'individual' === $distribution_mode) ? (int) $invite['id'] : null,
            'invite_code'       => $invite_code ?: null,
            'name'              => $name,
            'attendance_status' => $attendance_status,
            'guest_count'       => $guest_count,
            'attendee_details'  => ! empty($attendee_details) ? wp_json_encode($attendee_details) : null,
            'phone'             => $phone ?: null,
            'phone_hash'        => EER_Utils::normalize_phone_hash($phone),
            'ip_address'        => $ip,
            'user_agent'        => EER_Utils::get_user_agent(),
            'recaptcha_score'   => $verify['score'],
            'source_url'        => isset($_SERVER['HTTP_REFERER']) ? esc_url_raw(wp_unslash($_SERVER['HTTP_REFERER'])) : '',
            'updated_at'        => EER_Utils::now_mysql(),
        ];

        $mode = 'created';
        if ($existing_response && 'reusable' === $usage_mode) {
            $result = $wpdb->update(EER_DB::responses_table(), $data, ['id' => (int) $existing_response['id']]);
            $message = __('Tu confirmación fue actualizada correctamente.', 'elegant-event-rsvp');
            $mode = 'updated';
        } else {
            $data['created_at'] = EER_Utils::now_mysql();
            $result = $wpdb->insert(EER_DB::responses_table(), $data);
            $message = ! empty($event['success_message']) ? $event['success_message'] : __('¡Gracias! Tu confirmación fue registrada.', 'elegant-event-rsvp');
        }

        if (false === $result) {
            $db_error = isset($wpdb->last_error) ? (string) $wpdb->last_error : '';
            if (false !== stripos($db_error, 'unique_invite_response')) {
                wp_send_json_error(['message' => __('Este enlace ya fue utilizado y no admite nuevos cambios.', 'elegant-event-rsvp')], 409);
            }
            if (false !== stripos($db_error, 'unique_shared_phone')) {
                wp_send_json_error(['message' => __('Este teléfono ya registró una confirmación con este enlace.', 'elegant-event-rsvp')], 409);
            }
            wp_send_json_error(['message' => __('No fue posible guardar la respuesta.', 'elegant-event-rsvp')], 500);
        }

        set_transient('eer_rl_' . $fingerprint, 1, $rate_limit_minutes * MINUTE_IN_SECONDS);

        if (! empty($assigned_guests)) {
            $this->update_invite_guest_response_statuses($assigned_guests, $attendee_details, $attendance_status);
        } elseif ($guest_id) {
            $wpdb->update(EER_DB::guests_table(), [
                'response_status' => $attendance_status,
                'responded_at'    => EER_Utils::now_mysql(),
                'updated_at'      => EER_Utils::now_mysql(),
            ], ['id' => $guest_id]);
        }

        EER_Mailer::send_admin_notification([
            'name'              => $name,
            'attendance_status' => $attendance_status,
            'guest_count'       => $guest_count,
            'attendee_details'  => $attendee_details,
            'phone'             => $phone,
            'invite_code'       => $invite_code,
        ], $event, $invite, $mode);

        $lock_device = false;
        if ($invite && 'shared' === $distribution_mode && 'single' === $usage_mode) {
            $this->set_shared_invite_cookie((int) $event['id'], $invite_code);
            $lock_device = true;
        }

        wp_send_json_success([
            'message' => $message,
            'mode' => $mode,
            'distribution_mode' => $distribution_mode,
            'usage_mode' => $usage_mode,
            'lock_device' => $lock_device,
        ]);
    }

    public function maybe_serve_secure_pdf()
    {
        if (empty($_GET['eer_pdf'])) {
            return;
        }

        try {
            $event_slug = sanitize_title(wp_unslash($_GET['event'] ?? ''));
            $invite_code = strtoupper(sanitize_text_field(wp_unslash($_GET['invite'] ?? '')));
            $access_token = sanitize_text_field(wp_unslash($_GET['access'] ?? ''));
            $download = ! empty($_GET['download']);

            $this->log_pdf_debug('PDF request received.', [
                'event_slug' => $event_slug,
                'invite_code' => $invite_code,
                'download' => $download,
            ]);

            $event = $this->get_event_by_slug($event_slug);
            if (! $event || ! $invite_code) {
                $this->render_pdf_error(__('No se encontró la invitación solicitada.', 'elegant-event-rsvp'), 404, [
                    'event_slug' => $event_slug,
                    'invite_code' => $invite_code,
                ]);
            }

            $invite = $this->get_invite_by_code((int) $event['id'], $invite_code);
            if (! $invite || empty($invite['is_active'])) {
                $this->render_pdf_error(__('La invitación no es válida o está inactiva.', 'elegant-event-rsvp'), 404, [
                    'event_id' => (int) $event['id'],
                    'invite_code' => $invite_code,
                ]);
            }
            if (! $this->validate_invite_access($invite, $access_token)) {
                $this->render_pdf_error(__('El enlace seguro del PDF no es válido.', 'elegant-event-rsvp'), 403, [
                    'event_id' => (int) $event['id'],
                    'invite_id' => (int) $invite['id'],
                ]);
            }
            if (empty($invite['pdf_attachment_id'])) {
                $this->render_pdf_error(__('Esta invitación no tiene un PDF asociado.', 'elegant-event-rsvp'), 404, [
                    'event_id' => (int) $event['id'],
                    'invite_id' => (int) $invite['id'],
                ]);
            }

            $distribution_mode = EER_Utils::sanitize_distribution_mode($invite['distribution_mode'] ?? 'individual');
            $usage_mode = EER_Utils::sanitize_usage_mode($invite['usage_mode'] ?? 'single');
            if ('individual' === $distribution_mode && 'single' === $usage_mode && $this->get_response_by_invite((int) $event['id'], (int) $invite['id'])) {
                $this->render_pdf_error(__('Esta invitación ya fue utilizada y el PDF ya no está disponible desde este enlace.', 'elegant-event-rsvp'), 403, [
                    'event_id' => (int) $event['id'],
                    'invite_id' => (int) $invite['id'],
                ]);
            }

            $attachment_id = (int) $invite['pdf_attachment_id'];
            $file_path = get_attached_file($attachment_id);
            if (! $file_path || ! file_exists($file_path)) {
                $this->render_pdf_error(__('No se encontró el archivo PDF asociado.', 'elegant-event-rsvp'), 404, [
                    'attachment_id' => $attachment_id,
                    'file_path' => $file_path,
                ]);
            }

            $target_url = EER_Utils::get_confirm_url($event, $invite);
            $served_file = $this->get_clickable_pdf_file($file_path, $target_url, (int) $invite['id']);

            $content = $this->read_local_file($served_file);
            if (null === $content) {
                $this->render_pdf_error(__('No fue posible leer el PDF solicitado.', 'elegant-event-rsvp'), 500, [
                    'attachment_id' => $attachment_id,
                    'served_file' => $served_file,
                ]);
            }

            while (ob_get_level() > 0) {
                ob_end_clean();
            }

            nocache_headers();
            $download_filename = basename((string) $file_path);
            $pdf_mode = ($served_file !== $file_path) ? 'stamped-cache' : 'original-fallback';

            header('Content-Type: application/pdf');
            header('Content-Disposition: ' . ($download ? 'attachment' : 'inline') . '; filename="' . $download_filename . '"');
            header('Content-Length: ' . (string) strlen($content));
            header('X-EER-PDF-Mode: ' . $pdf_mode);
            echo $content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Binary PDF output.
            exit;
        } catch (Throwable $e) {
            $this->render_pdf_error(__('No fue posible procesar el PDF solicitado.', 'elegant-event-rsvp'), 500, [
                'exception' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);
        }
    }

    protected function render_pdf_error($message, $status = 400, $context = [])
    {
        $this->log_pdf_debug('PDF request failed: ' . $message, $context, 'error');

        $output_message = $message;
        if ($this->is_pdf_debug_enabled() && ! empty($context)) {
            $debug_lines = [];
            foreach ($context as $key => $value) {
                if (is_scalar($value) || null === $value) {
                    $debug_lines[] = sanitize_text_field((string) $key) . ': ' . sanitize_text_field((string) $value);
                }
            }
            if ($debug_lines) {
                $output_message .= "

[Debug]
" . implode("
", $debug_lines);
            }
        }

        status_header((int) $status);
        wp_die(esc_html($output_message), esc_html__('PDF no disponible', 'elegant-event-rsvp'), ['response' => (int) $status]);
    }

    protected function verify_recaptcha($settings)
    {
        $secret = trim((string) ($settings['recaptcha_secret_key'] ?? ''));
        if (! $secret) {
            return ['score' => null];
        }

        $token = sanitize_text_field(wp_unslash($_POST['recaptcha_token'] ?? ''));
        if (! $token) {
            return new WP_Error('recaptcha_missing', __('No se pudo validar la protección anti-spam.', 'elegant-event-rsvp'));
        }

        $response = wp_remote_post('https://www.google.com/recaptcha/api/siteverify', [
            'timeout' => 15,
            'body'    => [
                'secret'   => $secret,
                'response' => $token,
                'remoteip' => EER_Utils::get_client_ip(),
            ],
        ]);

        if (is_wp_error($response)) {
            return new WP_Error('recaptcha_error', __('No se pudo validar reCAPTCHA en este momento.', 'elegant-event-rsvp'));
        }

        $body = json_decode(wp_remote_retrieve_body($response), true);
        if (empty($body['success'])) {
            return new WP_Error('recaptcha_failed', __('La validación anti-spam no fue aprobada.', 'elegant-event-rsvp'));
        }

        if (! empty($body['action']) && 'eer_submit_rsvp' !== $body['action']) {
            return new WP_Error('recaptcha_invalid_action', __('La validación anti-spam no coincide con esta acción.', 'elegant-event-rsvp'));
        }

        if (! empty($body['hostname'])) {
            $host = wp_parse_url(home_url('/'), PHP_URL_HOST);
            if ($host && 0 !== strcasecmp((string) $body['hostname'], (string) $host)) {
                return new WP_Error('recaptcha_invalid_host', __('La validación anti-spam no coincide con este dominio.', 'elegant-event-rsvp'));
            }
        }

        $score = isset($body['score']) ? (float) $body['score'] : 0.0;
        $threshold = isset($settings['recaptcha_score_threshold']) ? (float) $settings['recaptcha_score_threshold'] : 0.5;
        if ($score < $threshold) {
            return new WP_Error('recaptcha_low_score', __('El envío fue bloqueado por validación de seguridad.', 'elegant-event-rsvp'));
        }

        return ['score' => $score];
    }

    protected function validate_invite_access($invite, $access_token)
    {
        $style = EER_Utils::get_invite_link_style($invite, 'secure');
        $expected = trim((string) ($invite['access_token'] ?? ''));

        if ('short' === $style) {
            return true;
        }

        if (! $expected) {
            return true;
        }

        $access_token = (string) $access_token;
        if ('' === $access_token) {
            return false;
        }

        return hash_equals($expected, $access_token);
    }

    protected function get_event_by_slug($slug)
    {
        global $wpdb;
        if (! $slug) {
            return null;
        }
        return $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE slug = %s LIMIT 1', EER_DB::events_table(), $slug), ARRAY_A);
    }

    protected function get_event($id)
    {
        global $wpdb;
        return $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE id = %d LIMIT 1', EER_DB::events_table(), $id), ARRAY_A);
    }

    protected function get_invite_by_code($event_id, $code)
    {
        global $wpdb;
        return $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE event_id = %d AND code = %s LIMIT 1', EER_DB::invites_table(), $event_id, $code), ARRAY_A);
    }

    protected function get_invite_assigned_guests($invite_id)
    {
        global $wpdb;
        $invite_id = (int) $invite_id;
        if (! $invite_id) {
            return [];
        }

        return $wpdb->get_results(
            $wpdb->prepare(
                'SELECT * FROM %i WHERE invite_id = %d ORDER BY CASE WHEN slot_index IS NULL THEN 999 ELSE slot_index END ASC, id ASC',
                EER_DB::guests_table(),
                $invite_id
            ),
            ARRAY_A
        );
    }

    protected function decode_attendee_details($attendee_details)
    {
        if (empty($attendee_details)) {
            return [];
        }
        $decoded = json_decode((string) $attendee_details, true);
        return is_array($decoded) ? $decoded : [];
    }

    protected function extract_selected_guest_ids($attendee_details)
    {
        $ids = [];
        foreach ((array) $attendee_details as $item) {
            if (! empty($item['attending']) && ! empty($item['guest_id'])) {
                $ids[] = (int) $item['guest_id'];
            }
        }
        return array_values(array_unique($ids));
    }

    protected function extract_selected_unnamed_count($attendee_details)
    {
        $count = 0;
        foreach ((array) $attendee_details as $item) {
            if (! empty($item['attending']) && (($item['type'] ?? '') === 'unnamed')) {
                $count++;
            }
        }
        return $count;
    }


    protected function extract_assigned_names_by_guest_id($attendee_details)
    {
        $names = [];
        foreach ((array) $attendee_details as $item) {
            $guest_id = ! empty($item['guest_id']) ? (int) $item['guest_id'] : 0;
            $name = trim((string) ($item['name'] ?? ''));
            if ($guest_id && $name) {
                $names[$guest_id] = $name;
            }
        }
        return $names;
    }

    protected function extract_unnamed_names($attendee_details)
    {
        $names = [];
        foreach ((array) $attendee_details as $item) {
            if (($item['type'] ?? '') !== 'unnamed') {
                continue;
            }
            $slot = ! empty($item['slot_index']) ? (int) $item['slot_index'] : (count($names) + 1);
            $name = trim((string) ($item['name'] ?? ''));
            if ($slot && $name && false === stripos($name, 'Acompañante sin nombre')) {
                $names[$slot] = $name;
            }
        }
        return $names;
    }

    protected function build_attendee_details_from_submission($assigned_guests, $max_guests, $attendance_status)
    {
        $max_guests = max(1, (int) $max_guests);
        $assigned_guests = array_values((array) $assigned_guests);
        $posted_guest_ids = isset($_POST['attending_guest_ids']) ? array_map('absint', (array) wp_unslash($_POST['attending_guest_ids'])) : [];
        $posted_guest_ids = array_values(array_unique(array_filter($posted_guest_ids)));
        $posted_unnamed_slots = isset($_POST['unnamed_guest_slots']) ? array_map('absint', (array) wp_unslash($_POST['unnamed_guest_slots'])) : [];
        $posted_unnamed_slots = array_values(array_unique(array_filter($posted_unnamed_slots)));

        $posted_assigned_names = [];
        if (isset($_POST['assigned_guest_names']) && is_array($_POST['assigned_guest_names'])) {
            foreach ((array) wp_unslash($_POST['assigned_guest_names']) as $guest_id => $guest_name) {
                $posted_assigned_names[absint($guest_id)] = sanitize_text_field($guest_name);
            }
        }

        $posted_unnamed_names = [];
        if (isset($_POST['unnamed_guest_names']) && is_array($_POST['unnamed_guest_names'])) {
            foreach ((array) wp_unslash($_POST['unnamed_guest_names']) as $slot_index => $guest_name) {
                $posted_unnamed_names[absint($slot_index)] = sanitize_text_field($guest_name);
            }
        }

        $guest_count = 0;
        $first_attending_guest_id = 0;
        $details = [];
        $valid_guest_ids = [];

        foreach ($assigned_guests as $guest) {
            $guest_id = (int) ($guest['id'] ?? 0);
            if (! $guest_id) {
                continue;
            }
            $valid_guest_ids[] = $guest_id;
            $attending = 'yes' === $attendance_status && in_array($guest_id, $posted_guest_ids, true);
            if ($attending) {
                $guest_count++;
                if (! $first_attending_guest_id) {
                    $first_attending_guest_id = $guest_id;
                }
            }

            $stored_name = trim((string) ($guest['name'] ?? ''));
            $entered_name = '' === $stored_name ? trim((string) ($posted_assigned_names[$guest_id] ?? '')) : '';
            $name = $stored_name ?: ($entered_name ?: sprintf(__('Acompañante sin nombre %d', 'elegant-event-rsvp'), (int) ($guest['slot_index'] ?? 1)));

            $details[] = [
                'type'             => 'assigned',
                'guest_id'         => $guest_id,
                'name'             => $name,
                'name_was_entered' => $entered_name ? 1 : 0,
                'attending'        => $attending ? 1 : 0,
            ];
        }

        $named_capacity = count($valid_guest_ids);
        $unnamed_capacity = max(0, $max_guests - $named_capacity);
        for ($i = 1; $i <= $unnamed_capacity; $i++) {
            $attending = 'yes' === $attendance_status && in_array($i, $posted_unnamed_slots, true);
            if ($attending) {
                $guest_count++;
            }
            $entered_name = trim((string) ($posted_unnamed_names[$i] ?? ''));
            $details[] = [
                'type'             => 'unnamed',
                'slot_index'       => $i,
                'name'             => $entered_name ?: sprintf(__('Acompañante sin nombre %d', 'elegant-event-rsvp'), $i),
                'name_was_entered' => $entered_name ? 1 : 0,
                'attending'        => $attending ? 1 : 0,
            ];
        }

        if ('yes' === $attendance_status && $guest_count <= 0) {
            return new WP_Error('eer_no_attendee_selected', __('Selecciona al menos una persona que sí asistirá, o marca “No” en asistencia.', 'elegant-event-rsvp'));
        }

        if ($guest_count > $max_guests) {
            return new WP_Error('eer_too_many_attendees', sprintf(__('Tu invitación permite un máximo de %d asistentes.', 'elegant-event-rsvp'), $max_guests));
        }

        return [
            'guest_count'              => $guest_count,
            'attendee_details'         => $details,
            'first_attending_guest_id' => $first_attending_guest_id,
        ];
    }

    protected function update_invite_guest_response_statuses($assigned_guests, $attendee_details, $attendance_status)
    {
        global $wpdb;
        $selected_ids = [];
        $entered_names_by_id = [];
        foreach ((array) $attendee_details as $item) {
            if (! empty($item['attending']) && ! empty($item['guest_id'])) {
                $selected_ids[] = (int) $item['guest_id'];
            }
            if (! empty($item['guest_id']) && ! empty($item['name_was_entered'])) {
                $entered_names_by_id[(int) $item['guest_id']] = sanitize_text_field($item['name'] ?? '');
            }
        }
        $selected_ids = array_values(array_unique($selected_ids));

        foreach ((array) $assigned_guests as $guest) {
            $guest_id = (int) ($guest['id'] ?? 0);
            if (! $guest_id) {
                continue;
            }
            $status = ('yes' === $attendance_status && in_array($guest_id, $selected_ids, true)) ? 'yes' : 'no';
            $data = [
                'response_status' => $status,
                'responded_at'    => EER_Utils::now_mysql(),
                'updated_at'      => EER_Utils::now_mysql(),
            ];
            if (empty($guest['name']) && ! empty($entered_names_by_id[$guest_id])) {
                $data['name'] = $entered_names_by_id[$guest_id];
            }
            $wpdb->update(EER_DB::guests_table(), $data, ['id' => $guest_id]);
        }
    }

    protected function get_guest_by_invite($invite_id)
    {
        global $wpdb;
        if (! $invite_id) {
            return null;
        }
        return $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE invite_id = %d ORDER BY id ASC LIMIT 1', EER_DB::guests_table(), $invite_id), ARRAY_A);
    }

    protected function get_response_by_invite($event_id, $invite_id)
    {
        global $wpdb;
        if (! $invite_id) {
            return null;
        }
        return $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE event_id = %d AND invite_id = %d ORDER BY id DESC LIMIT 1', EER_DB::responses_table(), $event_id, $invite_id), ARRAY_A);
    }

    protected function get_existing_shared_response_for_submission($event_id, $invite_code, $phone, $name = '')
    {
        global $wpdb;
        $normalized_phone = EER_Utils::normalize_phone($phone);
        $normalized_name = strtolower(trim((string) $name));

        $rows = $wpdb->get_results($wpdb->prepare(
            'SELECT * FROM %i WHERE event_id = %d AND invite_code = %s ORDER BY id DESC',
            EER_DB::responses_table(),
            $event_id,
            $invite_code
        ), ARRAY_A);

        if ($normalized_phone) {
            foreach ($rows as $row) {
                if (EER_Utils::normalize_phone($row['phone'] ?? '') === $normalized_phone) {
                    return $row;
                }
            }
        }

        if ($normalized_name) {
            foreach ($rows as $row) {
                if (strtolower(trim((string) ($row['name'] ?? ''))) === $normalized_name) {
                    return $row;
                }
            }
        }

        return null;
    }

    protected function find_guest_match_for_submission($event_id, $invite_id, $name, $phone)
    {
        global $wpdb;
        $phone_digits = EER_Utils::normalize_phone($phone);

        if ($invite_id) {
            $guests = $wpdb->get_results($wpdb->prepare('SELECT * FROM %i WHERE event_id = %d AND invite_id = %d', EER_DB::guests_table(), $event_id, $invite_id), ARRAY_A);
            foreach ($guests as $guest) {
                if ($phone_digits && EER_Utils::normalize_phone($guest['phone'] ?? '') === $phone_digits) {
                    return $guest;
                }
                if (0 === strcasecmp((string) $guest['name'], (string) $name)) {
                    return $guest;
                }
            }
        }

        return $wpdb->get_row($wpdb->prepare(
            'SELECT * FROM %i WHERE event_id = %d AND LOWER(name) = LOWER(%s) ORDER BY id DESC LIMIT 1',
            EER_DB::guests_table(),
            $event_id,
            $name
        ), ARRAY_A);
    }

    protected function get_shared_invite_cookie_name($event_id, $invite_code)
    {
        return 'eer_shared_' . md5((string) $event_id . '|' . strtoupper((string) $invite_code));
    }

    protected function is_shared_invite_locked_on_device($event_id, $invite_code)
    {
        $cookie_name = $this->get_shared_invite_cookie_name($event_id, $invite_code);
        return ! empty($_COOKIE[$cookie_name]);
    }

    protected function set_shared_invite_cookie($event_id, $invite_code)
    {
        $cookie_name = $this->get_shared_invite_cookie_name($event_id, $invite_code);
        $expires = time() + YEAR_IN_SECONDS;
        $path = defined('COOKIEPATH') && COOKIEPATH ? COOKIEPATH : '/';
        $domain = defined('COOKIE_DOMAIN') ? COOKIE_DOMAIN : '';
        if (! headers_sent()) {
            setcookie($cookie_name, '1', $expires, $path, $domain, is_ssl(), true);
        }
        $_COOKIE[$cookie_name] = '1';
    }

    protected function get_clickable_pdf_file($file_path, $target_url, $invite_id)
    {
        $file_path = (string) $file_path;
        $target_url = esc_url_raw((string) $target_url);

        if (! $file_path || ! file_exists($file_path) || ! $target_url) {
            $this->log_pdf_debug('Skipping clickable PDF generation due to missing source file or target URL.', [
                'invite_id' => (int) $invite_id,
                'file_path' => $file_path,
                'target_url' => $target_url,
            ], 'warning');
            return $file_path;
        }

        $upload_dir = wp_upload_dir();
        if (empty($upload_dir['basedir'])) {
            $this->log_pdf_debug('Uploads basedir is not available; serving original PDF.', [
                'invite_id' => (int) $invite_id,
                'file_path' => $file_path,
            ], 'warning');
            return $file_path;
        }

        $cache_dir = trailingslashit($upload_dir['basedir']) . 'eer-pdf-cache/';
        if (! wp_mkdir_p($cache_dir) || ! is_dir($cache_dir) || ! is_writable($cache_dir)) {
            $this->log_pdf_debug('PDF cache directory is not writable; serving original PDF.', [
                'invite_id' => (int) $invite_id,
                'cache_dir' => $cache_dir,
            ], 'warning');
            return $file_path;
        }

        $hash = md5($file_path . '|' . (string) @filemtime($file_path) . '|' . $target_url . '|' . (int) $invite_id . '|php-stamp-v1');
        $output_file = $cache_dir . 'invite-' . $hash . '.pdf';

        if (file_exists($output_file) && filesize($output_file) > 0) {
            return $output_file;
        }

        $source_pdf = $this->read_local_file($file_path);
        if (null === $source_pdf) {
            $this->log_pdf_debug('Could not read source PDF for clickable generation; serving original.', [
                'invite_id' => (int) $invite_id,
                'file_path' => $file_path,
            ], 'error');
            return $file_path;
        }

        $built = $this->build_clickable_pdf_contents($source_pdf, $target_url);
        if (empty($built['pdf']) || ! is_string($built['pdf'])) {
            $this->log_pdf_debug('Could not build clickable PDF; serving original.', [
                'invite_id' => (int) $invite_id,
                'file_path' => $file_path,
                'reason' => $built['reason'] ?? 'unknown',
            ], 'warning');
            return $file_path;
        }

        $written = file_put_contents($output_file, $built['pdf'], LOCK_EX); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Local cache file generation for PDF compatibility.
        if (false === $written || ! file_exists($output_file) || filesize($output_file) <= 0) {
            if (file_exists($output_file) && filesize($output_file) <= 0) {
                wp_delete_file($output_file);
            }
            $this->log_pdf_debug('Failed to write clickable PDF cache file; serving original.', [
                'invite_id' => (int) $invite_id,
                'output_file' => $output_file,
                'reason' => $built['reason'] ?? 'unknown',
            ], 'error');
            return $file_path;
        }

        $this->log_pdf_debug('Clickable PDF generated successfully.', [
            'invite_id' => (int) $invite_id,
            'mode' => $built['mode'] ?? 'incremental-update',
            'pages' => $built['pages'] ?? 0,
            'output_file' => $output_file,
        ]);

        return $output_file;
    }

    protected function build_clickable_pdf_contents($pdf_contents, $target_url)
    {
        if (! is_string($pdf_contents) || '' === $pdf_contents) {
            return [
                'pdf' => null,
                'reason' => 'empty_source_pdf',
            ];
        }

        if (false === strpos(substr($pdf_contents, 0, 1024), '%PDF-')) {
            return [
                'pdf' => null,
                'reason' => 'invalid_pdf_header',
            ];
        }

        if (preg_match('/\/Encrypt\b/', $pdf_contents)) {
            return [
                'pdf' => null,
                'reason' => 'encrypted_pdf_not_supported',
            ];
        }

        $startxref = $this->extract_last_startxref_offset($pdf_contents);
        if (null === $startxref) {
            return [
                'pdf' => null,
                'reason' => 'missing_startxref',
            ];
        }

        $objects = $this->extract_pdf_objects($pdf_contents);
        if (empty($objects)) {
            return [
                'pdf' => null,
                'reason' => 'no_objects_detected',
            ];
        }

        $root_ref = $this->extract_pdf_root_reference($pdf_contents, $objects);
        if (empty($root_ref['num'])) {
            return [
                'pdf' => null,
                'reason' => 'missing_root_reference',
            ];
        }

        $escaped_url = $this->pdf_escape_literal_string($target_url);
        $max_object_number = max(array_keys($objects));
        $size = $this->extract_pdf_size($pdf_contents);
        if ($size && $size - 1 > $max_object_number) {
            $max_object_number = $size - 1;
        }

        $updates = [];
        $page_count = 0;

        foreach ($objects as $object_number => $object) {
            $content = $object['content'];
            if (! $this->is_pdf_page_object($content)) {
                continue;
            }

            $page_count++;
            $annotation_rect = $this->extract_pdf_page_rect($content);
            $annotation_ref = ++$max_object_number;
            $annotation_object = $this->build_pdf_link_annotation_object($annotation_rect, $escaped_url);
            $updated_page_content = $content;
            $annots_array_content = null;
            $annots_array_ref = null;

            if (preg_match('/\/Annots\s*\[(.*?)\]/s', $updated_page_content, $match)) {
                $existing_entries = trim((string) $match[1]);
                $replacement_entries = trim($existing_entries . ' ' . $annotation_ref . ' 0 R');
                $updated_page_content = preg_replace('/\/Annots\s*\[(.*?)\]/s', '/Annots [' . $replacement_entries . ']', $updated_page_content, 1);
            } elseif (preg_match('/\/Annots\s+(\d+)\s+(\d+)\s+R/', $updated_page_content, $match)) {
                $existing_annots_ref = (int) $match[1];
                if (isset($objects[$existing_annots_ref])) {
                    $existing_annots_content = trim((string) $objects[$existing_annots_ref]['content']);
                    if ($this->is_pdf_array_object($existing_annots_content)) {
                        $annots_array_ref = ++$max_object_number;
                        $annots_array_content = $this->append_pdf_annotation_reference_to_array($existing_annots_content, $annotation_ref);
                        $updated_page_content = preg_replace('/\/Annots\s+\d+\s+\d+\s+R/', '/Annots ' . $annots_array_ref . ' 0 R', $updated_page_content, 1);
                    } else {
                        $updated_page_content = $this->inject_pdf_dictionary_entry($updated_page_content, '/Annots [' . $annotation_ref . ' 0 R]');
                    }
                } else {
                    $updated_page_content = $this->inject_pdf_dictionary_entry($updated_page_content, '/Annots [' . $annotation_ref . ' 0 R]');
                }
            } else {
                $updated_page_content = $this->inject_pdf_dictionary_entry($updated_page_content, '/Annots [' . $annotation_ref . ' 0 R]');
            }

            if (false === strpos($updated_page_content, '/AA')) {
                $updated_page_content = $this->inject_pdf_dictionary_entry($updated_page_content, '/AA << /O << /S /URI /URI (' . $escaped_url . ') >> >>');
            }

            if (! is_string($updated_page_content) || '' === $updated_page_content) {
                continue;
            }

            $updates[$annotation_ref] = [
                'gen' => 0,
                'content' => $annotation_object,
            ];

            if ($annots_array_ref && is_string($annots_array_content) && '' !== $annots_array_content) {
                $updates[$annots_array_ref] = [
                    'gen' => 0,
                    'content' => $annots_array_content,
                ];
            }

            $updates[$object_number] = [
                'gen' => (int) $object['gen'],
                'content' => $updated_page_content,
            ];
        }

        if (isset($objects[$root_ref['num']])) {
            $root_content = $objects[$root_ref['num']]['content'];
            if (false === strpos($root_content, '/OpenAction')) {
                $updates[$root_ref['num']] = [
                    'gen' => (int) $root_ref['gen'],
                    'content' => $this->inject_pdf_dictionary_entry($root_content, '/OpenAction << /S /URI /URI (' . $escaped_url . ') >>'),
                ];
            }
        }

        if (empty($updates)) {
            return [
                'pdf' => null,
                'reason' => 'no_supported_pages_or_catalog',
            ];
        }

        $incremental_pdf = $this->append_pdf_incremental_update($pdf_contents, $updates, $root_ref, $startxref, $this->extract_pdf_size($pdf_contents));
        if (! $incremental_pdf) {
            return [
                'pdf' => null,
                'reason' => 'incremental_update_failed',
            ];
        }

        return [
            'pdf' => $incremental_pdf,
            'mode' => 'incremental-update',
            'pages' => $page_count,
        ];
    }

    protected function append_pdf_incremental_update($pdf_contents, array $updates, array $root_ref, $previous_startxref, $original_size = null)
    {
        if (empty($updates) || empty($root_ref['num'])) {
            return null;
        }

        ksort($updates, SORT_NUMERIC);

        $result = $pdf_contents;
        if (! preg_match('/(?:
|
|
)$/', $result)) {
            $result .= "
";
        }

        $xref_entries = [];
        $max_object_number = 0;

        foreach ($updates as $object_number => $data) {
            $object_number = (int) $object_number;
            $generation = isset($data['gen']) ? (int) $data['gen'] : 0;
            $content = isset($data['content']) ? (string) $data['content'] : '';
            $xref_entries[$object_number] = [
                'offset' => strlen($result),
                'gen' => $generation,
            ];

            $result .= $object_number . ' ' . $generation . " obj
";
            $result .= $content;
            if (! preg_match('/(?:
|
|
)$/', $content)) {
                $result .= "
";
            }
            $result .= "endobj
";

            if ($object_number > $max_object_number) {
                $max_object_number = $object_number;
            }
        }

        $xref_offset = strlen($result);
        $result .= "xref
";

        $object_numbers = array_keys($xref_entries);
        sort($object_numbers, SORT_NUMERIC);
        $groups = [];
        $group_start = null;
        $group_entries = [];
        $previous_object_number = null;

        foreach ($object_numbers as $object_number) {
            if (null === $group_start) {
                $group_start = $object_number;
                $group_entries = [$object_number];
            } elseif ($object_number === $previous_object_number + 1) {
                $group_entries[] = $object_number;
            } else {
                $groups[] = [$group_start, $group_entries];
                $group_start = $object_number;
                $group_entries = [$object_number];
            }
            $previous_object_number = $object_number;
        }

        if (null !== $group_start) {
            $groups[] = [$group_start, $group_entries];
        }

        foreach ($groups as $group) {
            [$group_start, $group_entries] = $group;
            $result .= $group_start . ' ' . count($group_entries) . "
";
            foreach ($group_entries as $object_number) {
                $entry = $xref_entries[$object_number];
                $result .= sprintf("%010d %05d n 
", (int) $entry['offset'], (int) $entry['gen']);
            }
        }

        $size = max((int) $max_object_number + 1, (int) $original_size, (int) ($root_ref['num'] + 1));
        $result .= "trailer
<<
";
        $result .= '/Size ' . $size . "
";
        $result .= '/Root ' . (int) $root_ref['num'] . ' ' . (int) $root_ref['gen'] . " R
";
        $result .= '/Prev ' . (int) $previous_startxref . "
";

        $id_literal = $this->extract_pdf_id_literal($pdf_contents);
        if ($id_literal) {
            $result .= '/ID ' . $id_literal . "
";
        }

        $result .= ">>
startxref
" . $xref_offset . "
%%EOF
";

        return $result;
    }

    protected function extract_pdf_objects($pdf_contents)
    {
        $objects = [];
        if (! preg_match_all('/(?<!\d)(\d+)\s+(\d+)\s+obj\b(.*?)\bendobj\b/s', $pdf_contents, $matches, PREG_SET_ORDER)) {
            return $objects;
        }

        foreach ($matches as $match) {
            $object_number = (int) $match[1];
            $objects[$object_number] = [
                'gen' => (int) $match[2],
                'content' => trim((string) $match[3]),
            ];
        }

        return $objects;
    }

    protected function extract_last_startxref_offset($pdf_contents)
    {
        if (! preg_match_all('/startxref\s+(\d+)\s+%%EOF/s', $pdf_contents, $matches) || empty($matches[1])) {
            return null;
        }

        return (int) end($matches[1]);
    }

    protected function extract_pdf_root_reference($pdf_contents, array $objects)
    {
        if (preg_match_all('/\/Root\s+(\d+)\s+(\d+)\s+R/s', $pdf_contents, $matches) && ! empty($matches[1])) {
            return [
                'num' => (int) end($matches[1]),
                'gen' => (int) end($matches[2]),
            ];
        }

        foreach ($objects as $object_number => $object) {
            if (preg_match('/\/Type\s*\/Catalog\b/', $object['content'])) {
                return [
                    'num' => (int) $object_number,
                    'gen' => (int) $object['gen'],
                ];
            }
        }

        return [
            'num' => 0,
            'gen' => 0,
        ];
    }

    protected function extract_pdf_size($pdf_contents)
    {
        if (! preg_match_all('/\/Size\s+(\d+)/s', $pdf_contents, $matches) || empty($matches[1])) {
            return null;
        }

        return (int) end($matches[1]);
    }

    protected function extract_pdf_id_literal($pdf_contents)
    {
        if (! preg_match_all('/\/ID\s*(\[[^\]]+\])/s', $pdf_contents, $matches) || empty($matches[1])) {
            return '';
        }

        return trim((string) end($matches[1]));
    }

    protected function is_pdf_page_object($content)
    {
        return (bool) preg_match('/\/Type\s*\/Page\b/', $content) && ! preg_match('/\/Type\s*\/Pages\b/', $content);
    }

    protected function is_pdf_array_object($content)
    {
        $content = trim((string) $content);
        return '' !== $content && '[' === $content[0] && ']' === substr($content, -1);
    }

    protected function extract_pdf_page_rect($page_content)
    {
        if (preg_match('/\/(?:MediaBox|CropBox)\s*\[\s*(-?(?:\d+(?:\.\d+)?|\.\d+))\s+(-?(?:\d+(?:\.\d+)?|\.\d+))\s+(-?(?:\d+(?:\.\d+)?|\.\d+))\s+(-?(?:\d+(?:\.\d+)?|\.\d+))\s*\]/', $page_content, $match)) {
            return [
                (float) $match[1],
                (float) $match[2],
                (float) $match[3],
                (float) $match[4],
            ];
        }

        return [0.0, 0.0, 612.0, 792.0];
    }

    protected function build_pdf_link_annotation_object(array $rect, $escaped_url)
    {
        return '<< /Type /Annot /Subtype /Link /Rect ['
            . $this->format_pdf_number($rect[0]) . ' '
            . $this->format_pdf_number($rect[1]) . ' '
            . $this->format_pdf_number($rect[2]) . ' '
            . $this->format_pdf_number($rect[3])
            . '] /Border [0 0 0] /H /I /A << /S /URI /URI (' . $escaped_url . ') >> >>';
    }

    protected function append_pdf_annotation_reference_to_array($array_content, $annotation_ref)
    {
        $trimmed = trim((string) $array_content);
        $trimmed = rtrim($trimmed);
        if (']' === substr($trimmed, -1)) {
            $trimmed = rtrim(substr($trimmed, 0, -1));
        }

        return rtrim($trimmed) . ' ' . (int) $annotation_ref . ' 0 R ]';
    }

    protected function inject_pdf_dictionary_entry($dictionary_content, $entry)
    {
        $dictionary_content = trim((string) $dictionary_content);
        $position = strrpos($dictionary_content, '>>');
        if (false === $position) {
            return $dictionary_content;
        }

        return rtrim(substr($dictionary_content, 0, $position)) . ' ' . trim((string) $entry) . "\n" . substr($dictionary_content, $position);
    }

    protected function pdf_escape_literal_string($value)
    {
        $value = str_replace('\\', '\\\\', (string) $value);
        $value = str_replace(['(', ')'], ['\\(', '\\)'], $value);
        $value = str_replace(["\r", "\n"], '', $value);

        return $value;
    }

    protected function format_pdf_number($number)
    {
        $formatted = number_format((float) $number, 3, '.', '');
        $formatted = rtrim(rtrim($formatted, '0'), '.');

        return '' === $formatted ? '0' : $formatted;
    }

    protected function is_pdf_debug_enabled()
    {
        if (! empty($_GET['eer_debug']) && current_user_can('manage_options')) {
            return true;
        }

        return defined('WP_DEBUG') && WP_DEBUG;
    }

    protected function log_pdf_debug($message, $context = [], $level = 'info')
    {
        if (! $this->is_pdf_debug_enabled()) {
            return;
        }

        $context_string = '';
        if (! empty($context)) {
            $encoded = wp_json_encode($context);
            if ($encoded) {
                $context_string = ' ' . $encoded;
            }
        }

        error_log('[Elegant Event RSVP][' . strtoupper((string) $level) . '][PDF] ' . $message . $context_string);
    }

    public function cleanup_pdf_cache()
    {
        $upload_dir = wp_upload_dir();
        if (empty($upload_dir['basedir'])) {
            return;
        }

        $cache_dir = trailingslashit($upload_dir['basedir']) . 'eer-pdf-cache/';
        if (! is_dir($cache_dir)) {
            return;
        }

        foreach ((array) glob($cache_dir . '*.pdf') as $file) {
            if (is_file($file) && @filemtime($file) < (time() - WEEK_IN_SECONDS)) {
                wp_delete_file($file);
            }
        }
    }


    protected function read_local_file($file_path)
    {
        if (! $file_path || ! is_string($file_path)) {
            return null;
        }

        if (is_readable($file_path)) {
            $contents = file_get_contents($file_path); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local PDF streaming for maximum hosting compatibility.
            return false === $contents ? null : $contents;
        }

        global $wp_filesystem;
        require_once ABSPATH . 'wp-admin/includes/file.php';
        if (WP_Filesystem() && $wp_filesystem && $wp_filesystem->exists($file_path)) {
            $contents = $wp_filesystem->get_contents($file_path);
            return false === $contents ? null : $contents;
        }

        return null;
    }
}

