<?php
if (session_status() === PHP_SESSION_NONE)
  session_start();
require_once __DIR__ . '/db.php';

// Strict Admin Check
if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'admin') {
    header('Location: admin_login.php');
    exit;
}


$updateSuccess = false;
$errorMessage = '';

// Handle room price update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_pricing'])) {
    $roomId = intval($_POST['room_id'] ?? 0);
    
    // Parse values, converting empty string inputs to NULL
    $priceSingle = ($_POST['price_single'] === '') ? null : floatval($_POST['price_single']);
    $priceDouble = ($_POST['price_double'] === '') ? null : floatval($_POST['price_double']);
    $priceTriple = ($_POST['price_triple'] === '') ? null : floatval($_POST['price_triple']);

    if ($roomId > 0) {
        try {
            $stmt = $pdo->prepare("UPDATE rooms SET price_single = ?, price_double = ?, price_triple = ? WHERE id = ?");
            $stmt->execute([$priceSingle, $priceDouble, $priceTriple, $roomId]);
            $updateSuccess = true;
        } catch (PDOException $e) {
            $errorMessage = 'Database error: ' . htmlspecialchars($e->getMessage());
        }
    } else {
        $errorMessage = 'Invalid room ID.';
    }
}

// Fetch all rooms
try {
    $stmt = $pdo->query("SELECT * FROM rooms ORDER BY id ASC");
    $rooms = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    die("Database error fetching rooms: " . htmlspecialchars($e->getMessage()));
}
// ── Rooms Admin SEO (noindex – private page) ─────────────────────
$pageTitle       = 'Manage Rooms | Oaks Residency Admin';
$pageDescription = 'Private room management panel for Oaks Residency administrators.';
$pageNoIndex     = true;
// ─────────────────────────────────────────────────────────────────────
include __DIR__ . '/inc/header.php';
?>

<section class="page-hero page-hero-small">
  <div class="page-hero-bg"></div>
  <div class="page-hero-overlay"></div>
  <div class="page-hero-content reveal">
    <p class="hero-sub">ADMINISTRATION PANEL</p>
    <h1>Room Management</h1>
    <p>View and manage occupancy-based pricing. Leave an occupancy field empty (blank) to set it as **N/A** (unavailable) for that room type.</p>
  </div>
</section>

