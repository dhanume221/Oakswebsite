<?php
/**
 * API Endpoint: Real-Time Date-Based Room Availability Checker
 * Returns availability count for a specific room type or all room types for a date range.
 * 
 * GET /api_check_availability.php?room_type=all&check_in=2026-08-24&check_out=2026-08-25
 * GET /api_check_availability.php?room_type=Standard&check_in=2026-08-24&check_out=2026-08-25
 */

header('Content-Type: application/json');

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/room_helpers.php';

// Release expired locks first
release_expired_locks($pdo);

$roomType = trim($_GET['room_type'] ?? 'all');
$checkIn  = trim($_GET['check_in'] ?? date('Y-m-d'));
$checkOut = trim($_GET['check_out'] ?? date('Y-m-d', strtotime('+1 day')));
if (empty($checkOut) || strtotime($checkOut) <= strtotime($checkIn)) {
    $checkOut = date('Y-m-d', strtotime($checkIn . ' +1 day'));
}

if (empty($roomType) || strtolower($roomType) === 'all') {
    // Fetch all active room categories from database
    try {
        $stmt = $pdo->query("SELECT room_name FROM rooms");
        $categories = $stmt->fetchAll(PDO::FETCH_COLUMN);
    } catch (PDOException $e) {
        $categories = ['Standard', 'Junior Suite', 'Premium Triple', 'Executive Suite'];
    }

    $roomsResult = [];
    foreach ($categories as $cat) {
        $totalRooms = get_total_room_count($pdo, $cat);
        $availableRooms = get_available_count($pdo, $cat, $checkIn, $checkOut);
        $roomsResult[$cat] = [
            'total_rooms' => $totalRooms,
            'available_rooms' => $availableRooms,
            'is_available' => ($availableRooms > 0)
        ];
    }

    echo json_encode([
        'success' => true,
        'check_in' => $checkIn,
        'check_out' => $checkOut,
        'rooms' => $roomsResult
    ]);
    exit;
}

$totalRooms = get_total_room_count($pdo, $roomType);
$availableRooms = get_available_count($pdo, $roomType, $checkIn, $checkOut);

echo json_encode([
    'success' => true,
    'room_type' => $roomType,
    'check_in' => $checkIn,
    'check_out' => $checkOut,
    'total_rooms' => $totalRooms,
    'available_rooms' => $availableRooms,
    'is_available' => ($availableRooms > 0)
]);

