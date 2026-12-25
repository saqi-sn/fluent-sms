<?php
namespace Fluentsms\Providers;

class ProviderManager {
    /**
     * Instance of the provider manager
     */
    private static $instance = null;

    /**
     * Registered providers
     */
    private $providers = [];

    /**
     * Plugin settings
     */
    private $settings;

    /**
     * Get instance of the provider manager
     */
    public static function getInstance(): self {
        if (is_null(self::$instance)) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Constructor
     */
    private function __construct() {
        $this->settings = get_option('fluentsms_settings', []);
        $this->loadDefaultProviders();
    }

    /**
     * Load default providers
     */
    private function loadDefaultProviders(): void {
        $this->registerProvider(new IppanelProvider());
        $this->registerProvider(new MellipayamakProvider());
        $this->registerProvider(new SmsirProvider());
        $this->registerProvider(new KavenegarProvider());
        $this->registerProvider(new FarazSMSProvider());
        do_action('fluentsms_register_sms_providers', $this);
    }

    /**
     * Register a new provider
     */
    public function registerProvider(BaseProvider $provider): void {
        $this->providers[$provider->getId()] = $provider;

        // Load provider settings if exists
        if (isset($this->settings['providers'][$provider->getId()])) {
            $provider->setSettings($this->settings['providers'][$provider->getId()]);
        }
    }

    /**
     * Get all registered providers
     */
    public function getProviders(): array {
        return $this->providers;
    }

    /**
     * Get a specific provider
     */
    public function getProvider(string $id): ?BaseProvider {
        return $this->providers[$id] ?? null;
    }

    /**
     * Get active provider
     */
    public function getActiveProvider(): ?BaseProvider {
        $activeProviderId = $this->settings['active_provider'] ?? '';
        return $this->getProvider($activeProviderId);
    }

    /**
     * Save provider settings
     */
    public function saveSettings(array $settings): void {
        $this->settings = $settings;
        update_option('fluentsms_settings', $settings);

        // Update provider settings
        foreach ($this->providers as $provider) {
            if (isset($settings['providers'][$provider->getId()])) {
                $provider->setSettings($settings['providers'][$provider->getId()]);
            }
        }
    }
} 