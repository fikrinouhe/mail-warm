<?php 
    if (!empty($templates)) {
        foreach ($templates as $t) {
            echo "<option value=\"{$t['id']}\">" . htmlspecialchars($t['name']) . "</option>";
        }
    }
?>