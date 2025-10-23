<?php
/**
 * Fix UTF-8 corrupted system prompts in rest-api.php
 */

$file = __DIR__ . '/includes/rest-api.php';
$content = file_get_contents($file);

// Fix corrupted characters
$replacements = [
    'ausschlieYlich' => 'ausschließlich',
    'f2r' => 'für',
    '2sterreichisches' => 'österreichisches',
    'Gemeinn2tzigkeits' => 'Gemeinnützigkeits',
    'h2flich' => 'höflich',
    'L2ndern' => 'Ländern',
    'Wissensausz2ge' => 'Wissensauszüge',
];

foreach ($replacements as $old => $new) {
    $count = 0;
    $content = str_replace($old, $new, $content, $count);
    if ($count > 0) {
        echo "Replaced '$old' → '$new' ($count times)\n";
    }
}

file_put_contents($file, $content);
echo "\nDone! UTF-8 prompts fixed.\n";
