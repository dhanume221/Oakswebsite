<?php
require_once __DIR__ . '/config.php';

$success = false;
$msg = '';

try {
    // Connect to MySQL server first (without database selected)
    $dsn_no_db = "mysql:host={$db_config['host']};charset=utf8mb4";
    $pdo_init = new PDO($dsn_no_db, $db_config['user'], $db_config['pass']);
    $pdo_init->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // Create database
    $pdo_init->exec("CREATE DATABASE IF NOT EXISTS `{$db_config['dbname']}` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");
    $msg .= "• MySQL Database `{$db_config['dbname']}` verified/created.<br>";

    // Connect to database
    $dsn = "mysql:host={$db_config['host']};dbname={$db_config['dbname']};charset=utf8mb4";
    $pdo = new PDO($dsn, $db_config['user'], $db_config['pass']);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // Create users table
    $sql_users = "CREATE TABLE IF NOT EXISTS users (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(255) NOT NULL,
        email VARCHAR(255) NOT NULL UNIQUE,
        mobile VARCHAR(20) NOT NULL DEFAULT '',
        password VARCHAR(255) NOT NULL DEFAULT '',
        role ENUM('user', 'admin') NOT NULL DEFAULT 'user',
        bio TEXT DEFAULT NULL,
        profile_picture VARCHAR(500) DEFAULT NULL,
        reset_token VARCHAR(255) DEFAULT NULL,
        reset_expires_at DATETIME DEFAULT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;";
    $pdo->exec($sql_users);
    $msg .= "• <code>users</code> table created/verified.<br>";

    // Migrate: add bio / profile_picture / reset_token / reset_expires_at columns if missing
    foreach (['bio TEXT DEFAULT NULL', 'profile_picture VARCHAR(500) DEFAULT NULL', 'reset_token VARCHAR(255) DEFAULT NULL', 'reset_expires_at DATETIME DEFAULT NULL'] as $colDef) {
        $colName = explode(' ', $colDef)[0];
        try {
            $pdo->exec("ALTER TABLE users ADD COLUMN $colDef");
            $msg .= "• Added column <code>$colName</code> to users.<br>";
        } catch (PDOException $e) { /* column already exists */
        }
    }

    // Seed default admin user if not exists
    $adminEmail = 'admin@oaksresidency.com';
    $stmtAdmin = $pdo->prepare("SELECT id FROM users WHERE email = ?");
    $stmtAdmin->execute([$adminEmail]);
    if (!$stmtAdmin->fetch()) {
        $adminPass = password_hash('Admin@1234', PASSWORD_DEFAULT);
        $stmtInsertAdmin = $pdo->prepare("INSERT INTO users (name, email, mobile, password, role) VALUES (?, ?, ?, ?, 'admin')");
        $stmtInsertAdmin->execute(['System Administrator', $adminEmail, '9876543210', $adminPass]);
        $msg .= "• Default Admin user created (`admin@oaksresidency.com` / `Admin@1234`).<br>";
    } else {
        $msg .= "• Admin user already exists (`admin@oaksresidency.com`).<br>";
    }

    // Create rooms table
    $sql_rooms = "CREATE TABLE IF NOT EXISTS rooms (
        id INT AUTO_INCREMENT PRIMARY KEY,
        room_name VARCHAR(100) NOT NULL UNIQUE,
        price_single DECIMAL(10,2) NULL,
        price_double DECIMAL(10,2) NULL,
        price_triple DECIMAL(10,2) NULL,
        max_adults INT NOT NULL DEFAULT 2,
        max_children INT NOT NULL DEFAULT 1
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;";
    $pdo->exec($sql_rooms);

    // Add max_adults/max_children columns if upgrading from older schema
    $existingCols = $pdo->query("SHOW COLUMNS FROM rooms")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('max_adults', $existingCols)) {
        $pdo->exec("ALTER TABLE rooms ADD COLUMN max_adults INT NOT NULL DEFAULT 2, ADD COLUMN max_children INT NOT NULL DEFAULT 1");
    }

    // Seed default room prices if the rooms table is empty
    $count = $pdo->query("SELECT COUNT(*) FROM rooms")->fetchColumn();
    if ($count == 0) {
        $stmt = $pdo->prepare("INSERT INTO rooms (room_name, price_single, price_double, price_triple, max_adults, max_children) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->execute(['Standard', 2500.00, null, null, 2, 1]);
        $stmt->execute(['Junior Suite', 2800.00, null, null, 2, 1]);
        $stmt->execute(['Premium Triple', 3000.00, null, null, 3, 0]);
        $stmt->execute(['Executive Suite', 3500.00, null, null, 2, 1]);
        $msg .= "• Default room prices inserted into rooms table.<br>";
    } else {
        // Update existing prices to new values
        $upd = $pdo->prepare("UPDATE rooms SET price_single=?, price_double=NULL, price_triple=NULL, max_adults=?, max_children=? WHERE room_name=?");
        $upd->execute([2500.00, 2, 1, 'Standard']);
        $upd->execute([2800.00, 2, 1, 'Junior Suite']);
        $upd->execute([3000.00, 3, 0, 'Premium Triple']);
        $upd->execute([3500.00, 2, 1, 'Executive Suite']);
        $msg .= "• Room prices updated to new values.<br>";
    }

    // Create bookings table
    $sql_bookings = "CREATE TABLE IF NOT EXISTS bookings (
        id INT AUTO_INCREMENT PRIMARY KEY,
        booking_reference VARCHAR(50) NULL,
        user_id INT NULL,
        name VARCHAR(255) NOT NULL,
        email VARCHAR(255) NOT NULL,
        check_in DATE NOT NULL,
        check_out DATE NOT NULL,
        room_type VARCHAR(100) NOT NULL,
        guests INT NOT NULL,
        total_price DECIMAL(10,2) NOT NULL,
        payment_status VARCHAR(50) NOT NULL DEFAULT 'pending',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 AUTO_INCREMENT=1;";
    $pdo->exec($sql_bookings);

    // Check if user_id column exists in bookings table if it was created previously without user_id
    $columns = $pdo->query("SHOW COLUMNS FROM bookings")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('booking_reference', $columns)) {
        $pdo->exec("ALTER TABLE bookings ADD COLUMN booking_reference VARCHAR(50) NULL AFTER id");
        $msg .= "• Added `booking_reference` column to `bookings` table.<br>";
    }

    if (!in_array('group_reference', $columns)) {
        $pdo->exec("ALTER TABLE bookings ADD COLUMN group_reference VARCHAR(50) NULL AFTER booking_reference");
        $msg .= "• Added `group_reference` column to `bookings` table.<br>";
    }

    if (!in_array('user_id', $columns)) {
        $pdo->exec("ALTER TABLE bookings ADD COLUMN user_id INT NULL AFTER id, ADD CONSTRAINT fk_bookings_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL");
        $msg .= "• Added `user_id` foreign key column to `bookings` table.<br>";
    }

    if (!in_array('razorpay_order_id', $columns)) {
        $pdo->exec("ALTER TABLE bookings ADD COLUMN razorpay_order_id VARCHAR(255) NULL, ADD COLUMN razorpay_payment_id VARCHAR(255) NULL, ADD COLUMN razorpay_signature VARCHAR(255) NULL");
        $msg .= "• Added Razorpay tracking columns to `bookings` table.<br>";
    }

    // Backfill any missing booking reference numbers with standard series OAKSBK0001
    $pdo->exec("UPDATE bookings SET booking_reference = CONCAT('OAKSBK', LPAD(id, 4, '0')) WHERE booking_reference IS NULL OR booking_reference = ''");
    $pdo->exec("UPDATE bookings SET group_reference = booking_reference WHERE group_reference IS NULL OR group_reference = ''");
    $msg .= "• `bookings` table created/verified (Booking reference series starting from `OAKSBK0001`).<br>";

    // Create room_inventory table
    // status: 1=available, 2=processing/locked (15 min), 0=occupied (paid)
    $sql_inventory = "CREATE TABLE IF NOT EXISTS room_inventory (
        id INT AUTO_INCREMENT PRIMARY KEY,
        room_type VARCHAR(100) NOT NULL,
        room_number VARCHAR(20) NOT NULL,
        status TINYINT NOT NULL DEFAULT 1,
        lock_expires_at DATETIME NULL,
        lock_session_id VARCHAR(128) NULL,
        current_booking_id INT NULL,
        UNIQUE KEY uq_room_number (room_type, room_number),
        FOREIGN KEY (current_booking_id) REFERENCES bookings(id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;";
    $pdo->exec($sql_inventory);

    // Seed room inventory if empty
    $invCount = $pdo->query("SELECT COUNT(*) FROM room_inventory")->fetchColumn();
    if ($invCount == 0) {
        $invStmt = $pdo->prepare("INSERT IGNORE INTO room_inventory (room_type, room_number, status) VALUES (?, ?, 1)");
        $invStmt->execute(['Standard', '101']);
        $invStmt->execute(['Standard', '102']);
        $invStmt->execute(['Standard', '103']);
        $invStmt->execute(['Standard', '104']);
        $invStmt->execute(['Junior Suite', 'JS-1']);
        $invStmt->execute(['Junior Suite', 'JS-2']);
        $invStmt->execute(['Junior Suite', 'JS-3']);
        $invStmt->execute(['Premium Triple', 'PT-1']);
        $invStmt->execute(['Executive Suite', 'ES-1']);
        $msg .= "• Room inventory seeded (9 physical rooms).<br>";
    } else {
        // Release any stale expired locks from a previous run
        $pdo->exec("UPDATE room_inventory SET status=1, lock_expires_at=NULL, lock_session_id=NULL WHERE status=2 AND lock_expires_at < NOW()");
        $msg .= "• Room inventory verified. Expired locks released.<br>";
    }

    $msg .= "&bull; <code>room_inventory</code> table created/verified.<br>";

    // ── MySQL Scheduled Event: auto-cancel expired pending bookings ───────────
    // This runs INSIDE MySQL every minute, regardless of web traffic.
    try {
        // Enable the event scheduler globally (requires SUPER privilege)
        $pdo->exec("SET GLOBAL event_scheduler = ON");
        $msg .= "&bull; MySQL Event Scheduler enabled.<br>";
    } catch (PDOException $e) {
        $msg .= "&bull; <em>Note: Could not enable Event Scheduler globally (may need SUPER privilege). The event will still be created and will run when the scheduler is already on.</em><br>";
    }

    try {
        // Drop old event if exists and recreate (idempotent)
        $pdo->exec("DROP EVENT IF EXISTS oaks_cancel_expired_bookings");

        $pdo->exec("
            CREATE EVENT oaks_cancel_expired_bookings
            ON SCHEDULE EVERY 1 MINUTE
            COMMENT 'Auto-cancels pending bookings whose 15-min payment lock has expired'
            DO BEGIN
                -- Step 1: Cancel pending bookings linked to expired room locks
                UPDATE bookings b
                INNER JOIN room_inventory ri ON ri.current_booking_id = b.id
                SET b.payment_status = 'cancelled'
                WHERE ri.status = 2
                  AND ri.lock_expires_at IS NOT NULL
                  AND ri.lock_expires_at < NOW()
                  AND b.payment_status = 'pending';

                -- Step 2: Cancel any remaining pending bookings older than 15 minutes
                --         (covers cases where current_booking_id was not linked)
                UPDATE bookings
                SET payment_status = 'cancelled'
                WHERE payment_status = 'pending'
                  AND created_at < DATE_SUB(NOW(), INTERVAL 15 MINUTE);

                -- Step 3: Release the expired room inventory locks back to available
                UPDATE room_inventory
                SET status = 1,
                    lock_expires_at = NULL,
                    lock_session_id = NULL,
                    current_booking_id = NULL
                WHERE status = 2
                  AND lock_expires_at IS NOT NULL
                  AND lock_expires_at < NOW();
            END
        ");
        $msg .= "&bull; MySQL Event <code>oaks_cancel_expired_bookings</code> created &mdash; runs every <strong>1 minute</strong> automatically.<br>";
    } catch (PDOException $e) {
        $msg .= "&bull; <em>Event creation note: " . htmlspecialchars($e->getMessage()) . "</em><br>";
    }
    // ─────────────────────────────────────────────────────────────────────────

    $success = true;
} catch (PDOException $e) {
    $msg = "Error during setup: " . $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Oaks Residency | Database Setup</title>
    <link
        href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;700&family=Poppins:wght@400;500;600&display=swap"
        rel="stylesheet">
    <style>
        body {
            font-family: 'Poppins', sans-serif;
            background: #f5f7ef;
            color: #12170e;
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 100vh;
            margin: 0;
            padding: 20px;
        }

        .card {
            max-width: 500px;
            width: 100%;
            background: #fff;
            border-radius: 20px;
            box-shadow: 0 15px 40px rgba(0, 0, 0, 0.05);
            padding: 40px;
            text-align: center;
            border: 1px solid rgba(0, 0, 0, 0.03);
        }

        h1 {
            font-family: 'Playfair Display', serif;
            font-size: 2.2rem;
            color: #12170e;
            margin-bottom: 20px;
        }

        .badge {
            display: inline-block;
            padding: 8px 16px;
            border-radius: 30px;
            font-weight: 600;
            font-size: 0.85rem;
            margin-bottom: 24px;
        }

        .badge-success {
            background: #e6f6ec;
            color: #2a7a4d;
        }

        .badge-error {
            background: #fdf2f2;
            color: #9b1c1c;
        }

        .log {
            text-align: left;
            background: #fdfdfd;
            padding: 20px;
            border-radius: 12px;
            border: 1px solid rgba(0, 0, 0, 0.05);
            font-size: 0.9rem;
            color: #555;
            line-height: 1.6;
            margin-bottom: 30px;
        }

        .btn {
            display: inline-block;
            background: #758D1C;
            color: #ffffff;
            padding: 14px 30px;
            border-radius: 30px;
            text-decoration: none;
            font-weight: 600;
            font-size: 0.9rem;
            transition: all 0.3s;
        }

        .btn:hover {
            background: #12170e;
            color: #fff;
            transform: translateY(-2px);
        }
    </style>
</head>

<body>

    <div class="card">
        <h1>Database Setup</h1>

        <?php if ($success): ?>
            <div class="badge badge-success">🎉 Setup Successful</div>
            <div class="log">
                <?php echo $msg; ?>
            </div>
            <p style="color: #666; font-size: 0.9rem; margin-bottom: 30px;">Database setup is complete with user
                authentication and admin account active.</p>
            <a href="index.php" class="btn">Go to Homepage</a>
        <?php else: ?>
            <div class="badge badge-error">⚠️ Setup Failed</div>
            <div class="log" style="color: #9b1c1c;">
                <?php echo $msg; ?>
            </div>
            <p style="color: #666; font-size: 0.9rem; margin-bottom: 30px;">Please check your database server connection
                settings in `config.php` and try again.</p>
            <a href="setup.php" class="btn">Retry Setup</a>
        <?php endif; ?>
    </div>

</body>

</html>