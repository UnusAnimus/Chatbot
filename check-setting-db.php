<?php
/**
 * Direct DB check for max message length
 */

$mysqli = new mysqli('localhost', 'root', '', 'wordpress');

if ($mysqli->connect_error) {
    die("Connection failed: " . $mysqli->connect_error);
}

echo "=== Checking wp_options for max_message_length ===\n\n";

$result = $mysqli->query("SELECT option_value FROM wp_options WHERE option_name = 'dual_chatbot_max_message_length'");

if ($result && $result->num_rows > 0) {
    $row = $result->fetch_assoc();
    echo "Current Setting: " . $row['option_value'] . "\n";
    
    $max = (int) $row['option_value'];
    $test = "Was muss § 10 enthalten und warum braucht jeder Verein eine Projektbeschreibung?";
    
    echo "\nTest message: " . $test . "\n";
    echo "Length: " . mb_strlen($test, 'UTF-8') . " characters\n";
    echo "Max allowed: " . $max . " characters\n";
    
    if (mb_strlen($test) > $max) {
        $truncated = mb_substr($test, 0, $max, 'UTF-8');
        echo "\n🔴 TRUNCATION OCCURS!\n";
        echo "Truncated to: " . $truncated . "\n";
    } else {
        echo "\n✅ Message would NOT be truncated.\n";
    }
} else {
    echo "Setting NOT found in database. Using default (2000).\n";
}

$mysqli->close();
