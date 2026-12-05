<?php
/**
 * Checks which package addresses the updater accepts. Run: php tests/updater-url.php
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

define('ABSPATH', __DIR__ . '/');
require dirname(__DIR__) . '/includes/updater.php';

$cases = [
    'https://github.com/Tuonetti/wp-edits/releases/download/v1.1.0/wp-edits-by-tuonetti.zip' => true,
    'https://github.com/Tuonetti/wp-edits/releases/download/v10.20.30/wp-edits-by-tuonetti.zip' => true,
    'http://github.com/Tuonetti/wp-edits/releases/download/v1.1.0/wp-edits-by-tuonetti.zip' => false,
    'https://github.com/Tuonetti/wp-edits-fork/releases/download/v1.1.0/wp-edits-by-tuonetti.zip' => false,
    'https://github.com/Someone/wp-edits/releases/download/v1.1.0/wp-edits-by-tuonetti.zip' => false,
    'https://github.com/Tuonetti/wp-edits/releases/download/v1.1.0/other.zip' => false,
    'https://github.com/Tuonetti/wp-edits/releases/download/v1.1.0/../../../x/wp-edits-by-tuonetti.zip' => false,
    'https://github.com/Tuonetti/wp-edits/releases/download/v1.1.0/wp-edits-by-tuonetti.zip?x=1' => false,
    'https://github.com/Tuonetti/wp-edits/releases/download/v1.1.0/wp-edits-by-tuonetti.zip#x' => false,
    'https://github.com.evil.example/Tuonetti/wp-edits/releases/download/v1.1.0/wp-edits-by-tuonetti.zip' => false,
    '' => false,
];

$failed = 0;
foreach ($cases as $url => $expected) {
    $got = wpe_tuo_is_trusted_package_url($url);
    $mark = $got === $expected ? 'ok' : 'not ok';
    if ($got !== $expected) {
        $failed++;
    }
    echo "{$mark} - " . ($expected ? 'accepts ' : 'refuses ') . ($url === '' ? '(empty)' : $url) . "\n";
}

if ($failed > 0) {
    fwrite(STDERR, "{$failed} case(s) failed\n");
    exit(1);
}
echo "All updater address checks passed\n";
