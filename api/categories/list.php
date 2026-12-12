<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/bootstrap.php';

api_endpoint('GET', 'event.view', function (array $user, array $in): array {
    return ['message' => 'Categories loaded.', 'data' => ['items' => TicketService::categories(db())]];
});
