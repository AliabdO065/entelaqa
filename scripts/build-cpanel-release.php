<?php

/**
 * Build a self-contained cPanel trial archive from a strict allowlist.
 * Usage: php scripts/build-cpanel-release.php C:/composer/composer.phar
 * No application database, local .env, uploads or runtime caches are copied.
 */
require dirname(__DIR__).'/vendor/autoload.php';

use Symfony\Component\Process\Process;

$root = dirname(__DIR__);
$composer = $argv[1] ?? '';
if (! is_file($composer) || ! class_exists(ZipArchive::class)) {
    throw new RuntimeException('Provide composer.phar and enable the PHP zip extension.');
}
$tag = '2026-12-13';
$build = bin2hex(random_bytes(4));
$work = $root.'/.tools/release-work/'.$build;
$app = $work.'/entelaqa';
$output = $root.'/.tools/releases';
mkdir($app, 0750, true);
if (! is_dir($output)) {
    mkdir($output, 0750, true);
}

$copy = function (string $source, string $target) use (&$copy): void {
    if (is_link($source)) {
        throw new RuntimeException('Symlinks are not allowed in a release input.');
    }
    if (is_dir($source)) {
        if (! is_dir($target)) {
            mkdir($target, 0750, true);
        }
        foreach (new DirectoryIterator($source) as $item) {
            if ($item->isDot()) {
                continue;
            }
            $copy($item->getPathname(), $target.'/'.$item->getFilename());
        }
    } else {
        if (! is_dir(dirname($target))) {
            mkdir(dirname($target), 0750, true);
        }
        if (! copy($source, $target)) {
            throw new RuntimeException('Copy failed.');
        }
    }
};

foreach (['app', 'config', 'lang', 'routes', 'resources/views', 'database/migrations', 'public'] as $directory) {
    $copy($root.'/'.$directory, $app.'/'.$directory);
}
foreach (['artisan', 'composer.json', 'composer.lock', 'THIRD_PARTY_NOTICES.md'] as $file) {
    $copy($root.'/'.$file, $app.'/'.$file);
}
mkdir($app.'/bootstrap/cache', 0750, true);
foreach (['app.php', 'providers.php'] as $file) {
    $copy($root.'/bootstrap/'.$file, $app.'/bootstrap/'.$file);
}
mkdir($app.'/database/seeders', 0750, true);
mkdir($app.'/database/factories', 0750, true);
foreach (['DatabaseSeeder.php', 'InitialSuperAdminSeeder.php', 'InitialTeacherWorkspaceSeeder.php'] as $file) {
    $copy($root.'/database/seeders/'.$file, $app.'/database/seeders/'.$file);
}
foreach (['app/private', 'app/public', 'framework/cache/data', 'framework/cache/locks', 'framework/sessions', 'framework/views', 'logs'] as $path) {
    mkdir($app.'/storage/'.$path, 0750, true);
}
if (is_file($app.'/public/hot')) {
    unlink($app.'/public/hot');
}
if (! is_file($app.'/public/build/manifest.json')) {
    throw new RuntimeException('Run npm build first.');
}
file_put_contents($app.'/public/robots.txt', "User-agent: *\nDisallow: /\n");
$copy($root.'/deployment/cpanel.env.example', $app.'/.env.example');
$copy($root.'/deployment/CPANEL_INDEX.php.example', $work.'/CPANEL_INDEX.php.example');
$copy($root.'/docs/CPANEL_UPLOAD_AR.html', $work.'/START_HERE_AR.html');

