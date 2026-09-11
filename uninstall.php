<?php
// Exit if accessed directly.
if (!defined('ABSPATH')) {
    exit;
}

// If uninstall not called from WordPress, then exit
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

// Drop tables
global $wpdb;
$wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}fc_sms_history");

// Delete options
delete_option('fluentsms_installed');
delete_option('fluentsms_settings'); 