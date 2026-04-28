<?php
/**
 * logout.php  —  Destroy session and redirect to login
 */
define('APP_ROOT', __DIR__);
require_once APP_ROOT . '/config/config.php';
require_once APP_ROOT . '/includes/session.php';
require_once APP_ROOT . '/includes/auth.php';

logoutUser();

header('Location: ' . APP_URL . '/index.php');
exit;
