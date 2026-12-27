<?php
/**
 * Backup archives manager tab view.
 *
 * @package PostVault
 */

use PostVault\I18n;
use PostVault\Jalali;
use PostVault\Security;

defined('ABSPATH') || exit;
?>
<div class="pv-card">
    <div class="pv-card-head">
        <div>
            <h2><i class="ri-folder-zip-line"></i> <?php esc_html_e('Backup Archives Manager', 'postvault'); ?></h2>
            <p><?php esc_html_e('Verify SHA-256 integrity, inspect export reports, download ZIP bundles, or remove old backups.', 'postvault'); ?></p>
        </div>
        <div class="pv-head-tools">
            <input type="search" id="pv-archive-search" class="pv-input pv-input-sm" placeholder="<?php esc_attr_e('Search archives...', 'postvault'); ?>">
        </div>
    </div>

    <?php if (empty($archives)) : ?>
        <div class="pv-empty">
            <i class="ri-inbox-archive-line"></i>
            <p><?php esc_html_e('No backup archives found yet.', 'postvault'); ?></p>
        </div>
    <?php else : ?>
        <div class="pv-table-wrap">
            <table class="pv-table" id="pv-archives-table">
                <thead>
                    <tr>
                        <th><?php esc_html_e('Label / Filename', 'postvault'); ?></th>
                        <th><?php esc_html_e('Source', 'postvault'); ?></th>
                        <th><?php esc_html_e('Posts', 'postvault'); ?></th>
                        <th><?php esc_html_e('Media / Missing', 'postvault'); ?></th>
                        <th><?php esc_html_e('Size', 'postvault'); ?></th>
                        <th><?php esc_html_e('Created', 'postvault'); ?></th>
                        <th><?php esc_html_e('Status', 'postvault'); ?></th>
                        <th><?php esc_html_e('Actions', 'postvault'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($archives as $arc) : ?>
                        <?php
                        $jid = (int) $arc['id'];
                        $dl_url = wp_nonce_url(
                            admin_url('admin-post.php?action=postvault_download&job_id=' . $jid),
                            Security::NONCE_DOWNLOAD_ACTION
                        );
                        $csv_url = wp_nonce_url(
                            admin_url('admin-post.php?action=postvault_export_missing_csv&job_id=' . $jid),
                            Security::NONCE_DOWNLOAD_ACTION
                        );
                        ?>
                        <tr data-archive-row="<?php echo esc_attr((string) $jid); ?>" data-search="<?php echo esc_attr(strtolower($arc['label'] . ' ' . $arc['archive_filename'])); ?>">
                            <td>
                                <strong><?php echo esc_html((string) ($arc['label'] ?: 'Backup #' . $jid)); ?></strong>
                                <div class="pv-sub-meta pv-mono"><?php echo esc_html((string) $arc['archive_filename']); ?></div>
                            </td>
                            <td>
                                <span class="pv-badge pv-badge-neutral">
                                    <i class="<?php echo $arc['trigger_source'] === 'cron' ? 'ri-time-line' : 'ri-user-line'; ?>"></i>
                                    <?php echo esc_html((string) $arc['trigger_source']); ?>
                                </span>
                            </td>
                            <td class="pv-ltr-num"><?php echo esc_html((string) $arc['processed_posts']); ?></td>
                            <td class="pv-ltr-num">
                                <?php echo esc_html((string) $arc['processed_media']); ?>
                                <?php if ((int) $arc['missing_media'] > 0) : ?>
                                    <a href="<?php echo esc_url($csv_url); ?>" class="pv-badge pv-badge-warning" title="<?php esc_attr_e('Download missing media CSV', 'postvault'); ?>">
                                        <?php echo esc_html((string) $arc['missing_media']); ?> <?php esc_html_e('missing', 'postvault'); ?>
                                    </a>
                                <?php endif; ?>
                            </td>
                            <td class="pv-ltr-num"><?php echo esc_html(Jalali::format_bytes((int) $arc['archive_size'])); ?></td>
                            <td><?php echo esc_html(I18n::format_date($arc['created_at'])); ?></td>
                            <td>
                                <?php
                                $arc_status = (string) $arc['status'];
                                $status_labels = [
                                    'completed' => __('Completed', 'postvault'),
                                    'running'   => __('Running', 'postvault'),
                                    'paused'    => __('Paused', 'postvault'),
                                    'failed'    => __('Failed', 'postvault'),
                                    'cancelled' => __('Cancelled', 'postvault'),
                                ];
                                ?>
                                <span class="pv-badge pv-badge-<?php echo esc_attr($arc_status === 'completed' ? 'success' : ($arc_status === 'failed' ? 'danger' : 'warning')); ?>">
                                    <?php echo esc_html($status_labels[$arc_status] ?? $arc_status); ?>
                                </span>
                            </td>
                            <td class="pv-actions-cell">
                                <?php if (!empty($arc['file_exists'])) : ?>
                                    <a href="<?php echo esc_url($dl_url); ?>" class="pv-icon-btn" title="<?php esc_attr_e('Download ZIP', 'postvault'); ?>">
                                        <i class="ri-download-2-line"></i>
                                    </a>
                                    <button type="button" class="pv-icon-btn pv-verify-btn" data-job-id="<?php echo esc_attr((string) $jid); ?>" title="<?php esc_attr_e('Verify SHA-256 Integrity', 'postvault'); ?>">
                                        <i class="ri-shield-check-line"></i>
                                    </button>
                                    <button type="button" class="pv-icon-btn pv-report-btn" data-job-id="<?php echo esc_attr((string) $jid); ?>" title="<?php esc_attr_e('Inspect Report', 'postvault'); ?>">
                                        <i class="ri-file-search-line"></i>
                                    </button>
                                <?php endif; ?>
                                <button type="button" class="pv-icon-btn is-danger pv-delete-archive-btn" data-job-id="<?php echo esc_attr((string) $jid); ?>" title="<?php esc_attr_e('Delete Archive', 'postvault'); ?>">
                                    <i class="ri-delete-bin-6-line"></i>
                                </button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
