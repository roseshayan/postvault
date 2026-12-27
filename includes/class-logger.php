<?php
/**
 * Structured logger wrapper backed by PostVault database repository.
 *
 * @package PostVault
 */

namespace PostVault;

defined('ABSPATH') || exit;

final class Logger
{
    /** @var Database */
    private $db;

    public function __construct(Database $db)
    {
        $this->db = $db;
    }

    public function info(string $message, int $job_id = 0, array $context = []): void
    {
        $this->db->add_log('info', $message, $job_id, $context);
    }

    public function success(string $message, int $job_id = 0, array $context = []): void
    {
        $this->db->add_log('success', $message, $job_id, $context);
    }

    public function warning(string $message, int $job_id = 0, array $context = []): void
    {
        $this->db->add_log('warning', $message, $job_id, $context);
    }

    public function error(string $message, int $job_id = 0, array $context = []): void
    {
        $this->db->add_log('error', $message, $job_id, $context);
    }
}
