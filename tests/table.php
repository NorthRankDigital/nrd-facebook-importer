<?php
/** Prints how the matcher judged every pair: php tests/table.php */
require __DIR__ . '/wp-stub.php';
require __DIR__ . '/lib.php';
spl_autoload_register(function ($class) {
  require dirname(__DIR__) . '/inc/' . str_replace('\\', '/', substr($class, strlen('NrdFacebookImporter\\Inc\\'))) . '.php';
});
require __DIR__ . '/test-matching.php';
$words = array('sure' => 'Merged', 'unsure' => 'Needs a look', 'different' => 'Both shown');
echo "| Pair | Really | Result | Score |\n|---|---|---|---|\n";
foreach (judge_pairs() as list($label, $truth, $verdict, $score)) {
  echo "| $label | " . ($truth === 'same' ? 'one event' : 'two events') . " | {$words[$verdict]} | $score |\n";
}
