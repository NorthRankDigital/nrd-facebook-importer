<?php
/**
 * Runs every tests/test-*.php file. Usage: php tests/run.php [filter]
 */
error_reporting(E_ALL);
ini_set('display_errors', '1');
ini_set('log_errors', '0');

require __DIR__ . '/wp-stub.php';
require __DIR__ . '/lib.php';

spl_autoload_register(function ($class) {
  $prefix = 'NrdFacebookImporter\\Inc\\';
  if (strpos($class, $prefix) === 0) {
    $file = dirname(__DIR__) . '/inc/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (file_exists($file)) {
      require $file;
    }
  }
});

set_error_handler(function ($level, $message, $file, $line) {
  if (error_reporting() & $level) {
    throw new ErrorException($message, 0, $level, $file, $line);
  }
  return false;
});

foreach (glob(__DIR__ . '/test-*.php') as $file) {
  require $file;
}

$filter = isset($argv[1]) ? $argv[1] : '';
$passed = 0;
$failed = 0;
foreach ($GLOBALS['tests'] as list($name, $fn)) {
  if ($filter !== '' && stripos($name, $filter) === false) {
    continue;
  }
  Stub::reset();
  try {
    $fn();
    $passed++;
    echo "ok   $name\n";
  } catch (Throwable $e) {
    $failed++;
    echo "FAIL $name\n     " . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ")\n";
  }
}
echo "\n$passed passed, $failed failed\n";
exit($failed ? 1 : 0);
