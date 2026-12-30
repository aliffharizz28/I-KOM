<?php
// Bina pakej I-KOM untuk pelayan FTSM (https://fyp.ftsm.ukm.my/<folder>).
// Guna: php deploy/ftsm/build.php <folder-output-baharu>
// Hanya fail yang direkodkan dalam git disalin, jadi .env dan fail muat naik tidak pernah disertakan.

$repo = dirname(__DIR__, 2);
$out = $argv[1] ?? exit("Guna: php deploy/ftsm/build.php <folder-output-baharu>\n");
if (file_exists($out)) exit("Folder sudah wujud, pilih nama lain: $out\n");

$langkau = '#^(tests/|public/(index\.php|\.htaccess)$|public/pic/(students/|[a-z]?\d{5,}\.\w+$)|\.[^/]+(/|$)|(boost\.json|phpunit\.xml|package(-lock)?\.json|vite\.config\.js|README\.md)$)#i';

exec('git -C '.escapeshellarg($repo).' -c core.quotepath=off ls-files ikom', $fail, $kod);
if ($kod !== 0 || !$fail) exit("Gagal membaca senarai fail git\n");

// Fail baharu yang belum di-commit tidak akan disalin, dan laman akan gagal di pelayan
exec('git -C '.escapeshellarg($repo).' -c core.quotepath=off ls-files --others --exclude-standard ikom', $baharu);
if ($baharu) exit("Fail berikut belum ditambah ke git:\n  ".implode("\n  ", $baharu)."\n");

$salin = function (string $dari, string $ke) {
    if (!is_dir(dirname($ke))) mkdir(dirname($ke), 0775, true);
    copy($dari, $ke) || exit("Gagal menyalin $dari\n");
};

$jumlah = 0;
foreach ($fail as $f) {
    $rel = substr($f, 5);
    if (preg_match($langkau, $rel) || !is_file("$repo/$f")) continue;
    $salin("$repo/$f", str_starts_with($rel, 'public/') ? $out.'/'.substr($rel, 7) : "$out/ikom_app/$rel");
    $jumlah++;
}

$salin(__DIR__.'/index.php', "$out/index.php");
$salin(__DIR__.'/web.htaccess', "$out/.htaccess");
$salin(__DIR__.'/app.htaccess', "$out/ikom_app/.htaccess");

foreach (['fonts', 'framework/cache/data', 'framework/sessions', 'framework/views', 'logs', 'app/private/lampiran_tugasan', 'app/private/lampiran_penghantaran'] as $d) {
    $d = "$out/ikom_app/storage/$d";
    if (!is_dir($d)) mkdir($d, 0775, true);
    if (!glob("$d/{,.}[!.]*", GLOB_BRACE)) touch("$d/.gitignore"); // FTP tidak memuat naik folder kosong
}

$composer = getenv('COMPOSER_PHAR') ? escapeshellarg(PHP_BINARY).' '.escapeshellarg(getenv('COMPOSER_PHAR')) : 'composer';
passthru($composer.' install --no-dev --optimize-autoloader --no-interaction --no-progress --quiet --working-dir='.escapeshellarg("$out/ikom_app"), $kod);
if ($kod !== 0) exit("composer install gagal\n");

echo "Siap: $jumlah fail aplikasi dalam $out\nLetakkan .env pelayan di ikom_app/.env secara berasingan.\n";
