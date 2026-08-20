<?php
/**
 * room_helpers.php
 * Shared functions for Date-Based Room Inventory Management.
 * 
 * Room availability is calculated dynamically based on stay date ranges:
 * A room is unavailable if an active booking overlaps with [check_in, check_out]
 * or if a 15-minute checkout lock is currently active.
 */

/**
 * Release all expired payment locks (status=2 past lock_expires_at).
 */
function release_expired_locks(PDO $pdo): void
{
    try {
        // 1. Find all room rows with an expired payment lock
        $expiredStmt = $pdo->query(
            "SELECT lock_session_id, current_booking_id
             FROM room_inventory
             WHERE status = 2
               AND lock_expires_at IS NOT NULL
               AND lock_expires_at < NOW()"
        );
        $expired = $expiredStmt->fetchAll(PDO::FETCH_ASSOC);

        if (!empty($expired)) {
            // 2. Cancel corresponding pending bookings
            $bookingIds = array_filter(array_column($expired, 'current_booking_id'));
            if (!empty($bookingIds)) {
                $placeholders = implode(',', array_fill(0, count($bookingIds), '?'));
                $pdo->prepare(
                    "UPDATE bookings
                     SET payment_status = 'cancelled'
                     WHERE id IN ($placeholders) AND payment_status = 'pending'"
                )->execute(array_values($bookingIds));
            }

            // Also cancel stale pending bookings > 15 minutes old
            $pdo->exec(
                "UPDATE bookings
                 SET payment_status = 'cancelled'
                 WHERE payment_status = 'pending'
                   AND created_at < DATE_SUB(NOW(), INTERVAL 15 MINUTE)"
            );

            // 3. Release room inventory rows back to available (status=1)
            $pdo->exec(
                "UPDATE room_inventory
                 SET status = 1, lock_expires_at = NULL, lock_session_id = NULL, current_booking_id = NULL
                 WHERE status = 2
                   AND lock_expires_at IS NOT NULL
                   AND lock_expires_at < NOW()"
            );
        }
    } catch (PDOException $e) {
        // Non-fatal; log silently
    }
}

/**
 * Get total physical room count for a given room category.
 */
function get_total_room_count(PDO $pdo, string $roomType): int
{
    try {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM room_inventory WHERE room_type = ?");
        $stmt->execute([$roomType]);
        return (int) $stmt->fetchColumn();
    } catch (PDOException $e) {
        return 0;
    }
}

/**
 * Get count of available rooms for a room category between check-in and check-out dates.
 * A room is unavailable if:
 * 1. A confirmed 'paid' booking overlaps the requested stay dates, or an active 'pending' booking overlaps (< 15 min old).
 */
function get_available_count(PDO $pdo, string $roomType, string $checkIn = '', string $checkOut = '', ?string $excludeSessionId = null, ?int $excludeUserId = null, array $excludeBookingIds = []): int
{
    try {
        // First release any expired locks or stale pending bookings
        release_expired_locks($pdo);

        $totalRooms = get_total_room_count($pdo, $roomType);
        if ($totalRooms === 0) {
            return 0;
        }

        if (empty($checkIn)) {
            $checkIn = date('Y-m-d');
        }
        if (empty($checkOut)) {
            $checkOut = date('Y-m-d', strtotime($checkIn . ' +1 day'));
        }

        $effCheckIn = $checkIn;
        $effCheckOut = (strtotime($checkOut) <= strtotime($checkIn))
            ? date('Y-m-d', strtotime($checkIn . ' +1 day'))
            : $checkOut;

        // Count overlapping confirmed ('paid') or active ('pending') bookings
        $query = "
            SELECT COUNT(*) 
            FROM bookings 
            WHERE room_type = ? 
              AND (
                payment_status = 'paid' 
                OR (payment_status = 'pending' AND created_at >= DATE_SUB(NOW(), INTERVAL 15 MINUTE))
              )
              AND check_in < ? 
              AND IF(check_out <= check_in, DATE_ADD(check_in, INTERVAL 1 DAY), check_out) > ?
        ";
        $params = [$roomType, $effCheckOut, $effCheckIn];

        if ($excludeUserId !== null && $excludeUserId > 0) {
            $query .= " AND (user_id IS NULL OR user_id != ?)";
            $params[] = $excludeUserId;
        }

        if (!empty($excludeBookingIds)) {
            $placeholders = implode(',', array_fill(0, count($excludeBookingIds), '?'));
            $query .= " AND id NOT IN ($placeholders)";
            $params = array_merge($params, array_values($excludeBookingIds));
        }

        $bookingStmt = $pdo->prepare($query);
        $bookingStmt->execute($params);
        $bookedCount = (int) $bookingStmt->fetchColumn();

        $available = $totalRooms - $bookedCount;
        return max(0, $available);

    } catch (PDOException $e) {
        return 0;
    }
}

