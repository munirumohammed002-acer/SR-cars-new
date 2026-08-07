<?php
require_once __DIR__ . '/db.php';

echo "<h2>Resetting Database Schema...</h2>\n";

try {
    // Disable foreign key checks
    $pdo->exec("SET FOREIGN_KEY_CHECKS = 0");
    echo "<p>Foreign key checks disabled.</p>\n";
    
    // Drop all tables in reverse order
    $tables = [
        'Admin_Audit_Log',
        'Admin_Tasks', 
        'Vehicle_Inspection_Notes',
        'Support_Case_Notes',
        'Support_Tickets',
        'GPS_Telemetry',
        'Reviews',
        'Transactions',
        'Booking_Inspections',
        'Bookings',
        'Chauffeurs',
        'Vehicle_Verifications',
        'Insurance_Policies',
        'Vehicles',
        'Identity_Verifications',
        'User_Profiles',
        'Users',
        'Cart_Items'
    ];
    
    foreach ($tables as $table) {
        $pdo->exec("DROP TABLE IF EXISTS $table");
        echo "<p>Dropped table: $table</p>\n";
    }
    
    // Re-enable foreign key checks
    $pdo->exec("SET FOREIGN_KEY_CHECKS = 1");
    echo "<p>Foreign key checks re-enabled.</p>\n";
    
    // Now import the schema
    echo "<h3>Importing Schema...</h3>\n";
    $sql = file_get_contents(__DIR__ . '/sr.sql');
    
    // Split by semicolons and execute each statement
    $statements = array_filter(
        array_map('trim', explode(';', $sql)),
        function($stmt) { return !empty($stmt); }
    );
    
    foreach ($statements as $stmt) {
        if (!empty($stmt)) {
            try {
                $pdo->exec($stmt);
                echo "<p style='color: green;'>✓ Executed: " . substr($stmt, 0, 80) . "...</p>\n";
            } catch (PDOException $e) {
                echo "<p style='color: orange;'>⚠ " . $e->getMessage() . "</p>\n";
            }
        }
    }
    
    echo "<h3 style='color: green;'>Database reset complete!</h3>\n";
    echo "<p><a href='check_db.php'>Check Database</a> | <a href='admin/vehicles.php'>Go to Vehicles Page</a></p>\n";
    
} catch (PDOException $e) {
    echo "<h3 style='color: red;'>Error:</h3>";
    echo "<p style='color: red;'>" . htmlspecialchars($e->getMessage()) . "</p>";
}
?>
</parameter>
</parameter>
</write_to_file>