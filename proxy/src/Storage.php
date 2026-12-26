<?php

declare(strict_types=1);

namespace App;

use PDO;

final class Storage
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public static function fromEnv(): self
    {
        $host = getenv('DB_HOST') ?: '127.0.0.1';
        $port = getenv('DB_PORT') ?: '3306';
        $db   = getenv('DB_NAME') ?: 'agent_circuit_breaker';
        $user = getenv('DB_USER') ?: 'root';
        $pass = getenv('DB_PASS') ?: '';

        $dsn = "mysql:host={$host};port={$port};dbname={$db};charset=utf8mb4";
        $pdo = new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);

        return new self($pdo);
    }

    /**
     * @return array<string, mixed>
     */
    public function getRules(int $workspaceId = 1): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT rules_json FROM breaker_rules WHERE workspace_id = :ws LIMIT 1'
        );
        $stmt->execute([':ws' => $workspaceId]);
        $row = $stmt->fetch();

        if (!$row || !isset($row['rules_json'])) {
            return [];
        }

        $decoded = json_decode((string) $row['rules_json'], true);
        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @param array<string, mixed> $rules
     */
    public function saveRules(array $rules, int $workspaceId = 1): void
    {
        $json = json_encode($rules, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $stmt = $this->pdo->prepare(
            'INSERT INTO breaker_rules (workspace_id, rules_json)
             VALUES (:ws, :rules)
             ON DUPLICATE KEY UPDATE rules_json = VALUES(rules_json)'
        );
        $stmt->execute([
            ':ws'    => $workspaceId,
            ':rules' => $json,
        ]);
    }

    /**
     * @return array{
     *   rolling_5m_spend_usd: float,
     *   recent_tool_hashes: string[],
     *   recent_errors_60s: int[],
     *   consecutive_same_tool_hash: int,
     *   recent_consecutive_errors: int
     * }
     */
    public function getRecentState(int $workspaceId = 1): array
    {
        $spendStmt = $this->pdo->prepare(
            'SELECT COALESCE(SUM(cost_usd), 0) AS spend_5m
             FROM request_logs
             WHERE workspace_id = :ws
               AND created_at >= (NOW() - INTERVAL 5 MINUTE)'
        );
        $spendStmt->execute([':ws' => $workspaceId]);
        $spend5m = (float) ($spendStmt->fetchColumn() ?: 0.0);

        $hashStmt = $this->pdo->prepare(
            'SELECT tool_hash
             FROM request_logs
             WHERE workspace_id = :ws
               AND tool_hash IS NOT NULL
               AND tool_hash != \'\'
             ORDER BY id DESC
             LIMIT 10'
        );
        $hashStmt->execute([':ws' => $workspaceId]);
        $hashesDesc = array_map(
            static fn(array $r): string => (string) $r['tool_hash'],
            $hashStmt->fetchAll()
        );

        $consecutiveSameHash = 0;
        if ($hashesDesc !== []) {
            $first = $hashesDesc[0];
            foreach ($hashesDesc as $h) {
                if ($h === $first) {
                    $consecutiveSameHash++;
                } else {
                    break;
                }
            }
        }

        $errStmt = $this->pdo->prepare(
            'SELECT status_code
             FROM request_logs
             WHERE workspace_id = :ws
               AND created_at >= (NOW() - INTERVAL 60 SECOND)
             ORDER BY id DESC
             LIMIT 10'
        );
        $errStmt->execute([':ws' => $workspaceId]);
        $statusesDesc = array_map(
            static fn(array $r): int => (int) $r['status_code'],
            $errStmt->fetchAll()
        );

        $consecutiveErrors = 0;
        foreach ($statusesDesc as $code) {
            if ($code === 429 || $code >= 500) {
                $consecutiveErrors++;
            } else {
                break;
            }
        }

        return [
            'rolling_5m_spend_usd'       => $spend5m,
            'recent_tool_hashes'         => array_reverse($hashesDesc),
            'recent_errors_60s'          => array_reverse($statusesDesc),
            'consecutive_same_tool_hash' => $consecutiveSameHash,
            'recent_consecutive_errors'  => $consecutiveErrors,
        ];
    }

    /**
     * @param array{
     *   workspace_id?: int,
     *   model_id: string,
     *   prompt_tokens: int,
     *   completion_tokens: int,
     *   cost_usd: float,
     *   tool_hash?: ?string,
     *   status_code: int,
     *   latency_ms: int,
     *   upstream_mode?: string
     * } $data
     */
    public function insertRequestLog(array $data): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO request_logs
             (workspace_id, model_id, prompt_tokens, completion_tokens, cost_usd, tool_hash, status_code, latency_ms, upstream_mode)
             VALUES (:ws, :model_id, :in_tok, :out_tok, :cost, :tool_hash, :status, :latency, :mode)'
        );
        $stmt->execute([
            ':ws'        => (int) ($data['workspace_id'] ?? 1),
            ':model_id'  => (string) $data['model_id'],
            ':in_tok'    => (int) $data['prompt_tokens'],
            ':out_tok'   => (int) $data['completion_tokens'],
            ':cost'      => (float) $data['cost_usd'],
            ':tool_hash' => $data['tool_hash'] ?? null,
            ':status'    => (int) $data['status_code'],
            ':latency'   => (int) $data['latency_ms'],
            ':mode'      => (string) ($data['upstream_mode'] ?? 'mock'),
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @param array{
     *   workspace_id?: int,
     *   rule_name: string,
     *   reason: string,
     *   saved_usd_est: float,
     *   payload?: array<string, mixed>|null
     * } $data
     */
    public function insertTripEvent(array $data): int
    {
        $payloadJson = isset($data['payload'])
            ? json_encode($data['payload'], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)
            : null;

        $stmt = $this->pdo->prepare(
            'INSERT INTO trip_events (workspace_id, rule_name, reason, saved_usd_est, payload_json)
             VALUES (:ws, :rule, :reason, :saved, :payload)'
        );
        $stmt->execute([
            ':ws'      => (int) ($data['workspace_id'] ?? 1),
            ':rule'    => (string) $data['rule_name'],
            ':reason'  => (string) $data['reason'],
            ':saved'   => (float) $data['saved_usd_est'],
            ':payload' => $payloadJson,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listLogs(int $limit = 50, int $workspaceId = 1): array
    {
        $limit = max(1, min(500, $limit));
        $stmt = $this->pdo->prepare(
            "SELECT id, workspace_id, model_id, prompt_tokens, completion_tokens, cost_usd, tool_hash, status_code, latency_ms, upstream_mode, created_at
             FROM request_logs
             WHERE workspace_id = :ws
             ORDER BY id DESC
             LIMIT {$limit}"
        );
        $stmt->execute([':ws' => $workspaceId]);
        return $stmt->fetchAll();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listTrips(int $limit = 50, int $workspaceId = 1): array
    {
        $limit = max(1, min(500, $limit));
        $stmt = $this->pdo->prepare(
            "SELECT id, workspace_id, rule_name, reason, saved_usd_est, payload_json, created_at
             FROM trip_events
             WHERE workspace_id = :ws
             ORDER BY id DESC
             LIMIT {$limit}"
        );
        $stmt->execute([':ws' => $workspaceId]);
        return $stmt->fetchAll();
    }
}