/**
 * Attempt to lock $qty rooms of a given type for 15 minutes for specified stay dates.
 */
function lock_rooms(PDO $pdo, string $roomType, int $qty, string $sessionId, string $checkIn = '', string $checkOut = '', ?int $userId = null, array $excludeInventoryIds = []): array
{
    release_expired_locks($pdo);

    // Check if rooms are available for these specific stay dates
    $avail = get_available_count($pdo, $roomType, $checkIn, $checkOut, $sessionId, $userId);
    if ($avail < $qty) {
        return [];
    }

    $lockedIds = [];
    try {
        $query = "
            SELECT id FROM room_inventory 
            WHERE room_type = ? 
              AND (status = 1 OR status = 0 OR lock_expires_at IS NULL OR lock_expires_at < NOW() OR lock_session_id = ?)
        ";
        $params = [$roomType, $sessionId];

        if (!empty($excludeInventoryIds)) {
            $placeholders = implode(',', array_fill(0, count($excludeInventoryIds), '?'));
            $query .= " AND id NOT IN ($placeholders)";
            $params = array_merge($params, array_values($excludeInventoryIds));
        }

        $query .= " ORDER BY (lock_session_id = ?) DESC, id ASC LIMIT " . (int) $qty;
        $params[] = $sessionId;

        $stmt = $pdo->prepare($query);
        $stmt->execute($params);
        $candidateIds = $stmt->fetchAll(PDO::FETCH_COLUMN);

        if (count($candidateIds) < $qty) {
            return [];
        }

        $updatePlaceholders = implode(',', array_fill(0, count($candidateIds), '?'));
        $updateParams = array_merge([$sessionId], $candidateIds);
        $updateStmt = $pdo->prepare("
            UPDATE room_inventory 
            SET status = 2, 
                lock_expires_at = DATE_ADD(NOW(), INTERVAL 15 MINUTE), 
                lock_session_id = ? 
            WHERE id IN ($updatePlaceholders)
        ");
        $updateStmt->execute($updateParams);

        $lockedIds = array_map('intval', $candidateIds);
    } catch (PDOException $e) {
        return [];
    }

    return $lockedIds;
}

/**
 * Confirm rooms after successful payment.
 * Releases temporary checkout lock (status 2) so rooms stay date-locked via paid bookings table.
 */
function confirm_rooms(PDO $pdo, string $sessionId, int $bookingId): void
{
    try {
        $pdo->prepare(
            "UPDATE room_inventory
             SET status = 1,
                 lock_expires_at = NULL,
                 lock_session_id = NULL,
                 current_booking_id = NULL
             WHERE lock_session_id = ? AND status = 2"
        )->execute([$sessionId]);
    } catch (PDOException $e) {
        // Log silently
    }
}

/**
 * Release rooms by specific inventory IDs.
 */
function release_rooms_by_ids(PDO $pdo, array $ids): void
{
    if (empty($ids)) return;
    try {
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $pdo->prepare(
            "UPDATE room_inventory
             SET status = 1, lock_expires_at = NULL, lock_session_id = NULL, current_booking_id = NULL
             WHERE id IN ($placeholders)"
        )->execute($ids);
    } catch (PDOException $e) {
        // Log silently
    }
}

/**
 * Release rooms tied to a specific booking (Vacate Process).
 */
function release_rooms_by_booking(PDO $pdo, int $bookingId): void
{
    try {
        $pdo->prepare(
            "UPDATE room_inventory
             SET status = 1, lock_expires_at = NULL, lock_session_id = NULL, current_booking_id = NULL
             WHERE current_booking_id = ?"
        )->execute([$bookingId]);
    } catch (PDOException $e) {
        // Log silently
    }
}

/**
 * Vacate room by room inventory ID.
 * Sets status = 1 (Available) and current_booking_id = NULL.
 */
function vacate_room_by_inventory_id(PDO $pdo, int $inventoryId): void
{
    try {
        $pdo->prepare(
            "UPDATE room_inventory
             SET status = 1, lock_expires_at = NULL, lock_session_id = NULL, current_booking_id = NULL
             WHERE id = ?"
        )->execute([$inventoryId]);
    } catch (PDOException $e) {
        // Log silently
    }
}

/**
 * Release any locks held by a given session.
 */
function release_rooms_by_session(PDO $pdo, string $sessionId): void
{
    try {
        $pdo->prepare(
            "UPDATE room_inventory
             SET status = 1, lock_expires_at = NULL, lock_session_id = NULL
             WHERE lock_session_id = ? AND status = 2"
        )->execute([$sessionId]);
    } catch (PDOException $e) {
        // Log silently
    }
}

/**
 * Get lock expiry timestamp for current session.
 */
function get_lock_expiry(PDO $pdo, string $sessionId): ?int
{
    try {
        $stmt = $pdo->prepare(
            "SELECT MIN(UNIX_TIMESTAMP(lock_expires_at))
             FROM room_inventory
             WHERE lock_session_id = ? AND status = 2"
        );
        $stmt->execute([$sessionId]);
        $ts = $stmt->fetchColumn();
        return $ts !== false && $ts !== null ? (int) $ts : null;
    } catch (PDOException $e) {
        return null;
    }
}

/**
 * Cancel a pending booking and immediately release any inventory locks/holds.
 */
function cancel_and_release_booking(PDO $pdo, int $bookingId, int $userId): bool
{
    try {
        // Fetch booking to verify ownership and pending status
        $stmt = $pdo->prepare("SELECT id, payment_status, room_type FROM bookings WHERE id = ? AND user_id = ?");
        $stmt->execute([$bookingId, $userId]);
        $bk = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$bk || $bk['payment_status'] !== 'pending') {
            return false;
        }

        $roomType = $bk['room_type'];

        // 1. Mark booking status as cancelled
        $updateStmt = $pdo->prepare("UPDATE bookings SET payment_status = 'cancelled' WHERE id = ? AND user_id = ?");
        $updateStmt->execute([$bookingId, $userId]);

        // 2. Release inventory locks/holds specifically for this booking ID or room_type + session
        $pdo->prepare(
            "UPDATE room_inventory
             SET status = 1, lock_expires_at = NULL, lock_session_id = NULL, current_booking_id = NULL
             WHERE current_booking_id = ? OR (room_type = ? AND status = 2 AND lock_session_id = ?)"
        )->execute([$bookingId, $roomType, session_id()]);

        return true;
    } catch (PDOException $e) {
        return false;
    }
}

