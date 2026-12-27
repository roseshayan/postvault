<?php
/**
 * Dashboard tab view.
 *
 * @package PostVault
 */

use PostVault\I18n;
use PostVault\Jalali;
use PostVault\Security;

defined('ABSPATH') || exit;

$total_wp_posts = 0;
foreach ($post_types as $pt) {
    $total_wp_posts += (int) $pt['total'];
}
?>
<div class="pv-kpi-grid">
    <div class="pv-kpi-card">
        <div class="pv-kpi-icon is-teal"><i class="ri-article-line"></i></div>
        <div>
            <div class="pv-kpi-value"><?php echo esc_html(number_format_i18n($total_wp_posts)); ?></div>
            <div class="pv-kpi-label"><?php esc_html_e('Site Content Items', 'postvault'); ?></div>
        </div>
    </div>
    <div class="pv-kpi-card">
        <div class="pv-kpi-icon is-slate"><i class="ri-folder-zip-line"></i></div>
        <div>
            <div class="pv-kpi-value"><?php echo esc_html(number_format_i18n((int) $stats['completed_backups'])); ?></div>
            <div class="pv-kpi-label"><?php esc_html_e('Completed Archives', 'postvault'); ?></div>
        </div>
    </div>
    <div class="pv-kpi-card">
        <div class="pv-kpi-icon is-emerald"><i class="ri-image-2-line"></i></div>
        <div>
            <div class="pv-kpi-value"><?php echo esc_html(number_format_i18n((int) $stats['total_exported_media'])); ?></div>
            <div class="pv-kpi-label"><?php esc_html_e('Exported Media Files', 'postvault'); ?></div>
        </div>
    </div>
    <div class="pv-kpi-card">
        <div class="pv-kpi-icon is-blue"><i class="ri-hard-drive-2-line"></i></div>
        <div>
            <div class="pv-kpi-value pv-ltr-num"><?php echo esc_html(Jalali::format_bytes($storage_usage)); ?></div>
            <div class="pv-kpi-label"><?php esc_html_e('Archive Disk Usage', 'postvault'); ?></div>
        </div>
    </div>
</div>

<?php if (!empty($resumable_jobs)) : ?>
    <div class="pv-banner pv-banner-warning">
        <div class="pv-banner-text">
            <i class="ri-pause-circle-line"></i>
            <span><?php esc_html_e('You have an incomplete or paused export job ready to resume.', 'postvault'); ?></span>
        </div>
        <button type="button" class="pv-btn pv-btn-sm pv-btn-primary pv-resume-banner-btn" data-job-id="<?php echo esc_attr((string) $resumable_jobs[0]['id']); ?>">
            <i class="ri-play-line"></i>
            <span><?php esc_html_e('Resume Job', 'postvault'); ?> #<?php echo esc_html((string) $resumable_jobs[0]['id']); ?></span>
        </button>
    </div>
<?php endif; ?>

<div class="pv-grid-2">
    <div class="pv-card">
        <div class="pv-card-head">
            <div>
                <h2><i class="ri-history-line"></i> <?php esc_html_e('Recent Backup Archives', 'postvault'); ?></h2>
                <p><?php esc_html_e('Quickly inspect or download your latest migration packages.', 'postvault'); ?></p>
            </div>
            <button type="button" class="pv-btn pv-btn-sm pv-btn-outline pv-tab-trigger" data-tab="archives">
                <?php esc_html_e('View All', 'postvault'); ?>
            </button>
        </div>
        <?php if (empty($archives)) : ?>
            <div class="pv-empty">
                <i class="ri-archive-line"></i>
                <p><?php esc_html_e('No backup archives created yet. Run your first export to prepare your custom PHP migration package.', 'postvault'); ?></p>
                <button type="button" class="pv-btn pv-btn-primary pv-tab-trigger" data-tab="export">
                    <i class="ri-rocket-line"></i>
                    <span><?php esc_html_e('Start First Backup', 'postvault'); ?></span>
                </button>
            </div>
        <?php else : ?>
            <div class="pv-table-wrap">
                <table class="pv-table">
                    <thead>
                        <tr>
                            <th><?php esc_html_e('Archive', 'postvault'); ?></th>
                            <th><?php esc_html_e('Posts', 'postvault'); ?></th>
                            <th><?php esc_html_e('Size', 'postvault'); ?></th>
                            <th><?php esc_html_e('Status', 'postvault'); ?></th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach (array_slice($archives, 0, 5) as $arc) : ?>
                            <?php
                            $dl_url = wp_nonce_url(
                                admin_url('admin-post.php?action=postvault_download&job_id=' . (int) $arc['id']),
                                Security::NONCE_DOWNLOAD_ACTION
                            );
                            ?>
                            <tr>
                                <td>
                                    <strong><?php echo esc_html((string) ($arc['label'] ?: $arc['archive_filename'])); ?></strong>
                                    <div class="pv-sub-meta"><?php echo esc_html(I18n::format_date($arc['created_at'])); ?></div>
                                </td>
                                <td class="pv-ltr-num"><?php echo esc_html((string) $arc['processed_posts']); ?></td>
                                <td class="pv-ltr-num"><?php echo esc_html(Jalali::format_bytes((int) $arc['archive_size'])); ?></td>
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
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <div class="pv-card">
        <div class="pv-card-head">
            <div>
                <h2><i class="ri-heart-pulse-line"></i> <?php esc_html_e('System Health & Readiness', 'postvault'); ?></h2>
                <p><?php esc_html_e('Server capabilities verified for safe chunked backup processing.', 'postvault'); ?></p>
            </div>
        </div>
        <ul class="pv-health-list">
            <?php foreach ($diagnostics as $check) : ?>
                <li class="pv-health-item">
                    <div class="pv-health-info">
                        <span class="pv-health-dot is-<?php echo esc_attr($check['status']); ?>"></span>
                        <div>
                            <div class="pv-health-label"><?php echo esc_html($check['label']); ?></div>
                            <div class="pv-health-hint"><?php echo esc_html($check['hint']); ?></div>
                        </div>
                    </div>
                    <span class="pv-badge pv-badge-<?php echo esc_attr($check['status'] === 'ok' ? 'success' : ($check['status'] === 'warning' ? 'warning' : 'danger')); ?> pv-ltr-num">
                        <?php echo esc_html($check['value']); ?>
                    </span>
                </li>
            <?php endforeach; ?>
        </ul>
    </div>
</div>

<div class="pv-feature-strip">
    <div class="pv-feature-item">
        <i class="ri-image-edit-line"></i>
        <div>
            <strong><?php esc_html_e('Smart Media Rewrite', 'postvault'); ?></strong>
            <span><?php esc_html_e('Extracts featured, inline, srcset, gallery & CSS background images.', 'postvault'); ?></span>
        </div>
    </div>
    <div class="pv-feature-item">
        <i class="ri-file-code-line"></i>
        <div>
            <strong><?php esc_html_e('Multi-Format Bundle', 'postvault'); ?></strong>
            <span><?php esc_html_e('JSON, SQL, CSV, HTML, Markdown, WXR & PHP Importer SDK.', 'postvault'); ?></span>
        </div>
    </div>
    <div class="pv-feature-item">
        <i class="ri-fingerprint-line"></i>
        <div>
            <strong><?php esc_html_e('SHA-256 Deduplication', 'postvault'); ?></strong>
            <span><?php esc_html_e('Avoids duplicate binaries and verifies every archived file.', 'postvault'); ?></span>
        </div>
    </div>
</div>
