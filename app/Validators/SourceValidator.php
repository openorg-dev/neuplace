<?php

namespace App\Validators;

use Illuminate\Support\Facades\Validator as LaravelValidator;
use Illuminate\Validation\Rule;

class SourceValidator
{
    public static function validateRename($userId, $sourceId, $newName)
    {
        return self::validateMeta($userId, $sourceId, name: $newName);
    }

    public static function validateMeta($userId, $sourceId, $name = null, $url = null)
    {
        $data = ['sourceId' => $sourceId];
        $rules = [
            'sourceId' => [
                'required',
                'integer',
                'exists:sources,id',
                Rule::exists('user_source_settings', 'source_id')
                    ->where('user_id', $userId),
            ],
        ];
        $messages = [
            'sourceId.exists' => 'You do not have access to this source.',
        ];

        if ($name !== null) {
            $data['name'] = $name;
            $rules['name'] = [
                'required',
                'string',
                'max:100',
                'min:2',
                'regex:/^[\p{L}\p{N}\s\-_]+$/u',
            ];
            $messages['name.regex'] = 'Name can only contain letters, numbers, spaces, and - _ characters.';
        }

        if ($url !== null) {
            $data['url'] = $url;
            $rules['url'] = [
                'required',
                'string',
                'min:2',
                'max:255',
                function (string $attribute, mixed $value, \Closure $fail) {
                    $testUrl = $value;
                    if (! preg_match('~^(?:f|ht)tps?://~i', $testUrl)) {
                        $testUrl = 'https://'.$testUrl;
                    }

                    if (filter_var($testUrl, FILTER_VALIDATE_URL) === false) {
                        $fail('Please enter a valid, safe domain or URL.');

                        return;
                    }

                    $parsed = parse_url($testUrl);

                    if (isset($parsed['scheme']) && ! in_array(strtolower($parsed['scheme']), ['http', 'https'])) {
                        $fail('Only HTTP and HTTPS URLs are allowed.');

                        return;
                    }

                    if (! isset($parsed['host']) || ! preg_match('/^([a-zA-Z0-9-]+\.)+[a-zA-Z]{2,}$/', $parsed['host'])) {
                        $fail('The domain format is invalid.');
                    }
                },
            ];
        }

        return LaravelValidator::make($data, $rules, $messages);
    }
}
