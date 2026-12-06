<?php

namespace Tests;

use App\Models\Portfolio;
use App\Support\PublicPortfolio;
use App\Support\PublicSite;
use App\Support\PublicTeacherCatalog;
use App\Support\ReservedSlugs;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Arr;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        if (getenv('RUN_MYSQL_SCHEMA_TESTS') !== '1') {
            $this->app->bind(PublicSite::class, fn () => new class extends PublicSite
            {
                public function data(): array
                {
                    return ['baseUrl' => rtrim(config('app.url'), '/'), 'name' => ['ar' => 'انطلاقة', 'en' => 'Entelaqa'], 'subtitle' => ['ar' => 'تعليم واضح', 'en' => 'Clear learning'], 'bio' => ['ar' => 'مساحة للتعلم', 'en' => 'A learning workspace'], 'contactPhone' => null, 'contactEmail' => null, 'address' => ['ar' => '', 'en' => ''], 'subjects' => [], 'photoUrl' => null, 'brandColor' => 'indigo', 'defaultAppearance' => 'light'];
                }
            });
            // Database-free presentation tests use a fixture catalog; real HTTP/data integration runs in the MySQL suite.
            $this->app->bind(PublicTeacherCatalog::class, fn () => new class extends PublicTeacherCatalog
            {
                public function reserved(string $slug): bool
                {
                    return is_array(config('marketing.teachers.'.$slug));
                }

                public function teacher(string $slug): ?array
                {
                    $content = config('marketing.teachers.'.$slug);
                    if (! ReservedSlugs::valid($slug) || ! is_array($content) || ! ($content['active'] ?? false) || ! ($content['published'] ?? false)) {
                        return null;
                    }
                    $result = Arr::only($content, ['isTemplate', 'displayName', 'headline', 'introduction', 'biography', 'experience', 'subjects', 'levels', 'courses']);
                    $result['courses'] = array_map(fn ($course) => Arr::only($course, ['id', 'kind', 'title', 'description', 'level', 'focus']), $result['courses'] ?? []);

                    return ['slug' => $slug, ...$result];
                }
            });
            $this->app->bind(PublicPortfolio::class, fn () => new class extends PublicPortfolio
            {
                public function resolve(string $handle): ?Portfolio
                {
                    return null;
                }
            });
        }
    }
}
