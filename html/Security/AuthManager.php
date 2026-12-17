<?php

namespace Security;

require_once __DIR__ . '/../utility.php';

/**
 * Manages CAPTCHA authentication and session authorization.
 */
readonly class AuthManager {

    public int $ttl;

    /**
     * Initializes the authentication manager.
     */
    public function __construct() {
        loadEnvironment();
        $this->ttl = intval($_ENV[CAPTCHA_TTL]);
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
        if (isset($_GET[PARM_AUTH_TEST])) {
            $_SESSION[PARM_AUTH_TEST] = true;
        }

        loadEnvironment();

        return isset(
            $_ENV[CAPTCHA_TEST_MODE],
            $_SESSION[PARM_AUTH_TEST]
        );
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
    public function checkAuthorization(bool $renew = false): void {
        if ($this->isAuthModeEnabled() && !$this->isAuthorized($renew)) {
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
    public function isAuthorized(bool $renew = false): bool {
        $this->startSession();

        $authorizedAt = $_SESSION[AUTHORIZED_AT] ?? false;

        if ($authorizedAt !== false &&
            $authorizedAt < time() - (int)$this->ttl) {

            $this->deauthorize();
            $authorizedAt = false;
        }

        if ($authorizedAt && $renew) {
            $this->authorize();
        }

        return (bool)$authorizedAt;
    }

    /**
     * Removes authorization data from the session.
     *
     * @return void
     */
    public function deauthorize(): void {
        $this->startSession();

        unset($_SESSION[AUTHORIZED_AT]);
    }

    /**
     * Establishes authorization for the current session.
     *
     * @return void
     */
    public function authorize(): void {
        $this->startSession();

        $_SESSION[AUTHORIZED_AT] = time();
    }

    /**
     * Starts the session if it has not already been started.
     *
     * @return void
     */
    private function startSession(): void {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
    }
}