<section class="admin-panel" style="background: var(--light); padding: 80px 0;">
  <div class="container" style="max-width: 900px;">
    
    <?php if ($updateSuccess): ?>
      <div style="background: #e6f6ec; color: #2a7a4d; padding: 16px 20px; border-radius: 12px; margin-bottom: 30px; font-weight: 600; display: flex; align-items: center; gap: 10px; box-shadow: 0 4px 15px rgba(42,122,77,0.1);">
        <span>🎉</span> Pricing matrix updated successfully! Changes are live across the website.
      </div>
    <?php endif; ?>

    <?php if ($errorMessage): ?>
      <div style="background: #fdf2f2; color: #9b1c1c; padding: 16px 20px; border-radius: 12px; margin-bottom: 30px; font-weight: 600; display: flex; align-items: center; gap: 10px; box-shadow: 0 4px 15px rgba(155,28,28,0.1);">
        <span>⚠️</span> <?php echo $errorMessage; ?>
      </div>
    <?php endif; ?>

    <div style="background: #fff; border-radius: 20px; box-shadow: 0 15px 40px rgba(0,0,0,0.05); padding: 40px; border: 1px solid rgba(0,0,0,0.03);">
      <h2 style="font-family: var(--font-heading); font-size: 1.8rem; color: var(--dark); margin-bottom: 24px; border-bottom: 2px solid rgba(117,141,28,0.15); padding-bottom: 12px;">Accommodations Pricing Matrix</h2>
      
      <div style="display: flex; flex-direction: column; gap: 30px;">
        <?php foreach ($rooms as $room): ?>
          <div style="padding: 24px; border-radius: 16px; background: #fdfdfd; border: 1px solid rgba(0,0,0,0.05); box-shadow: 0 2px 10px rgba(0,0,0,0.01);">
            <h3 style="font-family: var(--font-heading); font-size: 1.4rem; color: var(--dark); margin-bottom: 18px; border-left: 3px solid var(--gold); padding-left: 10px;">
              <?php echo htmlspecialchars($room['room_name']); ?>
            </h3>
            
            <form action="rooms_admin.php" method="POST" style="display: flex; flex-direction: column; gap: 16px;">
              <input type="hidden" name="room_id" value="<?php echo $room['id']; ?>">
              <input type="hidden" name="update_pricing" value="1">
              
              <div class="admin-pricing-grid">
                <!-- Single Occupancy -->
                <div style="display: flex; flex-direction: column; gap: 6px;">
                  <label style="font-size: 0.8rem; font-weight: 600; color: #666; text-transform: uppercase;">Single Occupancy</label>
                  <div style="position: relative; display: flex; align-items: center;">
                    <span style="position: absolute; left: 12px; color: #777; font-weight: 500; font-size: 0.9rem;">₹</span>
                    <input name="price_single" type="number" step="0.01" min="1" placeholder="N/A" 
                           value="<?php echo ($room['price_single'] !== null) ? htmlspecialchars($room['price_single']) : ''; ?>"
                           style="padding: 10px 12px 10px 24px; width: 100%; border: 1px solid #ddd; border-radius: 8px; font-family: var(--font-body); font-size: 0.95rem; outline: none; transition: border-color 0.3s;"
                           onfocus="this.style.borderColor='var(--gold)';" onblur="this.style.borderColor='#ddd';">
                  </div>
                </div>

                <!-- Double Occupancy -->
                <div style="display: flex; flex-direction: column; gap: 6px;">
                  <label style="font-size: 0.8rem; font-weight: 600; color: #666; text-transform: uppercase;">Double Occupancy</label>
                  <div style="position: relative; display: flex; align-items: center;">
                    <span style="position: absolute; left: 12px; color: #777; font-weight: 500; font-size: 0.9rem;">₹</span>
                    <input name="price_double" type="number" step="0.01" min="1" placeholder="N/A" 
                           value="<?php echo ($room['price_double'] !== null) ? htmlspecialchars($room['price_double']) : ''; ?>"
                           style="padding: 10px 12px 10px 24px; width: 100%; border: 1px solid #ddd; border-radius: 8px; font-family: var(--font-body); font-size: 0.95rem; outline: none; transition: border-color 0.3s;"
                           onfocus="this.style.borderColor='var(--gold)';" onblur="this.style.borderColor='#ddd';">
                  </div>
                </div>

                <!-- Triple Occupancy -->
                <div style="display: flex; flex-direction: column; gap: 6px;">
                  <label style="font-size: 0.8rem; font-weight: 600; color: #666; text-transform: uppercase;">Triple Occupancy</label>
                  <div style="position: relative; display: flex; align-items: center;">
                    <span style="position: absolute; left: 12px; color: #777; font-weight: 500; font-size: 0.9rem;">₹</span>
                    <input name="price_triple" type="number" step="0.01" min="1" placeholder="N/A" 
                           value="<?php echo ($room['price_triple'] !== null) ? htmlspecialchars($room['price_triple']) : ''; ?>"
                           style="padding: 10px 12px 10px 24px; width: 100%; border: 1px solid #ddd; border-radius: 8px; font-family: var(--font-body); font-size: 0.95rem; outline: none; transition: border-color 0.3s;"
                           onfocus="this.style.borderColor='var(--gold)';" onblur="this.style.borderColor='#ddd';">
                  </div>
                </div>
              </div>
              
              <div style="display: flex; justify-content: flex-end; margin-top: 6px;">
                <button type="submit" class="btn-primary" style="padding: 10px 24px; font-size: 0.85rem; border-radius: 8px;">
                  Save Changes
                </button>
              </div>
            </form>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
</section>

<?php include __DIR__ . '/inc/footer.php'; ?>
