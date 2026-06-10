<?php
require_once __DIR__ . '/includes/auth.php';
srp_logout($conn);
srp_redirect('/index.php?msg=logged_out');
