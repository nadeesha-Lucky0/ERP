<?php
namespace App\Core;

use App\Config\Database;

/**
 * Automatic once-per-day MySQL backup on first app access/login of the day.
 * Ideal for laptops that are not powered on at a fixed daily schedule.
 */
class AutoBackup {
    private const RETENTION_DAYS = 30;

    public static function runDailyIfNeeded(): void {
        try {
            $baseDir = DATABASE_PATH . DIRECTORY_SEPARATOR . 'backups';
            $today = date('Y-m-d');
            $dayDir = $baseDir . DIRECTORY_SEPARATOR . $today;
            $flagFile = $dayDir . DIRECTORY_SEPARATOR . 'backup_done.flag';

            // Fast path: today's backup already exists
            if (is_file($flagFile)) {
                return;
            }

            if (!is_dir($baseDir)) {
                @mkdir($baseDir, 0775, true);
            }

            $lockHandle = @fopen($baseDir . DIRECTORY_SEPARATOR . '.backup.lock', 'c');
            if (!$lockHandle || !@flock($lockHandle, LOCK_EX | LOCK_NB)) {
                if ($lockHandle) @fclose($lockHandle);
                return;
            }

            // Re-check inside lock
            if (is_file($flagFile)) {
                @flock($lockHandle, LOCK_UN);
                @fclose($lockHandle);
                return;
            }

            $mysqldump = self::findMysqldump();
            if ($mysqldump === null) {
                @flock($lockHandle, LOCK_UN);
                @fclose($lockHandle);
                return;
            }

            if (!is_dir($dayDir)) {
                @mkdir($dayDir, 0775, true);
            }

            $pdo = Database::getConnection();
            $dbsToBackup = [DB_NAME];
            $prefix = DB_NAME . '_';
            foreach ($pdo->query("SHOW DATABASES")->fetchAll(\PDO::FETCH_COLUMN) as $dbName) {
                if (strpos($dbName, $prefix) === 0) {
                    $dbsToBackup[] = $dbName;
                }
            }

            $host = defined('DB_HOST') && DB_HOST !== 'localhost' ? DB_HOST : '127.0.0.1';
            $port = defined('DB_PORT') ? DB_PORT : '3306';
            $user = defined('DB_USER') ? DB_USER : 'root';
            $pass = defined('DB_PASS') ? DB_PASS : '';
            $passArg = $pass !== '' ? (' --password=' . escapeshellarg($pass)) : '';

            $allOk = true;
            foreach ($dbsToBackup as $dbName) {
                $outFile = $dayDir . DIRECTORY_SEPARATOR . $dbName . '.sql';
                $cmd = escapeshellarg($mysqldump)
                    . ' -h ' . escapeshellarg($host)
                    . ' -P ' . escapeshellarg((string)$port)
                    . ' -u ' . escapeshellarg($user)
                    . $passArg
                    . ' --routines --triggers --single-transaction --default-character-set=utf8mb4'
                    . ' --result-file=' . escapeshellarg($outFile)
                    . ' ' . escapeshellarg($dbName);
                $output = [];
                $exitCode = 0;
                @exec($cmd . ' 2>&1', $output, $exitCode);
                if ($exitCode !== 0 || !is_file($outFile) || filesize($outFile) === 0) {
                    $allOk = false;
                }
            }

            if ($allOk) {
                @file_put_contents($flagFile, "Backup completed at " . date('Y-m-d H:i:s') . "\n");
                self::pruneOldBackups($baseDir);
            }

            @flock($lockHandle, LOCK_UN);
            @fclose($lockHandle);
        } catch (\Throwable $e) {
            // Never block login or page load if backup fails
        }
    }

    private static function findMysqldump(): ?string {
        $candidates = [
            'C:\\xampp\\mysql\\bin\\mysqldump.exe',
            'D:\\xampp\\mysql\\bin\\mysqldump.exe',
            'mysqldump'
        ];
        foreach ($candidates as $c) {
            if ($c === 'mysqldump' || is_file($c)) {
                return $c;
            }
        }
        return null;
    }

    private static function pruneOldBackups(string $baseDir): void {
        $cutoff = strtotime('-' . self::RETENTION_DAYS . ' days');
        foreach (@scandir($baseDir) ?: [] as $entry) {
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $entry)) {
                continue;
            }
            $ts = strtotime($entry);
            if ($ts !== false && $ts < $cutoff) {
                $dir = $baseDir . DIRECTORY_SEPARATOR . $entry;
                if (is_dir($dir)) {
                    foreach (@scandir($dir) ?: [] as $f) {
                        if ($f !== '.' && $f !== '..') {
                            @unlink($dir . DIRECTORY_SEPARATOR . $f);
                        }
                    }
                    @rmdir($dir);
                }
            }
        }
    }
}
