# Fluent CRM SMS Integration

This plugin adds SMS functionality to Fluent CRM, with support for multiple SMS providers and template management.

## Requirements

- WordPress 5.0 or higher
- Fluent CRM plugin
- PHP 7.2 or higher

## Installation

1. Upload the plugin files to the `/wp-content/plugins/fluent-sms` directory
2. Activate the plugin through the 'Plugins' menu in WordPress
3. Go to Fluent CRM → SMS Settings to configure your SMS provider

## Features

- Multiple SMS provider support (currently supports IPPanel)
- SMS template management
- SMS history tracking
- Contact profile SMS history tab
- Automation integration
- Pattern-based SMS sending

## Configuration

1. Go to Fluent CRM → SMS Settings
2. Select and enable your SMS provider
3. Enter your provider credentials
4. Create SMS templates in Fluent CRM → SMS Templates
5. Use SMS actions in your automations

## Adding New SMS Templates

1. Go to Fluent CRM → SMS Templates
2. Click "Add New"
3. Enter template details:
   - Name: A friendly name for your template
   - Provider: Select the SMS provider
   - Pattern ID: The pattern/template ID from your provider
   - Variables: Add the variables used in your pattern
   - Description: Optional description of the template

## Using in Automations

1. Create or edit a Fluent CRM automation
2. Add the "Send SMS" action
3. Select your template
4. Map your variables to contact fields or custom values

## Support

For support, please contact [support email/website]

## License

GPL v2 or later 