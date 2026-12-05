<?php
/**
 * Repository smoke checks. Run: php tests/smoke-structure.php
 *
 * @package WP_Edits_By_Tuonetti
 */

declare(strict_types=1);

$root = dirname(__DIR__);

function ok(bool $condition, string $message): void
{
    if (! $condition) {
        fwrite(STDERR, "not ok - {$message}\n");
        exit(1);
    }

    echo "ok - {$message}\n";
}

ok(is_file($root . '/wp-edits-by-tuonetti.php'), 'plugin bootstrap exists');
ok(is_file($root . '/uninstall.php'), 'uninstall file exists');
ok(is_file($root . '/includes/class-feature-registry.php'), 'feature registry exists');
ok(is_file($root . '/includes/class-upgrade.php'), 'upgrade routine exists');
ok(is_file($root . '/includes/updater.php'), 'updater exists');
ok(is_dir($root . '/features'), 'features directory exists');

$bootstrap = (string) file_get_contents($root . '/wp-edits-by-tuonetti.php');
ok(false !== strpos($bootstrap, 'Plugin Name:'), 'bootstrap declares plugin name');
ok(false !== strpos($bootstrap, 'License:           GPL-2.0-or-later'), 'bootstrap declares the license');
ok(false !== strpos($bootstrap, 'Update URI:'), 'bootstrap declares Update URI, so WordPress.org never updates it');
preg_match('/^\s*\*\s*Version:\s*(\S+)/m', $bootstrap, $header);
preg_match("/define\(\s*'WPE_TUO_VERSION',\s*'([^']+)'/", $bootstrap, $constant);
ok(isset($header[1], $constant[1]) && $header[1] === $constant[1], 'Version header matches WPE_TUO_VERSION');

$features = glob($root . '/features/*.php') ?: [];
ok(count($features) === 12, 'all 12 feature modules are present');

// Nothing that holds a credential may come back.
$own = array_merge(
    [$root . '/wp-edits-by-tuonetti.php', $root . '/uninstall.php'],
    glob($root . '/includes/*.php') ?: [],
    glob($root . '/includes/admin/*.php') ?: [],
    $features
);
foreach ($own as $file) {
    $code = (string) file_get_contents($file);
    ok(! preg_match('/github_pat_|ghp_[A-Za-z0-9]{20}|setAuthentication\s*\(/', $code), basename($file) . ' holds no token or update authentication');
    ok(! preg_match('/\btuonetti-dev\b/', $code) || basename($file) === 'class-upgrade.php', basename($file) . ' has no shared default access key');
}

echo "All smoke checks passed\n";
