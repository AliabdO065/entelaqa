<?php

namespace App\Support;

final class CommunityContent
{
    /** Preserve invalid types for validation; never coerce submitted arrays into strings. */
    public static function normalize(array $data): array
    {
        foreach (['title', 'body', 'location'] as $field) {
            foreach (['ar', 'en'] as $language) {
                $key = $field.'_'.$language;
                if (is_string($data[$key] ?? null)) {
                    $data[$key] = trim($data[$key]);
                }
            }
            if (! isset($data[$field.'_en']) || $data[$field.'_en'] === '') {
                $data[$field.'_en'] = $data[$field.'_ar'] ?? null;
            }
        }
        if (is_array($data['poll_options'] ?? null)) {
            foreach ($data['poll_options'] as $index => $option) {
                if (! is_array($option)) {
                    continue;
                }
                foreach (['label_ar', 'label_en'] as $key) {
                    if (is_string($option[$key] ?? null)) {
                        $option[$key] = trim($option[$key]);
                    }
                }
                if (! isset($option['label_en']) || $option['label_en'] === '') {
                    $option['label_en'] = $option['label_ar'] ?? null;
                }
                $data['poll_options'][$index] = $option;
            }
        }

        return $data;
    }
}
