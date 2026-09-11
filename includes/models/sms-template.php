<?php
namespace Fluentsms\Models;

class SmsTemplate {
    /**
     * Find a template by ID
     */
    public static function find(int $id): ?object {
        global $wpdb;
        $table = $wpdb->prefix . 'fc_sms_templates';
        $template = $wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE id = %d", $id));

        if ($template) {
            $template->variables = json_decode($template->variables, true) ?: [];
        }

        return $template;
    }

    /**
     * Get all templates
     */
    public static function all(): array {
        global $wpdb;
        $table = $wpdb->prefix . 'fc_sms_templates';
        $templates = $wpdb->get_results("SELECT * FROM $table ORDER BY name ASC");

        foreach ($templates as $template) {
            $template->variables = json_decode($template->variables, true) ?: [];
        }

        return $templates;
    }

    /**
     * Create a new template
     */
    public static function create(array $data): int {
        global $wpdb;
        $table = $wpdb->prefix . 'fc_sms_templates';

        $wpdb->insert($table, [
            'name' => $data['name'],
            'provider' => $data['provider'],
            'pattern_id' => $data['pattern_id'],
            'variables' => json_encode($data['variables'] ?: []),
            'description' => $data['description'] ?? '',
            'created_at' => current_time('mysql')
        ]);

        return $wpdb->insert_id;
    }

    /**
     * Update a template
     */
    public static function update(int $id, array $data): bool {
        global $wpdb;
        $table = $wpdb->prefix . 'fc_sms_templates';

        return $wpdb->update($table, [
            'name' => $data['name'],
            'provider' => $data['provider'],
            'pattern_id' => $data['pattern_id'],
            'variables' => json_encode($data['variables'] ?: []),
            'description' => $data['description'] ?? '',
            'updated_at' => current_time('mysql')
        ], ['id' => $id]) !== false;
    }

    /**
     * Delete a template
     */
    public static function delete(int $id): bool {
        global $wpdb;
        $table = $wpdb->prefix . 'fc_sms_templates';
        return $wpdb->delete($table, ['id' => $id]) !== false;
    }
} 