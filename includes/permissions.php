<?php
declare(strict_types=1);

const ROLE_ADMIN = 'administrator';
const ROLE_MANAGER = 'event_manager';
const ROLE_STAFF = 'ticket_staff';

function role_labels(): array
{
    return [ROLE_ADMIN => 'Administrator', ROLE_MANAGER => 'Event Manager', ROLE_STAFF => 'Ticket Staff'];
}

/** The single source of truth for authorization. Every API endpoint names one permission from this map. */
function role_permissions(): array
{
    $staff = ['event.view', 'ticket.view', 'ticket.sell', 'ticket.reserve', 'ticket.release', 'ticket.checkin', 'ticket.validate', 'activity.view'];
    $manager = array_merge($staff, ['event.manage', 'event.lifecycle', 'ticket.cancel', 'report.view', 'category.view']);
    $admin = array_merge($manager, ['staff.manage', 'category.manage']);
    return [ROLE_STAFF => $staff, ROLE_MANAGER => $manager, ROLE_ADMIN => $admin];
}

function user_can(string $role, string $permission): bool
{
    return in_array($permission, role_permissions()[$role] ?? [], true);
}
