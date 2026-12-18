<?php

namespace Security;

readonly class Captcha {

    public string $url;
    public string $widgetUrl;
    public string $floatingUrl;
    public string $siteKey;
    public string $siteId;

    public function __construct() {
        loadEnvironment();

        $this->url = $_ENV[CAPTCHA_URL];
        $this->widgetUrl = $_ENV[CAPTCHA_WIDGET_URL] ?? "$this->url/assets/widget.js";
        $this->floatingUrl = $_ENV[CAPTCHA_FLOATING_URL] ?? "$this->url/assets/floating.js";

        $this->siteKey = $_ENV[CAPTCHA_SITEKEY];
        $this->siteId = $_ENV[CAPTCHA_SITEID];
    }

    public function getVerifyUrl(): string {
        return "$this->url/$this->siteId/siteverify";
    }
}
