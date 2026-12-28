<?php

namespace Model;

/**
 * Represents input parameters parsed from a source.
 *
 * Provides methods to retrieve input parameters from sources
 * such as GET, POST, COOKIE, SERVER, and ENV.
 */
readonly class InputParms {

    /**
     * Initializes a new instance of the class with the specified source.
     *
     * @param int $type One of INPUT_GET, INPUT_POST, INPUT_COOKIE, INPUT_SERVER, or INPUT_ENV.
     * See @link https://php.net/manual/en/filter.constants.php
     *
     * @return void
     */
    public function __construct(private int $type) {}

    /**
     * Retrieves an integer value from the source using the specified parameter.
     *
     * @param string $parm The name of the parameter to retrieve.
     * @param int $default The default value to return if the parameter is not found. Defaults to 0.
     *
     * @return int The retrieved integer value, or the default value if not found.
     */
    public function getInt(string $parm, int $default = 0): int {
        $value = filter_input($this->type, $parm, FILTER_VALIDATE_INT);

        return $value !== false && $value !== null ? $value : $default;
    }
    /**
     * Retrieves a string value from the input source, sanitizing it to prevent XSS attacks.
     *
     * @param string $parm The name of the parameter to retrieve.
     *
     * @return string The sanitized string value of the specified parameter.
     */
    public function getString(string $parm, string $default = ''): string {
        $value = filter_input($this->type, $parm, FILTER_SANITIZE_FULL_SPECIAL_CHARS);

        return $value !== null && $value !== false ? $value : $default;
    }
    /**
     * Retrieves a boolean value from the input source.
     *
     * @param string $parm The name of the parameter to retrieve.
     *
     * @return bool The boolean value of the specified parameter, or false if the parameter is not present in the input source.
     */
    public function getBoolean(string $parm, bool $default = false): bool {
        $value = filter_input($this->type, $parm, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

        return $value ?? $default;
    }
    /**
     * Retrieves an array of string values from the input source, sanitizing them to prevent XSS attacks.
     *
     * @param string $parm The name of the parameter to retrieve.
     *
     * @return array The sanitized string array value of the specified parameter.
     */
    public function getStringArray(string $parm): array {
        $value = filter_input(
            $this->type,
            $parm,
            FILTER_SANITIZE_FULL_SPECIAL_CHARS,
            FILTER_REQUIRE_ARRAY
        );

        return is_array($value) ? $value : [];
    }
    /**
     * Retrieves an array of integer values from the input source, validating and sanitizing the input.
     *
     * @param string $parm The name of the parameter to retrieve.
     *
     * @return array The validated array of integer values of the specified parameter, or an empty array if the input is invalid.
     */
    public function getIntArray(string $parm): array {
        $values = filter_input(
            $this->type,
            $parm,
            FILTER_VALIDATE_INT,
            FILTER_REQUIRE_ARRAY
        );

        return is_array($values)
            ? array_filter($values, fn($value) => $value !== false)
            : [];
    }

    /**
     * Checks if a parameter is set in the input source.
     *
     * @param string $parm The name of the parameter to check.
     *
     * @return bool True if the parameter is set, false otherwise.
     */
    public function isSet(string $parm): bool {
        return filter_has_var($this->type, $parm);
    }

    /**
     * Returns a string representation of the object, containing all input values.
     *
     * @return string A comma-separated string of input values.
     */
    public function __toString(): string {
        $values = filter_input_array($this->type);

        if (!is_array($values) || !$values) {
            return '<none>';
        }

        $result = [];

        foreach ($values as $key => $value) {
            $result[] = "$key = " . (
                is_array($value) ? json_encode($value) : (string)$value
                );
        }

        return implode(', ', $result);
    }
}
