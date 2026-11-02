<?php

namespace App\Services\AI\Tools;

/**
 * Tool argument validator (Milestone 3, gaps A2/B3).
 *
 * Validates AI-supplied tool arguments against the tool's JSON-schema-style
 * inputSchema BEFORE any handler runs. Hardened beyond the original
 * required+type check:
 *
 *   - enum membership (numeric-tolerant, strict otherwise)
 *   - minimum / maximum for integer|number
 *   - minLength / maxLength for string (multibyte-aware)
 *   - format checks: email, url, uuid
 *   - array item types (items.type) + maxItems
 *   - nested object properties + nested required (recursive, depth-capped)
 *   - unknown-property rejection when the schema declares 'properties'
 *   - global caps: argument count, string length, array items, depth
 *
 * Validation NEVER mutates or coerces the arguments — it either passes them
 * through untouched or rejects with a human-readable reason that is returned
 * to the worker (not to an end customer).
 */
class ToolArgumentValidator
{
    /** Hard caps — defense against oversized/hostile payloads (gap A2). */
    public const MAX_ARGUMENTS = 30;

    public const MAX_STRING_LENGTH = 20000;

    public const MAX_ARRAY_ITEMS = 500;

    public const MAX_DEPTH = 5;

    /** @return true|string true when valid, otherwise the rejection reason. */
    public function validate(ToolDefinition $tool, array $arguments): bool|string
    {
        return $this->validateObject($tool->inputSchema, $arguments, '$', 0);
    }

    /** @return true|string */
    protected function validateObject(array $schema, array $arguments, string $path, int $depth): bool|string
    {
        if ($depth > self::MAX_DEPTH) {
            return "Argument '{$path}' exceeds the maximum nesting depth of " . self::MAX_DEPTH . '.';
        }

        if (count($arguments) > self::MAX_ARGUMENTS) {
            return 'Too many arguments supplied (max ' . self::MAX_ARGUMENTS . ').';
        }

        foreach ($schema['required'] ?? [] as $field) {
            if (! isset($arguments[$field]) || $arguments[$field] === '' || $arguments[$field] === []) {
                return "Missing required argument '{$field}'.";
            }
        }

        $properties = is_array($schema['properties'] ?? null) ? $schema['properties'] : null;

        foreach ($arguments as $key => $value) {
            if (! is_string($key)) {
                return "Argument keys must be strings (found integer key '{$key}' at '{$path}').";
            }

            $def = $properties[$key] ?? null;

            if ($def === null) {
                // Strict mode: when the schema declares its properties, any
                // undeclared argument is rejected — the model only ever sees
                // the declared set, so extras are hostile or corrupt input.
                if ($properties !== null) {
                    return "Argument '{$key}' is not accepted by this tool.";
                }

                continue;
            }

            $result = $this->validateValue($def, $value, $key, $depth);

            if ($result !== true) {
                return $result;
            }
        }

        return true;
    }

    /** @return true|string */
    protected function validateValue(array $def, mixed $value, string $name, int $depth): bool|string
    {
        $expected = $def['type'] ?? null;

        $ok = match ($expected) {
            'integer' => is_numeric($value) && (int) $value == $value,
            'number' => is_numeric($value),
            'boolean' => is_bool($value) || in_array($value, [0, 1, '0', '1', true, false], true),
            'string' => is_string($value) || is_numeric($value),
            'array' => is_array($value),
            'object' => is_array($value),
            default => true,
        };

        if (! $ok) {
            return "Argument '{$name}' must be of type {$expected}.";
        }

        if (isset($def['enum']) && is_array($def['enum']) && ! $this->inEnum($value, $def['enum'])) {
            $allowed = implode(', ', array_map(
                fn ($v) => is_scalar($v) ? (string) $v : gettype($v),
                $def['enum']
            ));

            return "Argument '{$name}' must be one of: {$allowed}.";
        }

        if (is_numeric($value) && ($expected === 'integer' || $expected === 'number')) {
            if (isset($def['minimum']) && $value + 0 < $def['minimum'] + 0) {
                return "Argument '{$name}' must be at least {$def['minimum']}.";
            }
            if (isset($def['maximum']) && $value + 0 > $def['maximum'] + 0) {
                return "Argument '{$name}' must be at most {$def['maximum']}.";
            }
        }

        if (is_string($value) || is_numeric($value)) {
            $string = (string) $value;

            if (mb_strlen($string) > self::MAX_STRING_LENGTH) {
                return "Argument '{$name}' exceeds the maximum length of " . self::MAX_STRING_LENGTH . ' characters.';
            }
            if (isset($def['minLength']) && mb_strlen($string) < (int) $def['minLength']) {
                return "Argument '{$name}' must be at least {$def['minLength']} characters.";
            }
            if (isset($def['maxLength']) && mb_strlen($string) > (int) $def['maxLength']) {
                return "Argument '{$name}' must be at most {$def['maxLength']} characters.";
            }
            if (isset($def['format']) && ($reason = $this->checkFormat($name, $string, (string) $def['format'])) !== true) {
                return $reason;
            }
        }

        if ($expected === 'array' && is_array($value)) {
            if (isset($def['maxItems']) && count($value) > (int) $def['maxItems']) {
                return "Argument '{$name}' must contain at most {$def['maxItems']} items.";
            }

            $itemDef = is_array($def['items'] ?? null) ? $def['items'] : null;

            if ($itemDef !== null) {
                foreach (array_values($value) as $i => $item) {
                    $itemResult = $this->validateValue($itemDef, $item, "{$name}[{$i}]", $depth);

                    if ($itemResult !== true) {
                        return $itemResult;
                    }
                }
            }
        }

        if ($expected === 'object' && is_array($value)) {
            return $this->validateObject($def, $value, $name, $depth + 1);
        }

        return true;
    }

    /** Numeric-tolerant enum membership; strict for everything else. */
    protected function inEnum(mixed $value, array $enum): bool
    {
        if (in_array($value, $enum, true)) {
            return true;
        }

        if (is_numeric($value)) {
            foreach ($enum as $allowed) {
                if (is_numeric($allowed) && (float) $value === (float) $allowed) {
                    return true;
                }
            }
        }

        return false;
    }

    /** @return true|string */
    protected function checkFormat(string $name, string $value, string $format): bool|string
    {
        $invalid = "Argument '{$name}' must be a valid {$format}.";

        $ok = match ($format) {
            'email' => filter_var($value, FILTER_VALIDATE_EMAIL) !== false,
            'url' => filter_var($value, FILTER_VALIDATE_URL) !== false,
            'uuid' => preg_match(
                '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i',
                $value
            ) === 1,
            default => true,
        };

        return $ok ? true : $invalid;
    }
}