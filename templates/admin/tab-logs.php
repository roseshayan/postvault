<?php
/**
 * Logs & audit history tab view.
 *
 * @package PostVault
 */

use PostVault\I18n;

defined('ABSPATH') || exit;
?>
<div class="pv-card">
    <div class="pv-card-head">
        <div>
            <h2><i class="ri-file-list-3-line"></i> <?php esc_html_e('Execution Logs', 'postvault'); ?></h2>
            <p><?php esc_html_e('Track export jobs, media warnings, integrity checks, and scheduler runs.', 'postvault'); ?></p>
        </div>
        <div class="pv-head-tools">
            <select id="pv-log-level" class="pv-select pv-select-sm">
                <option value=""><?php esc_html_e('All Levels', 'postvault'); ?></option>
                <option value="success"><?php esc_html_e('Success', 'postvault'); ?></option>
                <option value="info"><?php esc_html_e('Info', 'postvault'); ?></option>
                <option value="warning"><?php esc_html_e('Warning', 'postvault'); ?></option>
                <option value="error"><?php esc_html_e('Error', 'postvault'); ?></option>
            </select>
            <input type="search" id="pv-log-search" class="pv-input pv-input-sm" placeholder="<?php esc_attr_e('Search logs...', 'postvault'); ?>">
            <button type="button" id="pv-btn-filter-logs" class="pv-btn pv-btn-sm pv-btn-outline">
                <i class="ri-refresh-line"></i><span><?php esc_html_e('Filter', 'postvault'); ?></span>
            </button>
            <button type="button" id="pv-btn-clear-logs" class="pv-btn pv-btn-sm pv-btn-danger">
                <i class="ri-delete-bin-line"></i><span><?php esc_html_e('Clear', 'postvault'); ?></span>
            </button>
        </div>
    </div>

    <div class="pv-table-wrap">
        <table class="pv-table" id="pv-logs-table">
            <thead>
                <tr>
                    <th><?php esc_html_e('Level', 'postvault'); ?></th>
                    <th><?php esc_html_e('Job', 'postvault'); ?></th>
                    <th><?php esc_html_e('Message', 'postvault'); ?></th>
                    <th><?php esc_html_e('Timestamp', 'postvault'); ?></th>
                </tr>
            </thead>
            <tbody id="pv-logs-tbody">
                <?php if (empty($logs)) : ?>
                    <tr><td colspan="4" class="pv-empty-cell"><?php esc_html_e('No log entries recorded yet.', 'postvault'); ?></td></tr>
                <?php else : ?>
                    <?php foreach ($logs as $log) : ?>
                        <?php
                        $lvl = (string) $log['level'];
                        $badge = $lvl === 'error' ? 'danger' : ($lvl === 'warning' ? 'warning' : ($lvl === 'success' ? 'success' : 'info'));
                        ?>
                        <tr>
                            <td><span class="pv-badge pv-badge-<?php echo esc_attr($badge); ?>"><?php echo esc_html($lvl); ?></span></td>
                            <td class="pv-ltr-num"><?php echo $log['job_id'] > 0 ? '#' . esc_html((string) $log['job_id']) : '-'; ?></td>
                            <td><?php echo esc_html((string) $log['message']); ?></td>
                            <td><?php echo esc_html(I18n::format_date($log['created_at'])); ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
