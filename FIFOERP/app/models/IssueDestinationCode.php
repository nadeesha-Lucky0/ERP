<?php
namespace App\Models;

use App\Config\Database;
use PDO;
use PDOException;

class IssueDestinationCode
{
    private PDO $db;
    private static bool $schemaEnsured = false;

    public function __construct()
    {
        $this->db = Database::getConnection();
        if (!self::$schemaEnsured) {
            $this->ensureSchema();
            self::$schemaEnsured = true;
        }
    }

    /**
     * Ensure issue_destination_codes table exists and is seeded with all standard CEB codes.
     */
    private function ensureSchema(): void
    {
        $isMysql = (defined('DB_DRIVER') && DB_DRIVER === 'mysql');
        $pkType = $isMysql ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';

        $this->db->exec("
            CREATE TABLE IF NOT EXISTS issue_destination_codes (
                id $pkType,
                category VARCHAR(60) NOT NULL,
                code VARCHAR(60) DEFAULT NULL,
                title VARCHAR(255) NOT NULL,
                display_label VARCHAR(255) NOT NULL,
                sort_order INT DEFAULT 0,
                status VARCHAR(20) DEFAULT 'active',
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
            )
        ");
    }


    /**
     * Get all codes, filterable by category and search keyword
     */
    public function getAll(?string $category = null, string $search = '', string $status = 'all'): array
    {
        $sql = "SELECT * FROM issue_destination_codes WHERE 1=1";
        $params = [];

        if ($category && $category !== 'all') {
            $sql .= " AND category = :category";
            $params[':category'] = $category;
        }

        if ($status !== 'all') {
            $sql .= " AND status = :status";
            $params[':status'] = $status;
        }

        if ($search !== '') {
            $sql .= " AND (code LIKE :s1 OR title LIKE :s2 OR display_label LIKE :s3)";
            $params[':s1'] = '%' . $search . '%';
            $params[':s2'] = '%' . $search . '%';
            $params[':s3'] = '%' . $search . '%';
        }

        $sql .= " ORDER BY category ASC, id ASC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Natural alphanumeric sort by code (e.g. 001, 002, 100, 101, 3000, A1001...)
        usort($rows, function ($a, $b) {
            if ($a['category'] !== $b['category']) {
                return strcmp($a['category'], $b['category']);
            }
            $codeA = trim((string) ($a['code'] ?? ''));
            $codeB = trim((string) ($b['code'] ?? ''));
            if ($codeA !== '' && $codeB !== '') {
                $cmp = strnatcasecmp($codeA, $codeB);
                if ($cmp !== 0)
                    return $cmp;
            } elseif ($codeA !== '') {
                return -1;
            } elseif ($codeB !== '') {
                return 1;
            }
            return strnatcasecmp((string) $a['display_label'], (string) $b['display_label']);
        });

        return $rows;
    }

    /**
     * Get active options grouped by category for dropdown rendering
     */
    public function getAllGrouped(): array
    {
        $stmt = $this->db->query("
            SELECT category, display_label, code 
            FROM issue_destination_codes 
            WHERE status = 'active' 
            ORDER BY category ASC, id ASC
        ");
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Natural alphanumeric sort by code for dropdown options
        usort($rows, function ($a, $b) {
            if ($a['category'] !== $b['category']) {
                return strcmp($a['category'], $b['category']);
            }
            $codeA = trim((string) ($a['code'] ?? ''));
            $codeB = trim((string) ($b['code'] ?? ''));
            if ($codeA !== '' && $codeB !== '') {
                $cmp = strnatcasecmp($codeA, $codeB);
                if ($cmp !== 0)
                    return $cmp;
            } elseif ($codeA !== '') {
                return -1;
            } elseif ($codeB !== '') {
                return 1;
            }
            return strnatcasecmp((string) $a['display_label'], (string) $b['display_label']);
        });

        $grouped = [
            'Project' => [],
            'Cost Center' => [],
            'Warehouse' => [],
            'My Project' => [],
            'Section' => [],
            'Genaration as Expenditure' => []
        ];

        foreach ($rows as $r) {
            $cat = $r['category'];
            if (!isset($grouped[$cat])) {
                $grouped[$cat] = [];
            }
            $grouped[$cat][] = $r['display_label'];
        }

        return $grouped;
    }

    /**
     * Find single record by ID
     */
    public function findById(int $id): ?array
    {
        $stmt = $this->db->prepare("SELECT * FROM issue_destination_codes WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Check if a code already exists (case-insensitive, trimmed)
     */
    public function findByCode(string $code, ?string $category = null, ?int $excludeId = null): ?array
    {
        $cleanCode = trim($code);
        if ($cleanCode === '') {
            return null;
        }

        $sql = "SELECT * FROM issue_destination_codes WHERE LOWER(TRIM(code)) = LOWER(:code)";
        $params = [':code' => $cleanCode];

        if ($category !== null && $category !== '') {
            $sql .= " AND category = :category";
            $params[':category'] = $category;
        }

        if ($excludeId !== null && $excludeId > 0) {
            $sql .= " AND id != :excludeId";
            $params[':excludeId'] = $excludeId;
        }

        $sql .= " LIMIT 1";
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Create new code / option
     */
    public function create(array $data): int
    {
        $category = trim($data['category'] ?? 'Section');
        $code = trim($data['code'] ?? '') ?: null;
        $title = trim($data['title'] ?? '');
        $rawStatus = $data['status'] ?? 'active';
        $status = in_array($rawStatus, ['active', 'inactive']) ? $rawStatus : 'active';
        $sortOrder = (int) ($data['sort_order'] ?? 0);

        // Build full display label
        $displayLabel = trim($data['display_label'] ?? '');
        if (empty($displayLabel)) {
            if ($code && $title) {
                $displayLabel = $code . ' -' . $title;
            } else {
                $displayLabel = $title ?: ($code ?: 'New Entry');
            }
        }

        $stmt = $this->db->prepare("
            INSERT INTO issue_destination_codes (category, code, title, display_label, sort_order, status, created_at, updated_at)
            VALUES (:category, :code, :title, :display_label, :sort_order, :status, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
        ");
        $stmt->execute([
            ':category' => $category,
            ':code' => $code,
            ':title' => $title,
            ':display_label' => $displayLabel,
            ':sort_order' => $sortOrder,
            ':status' => $status
        ]);

        return (int) $this->db->lastInsertId();
    }

    /**
     * Update existing code / option
     */
    public function update(int $id, array $data): bool
    {
        $existing = $this->findById($id);
        if (!$existing) {
            return false;
        }

        $category = isset($data['category']) ? trim((string) $data['category']) : $existing['category'];
        $code = array_key_exists('code', $data) ? (trim((string) $data['code']) ?: null) : $existing['code'];
        $title = isset($data['title']) ? trim((string) $data['title']) : $existing['title'];
        $status = isset($data['status']) && in_array($data['status'], ['active', 'inactive']) ? $data['status'] : $existing['status'];
        $sortOrder = isset($data['sort_order']) ? (int) $data['sort_order'] : (int) $existing['sort_order'];

        $displayLabel = isset($data['display_label']) ? trim((string) $data['display_label']) : '';
        if (empty($displayLabel)) {
            if ($code && $title) {
                $displayLabel = $code . ' -' . $title;
            } else {
                $displayLabel = $title ?: ($code ?: $existing['display_label']);
            }
        }

        $sql = "UPDATE issue_destination_codes SET 
                    category = :category,
                    code = :code,
                    title = :title,
                    display_label = :display_label,
                    status = :status,
                    sort_order = :sort_order,
                    updated_at = CURRENT_TIMESTAMP
                WHERE id = :id";
        $stmt = $this->db->prepare($sql);
        return $stmt->execute([
            ':id' => $id,
            ':category' => $category,
            ':code' => $code,
            ':title' => $title,
            ':display_label' => $displayLabel,
            ':status' => $status,
            ':sort_order' => $sortOrder
        ]);
    }

    /**
     * Delete code / option by ID
     */
    public function delete(int $id): bool
    {
        $stmt = $this->db->prepare("DELETE FROM issue_destination_codes WHERE id = :id");
        return $stmt->execute([':id' => $id]);
    }

    /**
     * Category statistics
     */
    public function getCategoryCounts(): array
    {
        $stmt = $this->db->query("
            SELECT category, COUNT(*) as cnt 
            FROM issue_destination_codes 
            WHERE status = 'active'
            GROUP BY category
        ");
        $counts = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $counts[$row['category']] = (int) $row['cnt'];
        }
        return $counts;
    }
}