$install = new Process([PHP_BINARY, $composer, 'install', '--no-dev', '--prefer-dist', '--optimize-autoloader', '--no-interaction', '--no-scripts', '--no-progress'], $app, [
    'COMPOSER_CACHE_DIR' => $root.'/.tools/composer-cache',
]);
$install->setTimeout(600);
if ($install->run() !== 0) {
    throw new RuntimeException("Production Composer install failed:\n".$install->getErrorOutput());
}
echo "Production dependencies installed in isolated staging directory.\n";
foreach (['phpunit/phpunit', 'fakerphp/faker', 'laravel/pint', 'mockery/mockery'] as $package) {
    if (is_dir($app.'/vendor/'.$package)) {
        throw new RuntimeException('Development dependency was included.');
    }
}
foreach ([[PHP_BINARY, $composer, 'check-platform-reqs', '--no-dev'], [PHP_BINARY, 'artisan', 'package:discover', '--ansi'], [PHP_BINARY, 'artisan', '--version']] as $command) {
    $process = new Process($command, $app);
    $process->setTimeout(90);
    if ($process->run() !== 0) {
        throw new RuntimeException("Staged runtime verification failed:\n".$process->getErrorOutput().$process->getOutput());
    }
}
foreach (glob($app.'/bootstrap/cache/*.php') as $file) {
    unlink($file);
}
$entries = [];
$bytes = 0;
$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($work, FilesystemIterator::SKIP_DOTS));
foreach ($iterator as $file) {
    if (! $file->isFile()) {
        continue;
    }
    $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($work) + 1));
    if (preg_match('#^entelaqa/(?:\.env$|\.git/|\.tools/|node_modules/|tests/|docs/|storage/(?:logs|framework|app)/.+\.(?:log|sql|sqlite|key)$)#', $relative)
        || str_starts_with($relative, 'entelaqa/storage/app/private/')
        || str_starts_with($relative, 'entelaqa/storage/app/public/')) {
        throw new RuntimeException('Forbidden release content: '.$relative);
    }
    $bytes += $file->getSize();
    $entries[$relative] = ['bytes' => $file->getSize(), 'sha256' => hash_file('sha256', $file->getPathname())];
}
ksort($entries);
$manifest = [
    'product' => 'Entelaqa', 'release' => $tag, 'build' => $build,
    'purpose' => 'cPanel trial; MariaDB 11.4+ explicitly experimental and not host-verified',
    'source' => 'Current working tree including local frontend improvements',
    'production_vendor' => true, 'local_data_included' => false, 'files_before_manifest' => count($entries),
    'uncompressed_bytes_before_manifest' => $bytes,
    'files' => $entries,
];
file_put_contents($work.'/RELEASE_MANIFEST.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL);
$archive = $output.'/Entelaqa-cPanel-Preview-'.$tag.'.zip';
if (file_exists($archive)) {
    $archive = $output.'/Entelaqa-cPanel-Preview-'.$tag.'-'.$build.'.zip';
}
$zip = new ZipArchive;
if ($zip->open($archive, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
    throw new RuntimeException('Cannot create archive.');
}
$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($work, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
foreach ($iterator as $file) {
    $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($work) + 1));
    if ($file->isDir()) {
        $zip->addEmptyDir($relative);
    } else {
        $zip->addFile($file->getPathname(), $relative);
    }
}
$zip->close();
$verify = new ZipArchive;
if ($verify->open($archive, ZipArchive::CHECKCONS) !== true
    || $verify->locateName('entelaqa/public/.htaccess') === false
    || $verify->locateName('entelaqa/vendor/autoload.php') === false
    || $verify->locateName('entelaqa/.env') !== false) {
    throw new RuntimeException('Archive validation failed.');
}
$fileCount = 0;
for ($i = 0; $i < $verify->numFiles; $i++) {
    if (! str_ends_with($verify->getNameIndex($i), '/')) {
        $fileCount++;
    }
}
$verify->close();
$summary = ['archive' => $archive, 'zip_mib' => round(filesize($archive) / 1048576, 2), 'expanded_mib' => round($bytes / 1048576, 2), 'files' => $fileCount, 'sha256' => hash_file('sha256', $archive)];
file_put_contents($archive.'.json', json_encode($summary, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL);
echo json_encode($summary, JSON_UNESCAPED_SLASHES).PHP_EOL;

// Delete only this builder's own verified staging directory.
$resolved = realpath($work);
$expected = realpath($root.'/.tools/release-work').DIRECTORY_SEPARATOR.$build;
if (! $resolved || strcasecmp($resolved, $expected) !== 0) {
    throw new RuntimeException('Staging cleanup boundary failed.');
}
$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($resolved, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
foreach ($iterator as $file) {
    if ($file->isDir()) {
        rmdir($file->getPathname());
    } else {
        unlink($file->getPathname());
    }
}
rmdir($resolved);
