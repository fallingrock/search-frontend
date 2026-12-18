#!/usr/bin/env bash

# Refresh compose dependencies
cd $(dirname "$0")/html
composer install --no-dev --prefer-dist --no-interaction --optimize-autoloader
