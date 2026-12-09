<?php
require __DIR__ . '/inc/bootstrap.php';
if ($u = user()) audit('LOGOUT', 'user', (int)$u['id']);
$_SESSION = [];
session_destroy();
redirect('login.php');
