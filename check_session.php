<?php
session_start();
echo "<pre>";
echo "SESSION CONTENTS:\n";
print_r($_SESSION);
echo "\n\n";
echo "SESSION ID: " . session_id() . "\n";
echo "</pre>";
?>