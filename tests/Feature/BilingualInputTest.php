<?php

namespace Tests\Feature;

use App\Support\BilingualInput;
use PHPUnit\Framework\TestCase;

class BilingualInputTest extends TestCase
{
    public function test_missing_and_blank_english_falls_back_recursively_but_authored_text_is_preserved(): void
    {
        $data = BilingualInput::withArabicFallback([
            'title_ar' => 'Arabic title', 'title_en' => '',
            'skills' => [['ar' => 'Arabic skill'], ['ar' => 'Second skill', 'en' => 'English skill']],
            'services' => [['title' => ['ar' => 'Service', 'en' => null]]],
            'revision' => 9, 'tenant_id' => 42,
        ]);
        $this->assertSame('Arabic title', $data['title_en']);
        $this->assertSame('Arabic skill', $data['skills'][0]['en']);
        $this->assertSame('English skill', $data['skills'][1]['en']);
        $this->assertSame('Service', $data['services'][0]['title']['en']);
        $this->assertSame(9, $data['revision']);
        $this->assertSame(42, $data['tenant_id']);
    }

    public function test_invalid_types_and_missing_arabic_are_not_hidden_by_fallback(): void
    {
        $data = ['name_ar' => 'Arabic name', 'name_en' => ['invalid'], 'bio_en' => null];
        $this->assertSame($data, BilingualInput::withArabicFallback($data));
    }
}
