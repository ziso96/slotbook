<?php
declare(strict_types=1);
/*
 * Database migrations. When the system is updated, older installs move to the new schema automatically
 * (including copies sold to other shops). Every step can safely run again.
 */

const DB_VERSION = 6;

function column_exists(string $table, string $column): bool
{
    return (bool)q(
        'SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
        [$table, $column]
    )->fetchColumn();
}

function add_column(string $table, string $column, string $definition): void
{
    if (!column_exists($table, $column)) {
        db()->exec("ALTER TABLE `$table` ADD COLUMN `$column` $definition");
    }
}

function run_migrations(): void
{
    $v = (int)setting('db_version');
    if ($v >= DB_VERSION) return;

    if ($v < 2) {
        // Per-barber slot interval (min) and break between customers
        add_column('barbers', 'slot_step', 'SMALLINT NULL');
        add_column('barbers', 'buffer_min', 'SMALLINT NOT NULL DEFAULT 0');
        // Several services in one booking
        add_column('appointments', 'summary', 'VARCHAR(255) NULL AFTER service_id');
        add_column('appointments', 'is_demo', 'TINYINT(1) NOT NULL DEFAULT 0');
        db()->exec(
            'CREATE TABLE IF NOT EXISTS appointment_items (
               id             INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
               appointment_id INT UNSIGNED NOT NULL,
               service_id     INT UNSIGNED NOT NULL,
               qty            TINYINT UNSIGNED NOT NULL DEFAULT 1,
               price          DECIMAL(8,2) NOT NULL DEFAULT 0,
               duration_min   SMALLINT NOT NULL DEFAULT 0,
               KEY (appointment_id),
               FOREIGN KEY (appointment_id) REFERENCES appointments(id) ON DELETE CASCADE,
               FOREIGN KEY (service_id) REFERENCES services(id)
             ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
        );
        db()->exec(
            'INSERT INTO appointment_items (appointment_id, service_id, qty, price, duration_min)
             SELECT a.id, a.service_id, 1, a.price, TIMESTAMPDIFF(MINUTE, a.start_at, a.end_at)
             FROM appointments a
             WHERE NOT EXISTS (SELECT 1 FROM appointment_items i WHERE i.appointment_id = a.id)'
        );
    }

    if ($v < 3) {
        // Time off: time range and repeat (weekly / monthly); empty date_to = repeats forever
        add_column('time_off', 'repeat_rule', "ENUM('none','weekly','monthly') NOT NULL DEFAULT 'none'");
        add_column('time_off', 'time_from', 'TIME NULL');
        add_column('time_off', 'time_to', 'TIME NULL');
        db()->exec('ALTER TABLE time_off MODIFY date_to DATE NULL');
    }

    if ($v < 4) {
        // Booking code: a sequential number instead of a random letter code (000001 …, 1000000 after 999999)
        db()->exec('ALTER TABLE appointments MODIFY code VARCHAR(12) NOT NULL');
        db()->exec('CREATE TABLE IF NOT EXISTS code_counter (id TINYINT UNSIGNED NOT NULL PRIMARY KEY, last BIGINT UNSIGNED NOT NULL DEFAULT 0) ENGINE=InnoDB');
        db()->exec('INSERT IGNORE INTO code_counter (id, last) VALUES (1, 0)');
        $hasNumeric = (int)q("SELECT COUNT(*) FROM appointments WHERE code REGEXP '^[0-9]+$'")->fetchColumn();
        $total = (int)q('SELECT COUNT(*) FROM appointments')->fetchColumn();
        if ($total && $hasNumeric < $total) {
            // Number the old codes in creation order: 000001, 000002 …
            db()->exec("UPDATE appointments SET code = CONCAT('t', id)");
            $n = 0;
            foreach (q('SELECT id FROM appointments ORDER BY id')->fetchAll(PDO::FETCH_COLUMN) as $id) {
                q('UPDATE appointments SET code = ? WHERE id = ?', [format_booking_code(++$n), $id]);
            }
            q('UPDATE code_counter SET last = ? WHERE id = 1', [$n]);
        } else {
            q("UPDATE code_counter SET last = GREATEST(last, (SELECT COALESCE(MAX(CAST(code AS UNSIGNED)), 0) FROM appointments)) WHERE id = 1");
        }
    }

    if ($v < 5) {
        // Arrival / finish time and panel notifications
        add_column('appointments', 'arrived_at', 'DATETIME NULL');
        add_column('appointments', 'finished_at', 'DATETIME NULL');
        db()->exec(
            "CREATE TABLE IF NOT EXISTS notifications (
               id             INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
               appointment_id INT UNSIGNED NOT NULL,
               barber_id      INT UNSIGNED NOT NULL,
               type           ENUM('start','end','finish') NOT NULL,
               created_at     DATETIME NOT NULL,
               UNIQUE KEY (appointment_id, type),
               KEY (barber_id, id),
               FOREIGN KEY (appointment_id) REFERENCES appointments(id) ON DELETE CASCADE
             ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );
        db()->exec(
            'CREATE TABLE IF NOT EXISTS notification_reads (
               notification_id INT UNSIGNED NOT NULL,
               user_id         INT UNSIGNED NOT NULL,
               PRIMARY KEY (notification_id, user_id),
               FOREIGN KEY (notification_id) REFERENCES notifications(id) ON DELETE CASCADE,
               FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
             ) ENGINE=InnoDB'
        );
        // In the past, "Came" ones count as finished (so old records do not create notifications)
        q("UPDATE appointments SET arrived_at = start_at, finished_at = end_at WHERE status = 'done' AND finished_at IS NULL AND end_at < ?", [date('Y-m-d H:i:s')]);
    }

    if ($v < 6) {
        // Improvement suggestions (customers, barbers, anyone)
        db()->exec(
            "CREATE TABLE IF NOT EXISTS feedback (
               id         INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
               name       VARCHAR(100) NULL,
               role       ENUM('customer','barber','other') NOT NULL DEFAULT 'customer',
               contact    VARCHAR(100) NULL,
               message    TEXT NOT NULL,
               source     ENUM('site','panel') NOT NULL DEFAULT 'site',
               user_id    INT UNSIGNED NULL,
               created_at DATETIME NOT NULL,
               read_at    DATETIME NULL,
               KEY (read_at)
             ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
    }

    save_setting('db_version', (string)DB_VERSION);
}