/**
 * Get full inventory list for admin dashboard.
 */
function get_inventory_summary(PDO $pdo): array
{
    try {
        $stmt = $pdo->query(
            "SELECT ri.*,
                    b.name AS guest_name, b.check_in, b.check_out
             FROM room_inventory ri
             LEFT JOIN bookings b ON b.id = ri.current_booking_id
             ORDER BY ri.room_type, ri.room_number"
        );
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        return [];
    }
}

/**
 * Formats a raw numeric booking ID into standard OAKSBK series (e.g., 1 -> OAKSBK0001).
 * Minimum length is 4 digits, zero-padded.
 *
 * @param int|string|null $id
 * @return string
 */
function format_booking_ref($id): string
{
    if (empty($id)) {
        return '';
    }
    if (is_numeric($id)) {
        return 'OAKSBK' . str_pad((string)(int)$id, 4, '0', STR_PAD_LEFT);
    }
    if (stripos((string)$id, 'OAKSBK') !== false) {
        return strtoupper(trim((string)$id));
    }
    return (string)$id;
}

/**
 * Extracts raw numeric booking ID from reference string (e.g., OAKSBK0001 -> 1).
 *
 * @param int|string $ref
 * @return int|string
 */
function parse_booking_ref($ref)
{
    $refStr = trim((string)$ref);
    if (is_numeric($refStr)) {
        return (int)$refStr;
    }
    if (preg_match('/OAKSBK(\d+)/i', $refStr, $matches)) {
        return (int)$matches[1];
    }
    return $ref;
}

