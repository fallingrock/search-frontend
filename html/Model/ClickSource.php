<?php

namespace Model;
/**
 * Enumerates the possible sources of a click event.
 *
 * @package    ClickSource
 * @since      This enumeration is used to track the source of click events.
 *
 * @method string value() Gets the value of this enumeration.
 * @method static ClickSource[] values() Gets an array of all values in this enumeration.
 * @method static ClickSource|null valueOf(string $name) Gets the enumeration value for the specified name.
 *
 * @var string The string representation of the click source.
 */
enum ClickSource: string {
    case PAGER = 'pager';
    case CLOUD = 'cloud';
    case INFSCROLL = 'infscroll';
    case TOP = 'top';
    case LIST = 'list';
    case LIST_INDEX = 'list-index';
    case SEARCH_ALL = 'search-all';
    case SUPER_SEARCH = 'super-search';
    case SEARCH = 'search';
    case UNKNOWN = 'unknown';

    private const array EXCLUDED_FROM_LOGGING = [self::PAGER, self::INFSCROLL];

    private static function isCountingDisabled(): bool {
        return isset($_GET[PARM_NO_COUNT]);
    }

    public function isLogged(): bool {
        return !self::isCountingDisabled() && !in_array($this, self::EXCLUDED_FROM_LOGGING);
    }
}
