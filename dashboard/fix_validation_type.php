<?php



require_once dirname(__DIR__, 2) . '/configDB_prelab.php';

echo "<h2>Oprava sloupce validation_type</h2>";

try {
    
    $pdo->exec("ALTER TABLE challenge_tasks MODIFY COLUMN validation_type VARCHAR(50) DEFAULT 'connections_only'");
    echo "<p style='color: green;'>✅ Sloupec validation_type změněn na VARCHAR(50)</p>";
    
    
    $pdo->exec("UPDATE challenge_tasks SET validation_type = 'exact_match' WHERE validation_type = 'full_match'");
    $pdo->exec("UPDATE challenge_tasks SET validation_type = 'component_check' WHERE validation_type = 'components_only'");
    echo "<p style='color: green;'>✅ Existující hodnoty aktualizovány</p>";
    
    
    $stmt = $pdo->query("SELECT id, name, validation_type FROM challenge_tasks");
    $tasks = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo "<h3>Aktuální stav úloh:</h3>";
    echo "<table border='1' cellpadding='5'>";
    echo "<tr><th>ID</th><th>Název</th><th>Validation Type</th></tr>";
    foreach ($tasks as $task) {
        echo "<tr><td>{$task['id']}</td><td>{$task['name']}</td><td>{$task['validation_type']}</td></tr>";
    }
    echo "</table>";
    
    echo "<p><strong>Hotovo!</strong> Nyní můžete použít hodnoty: connections_only, exact_match, component_check</p>";
    
} catch (Exception $e) {
    echo "<p style='color: red;'>❌ Chyba: " . $e->getMessage() . "</p>";
}
?>
