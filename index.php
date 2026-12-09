<?php
require __DIR__ . '/inc/bootstrap.php';
redirect(user() ? 'dashboard.php' : 'login.php');
