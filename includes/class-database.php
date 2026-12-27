<?php
/**
 * Dedicated database repository for PostVault jobs, media registry, logs, and schedules.
 *
 * @package PostVault
 */

namespace PostVault;

defined('ABSPATH') || exit;

final class Database
{
    /** @var \wpdb */
    private $wpdb;

    public function __construct(?\wpdb $wpdb = null)
    {
        if ($wpdb instanceof \wpdb) {
            $this->wpdb = $wpdb;
        } else {
            global $wpdb;
            $this->wpdb = $wpdb;
        }
    }

    public function jobs_table(): string
    {
        return $this->wpdb->prefix . 'postvault_jobs';
    }

    public function media_table(): string
    {
        return $this->wpdb->prefix . 'postvault_media_map';
    }

    public function logs_table(): string
    {
        return $this->wpdb->prefix . 'postvault_logs';
    }

    public function schedules_table(): string
    {
        return $this->wpdb->prefix . 'postvault_schedules';
    }

    // -------------------------------------------------------------------------
    // Jobs CRUD
    // -------------------------------------------------------------------------

    /**
     * Create a new export/dry-run job row and return its numeric ID.
     *
     * @param array<string,mixed> $data
     */
    public function create_job(array $data): int
    {
        $now = gmdate('Y-m-d H:i:s');
        $row = [
            'job_uuid'         => (string) ($data['job_uuid'] ?? wp_generate_uuid4()),
            'label'            => (string) ($data['label'] ?? ''),
            'mode'             => (string) ($data['mode'] ?? 'export'),
            'status'           => (string) ($data['status'] ?? 'pending'),
            'phase'            => (string) ($data['phase'] ?? 'scan'),
            'trigger_source'   => (string) ($data['trigger_source'] ?? 'manual'),
            'options_json'     => wp_json_encode($data['options'] ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'state_json'       => wp_json_encode($data['state'] ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'summary_json'     => wp_json_encode($data['summary'] ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'total_posts'      => (int) ($data['total_posts'] ?? 0),
            'processed_posts'  => (int) ($data['processed_posts'] ?? 0),
            'total_media'      => (int) ($data['total_media'] ?? 0),
            'processed_media'  => (int) ($data['processed_media'] ?? 0),
            'missing_media'    => (int) ($data['missing_media'] ?? 0),
            'archive_filename' => (string) ($data['archive_filename'] ?? ''),
            'archive_size'     => (int) ($data['archive_size'] ?? 0),
            'archive_sha256'   => (string) ($data['archive_sha256'] ?? ''),
            'error_message'    => (string) ($data['error_message'] ?? ''),
            'created_by'       => (int) ($data['created_by'] ?? get_current_user_id()),
            'created_at'       => $now,
            'updated_at'       => $now,
            'completed_at'     => null,
        ];

        $this->wpdb->insert($this->jobs_table(), $row);
        return (int) $this->wpdb->insert_id;
    }

    /**
     * Fetch a job by numeric ID with decoded JSON fields.
     *
     * @return array<string,mixed>|null
     */
    public function get_job(int $job_id): ?array
    {
        $table = $this->jobs_table();
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $row = $this->wpdb->get_row($this->wpdb->prepare("SELECT * FROM `{$table}` WHERE id = %d", $job_id), ARRAY_A);
        return is_array($row) ? $this->decode_job($row) : null;
    }

    /**
     * Fetch a job by UUID.
     *
     * @return array<string,mixed>|null
     */
    public function get_job_by_uuid(string $uuid): ?array
    {
        $table = $this->jobs_table();
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $row = $this->wpdb->get_row($this->wpdb->prepare("SELECT * FROM `{$table}` WHERE job_uuid = %s", $uuid), ARRAY_A);
        return is_array($row) ? $this->decode_job($row) : null;
    }

    /**
     * Update fields on a job record.
     *
     * @param array<string,mixed> $fields
     */
    public function update_job(int $job_id, array $fields): bool
    {
        $fields['updated_at'] = gmdate('Y-m-d H:i:s');

        foreach (['options', 'state', 'summary'] as $json_key) {
            if (array_key_exists($json_key, $fields)) {
                $fields[$json_key . '_json'] = wp_json_encode($fields[$json_key], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                unset($fields[$json_key]);
            }
        }

        $res = $this->wpdb->update($this->jobs_table(), $fields, ['id' => $job_id]);
        return $res !== false;
    }

    /**
     * Delete a job record and its associated media map and logs.
     */
    public function delete_job(int $job_id): bool
    {
        $this->wpdb->delete($this->media_table(), ['job_id' => $job_id]);
        $this->wpdb->delete($this->logs_table(), ['job_id' => $job_id]);
        return $this->wpdb->delete($this->jobs_table(), ['id' => $job_id]) !== false;
    }

    /**
     * List export jobs/archives with filtering.
     *
     * @return array<int,array<string,mixed>>
     */
    public function list_jobs(array $args = []): array
    {
        $table = $this->jobs_table();
        $where = ['1=1'];
        $params = [];

        if (!empty($args['mode'])) {
            $where[] = 'mode = %s';
            $params[] = (string) $args['mode'];
        }
        if (!empty($args['status'])) {
            $where[] = 'status = %s';
            $params[] = (string) $args['status'];
        }
        if (!empty($args['search'])) {
            $like = '%' . $this->wpdb->esc_like((string) $args['search']) . '%';
            $where[] = '(label LIKE %s OR archive_filename LIKE %s OR job_uuid LIKE %s)';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }
        if (!empty($args['has_archive'])) {
            $where[] = "archive_filename <> ''";
        }

        $limit = isset($args['limit']) ? max(1, min(200, (int) $args['limit'])) : 50;
        $offset = isset($args['offset']) ? max(0, (int) $args['offset']) : 0;

        $sql = "SELECT * FROM `{$table}` WHERE " . implode(' AND ', $where) . ' ORDER BY id DESC LIMIT %d OFFSET %d';
        $params[] = $limit;
        $params[] = $offset;

        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        $rows = $this->wpdb->get_results($this->wpdb->prepare($sql, $params), ARRAY_A);
        if (!is_array($rows)) {
            return [];
        }

        return array_map([$this, 'decode_job'], $rows);
    }

    /**
     * Return aggregate dashboard statistics.
     *
     * @return array<string,int>
     */
    public function get_dashboard_stats(): array
    {
        $table = $this->jobs_table();
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $row = $this->wpdb->get_row(
            "SELECT
                SUM(CASE WHEN mode = 'export' AND status = 'completed' THEN 1 ELSE 0 END) AS completed_backups,
                SUM(CASE WHEN mode = 'export' AND status = 'completed' THEN archive_size ELSE 0 END) AS total_archive_bytes,
                SUM(CASE WHEN mode = 'export' AND status = 'completed' THEN processed_posts ELSE 0 END) AS total_exported_posts,
                SUM(CASE WHEN mode = 'export' AND status = 'completed' THEN processed_media ELSE 0 END) AS total_exported_media,
                SUM(CASE WHEN mode = 'export' AND status = 'completed' THEN missing_media ELSE 0 END) AS total_missing_media,
                SUM(CASE WHEN status IN ('pending', 'running', 'paused') THEN 1 ELSE 0 END) AS active_jobs
             FROM `{$table}`",
            ARRAY_A
        );

        return [
            'completed_backups'    => (int) ($row['completed_backups'] ?? 0),
            'total_archive_bytes'  => (int) ($row['total_archive_bytes'] ?? 0),
            'total_exported_posts' => (int) ($row['total_exported_posts'] ?? 0),
            'total_exported_media' => (int) ($row['total_exported_media'] ?? 0),
            'total_missing_media'  => (int) ($row['total_missing_media'] ?? 0),
            'active_jobs'          => (int) ($row['active_jobs'] ?? 0),
        ];
    }

    /**
     * @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    private function decode_job(array $row): array
    {
        $row['id'] = (int) $row['id'];
        $row['total_posts'] = (int) $row['total_posts'];
        $row['processed_posts'] = (int) $row['processed_posts'];
        $row['total_media'] = (int) $row['total_media'];
        $row['processed_media'] = (int) $row['processed_media'];
        $row['missing_media'] = (int) $row['missing_media'];
        $row['archive_size'] = (int) $row['archive_size'];
        $row['created_by'] = (int) $row['created_by'];
        $row['options'] = json_decode((string) ($row['options_json'] ?? '{}'), true) ?: [];
        $row['state'] = json_decode((string) ($row['state_json'] ?? '{}'), true) ?: [];
        $row['summary'] = json_decode((string) ($row['summary_json'] ?? '{}'), true) ?: [];
        return $row;
    }

    // -------------------------------------------------------------------------
    // Media Map CRUD
    // -------------------------------------------------------------------------

    /**
     * Insert or retrieve a queued media item for a job, deduplicated by URL hash.
     *
     * @param array<string,mixed> $item
     * @return array<string,mixed>
     */
    public function upsert_media_item(int $job_id, array $item): array
    {
        $table = $this->media_table();
        $canonical_url = (string) $item['source_url'];
        $url_hash = hash('sha256', $canonical_url);

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $existing = $this->wpdb->get_row(
            $this->wpdb->prepare(
                "SELECT * FROM `{$table}` WHERE job_id = %d AND url_hash = %s",
                $job_id,
                $url_hash
            ),
            ARRAY_A
        );

        if (is_array($existing)) {
            $post_ids = json_decode((string) ($existing['referenced_by_json'] ?? '[]'), true) ?: [];
            $new_post_id = (int) ($item['post_id'] ?? 0);
            if ($new_post_id > 0 && !in_array($new_post_id, $post_ids, true)) {
                $post_ids[] = $new_post_id;
                $this->wpdb->update(
                    $table,
                    ['referenced_by_json' => wp_json_encode($post_ids)],
                    ['id' => (int) $existing['id']]
                );
            }
            $roles = json_decode((string) ($existing['roles_json'] ?? '[]'), true) ?: [];
            $role = (string) ($item['role'] ?? 'content');
            if ($role !== '' && !in_array($role, $roles, true)) {
                $roles[] = $role;
                $this->wpdb->update(
                    $table,
                    ['roles_json' => wp_json_encode($roles)],
                    ['id' => (int) $existing['id']]
                );
            }
            $existing['referenced_by'] = $post_ids;
            $existing['roles'] = $roles;
            return $existing;
        }

        $post_ids = !empty($item['post_id']) ? [(int) $item['post_id']] : [];
        $roles = !empty($item['role']) ? [(string) $item['role']] : ['content'];

        $row = [
            'job_id'             => $job_id,
            'url_hash'           => $url_hash,
            'source_url'         => $canonical_url,
            'local_source_path'  => (string) ($item['local_source_path'] ?? ''),
            'attachment_id'      => (int) ($item['attachment_id'] ?? 0),
            'is_external'        => !empty($item['is_external']) ? 1 : 0,
            'archive_rel_path'   => (string) ($item['archive_rel_path'] ?? ''),
            'rewritten_url'      => (string) ($item['rewritten_url'] ?? ''),
            'mime_type'          => (string) ($item['mime_type'] ?? ''),
            'file_size'          => (int) ($item['file_size'] ?? 0),
            'width'              => (int) ($item['width'] ?? 0),
            'height'             => (int) ($item['height'] ?? 0),
            'sha256'             => (string) ($item['sha256'] ?? ''),
            'alt_text'           => (string) ($item['alt_text'] ?? ''),
            'caption'            => (string) ($item['caption'] ?? ''),
            'title'              => (string) ($item['title'] ?? ''),
            'roles_json'         => wp_json_encode($roles),
            'referenced_by_json' => wp_json_encode($post_ids),
            'status'             => (string) ($item['status'] ?? 'pending'),
            'error_reason'       => (string) ($item['error_reason'] ?? ''),
        ];

        $this->wpdb->insert($table, $row);
        $row['id'] = (int) $this->wpdb->insert_id;
        $row['referenced_by'] = $post_ids;
        $row['roles'] = $roles;
        return $row;
    }

    /**
     * Fetch a batch of pending media items for a job.
     *
     * @return array<int,array<string,mixed>>
     */
    public function get_pending_media(int $job_id, int $limit = 20): array
    {
        $table = $this->media_table();
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $rows = $this->wpdb->get_results(
            $this->wpdb->prepare(
                "SELECT * FROM `{$table}` WHERE job_id = %d AND status = 'pending' ORDER BY id ASC LIMIT %d",
                $job_id,
                max(1, min(200, $limit))
            ),
            ARRAY_A
        );
        return is_array($rows) ? $rows : [];
    }

    /**
     * Find an already-copied media item in the same job by SHA-256 hash (binary dedupe).
     *
     * @return array<string,mixed>|null
     */
    public function find_media_by_sha256(int $job_id, string $sha256): ?array
    {
        $table = $this->media_table();
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $row = $this->wpdb->get_row(
            $this->wpdb->prepare(
                "SELECT * FROM `{$table}` WHERE job_id = %d AND sha256 = %s AND status = 'copied' LIMIT 1",
                $job_id,
                $sha256
            ),
            ARRAY_A
        );
        return is_array($row) ? $row : null;
    }

    /**
     * Update a media registry row.
     *
     * @param array<string,mixed> $fields
     */
    public function update_media_item(int $media_id, array $fields): bool
    {
        return $this->wpdb->update($this->media_table(), $fields, ['id' => $media_id]) !== false;
    }

    /**
     * Fetch all media items for a job in deterministic order.
     *
     * @return array<int,array<string,mixed>>
     */
    public function get_all_media(int $job_id, ?string $status = null): array
    {
        $table = $this->media_table();
        if ($status !== null && $status !== '') {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $rows = $this->wpdb->get_results(
                $this->wpdb->prepare(
                    "SELECT * FROM `{$table}` WHERE job_id = %d AND status = %s ORDER BY id ASC",
                    $job_id,
                    $status
                ),
                ARRAY_A
            );
        } else {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $rows = $this->wpdb->get_results(
                $this->wpdb->prepare(
                    "SELECT * FROM `{$table}` WHERE job_id = %d ORDER BY id ASC",
                    $job_id
                ),
                ARRAY_A
            );
        }

        if (!is_array($rows)) {
            return [];
        }

        foreach ($rows as &$row) {
            $row['id'] = (int) $row['id'];
            $row['job_id'] = (int) $row['job_id'];
            $row['attachment_id'] = (int) $row['attachment_id'];
            $row['is_external'] = (bool) $row['is_external'];
            $row['file_size'] = (int) $row['file_size'];
            $row['width'] = (int) $row['width'];
            $row['height'] = (int) $row['height'];
            $row['roles'] = json_decode((string) ($row['roles_json'] ?? '[]'), true) ?: [];
            $row['referenced_by'] = json_decode((string) ($row['referenced_by_json'] ?? '[]'), true) ?: [];
        }

        return $rows;
    }

    /**
     * Count media items grouped by status for a job.
     *
     * @return array<string,int>
     */
    public function get_media_counts(int $job_id): array
    {
        $table = $this->media_table();
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $rows = $this->wpdb->get_results(
            $this->wpdb->prepare(
                "SELECT status, COUNT(*) AS cnt, COALESCE(SUM(file_size), 0) AS total_bytes FROM `{$table}` WHERE job_id = %d GROUP BY status",
                $job_id
            ),
            ARRAY_A
        );
        $counts = ['pending' => 0, 'copied' => 0, 'deduped' => 0, 'missing' => 0, 'skipped' => 0, 'total' => 0, 'total_bytes' => 0];
        if (is_array($rows)) {
            foreach ($rows as $r) {
                $st = (string) $r['status'];
                $cnt = (int) $r['cnt'];
                $counts[$st] = $cnt;
                $counts['total'] += $cnt;
                $counts['total_bytes'] += (int) $r['total_bytes'];
            }
        }
        return $counts;
    }

    // -------------------------------------------------------------------------
    // Logs CRUD
    // -------------------------------------------------------------------------

    /**
     * Write a structured log entry.
     *
     * @param array<string,mixed> $context
     */
    public function add_log(string $level, string $message, int $job_id = 0, array $context = []): void
    {
        $level = in_array($level, ['info', 'warning', 'error', 'success'], true) ? $level : 'info';
        $safe_msg = function_exists('mb_substr') ? mb_substr($message, 0, 1000) : substr($message, 0, 1000);
        $this->wpdb->insert($this->logs_table(), [
            'job_id'       => $job_id,
            'level'        => $level,
            'message'      => $safe_msg,
            'context_json' => wp_json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'created_at'   => gmdate('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Query log entries with filters.
     *
     * @return array<int,array<string,mixed>>
     */
    public function list_logs(array $args = []): array
    {
        $table = $this->logs_table();
        $where = ['1=1'];
        $params = [];

        if (!empty($args['job_id'])) {
            $where[] = 'job_id = %d';
            $params[] = (int) $args['job_id'];
        }
        if (!empty($args['level']) && in_array($args['level'], ['info', 'warning', 'error', 'success'], true)) {
            $where[] = 'level = %s';
            $params[] = (string) $args['level'];
        }
        if (!empty($args['search'])) {
            $where[] = 'message LIKE %s';
            $params[] = '%' . $this->wpdb->esc_like((string) $args['search']) . '%';
        }

        $limit = isset($args['limit']) ? max(1, min(500, (int) $args['limit'])) : 100;
        $sql = "SELECT * FROM `{$table}` WHERE " . implode(' AND ', $where) . ' ORDER BY id DESC LIMIT %d';
        $params[] = $limit;

        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        $rows = $this->wpdb->get_results($this->wpdb->prepare($sql, $params), ARRAY_A);
        if (!is_array($rows)) {
            return [];
        }
        foreach ($rows as &$row) {
            $row['id'] = (int) $row['id'];
            $row['job_id'] = (int) $row['job_id'];
            $row['context'] = json_decode((string) ($row['context_json'] ?? '{}'), true) ?: [];
        }
        return $rows;
    }

    /**
     * Delete logs older than N days or all logs when days <= 0.
     */
    public function clear_logs(int $older_than_days = 0): int
    {
        $table = $this->logs_table();
        if ($older_than_days <= 0) {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            return (int) $this->wpdb->query("DELETE FROM `{$table}`");
        }
        $cutoff = gmdate('Y-m-d H:i:s', time() - ($older_than_days * 86400));
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        return (int) $this->wpdb->query($this->wpdb->prepare("DELETE FROM `{$table}` WHERE created_at < %s", $cutoff));
    }

    // -------------------------------------------------------------------------
    // Schedules CRUD
    // -------------------------------------------------------------------------

    /**
     * Save or update a scheduled backup profile.
     *
     * @param array<string,mixed> $data
     */
    public function save_schedule(array $data): int
    {
        $now = gmdate('Y-m-d H:i:s');
        $id = isset($data['id']) ? (int) $data['id'] : 0;

        $row = [
            'name'           => (string) ($data['name'] ?? __('Scheduled Backup', 'postvault')),
            'recurrence'     => (string) ($data['recurrence'] ?? 'daily'),
            'is_active'      => !empty($data['is_active']) ? 1 : 0,
            'retention_keep' => max(1, min(100, (int) ($data['retention_keep'] ?? 5))),
            'retention_days' => max(0, min(365, (int) ($data['retention_days'] ?? 30))),
            'notify_email'   => sanitize_email((string) ($data['notify_email'] ?? '')),
            'options_json'   => wp_json_encode($data['options'] ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'updated_at'     => $now,
        ];

        if ($id > 0) {
            $this->wpdb->update($this->schedules_table(), $row, ['id' => $id]);
            return $id;
        }

        $row['created_at'] = $now;
        $this->wpdb->insert($this->schedules_table(), $row);
        return (int) $this->wpdb->insert_id;
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function list_schedules(): array
    {
        $table = $this->schedules_table();
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $rows = $this->wpdb->get_results("SELECT * FROM `{$table}` ORDER BY id DESC", ARRAY_A);
        if (!is_array($rows)) {
            return [];
        }
        foreach ($rows as &$row) {
            $row['id'] = (int) $row['id'];
            $row['is_active'] = (bool) $row['is_active'];
            $row['retention_keep'] = (int) $row['retention_keep'];
            $row['retention_days'] = (int) $row['retention_days'];
            $row['last_job_id'] = (int) ($row['last_job_id'] ?? 0);
            $row['options'] = json_decode((string) ($row['options_json'] ?? '{}'), true) ?: [];
        }
        return $rows;
    }

    /**
     * @return array<string,mixed>|null
     */
    public function get_schedule(int $id): ?array
    {
        $table = $this->schedules_table();
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $row = $this->wpdb->get_row($this->wpdb->prepare("SELECT * FROM `{$table}` WHERE id = %d", $id), ARRAY_A);
        if (!is_array($row)) {
            return null;
        }
        $row['id'] = (int) $row['id'];
        $row['is_active'] = (bool) $row['is_active'];
        $row['retention_keep'] = (int) $row['retention_keep'];
        $row['retention_days'] = (int) $row['retention_days'];
        $row['last_job_id'] = (int) ($row['last_job_id'] ?? 0);
        $row['options'] = json_decode((string) ($row['options_json'] ?? '{}'), true) ?: [];
        return $row;
    }

    public function update_schedule_run(int $id, int $job_id, ?string $next_run = null): void
    {
        $data = [
            'last_run_at' => gmdate('Y-m-d H:i:s'),
            'last_job_id' => $job_id,
            'updated_at'  => gmdate('Y-m-d H:i:s'),
        ];
        if ($next_run !== null) {
            $data['next_run_at'] = $next_run;
        }
        $this->wpdb->update($this->schedules_table(), $data, ['id' => $id]);
    }

    public function delete_schedule(int $id): bool
    {
        return $this->wpdb->delete($this->schedules_table(), ['id' => $id]) !== false;
    }
}
