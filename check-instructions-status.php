<?php
/**
 * Check FAQ and Advisor Custom Instructions
 */
require_once(__DIR__ . '/../../../wp-load.php');

header('Content-Type: text/plain; charset=utf-8');

echo "=== Custom Instructions Check ===\n\n";

// Check FAQ Instructions
$faq = get_option('dual_chatbot_faq_custom_instructions', false);
echo "FAQ Instructions:\n";
if ($faq === false) {
    echo "  ❌ NOT SET\n";
} else {
    echo "  ✅ SET (" . strlen($faq) . " chars)\n";
    echo "  First 200 chars: " . substr($faq, 0, 200) . "...\n";
}

echo "\n";

// Check Advisor Instructions
$advisor = get_option('dual_chatbot_advisor_custom_instructions', false);
echo "Advisor Instructions:\n";
if ($advisor === false) {
    echo "  ❌ NOT SET\n";
} else {
    echo "  ✅ SET (" . strlen($advisor) . " chars)\n";
    echo "  First 200 chars: " . substr($advisor, 0, 200) . "...\n";
}

echo "\n";

// Check Legacy
$legacy = get_option('dual_chatbot_custom_instructions', false);
echo "Legacy Instructions:\n";
if ($legacy === false) {
    echo "  ❌ NOT SET\n";
} else {
    echo "  ⚠️ SET (" . strlen($legacy) . " chars) - should be migrated\n";
}
