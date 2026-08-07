<?php
require_once __DIR__ . '/db.php';

echo "<h2>Database Check</h2>\n";

try {
    // Check if tables exist
    $tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
    echo "<h3>Existing Tables:</h3><ul>";
    foreach ($tables as $table) {
        echo "<li>$table</li>";
    }
    echo "</ul>\n";
    
    // Check for vehicle-related tables specifically
    echo "<h3>Vehicle Tables:</h3><ul>";
    foreach ($tables as $table) {
        if (stripos($table, 'vehicle') !== false || stripos($table, 'erification') !== false) {
            echo "<li>$table</li>";
        }
    }
    echo "</ul>\n";
    
    // Try the problematic query
    echo "<h3>Testing Query:</h3>";
    $stmt = $pdo->prepare(
        "SELECT v.vehicle_id, v.vin, v.make, v.model, v.year, v.status, v.owner_id, COALESCE(vv.verification_status, 'Pending') AS verification_status, u.email AS owner_email, p.full_name AS owner_name
         FROM Vehicles v
         LEFT JOIN Vehicle_Verifications vv ON vv.vehicle_id = v.vehicle_id
         LEFT JOIN Users u ON u.user_id = v.owner_id
         LEFT JOIN User_Profiles p ON p.user_id = v.owner_id
         WHERE COALESCE(vv.verification_status, 'Pending') = 'Pending'
         ORDER BY v.vehicle_id DESC"
    );
    $stmt->execute();
    $pendingVehicles = $stmt->fetchAll();
    echo "<p>Query succeeded! Found " . count($pendingVehicles) . " pending vehicles.</p>\n";
    
} catch (PDOException $e) {
    echo "<h3 style='color: red;'>Error:</h3>";
    echo "<p style='color: red;'>" . htmlspecialchars($e->getMessage()) . "</p>";
    echo "<h4>SQLSTATE:</h4><p>" . $e->getCode() . "</p>";
}

echo "\n<br><br><a href='admin/vehicles.php'>Back to Vehicles Page</a>";
?>
</parameter>
</parameter>
</write_to_file>