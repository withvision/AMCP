<?php
// Usage: php tests/toon_fuzz.php cases.json
require __DIR__ . '/../src/autoload.php';
use AudistoMcp\Toon\ToonEncoder;
$cases = json_decode(file_get_contents($argv[1]), true);
$fail = 0;
foreach ($cases as $i => $c) {
    $data = json_decode($c['json'], true);
    $got = ToonEncoder::encode($data);
    if ($got !== $c['toon']) {
        if ($fail++ < 5) { echo "MISMATCH #$i\nJSON: {$c['json']}\n--- expected\n{$c['toon']}\n--- got\n$got\n\n"; }
    }
}
echo count($cases) - $fail, '/', count($cases), " matched\n";
exit($fail ? 1 : 0);
