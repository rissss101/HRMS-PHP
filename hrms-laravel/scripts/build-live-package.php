<?php

/*
 * Builds the zip that updates the code on the live server (see HRMS-Live-Update-Guide.pdf in the workspace root).
 * Added 29 December 2026, no Java original.
 *
 * Run from hrms-laravel/:   php scripts/build-live-package.php
 *
 * The zip holds the application and a production-only vendor folder. It never holds .env, storage, tests or the three
 * files that belong to the server (public/index.php, public/.htaccess, public/.user.ini).
 */

date_default_timezone_set('Asia/Kuala_Lumpur');

$root = dirname(__DIR__);
$include = ['app', 'bootstrap', 'config', 'database', 'lang', 'public', 'resources', 'routes', 'artisan', 'composer.json', 'composer.lock'];
$serverOwned = ['public/index.php', 'public/.htaccess', 'public/.user.ini'];
$out = $root.'/storage/app/private/backups/live-code-'.date('Ymd').'.zip';
$work = str_replace('\\', '/', sys_get_temp_dir()).'/hrms-live-'.bin2hex(random_bytes(4)); // new folder, removed at the end

function fail(string $message): never
{
    fwrite(STDERR, "\nFAILED: $message\n");
    exit(1);
}

/** Every file below a folder, as paths relative to it with forward slashes. */
function filesIn(string $folder): Generator
{
    $walk = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS));
    foreach ($walk as $file) {
        if ($file->isFile()) {
            yield substr(str_replace('\\', '/', $file->getPathname()), strlen($folder) + 1);
        }
    }
}

function removeFolder(string $folder): void
{
    if (! is_dir($folder)) {
        return;
    }
    $walk = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($walk as $item) {
        if (! $item->isDir() || $item->isLink()) {
            @chmod($item->getPathname(), 0666);
            @unlink($item->getPathname());
        } else {
            @rmdir($item->getPathname());
        }
    }
    @rmdir($folder);
}

extension_loaded('zip') || fail('PHP has no zip extension. Enable "extension=zip" in php.ini.');
mkdir($work, 0777, true) || fail("Cannot create $work");
register_shutdown_function(fn () => removeFolder($work));

echo "1/3  Copying the application...\n";
foreach ($include as $item) {
    $source = "$root/$item";
    if (is_file($source)) {
        copy($source, "$work/$item") || fail("Cannot copy $item");

        continue;
    }
    if (! is_dir($source)) {
        continue;
    }
    foreach (filesIn($source) as $path) {
        $relative = "$item/$path";
        // Cache files made on this PC would name the development packages, and a local SQLite file is data: both stay here.
        if (in_array($relative, $serverOwned, true) || preg_match('~^bootstrap/cache/.*\.php$|\.sqlite$~', $relative)) {
            continue;
        }
        is_dir(dirname("$work/$relative")) || mkdir(dirname("$work/$relative"), 0777, true);
        copy("$source/$path", "$work/$relative") || fail("Cannot copy $relative");
    }
}
is_dir("$work/bootstrap/cache") || mkdir("$work/bootstrap/cache", 0777, true);

echo "2/3  Installing the production packages (this can take a few minutes)...\n";
$phar = dirname(PHP_BINARY).'/composer.phar';
$composer = is_file($phar) ? escapeshellarg(PHP_BINARY).' '.escapeshellarg($phar) : 'composer';
passthru($composer.' install --no-dev --no-scripts --prefer-dist --optimize-autoloader --no-interaction --no-progress --working-dir='.escapeshellarg($work), $code);
$code === 0 || fail('Composer did not finish. See its message above.');
is_file("$work/vendor/autoload.php") || fail('vendor/autoload.php was not created.');
$installed = json_decode(file_get_contents("$work/vendor/composer/installed.json"), true);
empty($installed['dev-package-names']) || fail('Development packages were installed.');

echo "3/3  Writing the zip...\n";
is_dir(dirname($out)) || mkdir(dirname($out), 0777, true);
$zip = new ZipArchive;
$zip->open($out, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true || fail("Cannot write $out");
$count = 0;
foreach (filesIn($work) as $path) {
    // Last guard: nothing secret and no data file may leave this PC.
    if (! str_starts_with($path, 'vendor/') && preg_match('~(^|/)\.env($|\.)|\.(sql|sqlite|zip)$~i', $path)) {
        $zip->unchangeAll();
        $zip->close();
        fail("$path must not be in the package.");
    }
    $zip->addFile("$work/$path", $path) || fail("Cannot add $path");
    $count++;
}
$zip->close() || fail("Cannot write $out");

printf("\nDone: %d files, %.1f MB\n%s\n", $count, filesize($out) / 1048576, str_replace('/', DIRECTORY_SEPARATOR, $out));
