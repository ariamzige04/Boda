<?php

if (! defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

$settings = (array) get_option('eer_settings', []);
if (empty($settings['delete_data_on_uninstall'])) {
    return;
}

global $wpdb;
$tables = [
    $wpdb->prefix . 'eer_responses',
    $wpdb->prefix . 'eer_guests',
    $wpdb->prefix . 'eer_invites',
    $wpdb->prefix . 'eer_events',
];

foreach ($tables as $table) {
    $wpdb->query($wpdb->prepare('DROP TABLE IF EXISTS %i', $table));
}

delete_option('eer_settings');
delete_option('eer_db_version');
wp_clear_scheduled_hook('eer_cleanup_pdf_cache');

$users = get_users([
    'role'   => 'eer_event_manager',
    'fields' => ['ID'],
]);
foreach ($users as $user) {
    delete_user_meta((int) $user->ID, 'eer_assigned_event_ids');
}
