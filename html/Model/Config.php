<?php

namespace Model;

use Dotenv\Dotenv;
use Exception;

/**
 * Configuration settings retrieved from a .env file.
 */
final class Config {

    public final const string MEILISEARCH_KEY = 'MEILISEARCH_KEY';
    public final const string MEILISEARCH_URL = 'MEILISEARCH_URL';
    public final const string VALID_LISTS = 'VALID_LISTS';
    public final const string BASE_URL = 'BASE_URL';
    public final const string ADMIN_KEY = 'ADMIN_KEY';
    public final const string CAPTCHA_ENABLED = 'CAPTCHA_ENABLED';
    public final const string CAPTCHA_SITEKEY = 'CAPTCHA_SITEKEY';
    public final const string CAPTCHA_SITEID = 'CAPTCHA_SITEID';
    public final const string CAPTCHA_URL = 'CAPTCHA_URL';
    public final const string CAPTCHA_WIDGET_URL = 'CAPTCHA_WIDGET_URL';
    public final const string CAPTCHA_FLOATING_URL = 'CAPTCHA_FLOATING_URL';
    public final const string AUTH_LIFETIME = 'AUTH_LIFETIME';
    public final const string ADSENSE_ID = 'ADSENSE_ID';
    public final const string USER_MESSAGE_COOKIE_ID = 'USER_MESSAGE_COOKIE_ID';
    public final const string USER_MESSAGE_TEXT = 'USER_MESSAGE_TEXT';
    public final const string CAPTCHA_USE_GATE = 'CAPTCHA_USE_GATE';

    private const array REQUIRED_KEYS = [self::MEILISEARCH_KEY, self::MEILISEARCH_URL, self::VALID_LISTS,
        self::BASE_URL];

    private array $env;

    private static ?self $instance = null;

    /**
     * Retrieves the singleton instance of the Config class.
     *
     * @return Config The singleton instance of the Config class.
     */
    public static function load(): self {
        if (self::$instance === null) {
            self::$instance = new Config();
        }

        return self::$instance;
    }

    /**
     * Initializes the class by loading environment variables from a .env file.
     *
     * @return void
     * @throws Exception If there is an error loading the environment variables.
     *
     */
    private function __construct() {
        $dotenv = Dotenv::createImmutable($_SERVER['DOCUMENT_ROOT'] . '/..');
        try {
            $dotenv->load();
            $dotenv->required(self::REQUIRED_KEYS);
        } catch (Exception $e) {
            fatalError("Error loading environment variables: {$e->getMessage()}");
        }

        $this->env = $_ENV;
    }

    /**
     * Retrieves a string value from configuration settings or returns a default value if the key is not found.
     *
     * @param string $key The key of the configuration settings to retrieve.
     * @param string $default The default value to return if the key is not found. Defaults to an empty string.
     *
     * @return string The value of the configuration settings or the default value if the key is not found.
     *
     * @noinspection PhpUnused
     */
    public function getString(string $key, string $default = ''): string {
        return $this->env[$key] ?? $default;
    }

    /**
     * Retrieves an array of values from configuration settings or returns an empty array if the key is not found.
     *
     * @param string $key The key of the configuration settings to retrieve.
     * @param string $sep The separator character for list items. Defaults to a comma.
     *
     * @return array The array of values or an empty array if the key is not found.
     *
     * @noinspection PhpUnused
     */
    public function getArray(string $key, string $sep = ','): array {
        return explode($sep, $this->env[$key] ?? []);
    }

    /**
     * Retrieves a boolean value from configuration settings or returns false if the key is not found.
     *
     * @param string $key The key of the configuration settings to retrieve.
     *
     * @return bool The boolean value or false if the key is not found.
     *
     * @noinspection PhpUnused
     */
    public function getBool(string $key): bool {
        return filter_var($this->env[$key], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? false;
    }

    /**
     * Retrieves an integer value from configuration settings or returns 0 if the key is not found.
     *
     * @param string $key The key of the configuration settings to retrieve.
     *
     * @return int The integer value or 0 if the key is not found.
     *
     * @noinspection PhpUnused
     */
    public function getInt(string $key): int {
        return intval($this->env[$key] ?? 0);
    }
}
