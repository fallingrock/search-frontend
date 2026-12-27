# Midrange.com Archive Search Frontend

This repository is being made public mainly for others to comment on and suggest improvements.

I don't claim to have any expertise in PHP and/or Javascript, but what I put together seems to be working well.

The code isn't very well documented, but I tried to make it as clear as possible.

Disclaimer: I did resort to using AI (ChatGPT, Claude, & Gemini) for assistance.

## Notes

1. PHP 8.5 or higher is required.
2. David Gibbs [@fallingrock](https://github.com/fallingrock) is the only person who will be directly maintaining the
   code. Pull requests will be reviewed and merged at the discretion of the maintainer.

## Debug Locally on MacOS

1. Install [Homebrew](https://brew.sh) if necessary.
2. Install *pie* if necessary: `brew install pie`
3. Install *xdebug*: `pie install xdebug/xdebug`

## Install cap-gate

1. Check out the php cliernt from github:

```shell
git clone --filter=blob:none --no-checkout https://github.com/fallingrock/cap.git
cd cap
git sparse-checkout set gate/clients/php
git checkout
```

2. Add the following to composer.json:

```json
  "repositories": [
  {
    "type": "path",
    "url": "../../cap/gate/clients/php"
  }
],
"require": {
  "cap/gate": "@dev",
```

3. Run `composer update`.

## Status

[![Dependabot Updates](https://github.com/fallingrock/search-frontend/actions/workflows/dependabot/dependabot-updates/badge.svg)](https://github.com/fallingrock/search-frontend/actions/workflows/dependabot/dependabot-updates)

[![PHP Static Code Analysis](https://github.com/fallingrock/search-frontend/actions/workflows/php-static-analysis.yml/badge.svg)](https://github.com/fallingrock/search-frontend/actions/workflows/php-static-analysis.yml)
