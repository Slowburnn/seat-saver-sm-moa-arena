<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/bootstrap.php';

api_endpoint('POST', 'category.manage', function (array $user, array $in): array {
    $c = CategoryService::update(db(), $user, $in);
    return ['message' => "{$c['category_name']} price updated for future sales.", 'data' => ['category' => $c], 'event' => 'category:updated'];
});
