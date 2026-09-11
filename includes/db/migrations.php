<?php

defined('ABSPATH') || exit;

/**
 * Create required database tables
 */
function fluentsms_create_tables() {
    global $wpdb;

    $charset_collate = $wpdb->get_charset_collate();

    $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}fc_sms_history (
        id bigint(20) NOT NULL AUTO_INCREMENT,
        contact_id bigint(20) NOT NULL,
        provider varchar(50) NOT NULL,
        pattern_id varchar(255) NOT NULL,
        phone_number varchar(20) NOT NULL,
        variables text,
        status varchar(20) NOT NULL,
        error_message text,
        created_at timestamp DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY  (id),
        KEY contact_id (contact_id)
    ) $charset_collate;";

    require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
    dbDelta($sql);

    // Verify if table exists
    $table_name = $wpdb->prefix . 'fc_sms_history';
    if ($wpdb->get_var("SHOW TABLES LIKE '$table_name'") != $table_name) {
        error_log('FluentSMS: Failed to create table: ' . $table_name);
        error_log('FluentSMS: MySQL Error: ' . $wpdb->last_error);
    } else {
        error_log('FluentSMS: Table created/verified successfully: ' . $table_name);
    }
} 