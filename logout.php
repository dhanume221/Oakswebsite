<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
// Clear user session
unset($_SESSION['user']);
unset($_SESSION['booking']);

session_destroy();

header('Location: index.php');
exit;
