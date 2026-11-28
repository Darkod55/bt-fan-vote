<?php

/**
 * Uninstall.
 *
 * Tables are kept unless an administrator saved "Drop the voter, vote, and
 * artist tables when this plugin is deleted" on the Fan vote screen.
 * Delete that setting only after the tables are dropped, so a reinstall can
 * see a clean database when the box was ticked, and can resume the campaign
 * when it was not.
 *
 * @package BlackTartan\FanVote
 */

declare(strict_types=1);

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

$settings = get_option('bt_fan_vote_settings', []);
$drop = is_array($settings) && !empty($settings['drop_tables_on_uninstall']);
if (!$drop) {
    return;
}

global $wpdb;

foreach (['bt_fan_voters', 'bt_fan_votes', 'bt_fan_artists'] as $suffix) {
    $table = $wpdb->prefix . $suffix;
    $wpdb->query("DROP TABLE IF EXISTS `{$table}`");
}

delete_option('bt_fan_vote_db_version');
delete_option('bt_fan_vote_settings');

foreach (['Aberdeen', 'Dundee', 'Edinburgh', 'Glasgow', 'Inverness', 'Perth'] as $city) {
    delete_transient('bt_fv_lb_' . md5($city));
}

$transient = $wpdb->esc_like('_transient_bt_fv_') . '%';
$timeout = $wpdb->esc_like('_transient_timeout_bt_fv_') . '%';
$wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $transient));
$wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $timeout));
