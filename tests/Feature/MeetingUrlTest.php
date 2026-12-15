<?php

namespace Tests\Feature;

use App\Rules\MeetingUrl;
use PHPUnit\Framework\TestCase;

class MeetingUrlTest extends TestCase
{
    public function test_https_meeting_links_and_encoded_query_parameters_are_supported(): void
    {
        foreach (['https://meet.google.com/abc-defg-hij', 'https://example.zoom.us/j/123?pwd=fixture%2Bvalue', 'https://teams.microsoft.com/l/meetup-join/fixture?context=%7B%7D'] as $url) {
            $this->assertTrue(MeetingUrl::valid($url));
        }
    }

    public function test_non_https_credentials_ip_and_unsafe_forms_are_rejected(): void
    {
        foreach (['http://example.com/a', 'javascript:alert(1)', '//example.com/a', 'https://name:pass@example.com/a', 'https://127.0.0.1/a', 'https://[::1]/a', 'https://localhost/a', "https://example.com/a\n", 'https://example.com:8080/a', 'https://example.com/#fragment'] as $url) {
            $this->assertFalse(MeetingUrl::valid($url));
        }
    }
}
