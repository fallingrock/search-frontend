<?php

namespace Security;

use Model\Config;

readonly class Captcha {

    public string $url;
    public string $widgetUrl;
    public string $floatingUrl;
    public string $siteKey;
    public string $siteId;

    public bool $needWasmOverrides;

    public function __construct() {
        $config = Config::load();

        $this->url = $config->getString(Config::CAPTCHA_URL);
        $this->widgetUrl = $config->getString(Config::CAPTCHA_WIDGET_URL, "$this->url/assets/widget.js");
        $this->floatingUrl = $config->getString(Config::CAPTCHA_FLOATING_URL, "$this->url/assets/floating.js");
        $this->needWasmOverrides = str_starts_with($this->widgetUrl, $this->url);

        $this->siteKey = $config->getString(Config::CAPTCHA_SITEKEY);
        $this->siteId = $config->getString(Config::CAPTCHA_SITEID);
    }

    public function getVerifyUrl(): string {
        return "$this->url/$this->siteId/siteverify";
    }

    public function insertJavascript(): void {
        if ($this->needWasmOverrides) : ?>
            <script>
                window.CAP_CUSTOM_WASM_URL = '<?= $this->url ?>/assets/cap_wasm_bg.wasm';
                window.CAP_CUSTOM_HASHWX_URL = '<?= $this->url ?>/assets/hashwx.wasm';
            </script>
        <?php endif ?>
        <script src='<?= $this->widgetUrl ?>' crossorigin='anonymous'></script>
        <?php
    }
}
