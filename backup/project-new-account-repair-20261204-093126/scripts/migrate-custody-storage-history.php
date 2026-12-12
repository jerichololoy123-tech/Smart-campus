<?php
require_once __DIR__ . '/../includes/bootstrap.php';

if (PHP_SAPI !== 'cli' || APP_ENV !== 'local') {
    fwrite(STDERR, "Refusing to migrate outside the local CLI environment.\n");
    exit(2);
}

$pdo->exec(
    "CREATE TABLE IF NOT EXISTS custody_storage_history (
        history_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        custody_id INT NOT NULL,
        item_id INT NOT NULL,
        previous_storage_place VARCHAR(120) NULL,
        new_storage_place VARCHAR(120) NOT NULL,
        changed_by INT NOT NULL,
        changed_at DATETIME NOT NULL,
        PRIMARY KEY (history_id),
        KEY idx_custody_storage_history_custody (custody_id),
        KEY idx_custody_storage_history_item (item_id),
        CONSTRAINT fk_custody_storage_history_custody
            FOREIGN KEY (custody_id) REFERENCES custody_records(custody_id),
        CONSTRAINT fk_custody_storage_history_item
            FOREIGN KEY (item_id) REFERENCES items(item_id),
        CONSTRAINT fk_custody_storage_history_changed_by
            FOREIGN KEY (changed_by) REFERENCES users(user_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
);

$pdo->exec(
    "INSERT INTO custody_storage_history
     (custody_id,item_id,previous_storage_place,new_storage_place,changed_by,changed_at)
     SELECT cu.custody_id,cu.item_id,NULL,COALESCE(cu.storage_place,''),cu.received_by,cu.received_at
       FROM custody_records cu
      WHERE cu.status='IN_CUSTODY'
        AND NOT EXISTS (
            SELECT 1 FROM custody_storage_history h
             WHERE h.custody_id=cu.custody_id
               AND h.changed_at=cu.received_at
        )"
);

echo "custody_storage_history migration completed.\n";
