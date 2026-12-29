<?php

namespace Security;

use Cap\Gate\Gate;
use Model\Config;
use PH7\JustHttp\StatusCode;

require_once __DIR__ . '/../utility.php';

/**
 * Manages CAPTCHA authentication and session authorization.
 */
readonly class AuthManager {

    private Config $config;

    /**
     * Initializes the authentication manager.
     */
    public function __construct() {
        $this->config = Config::load();
    }

    /**
     * Checks whether authentication test mode is enabled and requested.
     *
     * If the test mode parameter is present in the GET request,
     * it is enabled for the current session.
     *
     * @return bool
     */
    public function isAuthModeEnabled(): bool {
        // if captcha is fully enabled, exit early and return true
        if ($this->config->getBool(Config::CAPTCHA_ENABLED)) {
            return true;
        }

        if (isset($_GET[PARM_CAPTCHA_TEST])) {
            $_SESSION[PARM_CAPTCHA_TEST] = true;
        }

        return isset($_SESSION[PARM_CAPTCHA_TEST]);
    }

    /**
     * Checks whether the user is authorized to access the resource.
     *
     * Redirects the user to the CAPTCHA page if authorization
     * is required but has not been established.
     *
     * @return void
     */
    public function checkAuthorization(): void {
        $session = session_id();

        if ($this->blockedVisitor()) {
            if (session_status() === PHP_SESSION_ACTIVE) {
                getLogger()->warning("Destorying session", [$session]);
                session_destroy();
            }
            getLogger()->error("Access denied for session", [$session]);
            fatalError('Access denied', StatusCode::SERVICE_UNAVAILABLE);
        }

        if ($this->config->getBool(Config::CAPTCHA_USE_GATE)) {
            $options = [
            ];

            Gate::protect($options);
        } else {
            if ($this->isAuthModeEnabled() && !$this->isAuthorized()) {
                $url = $_SERVER['REQUEST_URI'];
                getLogger()->warning("Visitor to $url not authenticated");
                $_SESSION[INTENDED_URL] = $url;

                header('Location: /captcha.php');
                exit();
            }
        }

    }

    private function blockedVisitor(): bool {
        // disabling this check because it was moved to .htaccess
//        if (isset($_GET[PARM_METADATA])) {
//            return true;
//        }

        return false;
    }

    /**
     * Checks whether the user is currently authorized.
     *
     * @return bool
     */
    public function isAuthorized(): bool {
        $authorized = $_SESSION[AUTHORIZED] ?? false;

        return (bool)$authorized;
    }

    /**
     * Removes authorization data from the session.
     *
     * @return void
     * @noinspection PhpUnused
     */
    public function deauthorize(): void {
        unset($_SESSION[AUTHORIZED]);
    }

    /**
     * Establishes authorization for the current session.
     *
     * @return void
     */
    public function authorize(): void {
        $_SESSION[AUTHORIZED] = true;
    }

    /**
     * Retrieve the authentication lifetime from the configuration.
     *
     * @return int The authentication lifetime in seconds.
     */
    public function getAuthLifetime(): int {
        return $this->config->getInt(Config::AUTH_LIFETIME) ?? 86400;
    }
}
