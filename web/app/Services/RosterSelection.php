<?php

namespace App\Services;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use JsonException;
use stdClass;

final class RosterSelection
{
    private const MAX_BYTES = 12_000;

    public static function decode(mixed $payload): array
    {
        if (! is_string($payload) || strlen($payload) > self::MAX_BYTES) {
            throw self::invalidPayload();
        }

        try {
            $selection = json_decode($payload, false, 4, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw self::invalidPayload();
        }

        if (! $selection instanceof stdClass) {
            throw self::invalidPayload();
        }

        return Validator::make(self::fields($selection), [
            'approved_rows' => ['list', 'max:1000'],
            'approved_rows.*' => ['bail', 'required', 'integer:strict', 'between:2,1001', 'distinct:strict'],
            'reviewed_rows' => ['list', 'max:1000'],
            'reviewed_rows.*' => ['bail', 'required', 'integer:strict', 'between:2,1001', 'distinct:strict'],
            'president_row' => ['nullable', 'integer:strict', 'between:2,1001'],
        ])->validate();
    }

    private static function fields(stdClass $selection): array
    {
        $fields = get_object_vars($selection);
        self::assertExpectedKeys($fields);

        if (! is_array($fields['approved_rows']) || ! is_array($fields['reviewed_rows'])) {
            throw self::invalidPayload();
        }

        if ($fields['president_row'] !== null && ! is_int($fields['president_row'])) {
            throw self::invalidPayload();
        }

        return $fields;
    }

    private static function assertExpectedKeys(array $fields): void
    {
        $expected = ['approved_rows', 'reviewed_rows', 'president_row'];
        if (count($fields) !== count($expected) || array_diff($expected, array_keys($fields)) !== []) {
            throw self::invalidPayload();
        }
    }

    private static function invalidPayload(): ValidationException
    {
        return ValidationException::withMessages(['selection' => 'Submit the roster selection from the current preview.']);
    }
}
