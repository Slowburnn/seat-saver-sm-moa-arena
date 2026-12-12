<?php
declare(strict_types=1);

final class CategoryService
{
    /** Changes the CURRENT price only. Sold tickets keep price_at_sale, so historical revenue never changes. */
    public static function update(PDO $db, array $actor, array $in): array
    {
        $id = v_int($in, 'id');
        $price = filter_var($in['price'] ?? null, FILTER_VALIDATE_FLOAT);
        if ($price === false || $price < 0 || $price > 1000000) {
            throw new ApiException(422, 'Please correct the highlighted fields.', ['price' => 'Enter a price between 0 and 1,000,000.']);
        }
        $color = isset($in['color']) && $in['color'] !== '' ? (string) $in['color'] : null;
        if ($color !== null && !preg_match('/^#[0-9a-fA-F]{6}$/', $color)) {
            throw new ApiException(422, 'Please correct the highlighted fields.', ['color' => 'Use a hex color like #d4af37.']);
        }
        $db->beginTransaction();
        try {
            $st = $db->prepare('SELECT category_name, price FROM ticket_categories WHERE id = :id FOR UPDATE');
            $st->execute([':id' => $id]);
            $cur = $st->fetch();
            if (!$cur) { throw new ApiException(404, 'Ticket category not found.'); }
            $db->prepare('UPDATE ticket_categories SET price = :p, color = COALESCE(:c, color) WHERE id = :id')->execute([':p' => $price, ':c' => $color, ':id' => $id]);
            ActivityService::log($db, $actor['id'], null, 'category:updated', "{$actor['username']} changed {$cur['category_name']} price from ₱" . number_format((float) $cur['price'], 2) . ' to ₱' . number_format($price, 2) . ' (future sales only).');
            $db->commit();
        } catch (Throwable $e) { $db->rollBack(); throw $e; }
        return array_values(array_filter(TicketService::categories($db), static fn ($c) => $c['id'] === $id))[0];
    }
}
