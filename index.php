<?php
declare(strict_types=1);
// Entry point: send visitors to the dashboard (which redirects to the login page when not signed in).
header('Location: dashboard.php', true, 302);
exit;
