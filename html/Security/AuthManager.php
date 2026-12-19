<?php

namespace Security;

require_once __DIR__ . '/../utility.php';

/**
 * Manages CAPTCHA authentication and session authorization.
 */
readonly class AuthManager {

    /**
     * Initializes the authentication manager.
     */
    public function __construct() {
        loadEnvironment();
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
        loadEnvironment();

        if (isset($_ENV[CAPTCHA_ENABLED])) {
            return true;
        }

        // temporary test for Alibaba IP range
        if ($this->forceCaptcha($_SERVER['REMOTE_ADDR'])) {
            return true;
        }

        if (isset($_GET[PARM_CAPTCHA_TEST])) {
            $_SESSION[PARM_CAPTCHA_TEST] = true;
        }

        return isset($_SESSION[PARM_CAPTCHA_TEST]);
    }

    private function forceCaptcha(string $ipAddr): bool {
        $ipValue = ip2long($ipAddr);
        return $ipValue >= ip2long('47.74.0.0') && $ipValue <= ip2long('47.87.255.255');
    }

    /**
     * Checks whether the user is authorized to access the resource.
     *
     * Redirects the user to the CAPTCHA page if authorization
     * is required but has not been established.
     *
     * @param bool $renew Whether to renew the authorization session.
     *
     * @return void
     */
    public function checkAuthorization(): void {
        if ($this->isAuthModeEnabled() && !$this->isAuthorized()) {
            $_SESSION[INTENDED_URL] = $_SERVER['REQUEST_URI'];

            header('Location: /captcha.php');
            exit();
        }
    }

    /**
     * Checks whether the user is currently authorized.
     *
     * Expired authorization is automatically removed.
     *
     * @param bool $renew Whether to renew an existing authorization.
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
}
