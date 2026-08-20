<?php
$loaded_ini = php_ini_loaded_file();
$ext_dir = ini_get('extension_dir');
$available_drivers = PDO::getAvailableDrivers();
$mysql_loaded = extension_loaded('pdo_mysql');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>PHP Database Diagnostics</title>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600&display=swap" rel="stylesheet">
<style>
  body { font-family: 'Poppins', sans-serif; background: #f0f2f5; padding: 40px; display: flex; justify-content: center; }
  .box { max-width: 600px; width: 100%; background: #fff; border-radius: 12px; box-shadow: 0 4px 20px rgba(0,0,0,0.08); padding: 30px; }
  h2 { color: #1e293b; margin-top: 0; border-bottom: 2px solid #e2e8f0; padding-bottom: 10px; }
  table { width: 100%; border-collapse: collapse; margin: 20px 0; }
  td, th { padding: 12px; border: 1px solid #e2e8f0; text-align: left; font-size: 0.9rem; }
  th { background: #f8fafc; font-weight: 600; color: #475569; }
  .badge { display: inline-block; padding: 4px 8px; border-radius: 6px; font-size: 0.8rem; font-weight: 600; }
  .success { background: #def7ec; color: #03543f; }
  .danger { background: #fde8e8; color: #9b1c1c; }
  .tips { background: #fef08a; color: #713f12; padding: 15px; border-radius: 8px; font-size: 0.88rem; line-height: 1.5; margin-top: 20px; }
  .btn { display: inline-block; margin-top: 20px; background: #2563eb; color: #fff; padding: 10px 20px; border-radius: 6px; text-decoration: none; font-size: 0.9rem; font-weight: 500; }
  .btn:hover { background: #1d4ed8; }
</style>
</head>
<body>

<div class="box">
  <h2>PHP Database Diagnostics</h2>
  
  <table>
    <tr>
      <th>Check</th>
      <th>Status / Value</th>
    </tr>
    <tr>
      <td><strong>Loaded php.ini File</strong></td>
      <td><code><?php echo htmlspecialchars($loaded_ini ?: 'None loaded'); ?></code></td>
    </tr>
    <tr>
      <td><strong>Extension Directory</strong></td>
      <td><code><?php echo htmlspecialchars($ext_dir); ?></code></td>
    </tr>
    <tr>
      <td><strong>PDO MySQL Extension</strong></td>
      <td>
        <?php if ($mysql_loaded): ?>
          <span class="badge success">LOADED</span>
        <?php else: ?>
          <span class="badge danger">NOT LOADED</span>
        <?php endif; ?>
      </td>
    </tr>
    <tr>
      <td><strong>Available PDO Drivers</strong></td>
      <td><code><?php echo htmlspecialchars(implode(', ', $available_drivers) ?: 'None'); ?></code></td>
    </tr>
  </table>

  <?php if (!$mysql_loaded): ?>
    <div class="tips">
      <strong>How to enable `pdo_mysql` on Windows:</strong><br>
      <ol style="margin-left: 20px; padding: 0;">
        <li>Open the loaded file above: <br><code><?php echo htmlspecialchars($loaded_ini); ?></code></li>
        <li>Search for <code>extension=pdo_mysql</code> (or <code>php_pdo_mysql.dll</code>). Remove any leading <code>;</code> character.</li>
        <li>Search for <code>extension_dir = "ext"</code> (or <code>extension_dir = "C:\php\ext"</code>). Make sure it is uncommented (no leading <code>;</code>) so PHP knows where to load extensions from.</li>
        <li>Save the file.</li>
        <li><strong>Crucial:</strong> Go to your terminal, stop your running PHP web server command (press <code>Ctrl + C</code>), and start it again: <br><code>php -S localhost:8082</code></li>
      </ol>
    </div>
  <?php else: ?>
    <div class="badge success" style="display:block; text-align:center; padding: 10px; margin-top: 20px;">
      MySQL driver is active! You can now run setup.php.
    </div>
    <div style="text-align: center;">
      <a href="setup.php" class="btn">Run Setup Now</a>
    </div>
  <?php endif; ?>
</div>

</body>
</html>
